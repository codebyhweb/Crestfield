<?php
/**
 * Results integrity: one row per (student, subject, term, session).
 *
 * WHY: staff/results/entry.php and manage results pages write with
 *   INSERT ... ON DUPLICATE KEY UPDATE
 * expecting a unique key on that tuple. `results` never had one, so the
 * "update" branch never fired and every re-save INSERTED a brand-new row.
 * Teachers re-entering marks silently multiplied the learner's subjects on
 * every report card (24 "subjects" for an 8-subject class).
 *
 * WHAT THIS DOES (idempotent, safe to re-run):
 *   1. Collapse existing duplicates, keeping the MOST RECENTLY UPDATED row per
 *      (student_id, subject_id, term, session).
 *   2. Add the unique key `uniq_result` so the upserts start working.
 */

return function (PDO $pdo): void {
    $hasKey = false;
    try {
        foreach ($pdo->query("SHOW INDEX FROM `results`") as $idx) {
            if ($idx['Key_name'] === 'uniq_result') { $hasKey = true; break; }
        }
    } catch (Throwable $e) {
        echo "  cannot read indexes: " . $e->getMessage() . "\n";
        return;
    }

    // 1. Remove duplicates first — MySQL would reject the UNIQUE otherwise.
    $dup = $pdo->query(
        "SELECT student_id, subject_id, term, session, COUNT(*) c
         FROM `results`
         GROUP BY student_id, subject_id, term, session
         HAVING c > 1"
    )->fetchAll(PDO::FETCH_OBJ);

    $removed = 0;
    foreach ($dup as $d) {
        /*
         * Keep the most COMPLETE row — highest total_score first, newest id on
         * a tie. A duplicate is usually a later re-save with fewer columns
         * filled (or a stale zero row), so "highest id" alone can throw away
         * real marks. This matches the rule `manage/results/view-report.php`
         * applies when it collapses duplicates on read.
         */
        $keep = $pdo->prepare(
            "SELECT id FROM `results`
             WHERE student_id = ? AND subject_id = ? AND term = ? AND session = ?
             ORDER BY total_score DESC, id DESC LIMIT 1"
        );
        $keep->execute([$d->student_id, $d->subject_id, $d->term, $d->session]);
        $keepId = (int) $keep->fetchColumn();
        if ($keepId <= 0) { continue; }

        $del = $pdo->prepare(
            "DELETE FROM `results`
             WHERE student_id = ? AND subject_id = ? AND term = ? AND session = ? AND id <> ?"
        );
        $del->execute([$d->student_id, $d->subject_id, $d->term, $d->session, $keepId]);
        $removed += $del->rowCount();
    }
    echo "  duplicates collapsed: {$removed} row(s) removed across " . count($dup) . " group(s)\n";

    // 2. Add the unique key the upserts depend on.
    if ($hasKey) {
        echo "  uniq_result already present\n";
        return;
    }
    try {
        $pdo->exec("ALTER TABLE `results`
                    ADD UNIQUE KEY `uniq_result` (`student_id`, `subject_id`, `term`, `session`)");
        echo "  added unique key uniq_result(student_id, subject_id, term, session)\n";
    } catch (Throwable $e) {
        echo "  could not add unique key: " . $e->getMessage() . "\n";
    }
};
