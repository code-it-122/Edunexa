<?php
/**
 * CASPA School OS – includes/staff_queries.php
 *
 * Shared staff queries, work-history overlap validation, and computed experience
 * helpers (never stored in DB).
 */

declare(strict_types=1);

/**
 * Format a DateInterval (years, months, days) into a concise human string.
 */
function format_duration_ymd(int $years, int $months, int $days): string
{
    $parts = [];
    if ($years > 0) {
        $parts[] = $years . ' ' . ($years === 1 ? 'yr' : 'yrs');
    }
    if ($months > 0) {
        $parts[] = $months . ' ' . ($months === 1 ? 'mo' : 'mos');
    }
    if (empty($parts) && $days > 0) {
        $parts[] = $days . ' ' . ($days === 1 ? 'day' : 'days');
    }
    return empty($parts) ? 'Less than 1 day' : implode(' ', $parts);
}

/**
 * Merge overlapping/adjacent half-open [start, endExclusive) intervals and
 * sum calendar duration using an anchor date.
 *
 * @param array<int, array{0: DateTimeImmutable, 1: DateTimeImmutable}> $intervals
 * @return array{years:int, months:int, days:int, total_days:int, label:string}
 */
function sum_merged_intervals(array $intervals): array
{
    if (empty($intervals)) {
        return [
            'years'      => 0,
            'months'     => 0,
            'days'       => 0,
            'total_days' => 0,
            'label'      => '0 mos',
        ];
    }

    usort(
        $intervals,
        static fn (array $a, array $b): int => $a[0] <=> $b[0]
    );

    $merged = [];
    foreach ($intervals as [$start, $end]) {
        if ($end <= $start) {
            continue;
        }
        if (empty($merged)) {
            $merged[] = [$start, $end];
            continue;
        }
        $lastIdx = count($merged) - 1;
        if ($start <= $merged[$lastIdx][1]) {
            if ($end > $merged[$lastIdx][1]) {
                $merged[$lastIdx][1] = $end;
            }
        } else {
            $merged[] = [$start, $end];
        }
    }

    if (empty($merged)) {
        return [
            'years'      => 0,
            'months'     => 0,
            'days'       => 0,
            'total_days' => 0,
            'label'      => '0 mos',
        ];
    }

    $anchor    = new DateTimeImmutable('2000-01-01');
    $cur       = $anchor;
    $totalDays = 0;

    foreach ($merged as [$start, $end]) {
        $diff       = $start->diff($end);
        $totalDays += (int) $diff->days;
        $cur        = $cur->add($diff);
    }

    $totalDiff = $anchor->diff($cur);
    $years     = (int) $totalDiff->y;
    $months    = (int) $totalDiff->m;
    $days      = (int) $totalDiff->d;

    return [
        'years'      => $years,
        'months'     => $months,
        'days'       => $days,
        'total_days' => $totalDays,
        'label'      => format_duration_ymd($years, $months, $days),
    ];
}

/**
 * Compute experience breakdown (previous jobs + current school tenure + combined total).
 * Never stored in the database; always computed from work history + joining_date.
 *
 * @param array<int, array<string, mixed>> $workHistory
 * @return array<string, mixed>
 */
function compute_staff_experience(?string $joiningDate, array $workHistory): array
{
    $today         = new DateTimeImmutable('today');
    $todayExcl     = $today->modify('+1 day');
    $prevIntervals = [];

    foreach ($workHistory as $job) {
        $fromStr = (string) ($job['from_date'] ?? '');
        if ($fromStr === '') {
            continue;
        }
        $from = DateTimeImmutable::createFromFormat('!Y-m-d', $fromStr);
        if (!$from) {
            continue;
        }

        $toStr = !empty($job['to_date']) ? (string) $job['to_date'] : null;
        if ($toStr !== null) {
            $to = DateTimeImmutable::createFromFormat('!Y-m-d', $toStr);
            if (!$to || $to < $from) {
                continue;
            }
            $endExcl = $to->modify('+1 day');
        } else {
            $endExcl = $todayExcl;
        }

        if ($endExcl > $from) {
            $prevIntervals[] = [$from, $endExcl];
        }
    }

    $tenureIntervals = [];
    if ($joiningDate !== null && $joiningDate !== '') {
        $joinDt = DateTimeImmutable::createFromFormat('!Y-m-d', $joiningDate);
        if ($joinDt && $joinDt <= $today) {
            $tenureIntervals[] = [$joinDt, $todayExcl];
        }
    }

    $previous = empty($prevIntervals)
        ? ['years' => 0, 'months' => 0, 'days' => 0, 'total_days' => 0, 'label' => 'None']
        : sum_merged_intervals($prevIntervals);

    $tenure = empty($tenureIntervals)
        ? ['years' => 0, 'months' => 0, 'days' => 0, 'total_days' => 0, 'label' => 'Not set']
        : sum_merged_intervals($tenureIntervals);

    $allIntervals = array_merge($prevIntervals, $tenureIntervals);
    $total = empty($allIntervals)
        ? ['years' => 0, 'months' => 0, 'days' => 0, 'total_days' => 0, 'label' => '0 mos']
        : sum_merged_intervals($allIntervals);

    return [
        'previous_jobs'  => $previous,
        'current_tenure' => $tenure,
        'total'          => $total,
    ];
}

