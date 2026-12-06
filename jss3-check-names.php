<?php
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
$pdo = (new Database())->pdo();
$sid = $pdo->prepare("SELECT id FROM subjects WHERE subject_name='AI Digital Tech' LIMIT 1");
$sid->execute();
echo "AI Digital Tech subject id: " . var_export($sid->fetchColumn(), true) . "\n\n";

$cid = $pdo->query("SELECT id FROM classes WHERE class_name='JSS 3' ORDER BY id LIMIT 1")->fetchColumn();
$s = $pdo->prepare("SELECT s.id, s.student_id, s.first_name, s.last_name, s.middle_name
                    FROM students s JOIN student_academic sa ON sa.student_id=s.id
                    WHERE sa.class_id=? ORDER BY s.student_id");
$s->execute([(int)$cid]);
foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
    echo sprintf("#%-2s %-14s | %-12s | %-14s | %s\n",
        $r['id'], $r['student_id'], $r['first_name'], $r['last_name'], $r['middle_name']);
}
