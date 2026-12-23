<?php
/**
 * CASPA School OS / EduNexa – Attendance & School Calendar Helper (Module E)
 *
 * Single source of truth for reading and writing `student_attendance`
 * and `school_calendar`. Keeps the legacy `attendance` table read-only.
 *
 * Percentage formula:
 *   present / (present + absent + leave) * 100
 *   Returns null when denominator is 0 (UI displays "—", never 0% or NaN).
 * Group totals ALWAYS use summed counts, never averaged percentages.
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';

/**
 * Retrieve the configured teacher attendance edit window in days (default 2).
 */
function att_edit_window_days(PDO $pdo): int
{
    try {
        $v = $pdo->query('SELECT attendance_edit_window_days FROM school_settings WHERE id = 1 LIMIT 1')->fetchColumn();
        return ($v !== false && (int) $v >= 0) ? (int) $v : 2;
    } catch (Throwable $e) {
        return 2;
    }
}

/**
 * Check if a date is marked as a working day in school_calendar.
 * Returns array: ['configured' => bool, 'is_working' => bool, 'day_type' => ?string, 'label' => ?string]
 */
function att_check_calendar_day(PDO $pdo, string $date): array
{
    $st = $pdo->prepare('SELECT day_type, label FROM school_calendar WHERE calendar_date = :dt LIMIT 1');
    $st->execute([':dt' => $date]);
    $row = $st->fetch();
    if (!$row) {
        return ['configured' => false, 'is_working' => false, 'day_type' => null, 'label' => null];
    }
    return [
        'configured' => true,
        'is_working' => ($row['day_type'] === 'working' || $row['day_type'] === 'exam'),
        'day_type'   => (string) $row['day_type'],
        'label'      => $row['label'] !== null ? (string) $row['label'] : null,
    ];
}

