<?php
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
$pdo = (new Database())->pdo();
foreach (['JSS 2','JSS 3'] as $cls) {
    $st = $pdo->prepare("SELECT id FROM classes WHERE class_name=? ORDER BY id LIMIT 1"); $st->execute([$cls]);
    $cid = (int)($st->fetchColumn() ?: 0);
    echo "================ $cls (class $cid) ================\n";
    $q = $pdo->prepare("SELECT sub.subject_name, s.student_id adm, s.first_name, s.last_name,
                               r.ca1,r.ca2,r.ca3,r.exam,r.total_score,r.grade
                          FROM results r JOIN students s ON s.id=r.student_id
                          JOIN subjects sub ON sub.id=r.subject_id
                         WHERE r.class_id=? AND sub.subject_name IN ('English Language','Literature in English')
                           AND r.term='First Term' AND r.session='2026/2027'
                      ORDER BY sub.subject_name, s.student_id");
    $q->execute([$cid]);
    $cur='';
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if ($r['subject_name']!==$cur) { $cur=$r['subject_name']; echo "--- $cur ---\n"; }
        printf("  %-14s %-20s CA %s+%s+%s Ex %s = %s %s\n",$r['adm'],$r['first_name'].' '.$r['last_name'],
            rtrim(rtrim($r['ca1'],'0'),'.'),rtrim(rtrim($r['ca2'],'0'),'.'),rtrim(rtrim($r['ca3'],'0'),'.'),
            rtrim(rtrim($r['exam'],'0'),'.'),rtrim(rtrim($r['total_score'],'0'),'.'),$r['grade']);
    }
    echo "\n";
}
