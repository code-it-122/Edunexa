<?php
require __DIR__ . '/../includes/db.php';
$pdo = db();

echo "=== STUDENT COUNTS PER CLASS ===\n";
$rows = $pdo->query("
    SELECT c.id, c.name, c.section, c.is_demo AS cls_demo,
           COUNT(s.id) AS total,
           SUM(CASE WHEN s.is_demo = 1 THEN 1 ELSE 0 END) AS demo_cnt,
           SUM(CASE WHEN s.is_demo = 0 THEN 1 ELSE 0 END) AS real_cnt
    FROM classes c
    LEFT JOIN students s ON s.class_id = c.id
    GROUP BY c.id
    ORDER BY c.name, c.section
")->fetchAll();
$sumTotal = 0; $sumDemo = 0; $sumReal = 0;
foreach ($rows as $r) {
    $sumTotal += (int)$r['total'];
    $sumDemo  += (int)$r['demo_cnt'];
    $sumReal  += (int)$r['real_cnt'];
    echo sprintf("Class #%2d | %-10s | Sec %s | cls_demo=%d | total=%2d | demo=%2d | real=%2d\n",
        $r['id'], $r['name'], $r['section'], $r['cls_demo'], $r['total'], $r['demo_cnt'], $r['real_cnt']);
}
echo "TOTALS: classes=" . count($rows) . " total_students={$sumTotal} demo={$sumDemo} real={$sumReal}\n\n";

echo "=== CLASSES WITH > 5 STUDENTS ===\n";
$over = $pdo->query("
    SELECT s.id, s.admission_number, s.class_id, c.name, c.section, s.is_demo, u.name AS stu_name, u.email
    FROM students s
    JOIN users u ON u.id = s.user_id
    JOIN classes c ON c.id = s.class_id
    WHERE s.class_id IN (
        SELECT class_id FROM students GROUP BY class_id HAVING COUNT(*) > 5
    )
    ORDER BY c.name, c.section, s.id
")->fetchAll();
foreach ($over as $o) {
    echo sprintf("#%3d | %-8s %s | is_demo=%d | %-18s | %-30s | %s\n",
        $o['id'], $o['name'], $o['section'], $o['is_demo'], $o['admission_number'] ?? '', $o['stu_name'], $o['email']);
}

echo "\n=== STUDENTS WITHOUT CLASS ===\n";
$nullCls = $pdo->query("SELECT s.id, s.admission_number, s.is_demo, u.name, u.email FROM students s JOIN users u ON u.id = s.user_id WHERE s.class_id IS NULL")->fetchAll();
echo "Count: " . count($nullCls) . "\n";
foreach ($nullCls as $o) {
    echo "  #{$o['id']} {$o['admission_number']} is_demo={$o['is_demo']} {$o['name']} ({$o['email']})\n";
}
