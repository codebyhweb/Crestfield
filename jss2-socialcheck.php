<?php
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
$pdo = (new Database())->pdo();

echo "=== JSS 2 mapped subjects ===\n";
$s = $pdo->prepare("SELECT sub.id, sub.subject_name FROM class_subjects cs
                    JOIN subjects sub ON sub.id=cs.subject_id
                    JOIN classes c ON c.id=cs.class_id
                    WHERE c.class_name='JSS 2' ORDER BY sub.subject_name");
$s->execute();
foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) { echo "  {$r['id']}  {$r['subject_name']}\n"; }

echo "\n=== Subjects matching social/citizen ===\n";
foreach ($pdo->query("SELECT id,subject_name FROM subjects WHERE subject_name LIKE '%Social%' OR subject_name LIKE '%Civic%' OR subject_name LIKE '%Citizen%'") as $r) {
    echo "  {$r['id']}  {$r['subject_name']}\n";
}

echo "\n=== Rows for those subjects in JSS2 ===\n";
$q = $pdo->prepare("SELECT subject_id, COUNT(*) c FROM results r
                    JOIN classes c2 ON c2.id=r.class_id
                    WHERE c2.class_name='JSS 2' AND r.term='First Term' AND r.session='2026/2027'
                    GROUP BY subject_id ORDER BY subject_id");
$q->execute();
foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) { echo "  subject {$r['subject_id']}: {$r['c']} rows\n"; }
