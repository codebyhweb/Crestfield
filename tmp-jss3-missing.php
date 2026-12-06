<?php
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
$pdo = (new Database())->pdo();
$cid = (int) $pdo->query("SELECT id FROM classes WHERE class_name='JSS 3' ORDER BY id LIMIT 1")->fetchColumn();

// all admins in roster
$roster = $pdo->prepare("SELECT s.student_id adm, s.first_name, s.last_name FROM students s
                         JOIN student_academic sa ON sa.student_id=s.id WHERE sa.class_id=? ORDER BY s.student_id");
$roster->execute([$cid]);
$roster = $roster->fetchAll(PDO::FETCH_ASSOC);

$subjects = ['History','Mathematics','Basic Technology','Physical & Health Education','Home Economics',
             'Computer Studies / ICT','Business Studies','French','Security Education','Agricultural Science',
             'Basic Science','English Language','Social and Citizenship Studies','Christian Religious Studies'];

echo "MISSING STUDENTS PER SUBJECT (roster 28 vs existing):\n\n";
foreach ($subjects as $subj) {
    $q = $pdo->prepare("SELECT s.student_id adm FROM results r JOIN students s ON s.id=r.student_id
                        JOIN subjects sub ON sub.id=r.subject_id
                        WHERE r.class_id=? AND sub.subject_name=? AND r.term='First Term' AND r.session='2026/2027'");
    $q->execute([$cid,$subj]);
    $have = array_flip($q->fetchAll(PDO::FETCH_COLUMN));
    $missing = [];
    foreach ($roster as $r) if (!isset($have[$r['adm']])) $missing[] = $r['adm'].' '.$r['first_name'].' '.$r['last_name'];
    printf("%-32s have=%d missing=%d\n", $subj, count($have), count($missing));
    foreach ($missing as $m) echo "     - $m\n";
    echo "\n";
}
