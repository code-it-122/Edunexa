<?php
declare(strict_types=1);

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__, 2));
}
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/response.php';

session_boot();
require_login();
require_role('teacher');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_fail('Method not allowed.', 405);
    exit;
}

$user  = current_user();
$uid   = (int)$user['id'];
$pdo   = db();
$today = date('Y-m-d');
$todayDay = (int)date('N'); // 1=Mon ... 7=Sun

try {
    $st = $pdo->prepare(
        'SELECT t.id, t.day_of_week, p.period_number AS period_no, p.start_time, p.end_time, t.room,
                cs.id AS class_subject_id,
                c.name AS class_name, c.section,
                s.name AS subject_name,
                EXISTS (SELECT 1 FROM student_attendance sa
                         WHERE sa.class_id = cs.class_id AND sa.attendance_date = :today) AS attendance_marked
           FROM timetable_slots t
           JOIN periods p         ON p.id   = t.period_id
           JOIN class_subjects cs ON cs.id  = t.class_subject_id
           JOIN classes c         ON c.id   = cs.class_id
           JOIN subjects s        ON s.id   = cs.subject_id
          WHERE cs.teacher_id = :uid
          ORDER BY t.day_of_week, p.start_time, p.period_number'
    );
    $st->execute([':today' => $today, ':uid' => $uid]);
    $slots = $st->fetchAll();

    // Clash detection: overlapping time ranges for this teacher on the same day.
    $byDay = [];
    foreach ($slots as $i => $row) {
        $slots[$i]['id']               = (int)$row['id'];
        $slots[$i]['day_of_week']      = (int)$row['day_of_week'];
        $slots[$i]['period_no']        = (int)$row['period_no'];
        $slots[$i]['class_subject_id'] = (int)$row['class_subject_id'];
        $slots[$i]['attendance_marked'] = (bool)$row['attendance_marked'];
        $slots[$i]['clash']            = false;
        $byDay[(int)$row['day_of_week']][] = $i;
    }
    foreach ($byDay as $indexes) {
        $n = count($indexes);
        for ($a = 0; $a < $n; $a++) {
            for ($b = $a + 1; $b < $n; $b++) {
                $x = $slots[$indexes[$a]];
                $y = $slots[$indexes[$b]];
                if ($x['start_time'] < $y['end_time'] && $y['start_time'] < $x['end_time']) {
                    $slots[$indexes[$a]]['clash'] = true;
                    $slots[$indexes[$b]]['clash'] = true;
                }
            }
        }
    }

    $todaySlots = array_values(array_filter($slots, static fn(array $s): bool => $s['day_of_week'] === $todayDay));

    json_ok([
        'today'       => $today,
        'today_day'   => $todayDay,
        'slots'       => $slots,
        'today_slots' => $todaySlots,
        'has_clashes' => (bool)array_filter($slots, static fn(array $s): bool => $s['clash']),
    ]);
    exit;
} catch (PDOException $e) {
    if ($e->getCode() === '42S02') { // base table not found
        json_fail('Timetable is not set up yet.', 503);
        exit;
    }
    error_log('[teacher/timetable] ' . $e->getMessage());
    json_fail('Could not load timetable.', 500);
    exit;
} catch (Throwable $e) {
    error_log('[teacher/timetable] ' . $e->getMessage());
    json_fail('Could not load timetable.', 500);
    exit;
}
