<?php
/**
 * CASPA School OS – api/parent/schedule.php
 *
 * GET ?action=timetable [&student_id=]
 * GET ?action=calendar  [&student_id=] [&month=YYYY-MM]
 *
 * Parent only. The child is resolved through parent_resolve_child():
 * a student_id that is not linked to the logged-in parent → 403.
 */

declare(strict_types=1);

ini_set('display_errors', '0');
header('Content-Type: application/json');

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__, 2));
}

require_once ROOT . '/includes/parent_scope.php';

$user = parent_require();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_fail('Method not allowed.', 405);
}

$action = $_GET['action'] ?? 'timetable';
if (!is_string($action) || !in_array($action, ['timetable', 'calendar'], true)) {
    json_fail('Unknown action.', 422);
}

try {
    $pdo = db();

    [$children, $selected] = parent_resolve_child($user, parent_requested_child_id());

    $childrenOut = array_map(static fn(array $c): array => [
        'id'         => $c['id'],
        'name'       => $c['name'],
        'class_name' => $c['class_name'],
    ], $children);

    if ($selected === null) {
        json_ok(['children' => [], 'selected' => null, 'days' => [], 'items' => [], 'events_ready' => true]);
    }

    $selectedOut = [
        'id'               => $selected['id'],
        'name'             => $selected['name'],
        'admission_number' => $selected['admission_number'],
        'class_name'       => $selected['class_name'],
    ];
    $classId = $selected['class_id'];

    // ═══════════════════════════ timetable ═══════════════════════════════════
    if ($action === 'timetable') {
        $days = [];
        if ($classId !== null) {
            $st = $pdo->prepare('
                SELECT ts.id, ts.day_of_week, p.start_time, p.end_time, ts.room,
                       sub.name AS subject_name, u.name AS teacher_name
                FROM   timetable_slots ts
                JOIN   periods        p   ON p.id   = ts.period_id
                JOIN   class_subjects cs  ON cs.id  = ts.class_subject_id
                JOIN   subjects       sub ON sub.id = cs.subject_id
                LEFT JOIN users       u   ON u.id   = cs.teacher_id
                WHERE  ts.class_id = :cid
                ORDER  BY ts.day_of_week ASC, p.start_time ASC, ts.id ASC
            ');
            $st->execute([':cid' => $classId]);

            foreach ($st->fetchAll() as $r) {
                $d = (int) $r['day_of_week'];
                $days[$d][] = [
                    'id'           => (int) $r['id'],
                    'start'        => substr((string) $r['start_time'], 0, 5),
                    'end'          => substr((string) $r['end_time'], 0, 5),
                    'subject_name' => (string) $r['subject_name'],
                    'teacher_name' => $r['teacher_name'] !== null ? (string) $r['teacher_name'] : null,
                    'room'         => ($r['room'] !== null && $r['room'] !== '') ? (string) $r['room'] : null,
                ];
            }
        }

        $out = [];
        foreach ($days as $d => $slots) {
            $out[] = ['day' => $d, 'slots' => $slots];
        }

        json_ok([
            'children' => $childrenOut,
            'selected' => $selectedOut,
            'today'    => (int) date('N'),
            'days'     => $out,
        ]);
    }

    // ═══════════════════════════ calendar ════════════════════════════════════
    $month = $_GET['month'] ?? date('Y-m');
    if (!is_string($month) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
        json_fail('Invalid month. Use YYYY-MM.', 422);
    }

    $monthStart = $month . '-01';
    $monthEnd   = (new DateTimeImmutable($monthStart))->modify('last day of this month')->format('Y-m-d');

    $items = [];

    // School events visible to parents
    $st = $pdo->prepare('
        SELECT e.id, e.title, e.description, e.event_type, e.starts_on, e.ends_on
        FROM   school_events e
        WHERE  FIND_IN_SET(\'parent\', e.audience) > 0
          AND  e.starts_on <= :month_end
          AND  COALESCE(e.ends_on, e.starts_on) >= :month_start
        ORDER  BY e.starts_on ASC, e.id ASC
    ');
    $st->execute([':month_end' => $monthEnd, ':month_start' => $monthStart]);

    foreach ($st->fetchAll() as $r) {
        $start = (string) $r['starts_on'];
        $items[] = [
            'kind'         => 'event',
            'type'         => (string) $r['event_type'],
            'title'        => (string) $r['title'],
            'description'  => ($r['description'] !== null && $r['description'] !== '') ? (string) $r['description'] : null,
            'subject_name' => null,
            'starts_on'    => $start,
            'ends_on'      => $r['ends_on'] !== null ? (string) $r['ends_on'] : null,
            'display_date' => $start < $monthStart ? $monthStart : $start,
        ];
    }

    // This child's assignment due dates
    if ($classId !== null) {
        $st = $pdo->prepare('
            SELECT a.id, a.title, a.due_date, sub.name AS subject_name
            FROM   assignments a
            JOIN   class_subjects cs  ON cs.id  = a.class_subject_id
            JOIN   subjects       sub ON sub.id = cs.subject_id
            WHERE  cs.class_id = :cid
              AND  a.due_date BETWEEN :month_start AND :month_end
            ORDER  BY a.due_date ASC, a.id ASC
        ');
        $st->execute([':cid' => $classId, ':month_start' => $monthStart, ':month_end' => $monthEnd]);

        foreach ($st->fetchAll() as $r) {
            $items[] = [
                'kind'         => 'assignment',
                'type'         => 'assignment_due',
                'title'        => (string) $r['title'],
                'description'  => null,
                'subject_name' => (string) $r['subject_name'],
                'starts_on'    => (string) $r['due_date'],
                'ends_on'      => null,
                'display_date' => (string) $r['due_date'],
            ];
        }
    }

    usort($items, static function (array $a, array $b): int {
        return [$a['display_date'], $a['kind'] === 'event' ? 0 : 1, $a['title']]
           <=> [$b['display_date'], $b['kind'] === 'event' ? 0 : 1, $b['title']];
    });

    json_ok([
        'children'     => $childrenOut,
        'selected'     => $selectedOut,
        'month'        => $month,
        'events_ready' => true,
        'events_note'  => null,
        'items'        => $items,
    ]);

} catch (PDOException $e) {
    error_log('[parent/schedule] ' . $e->getMessage());
    json_fail('Could not load schedule data.', 500);
}
