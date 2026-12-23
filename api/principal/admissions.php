<?php
/**
 * CASPA School OS – api/principal/admissions.php
 *
 * Principal & Admin enrollment and admissions analytics:
 * School capacity, gender distribution, cohort sizes, and recent enrollments.
 */

declare(strict_types=1);

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__, 2));
}

require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/response.php';

session_boot();
$user = current_user();
if (!$user) {
    json_fail('Authentication required.', 401);
}

if (!in_array($user['role'], ['principal', 'admin'], true)) {
    json_fail('Forbidden: Principal or Admin access required.', 403);
}

$conn = db();

// Total students and gender breakdown
$genderStmt = $conn->query("
    SELECT 
        COUNT(*) as total_students,
        SUM(CASE WHEN gender = 'male' THEN 1 ELSE 0 END) as male_count,
        SUM(CASE WHEN gender = 'female' THEN 1 ELSE 0 END) as female_count,
        SUM(CASE WHEN gender = 'other' THEN 1 ELSE 0 END) as other_count
    FROM students
");
$genderStats = $genderStmt->fetch(PDO::FETCH_ASSOC);

$totalStudents = (int)($genderStats['total_students'] ?? 0);
$maleCount     = (int)($genderStats['male_count'] ?? 0);
$femaleCount   = (int)($genderStats['female_count'] ?? 0);

// Class enrollment and capacity (assuming standard class capacity of 35 seats)
$capacityPerClass = 35;
$classStmt = $conn->query("
    SELECT c.id, c.name, c.section,
           COUNT(s.id) as enrolled_count
    FROM classes c
    LEFT JOIN students s ON c.id = s.class_id
    GROUP BY c.id
    ORDER BY c.name, c.section
");
$classes = $classStmt->fetchAll(PDO::FETCH_ASSOC);

$totalCapacity = count($classes) * $capacityPerClass;
$overallOccupancy = $totalCapacity > 0 ? round(($totalStudents / $totalCapacity) * 100, 1) : 0;

$classBreakdown = array_map(function($c) use ($capacityPerClass) {
    $enrolled = (int)$c['enrolled_count'];
    return [
        'class_id'       => (int)$c['id'],
        'name'           => $c['name'],
        'section'        => $c['section'],
        'enrolled'       => $enrolled,
        'capacity'       => $capacityPerClass,
        'occupancy_pct'  => round(($enrolled / $capacityPerClass) * 100, 1),
    ];
}, $classes);

// Recent Admissions
$recentStmt = $conn->query("
    SELECT s.id, s.admission_number, s.date_of_birth, s.gender, s.created_at,
           u.name as student_name, u.email as student_email,
           c.name as class_name, c.section as class_section
    FROM students s
    JOIN users u ON s.user_id = u.id
    LEFT JOIN classes c ON s.class_id = c.id
    ORDER BY s.id DESC
    LIMIT 20
");
$recentAdmissions = $recentStmt->fetchAll(PDO::FETCH_ASSOC);

json_ok([
    'overview' => [
        'total_enrolled'    => $totalStudents,
        'total_capacity'    => $totalCapacity,
        'occupancy_pct'     => $overallOccupancy,
        'male_count'        => $maleCount,
        'female_count'      => $femaleCount,
        'male_pct'          => $totalStudents > 0 ? round(($maleCount / $totalStudents) * 100, 1) : 0,
        'female_pct'        => $totalStudents > 0 ? round(($femaleCount / $totalStudents) * 100, 1) : 0,
        'active_classes'    => count($classes),
    ],
    'class_breakdown'   => $classBreakdown,
    'recent_admissions' => $recentAdmissions,
]);
