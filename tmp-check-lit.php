<?php
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
$pdo = (new Database())->pdo();
$q = $pdo->query("SELECT id, subject_name, subject_code FROM subjects WHERE subject_name IN ('English Language','Literature in English') ORDER BY subject_name");
foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) echo "SUBJECT {$r['id']} | {$r['subject_name']} | {$r['subject_code']}\n";

echo "\n";
foreach (['JSS 2','JSS 3'] as $cls) {
    $cid = (int)$pdo->prepare("SELECT id FROM classes WHERE class_name=? ORDER BY id LIMIT 1")->execute([$cls]) ?: 0;
    $st = $pdo->prepare("SELECT id FROM classes WHERE class_name=? ORDER BY id LIMIT 1"); $st->execute([$cls]);
    $cid = (int)($st->fetchColumn() ?: 0);
    echo "=== $cls (class id $cid) ===\n";
    foreach (['English Language','Literature in English'] as $subj) {
        $n = $pdo->prepare("SELECT COUNT(*) FROM results r JOIN subjects sub ON sub.id=r.subject_id
                            WHERE r.class_id=? AND sub.subject_name=? AND r.term='First Term' AND r.session='2026/2027'");
        $n->execute([$cid,$subj]);
        echo "  $subj: " . $n->fetchColumn() . " rows\n";
    }
    echo "\n";
}
