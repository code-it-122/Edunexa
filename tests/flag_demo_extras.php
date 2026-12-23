<?php
/**
 * One-time safe flagger for the 14 extra demo students in Grade 8 A (+9) and Grade 9 A (+5).
 * Deletes NOTHING. Sets is_demo=1 and is_demo_extra=1 on rows beyond the first 5 per class.
 */
declare(strict_types=1);

define('ROOT', dirname(__DIR__));
require_once ROOT . '/includes/db.php';

$pdo = db();
$classes = $pdo->query("SELECT id, name, section FROM classes ORDER BY id ASC")->fetchAll();
$up = $pdo->prepare("UPDATE students SET is_demo = 1, is_demo_extra = 1 WHERE id = :id");
$reset = $pdo->prepare("UPDATE students SET is_demo_extra = 0 WHERE id = :id");

$flagged = 0;
$kept = 0;

$pdo->beginTransaction();
foreach ($classes as $c) {
    $st = $pdo->prepare("SELECT id FROM students WHERE class_id = :cid AND is_demo = 1 ORDER BY id ASC");
    $st->execute([':cid' => $c['id']]);
    $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    foreach ($ids as $idx => $sid) {
        if ($idx < 5) {
            $reset->execute([':id' => $sid]);
            $kept++;
        } else {
            $up->execute([':id' => $sid]);
            $flagged++;
        }
    }
}
$pdo->commit();

echo "Canonical demo students (first 5 per class): {$kept}\n";
echo "Flagged extra demo students (is_demo=1, is_demo_extra=1): {$flagged}\n";
