<?php
/**
 * Migration 021 — widen the score sheet to 9 tests + 10 exams.
 *
 * WHY:
 *   `results` physically stores only ca1..ca3 and a single `exam` column. The
 *   assessment structure editor was therefore capped at 3 tests / 4 exams and
 *   summed every exam ceiling into that one column. A school that runs 5 class
 *   tests, or 2 exam papers, could not record them separately.
 *
 * WHAT THIS DOES (idempotent, safe to re-run):
 *   + results.ca4 .. results.ca10    DECIMAL(5,2) NULL DEFAULT 0.00
 *   + results.exam2 .. results.exam10 DECIMAL(5,2) NULL DEFAULT 0.00
 *
 *   `ca1..ca3` and `exam` are UNTOUCHED — every existing mark keeps its meaning,
 *   and the legacy `exam` column simply becomes "Exam 1".
 *
 * Every score surface now reads the columns straight off the assessment
 * scheme (AssessmentScheme::scores() / ::writeColumns()), so no reader needs
 * to know about these columns by name.
 */

return function (PDO $pdo): void {
    $cols = [];
    foreach ($pdo->query("SHOW COLUMNS FROM `results`")->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $cols[strtolower((string) $c['Field'])] = true;
    }

    $after = 'ca3';
    for ($i = 4; $i <= 10; $i++) {
        $name = 'ca' . $i;
        if (isset($cols[$name])) { continue; }
        $pdo->exec("ALTER TABLE `results`
                    ADD COLUMN `{$name}` DECIMAL(5,2) NULL DEFAULT 0.00 AFTER `{$after}`");
        $cols[$name] = true;
        $after = $name;
        echo "  + results.{$name}\n";
    }

    $after = 'exam';
    for ($i = 2; $i <= 10; $i++) {
        $name = 'exam' . $i;
        if (isset($cols[$name])) { continue; }
        $pdo->exec("ALTER TABLE `results`
                    ADD COLUMN `{$name}` DECIMAL(5,2) NULL DEFAULT 0.00 AFTER `{$after}`");
        $cols[$name] = true;
        $after = $name;
        echo "  + results.{$name}\n";
    }
};
