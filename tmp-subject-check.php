<?php
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/Database.php';
header('Content-Type: text/plain; charset=utf-8');
$pdo = (new Database())->pdo();
$names = ['History','Mathematics','Basic Technology','Physical & Health Education','Home Economics',
          'Computer Studies / ICT','Business Studies','French','Security Education','English Language',
          'Social and Citizenship Studies','Christian Religious Studies','Basic Science','Agricultural Science'];
$in = implode(',', array_fill(0, count($names), '?'));
$q = $pdo->prepare("SELECT id, subject_name, subject_code FROM subjects WHERE subject_name IN ($in) ORDER BY subject_name");
$q->execute($names);
$found = [];
foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) { echo "{$r['id']} | {$r['subject_name']} | {$r['subject_code']}\n"; $found[$r['subject_name']]=1; }
foreach ($names as $n) if (!isset($found[$n])) echo "MISSING SUBJECT: $n\n";
