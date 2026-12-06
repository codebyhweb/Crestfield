<?php
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
$pdo = (new Database())->pdo();
$cid = (int) $pdo->query("SELECT id FROM classes WHERE class_name='JSS 3' ORDER BY id LIMIT 1")->fetchColumn();
$q = $pdo->prepare("SELECT sub.subject_name, COUNT(*) n,
                           SUM(CASE WHEN r.status='Approved' THEN 1 ELSE 0 END) appr,
                           MIN(r.total_score) mn, MAX(r.total_score) mx
                      FROM results r JOIN subjects sub ON sub.id=r.subject_id
                     WHERE r.class_id=? AND r.term='First Term' AND r.session='2026/2027'
                  GROUP BY sub.subject_name ORDER BY sub.subject_name");
$q->execute([$cid]);
foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
    printf("%-32s n=%-3s approved=%-3s min=%-5s max=%s\n", $r['subject_name'], $r['n'], $r['appr'], $r['mn'], $r['mx']);
}