/** Count working days configured in school_calendar within [from, to]. */
function att_working_days_count(PDO $pdo, string $from, string $to): int
{
    $st = $pdo->prepare("
        SELECT COUNT(*) FROM school_calendar
        WHERE calendar_date BETWEEN :from AND :to
          AND day_type IN ('working', 'exam')
    ");
    $st->execute([':from' => $from, ':to' => $to]);
    return (int) $st->fetchColumn();
}

/** Calculate percentage from counts, returning null if total is 0. */
function att_pct(int $present, int $absent, int $leave): ?float
{
    $total = $present + $absent + $leave;
    if ($total <= 0) {
        return null;
    }
    return round(($present * 100.0) / $total, 1);
}

/**
 * Get aggregated attendance stats for a single student over an optional date range.
 *
 * @return array{present:int, absent:int, leave:int, marked:int, working_days:int, expected_sessions:int, unmarked:int, rate:?float, calendar_set:bool}
 */
function att_student_summary(PDO $pdo, int $studentId, ?string $from = null, ?string $to = null): array
{
    $where  = 'WHERE student_id = :sid';
    $params = [':sid' => $studentId];
    if ($from !== null && $to !== null) {
        $where .= ' AND attendance_date BETWEEN :from AND :to';
        $params[':from'] = $from;
        $params[':to']   = $to;
    }

    $st = $pdo->prepare("
        SELECT
            COALESCE(SUM(status = 'present'), 0) AS present_cnt,
            COALESCE(SUM(status = 'absent'), 0)  AS absent_cnt,
            COALESCE(SUM(status = 'leave'), 0)   AS leave_cnt
        FROM student_attendance
        {$where}
    ");
    $st->execute($params);
    $row = $st->fetch() ?: ['present_cnt' => 0, 'absent_cnt' => 0, 'leave_cnt' => 0];

    $present = (int) $row['present_cnt'];
    $absent  = (int) $row['absent_cnt'];
    $leave   = (int) $row['leave_cnt'];
    $marked  = $present + $absent + $leave;

    $calFrom = $from ?? (string) ($pdo->query('SELECT MIN(calendar_date) FROM school_calendar')->fetchColumn() ?: date('Y-m-01'));
    $calTo   = $to   ?? date('Y-m-d');
    $workingDays = att_working_days_count($pdo, $calFrom, $calTo);
    $expectedSessions = $workingDays * 2; // morning + afternoon
    $unmarked = max(0, $expectedSessions - $marked);

    return [
        'present'           => $present,
        'absent'            => $absent,
        'leave'             => $leave,
        'marked'            => $marked,
        'working_days'      => $workingDays,
        'expected_sessions' => $expectedSessions,
        'unmarked'          => $unmarked,
        'rate'              => att_pct($present, $absent, $leave),
        'calendar_set'      => $workingDays > 0,
    ];
}

/**
 * Institution-wide or class-filtered attendance summary over [from, to].
 * Uses summed counts, NEVER averaged percentages.
 */
function att_period_summary(PDO $pdo, string $from, string $to, ?array $classIds = null): array
{
    $workingDays = att_working_days_count($pdo, $from, $to);
    $where = 'WHERE attendance_date BETWEEN :from AND :to';
    $params = [':from' => $from, ':to' => $to];

    if ($classIds !== null) {
        if (empty($classIds)) {
            return [
                'calendar_set' => $workingDays > 0,
                'working_days' => $workingDays,
                'present' => 0, 'absent' => 0, 'leave' => 0, 'marked' => 0, 'rate' => null,
            ];
        }
        $phs = [];
        foreach (array_values($classIds) as $i => $cid) {
            $k = ':c' . $i;
            $phs[] = $k;
            $params[$k] = (int) $cid;
        }
        $where .= ' AND class_id IN (' . implode(',', $phs) . ')';
    }

    $st = $pdo->prepare("
        SELECT
            COALESCE(SUM(status = 'present'), 0) AS present_cnt,
            COALESCE(SUM(status = 'absent'), 0)  AS absent_cnt,
            COALESCE(SUM(status = 'leave'), 0)   AS leave_cnt
        FROM student_attendance
        {$where}
    ");
    $st->execute($params);
    $row = $st->fetch() ?: ['present_cnt' => 0, 'absent_cnt' => 0, 'leave_cnt' => 0];
    $p = (int) $row['present_cnt'];
    $a = (int) $row['absent_cnt'];
    $l = (int) $row['leave_cnt'];

    return [
        'calendar_set' => $workingDays > 0,
        'working_days' => $workingDays,
        'present'      => $p,
        'absent'       => $a,
        'leave'        => $l,
        'marked'       => $p + $a + $l,
        'rate'         => att_pct($p, $a, $l),
    ];
}

/**
 * Save a batch of attendance rows inside a single transaction.
 * Validates working day, no future date, edit window, student-in-class, and status ENUM.
 */
function att_save_batch(
    PDO $pdo,
    int $classId,
    string $date,
    string $session,
    array $records,
    int $userId,
    string $role,
    int $isDemo = 0
): array {
    if (!in_array($session, ['morning', 'afternoon'], true)) {
        throw new InvalidArgumentException('Session must be morning or afternoon.');
    }

    $d = DateTime::createFromFormat('Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) {
        throw new InvalidArgumentException('Invalid attendance date.');
    }
    if ($date > date('Y-m-d')) {
        throw new InvalidArgumentException('Cannot mark attendance for a future date.');
    }

    // Teacher edit window check
    if ($role === 'teacher') {
        $window = att_edit_window_days($pdo);
        $cutoff = date('Y-m-d', strtotime("-{$window} days"));
        if ($date < $cutoff) {
            throw new InvalidArgumentException("Teachers can only edit attendance within the last {$window} day(s). Contact Admin for older dates.");
        }
    }

    // Calendar working day check
    $cal = att_check_calendar_day($pdo, $date);
    if (!$cal['configured']) {
        throw new InvalidArgumentException('School calendar not set for this date. Ask Admin to configure the calendar first.');
    }
    if (!$cal['is_working']) {
        throw new InvalidArgumentException('Cannot mark attendance on a non-working day (' . $cal['day_type'] . ').');
    }

    // Fetch valid students in this class
    $st = $pdo->prepare('SELECT id FROM students WHERE class_id = :cid');
    $st->execute([':cid' => $classId]);
    $validIds = array_fill_keys(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)), true);

    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $upsert = $pdo->prepare('
            INSERT INTO student_attendance (student_id, class_id, attendance_date, session, status, marked_by, is_demo)
            VALUES (:sid, :cid, :dt, :sess, :status, :uid, :demo)
            ON DUPLICATE KEY UPDATE
                class_id  = VALUES(class_id),
                status    = VALUES(status),
                marked_by = VALUES(marked_by)
        ');

        $saved = 0;
        foreach ($records as $rec) {
            $sid    = (int) ($rec['student_id'] ?? 0);
            $status = strtolower(trim((string) ($rec['status'] ?? '')));
            if (!isset($validIds[$sid])) {
                throw new InvalidArgumentException("Student ID {$sid} does not belong to the selected class.");
            }
            if (!in_array($status, ['present', 'absent', 'leave'], true)) {
                throw new InvalidArgumentException("Invalid attendance status '{$status}'. Allowed: present, absent, leave.");
            }
            $upsert->execute([
                ':sid'    => $sid,
                ':cid'    => $classId,
                ':dt'     => $date,
                ':sess'   => $session,
                ':status' => $status,
                ':uid'    => $userId,
                ':demo'   => $isDemo,
            ]);
            $saved++;
        }

        if ($ownTx) {
            $pdo->commit();
        }
        return ['saved' => $saved];
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Fetch recent `student_attendance` session rows for a single student.
 *
 * @return array<int, array<string, mixed>>
 */
function att_student_recent(PDO $pdo, int $studentId, int $limit = 10): array
{
    $lim = max(1, min(200, $limit));
    $st = $pdo->prepare("
        SELECT
            sa.id,
            sa.attendance_date AS date,
            sa.session,
            sa.status,
            sa.remarks,
            CONCAT(UPPER(LEFT(sa.session, 1)), SUBSTRING(sa.session, 2), ' Session') AS subject_name,
            UPPER(sa.session) AS subject_code,
            u.name AS recorded_by_name
        FROM student_attendance sa
        LEFT JOIN users u ON u.id = sa.marked_by
        WHERE sa.student_id = :sid
        ORDER BY sa.attendance_date DESC, sa.session DESC, sa.id DESC
        LIMIT {$lim}
    ");
    $st->execute([':sid' => $studentId]);
    return $st->fetchAll();
}

/**
 * Breakdown of a student's `student_attendance` grouped by session (Morning / Afternoon).
 *
 * @return array<int, array<string, mixed>>
 */
function att_student_by_session(PDO $pdo, int $studentId): array
{
    $st = $pdo->prepare("
        SELECT
            sa.session,
            COUNT(*) AS total,
            COALESCE(SUM(sa.status = 'present'), 0) AS present,
            COALESCE(SUM(sa.status = 'absent'), 0)  AS absent,
            COALESCE(SUM(sa.status = 'leave'), 0)   AS leave_cnt
        FROM student_attendance sa
        WHERE sa.student_id = :sid
        GROUP BY sa.session
        ORDER BY sa.session ASC
    ");
    $st->execute([':sid' => $studentId]);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $p = (int) $r['present'];
        $a = (int) $r['absent'];
        $l = (int) $r['leave_cnt'];
        $out[] = [
            'subject_name' => ucfirst((string) $r['session']) . ' Session',
            'session'      => (string) $r['session'],
            'total'        => $p + $a + $l,
            'present'      => $p,
            'absent'       => $a,
            'late'         => 0,
            'excused'      => $l,
            'leave'        => $l,
            'rate'         => att_pct($p, $a, $l),
        ];
    }
    return $out;
}

/**
 * Daily attendance trend from `student_attendance` between [from, to].
 * Uses summed counts; rate is null when no records exist for that day.
 *
 * @return array<int, array{date:string, records:int, present:int, absent:int, leave:int, rate:?float}>
 */
function att_daily_trend(PDO $pdo, string $from, string $to): array
{
    $st = $pdo->prepare("
        SELECT
            attendance_date AS dt,
            COUNT(*) AS records,
            COALESCE(SUM(status = 'present'), 0) AS present_cnt,
            COALESCE(SUM(status = 'absent'), 0)  AS absent_cnt,
            COALESCE(SUM(status = 'leave'), 0)   AS leave_cnt
        FROM student_attendance
        WHERE attendance_date BETWEEN :from AND :to
        GROUP BY attendance_date
    ");
    $st->execute([':from' => $from, ':to' => $to]);
    $byDate = [];
    foreach ($st->fetchAll() as $r) {
        $byDate[$r['dt']] = $r;
    }

    $trend = [];
    $cur   = new DateTimeImmutable($from);
    $end   = new DateTimeImmutable($to);
    while ($cur <= $end) {
        $d = $cur->format('Y-m-d');
        $row = $byDate[$d] ?? null;
        $p = (int) ($row['present_cnt'] ?? 0);
        $a = (int) ($row['absent_cnt'] ?? 0);
        $l = (int) ($row['leave_cnt'] ?? 0);
        $trend[] = [
            'date'    => $d,
            'records' => $p + $a + $l,
            'present' => $p,
            'absent'  => $a,
            'leave'   => $l,
            'rate'    => att_pct($p, $a, $l),
        ];
        $cur = $cur->modify('+1 day');
    }
    return $trend;
}

/**
 * Count distinct students marked in a class on a given date in `student_attendance`.
 */
function att_class_marked_count(PDO $pdo, int $classId, string $date): int
{
    $st = $pdo->prepare('SELECT COUNT(DISTINCT student_id) FROM student_attendance WHERE class_id = :cid AND attendance_date = :dt');
    $st->execute([':cid' => $classId, ':dt' => $date]);
    return (int) $st->fetchColumn();
}
