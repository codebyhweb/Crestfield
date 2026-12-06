<?php
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
$pdo = (new Database())->pdo();
$st = $pdo->prepare("SELECT id FROM classes WHERE class_name='SS 1' ORDER BY id LIMIT 1"); $st->execute();
$cid = (int)($st->fetchColumn() ?: 0);
echo "SS 1 class id: $cid\n\n";
$q = $pdo->prepare("SELECT s.id, s.student_id adm, s.first_name, s.last_name, s.middle_name
                     FROM students s JOIN student_academic sa ON sa.student_id=s.id
                    WHERE sa.class_id=? ORDER BY s.student_id");
$q->execute([$cid]);
foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $i=>$r) {
    printf("%2d. #%-4d %-14s %-12s %-14s %s\n",$i+1,$r['id'],$r['adm'],$r['first_name'],$r['last_name'],$r['middle_name']);
}
