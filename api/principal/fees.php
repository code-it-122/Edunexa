<?php
/**
 * CASPA School OS – api/principal/fees.php
 *
 * Principal & Admin financial and fee collection overview.
 * Aggregates collection metrics, fee categories, class progress, and student billing.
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

// Total Summary
$sumStmt = $conn->query("
    SELECT 
        COALESCE(SUM(amount_due), 0) as total_billed,
        COALESCE(SUM(amount_paid), 0) as total_collected,
        COUNT(DISTINCT student_id) as student_count,
        SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) as paid_count,
        SUM(CASE WHEN status = 'partial' THEN 1 ELSE 0 END) as partial_count,
        SUM(CASE WHEN status = 'unpaid' THEN 1 ELSE 0 END) as unpaid_count
    FROM student_fees
");
$sumRow = $sumStmt->fetch(PDO::FETCH_ASSOC);

$totalBilled      = (float)$sumRow['total_billed'];
$totalCollected   = (float)$sumRow['total_collected'];
$totalOutstanding = max(0, $totalBilled - $totalCollected);
$collectionRate   = $totalBilled > 0 ? round(($totalCollected / $totalBilled) * 100, 1) : 0;

// Breakdown by Fee Category
$catStmt = $conn->query("
    SELECT fc.id, fc.name, fc.category,
           COALESCE(SUM(sf.amount_due), 0) as billed,
           COALESCE(SUM(sf.amount_paid), 0) as collected,
           COUNT(sf.id) as total_records,
           SUM(CASE WHEN sf.status = 'paid' THEN 1 ELSE 0 END) as paid_count
    FROM fee_categories fc
    LEFT JOIN student_fees sf ON fc.id = sf.fee_category_id
    GROUP BY fc.id
    ORDER BY fc.id ASC
");
$categories = $catStmt->fetchAll(PDO::FETCH_ASSOC);

$categoryBreakdown = array_map(function($c) {
    $billed = (float)$c['billed'];
    $collected = (float)$c['collected'];
    return [
        'id'             => (int)$c['id'],
        'name'           => $c['name'],
        'category'       => $c['category'],
        'billed'         => $billed,
        'collected'      => $collected,
        'rate'           => $billed > 0 ? round(($collected / $billed) * 100, 1) : 0,
        'paid_records'   => (int)$c['paid_count'],
        'total_records'  => (int)$c['total_records'],
    ];
}, $categories);

// Breakdown by Class
$classStmt = $conn->query("
    SELECT c.id, c.name, c.section,
           COALESCE(SUM(sf.amount_due), 0) as billed,
           COALESCE(SUM(sf.amount_paid), 0) as collected,
           COUNT(DISTINCT s.id) as student_count
    FROM classes c
    JOIN students s ON c.id = s.class_id
    LEFT JOIN student_fees sf ON s.id = sf.student_id
    GROUP BY c.id
    ORDER BY c.name, c.section
");
$classes = $classStmt->fetchAll(PDO::FETCH_ASSOC);

$classBreakdown = array_map(function($cl) {
    $billed = (float)$cl['billed'];
    $collected = (float)$cl['collected'];
    return [
        'class_id'       => (int)$cl['id'],
        'name'           => $cl['name'],
        'section'        => $cl['section'],
        'student_count'  => (int)$cl['student_count'],
        'billed'         => $billed,
        'collected'      => $collected,
        'outstanding'    => max(0, $billed - $collected),
        'rate'           => $billed > 0 ? round(($collected / $billed) * 100, 1) : 0,
    ];
}, $classes);

// Filtered student roster
$statusFilter = trim((string)($_GET['status'] ?? 'all'));
$classFilter  = (int)($_GET['class_id'] ?? 0);

$where = [];
$params = [];

if ($statusFilter !== 'all' && in_array($statusFilter, ['paid', 'partial', 'unpaid'], true)) {
    $where[] = 'sf.status = ?';
    $params[] = $statusFilter;
}

if ($classFilter > 0) {
    $where[] = 's.class_id = ?';
    $params[] = $classFilter;
}

$whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

$rosterStmt = $conn->prepare("
    SELECT sf.id, sf.amount_due, sf.amount_paid, sf.status, sf.paid_date, sf.receipt_number,
           fc.name as fee_name, fc.category as fee_type,
           u.name as student_name, s.admission_number,
           c.name as class_name, c.section as class_section
    FROM student_fees sf
    JOIN fee_categories fc ON sf.fee_category_id = fc.id
    JOIN students s ON sf.student_id = s.id
    JOIN users u ON s.user_id = u.id
    LEFT JOIN classes c ON s.class_id = c.id
    {$whereSql}
    ORDER BY sf.status ASC, s.id ASC, sf.id ASC
    LIMIT 100
");
$rosterStmt->execute($params);
$roster = $rosterStmt->fetchAll(PDO::FETCH_ASSOC);

json_ok([
    'summary' => [
        'total_billed'       => $totalBilled,
        'total_collected'    => $totalCollected,
        'total_outstanding'  => $totalOutstanding,
        'collection_rate'    => $collectionRate,
        'paid_count'         => (int)$sumRow['paid_count'],
        'partial_count'      => (int)$sumRow['partial_count'],
        'unpaid_count'       => (int)$sumRow['unpaid_count'],
    ],
    'categories' => $categoryBreakdown,
    'classes'    => $classBreakdown,
    'roster'     => $roster,
]);