/**
 * Validate a work-history date range against:
 *   - from_date <= today
 *   - to_date (if set) >= from_date and <= today
 *   - no overlap with any existing work history row for the same staff_id
 *
 * Returns error message string or null if valid.
 */
function validate_work_history_dates(
    PDO $pdo,
    int $staffId,
    string $fromDate,
    ?string $toDate,
    ?int $excludeId = null
): ?string {
    $today  = new DateTimeImmutable('today');
    $fromDt = DateTimeImmutable::createFromFormat('!Y-m-d', $fromDate);
    if (!$fromDt || $fromDt > $today) {
        return 'From date must be a valid date not in the future.';
    }

    $newEnd = $today;
    if ($toDate !== null && $toDate !== '') {
        $toDt = DateTimeImmutable::createFromFormat('!Y-m-d', $toDate);
        if (!$toDt) {
            return 'To date must be a valid calendar date (YYYY-MM-DD).';
        }
        if ($toDt > $today) {
            return 'To date cannot be in the future.';
        }
        if ($toDt < $fromDt) {
            return 'To date cannot be earlier than From date.';
        }
        $newEnd = $toDt;
    }

    $sql = 'SELECT id, organisation, from_date, to_date FROM staff_work_history WHERE staff_id = :sid';
    $params = [':sid' => $staffId];
    if ($excludeId !== null && $excludeId > 0) {
        $sql .= ' AND id <> :eid';
        $params[':eid'] = $excludeId;
    }
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $existing = $st->fetchAll();

    foreach ($existing as $row) {
        $exStart = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $row['from_date']);
        $exEnd   = !empty($row['to_date'])
            ? DateTimeImmutable::createFromFormat('!Y-m-d', (string) $row['to_date'])
            : $today;

        if (!$exStart || !$exEnd) {
            continue;
        }

        if ($fromDt <= $exEnd && $exStart <= $newEnd) {
            $exRange = $row['from_date'] . ' to ' . ($row['to_date'] ?: 'Present');
            return "Work history dates overlap with existing record at '{$row['organisation']}' ({$exRange}).";
        }
    }

    return null;
}

/**
 * Fetch a staff profile row joined with user details.
 *
 * @return array<string, mixed>|null
 */
function fetch_staff_base(PDO $pdo, int $staffId): ?array
{
    if ($staffId <= 0) {
        return null;
    }

    $st = $pdo->prepare("
        SELECT sp.id, sp.user_id, sp.employee_id, sp.designation, sp.department,
               sp.employment_type, sp.joining_date, sp.phone, sp.address,
               sp.status, sp.needs_review, sp.is_demo, sp.created_at, sp.updated_at,
               u.name, u.email, u.role, u.is_active, u.created_at AS user_created_at
        FROM staff_profiles sp
        JOIN users u ON u.id = sp.user_id
        WHERE sp.id = :id
          AND u.role IN ('principal', 'admin', 'teacher')
        LIMIT 1
    ");
    $st->execute([':id' => $staffId]);
    $row = $st->fetch();

    return $row ?: null;
}

/**
 * Fetch full staff member bundle (profile, qualifications, work history,
 * read-only teaching assignments from class_subjects, and computed experience).
 *
 * @param array<string, mixed> $staff
 * @return array<string, mixed>
 */
function fetch_staff_member_bundle(PDO $pdo, array $staff): array
{
    $staffId = (int) $staff['id'];
    $userId  = (int) $staff['user_id'];

    $qualSt = $pdo->prepare('
        SELECT id, staff_id, degree, institution, year_completed, created_at
        FROM staff_qualifications
        WHERE staff_id = :sid
        ORDER BY COALESCE(year_completed, 0) DESC, id DESC
    ');
    $qualSt->execute([':sid' => $staffId]);
    $qualifications = $qualSt->fetchAll();

    $workSt = $pdo->prepare('
        SELECT id, staff_id, organisation, position, from_date, to_date, notes, created_at
        FROM staff_work_history
        WHERE staff_id = :sid
        ORDER BY from_date DESC, id DESC
    ');
    $workSt->execute([':sid' => $staffId]);
    $workHistory = $workSt->fetchAll();

    // Read-only teaching assignments from class_subjects
    $teachSt = $pdo->prepare('
        SELECT cs.id AS class_subject_id,
               c.id AS class_id, c.name AS class_name, c.section AS class_section,
               ay.label AS academic_year,
               sub.id AS subject_id, sub.name AS subject_name, sub.code AS subject_code,
               (c.class_teacher_id = :uid_ct) AS is_class_teacher
        FROM class_subjects cs
        JOIN classes c ON c.id = cs.class_id
        JOIN academic_years ay ON ay.id = c.academic_year_id
        JOIN subjects sub ON sub.id = cs.subject_id
        WHERE cs.teacher_id = :uid
        ORDER BY c.name ASC, c.section ASC, sub.name ASC
    ');
    $teachSt->execute([':uid_ct' => $userId, ':uid' => $userId]);
    $teachingAssignments = $teachSt->fetchAll();

    $experience = compute_staff_experience($staff['joining_date'] ?? null, $workHistory);

    return [
        'staff'                => $staff,
        'qualifications'       => $qualifications,
        'work_history'         => $workHistory,
        'teaching_assignments' => $teachingAssignments,
        'experience'           => $experience,
    ];
}
