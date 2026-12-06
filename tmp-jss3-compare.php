<?php
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
$pdo = (new Database())->pdo();
$cid = (int) $pdo->query("SELECT id FROM classes WHERE class_name='JSS 3' ORDER BY id LIMIT 1")->fetchColumn();

$subjects = ['History','Mathematics','Basic Technology','Physical & Health Education','Home Economics'];
foreach ($subjects as $subj) {
    echo "=== $subj ===\n";
    $q = $pdo->prepare("SELECT s.student_id adm, s.first_name, s.last_name,
                               r.ca1,r.ca2,r.ca3,r.exam,r.total_score,r.grade
                          FROM results r JOIN students s ON s.id=r.student_id
                          JOIN subjects sub ON sub.id=r.subject_id
                         WHERE r.class_id=? AND sub.subject_name=? AND r.term='First Term' AND r.session='2026/2027'
                      ORDER BY s.student_id");
    $q->execute([$cid,$subj]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        printf("  %-14s %-22s CA %s+%s+%s Exam %s = %s (%s)\n",
            $r['adm'], $r['first_name'].' '.$r['last_name'],
            rtrim(rtrim($r['ca1'],'0'),'.'), rtrim(rtrim($r['ca2'],'0'),'.'), rtrim(rtrim($r['ca3'],'0'),'.'),
            rtrim(rtrim($r['exam'],'0'),'.'), rtrim(rtrim($r['total_score'],'0'),'.'), $r['grade']);
    }
    echo "\n";
}
