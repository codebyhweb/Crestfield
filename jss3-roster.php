<?php
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
$pdo = (new Database())->pdo();

$cid = $pdo->query("SELECT id FROM classes WHERE class_name='JSS 3' ORDER BY id LIMIT 1")->fetchColumn();
$classId = (int) $cid;
echo "JSS 3 class id: $classId\n\n";

$s = $pdo->prepare("SELECT s.id, s.student_id, s.first_name, s.last_name
                    FROM students s JOIN student_academic sa ON sa.student_id=s.id
                    WHERE sa.class_id=? ORDER BY s.student_id");
$s->execute([$classId]);
foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $i => $r) {
    echo sprintf("%2d. #%-4d %-14s %s %s\n", $i+1, $r['id'], $r['student_id'], $r['first_name'], $r['last_name']);
}
