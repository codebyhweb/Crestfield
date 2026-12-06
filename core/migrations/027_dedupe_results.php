<?php
/**
 * 027 — Collapse duplicate `results` rows and guarantee one row per subject.
 *
 * SYMPTOM THIS FIXES
 * ------------------
 * Admin report cards listed the SAME subject twice (e.g. Agricultural Science
 * and Biology appeared two times each on SS 1 First Term) while the average
 * only counted each subject once. Totals were also wrong in the other
 * direction: the printed subject count included the duplicates.
 *
 * ROOT CAUSE
 * ----------
 * Every score screen writes with
 *   INSERT ... ON DUPLICATE KEY UPDATE
 * and depends on the unique key `uniq_result`
 * (student_id, subject_id, term, session) created by migration 019. On an
 * install where 019 never ran (or was recorded as applied while doing nothing —
 * the closure-migration bug), that UPDATE branch never fires, so each re-save
 * of a subject INSERTED a brand-new row.
 *
 * WHAT THIS DOES (idempotent, safe to re-run)
 * ------------------------------------------
 *   1. Reports how many duplicate groups exist.
 *   2. Keeps the most COMPLETE row per group — highest total_score, newest id
 *      on a tie (same rule `manage/results/view-report.php` uses on read).
 *   3. Deletes the rest.
 *   4. Adds `uniq_result` if it is missing, so duplicates can never come back.
 *
 * Nothing else is touched: class_id, term, session, status (Submitted /
 * Approved) and lock flags of the KEPT row survive untouched.
 */

return function (PDO $pdo): void {
    $table = 'results';

    /* ---------------- 1. inspect ---------------- */
    try {
        $groups = $pdo->query(
            "SELECT COUNT(*) FROM (
                 SELECT 1 FROM `{$table}`
                 GROUP BY student_id, subject_id, term, session
                 HAVING COUNT(*) > 1
             ) dup"
        )->fetchColumn();
    } catch (Throwable $e) {
        echo "  cannot read {$table}: " . $e->getMessage() . "\n";
        return;
    }

    $groups = (int) $groups;
    echo "  duplicate subject groups found: {$groups}\n";

    /* ---------------- 2 + 3. collapse ---------------- */
    $removed = 0;
    if ($groups > 0) {
        $dups = $pdo->query(
            "SELECT student_id, subject_id, term, session, COUNT(*) c
             FROM `{$table}`
             GROUP BY student_id, subject_id, term, session
             HAVING c > 1"
        )->fetchAll(PDO::FETCH_OBJ);

        $keepStmt = $pdo->prepare(
            "SELECT id FROM `{$table}`
             WHERE student_id = ? AND subject_id = ? AND term = ? AND session = ?
             ORDER BY total_score DESC, id DESC LIMIT 1"
        );
        $delStmt = $pdo->prepare(
            "DELETE FROM `{$table}`
             WHERE student_id = ? AND subject_id = ? AND term = ? AND session = ? AND id <> ?"
        );

        foreach ($dups as $d) {
            $keepStmt->execute([$d->student_id, $d->subject_id, $d->term, $d->session]);
            $keepId = (int) $keepStmt->fetchColumn();
            if ($keepId <= 0) { continue; }

            $delStmt->execute([$d->student_id, $d->subject_id, $d->term, $d->session, $keepId]);
            $removed += $delStmt->rowCount();
        }
    }
    echo "  duplicate rows removed: {$removed}\n";

    /* ---------------- 4. enforce uniqueness ---------------- */
    $hasKey = false;
    try {
        foreach ($pdo->query("SHOW INDEX FROM `{$table}`") as $idx) {
            if (($idx['Key_name'] ?? '') === 'uniq_result') { $hasKey = true; break; }
        }
    } catch (Throwable $e) {
        echo "  cannot read indexes: " . $e->getMessage() . "\n";
        return;
    }

    if ($hasKey) {
        echo "  uniq_result already present\n";
        return;
    }

    try {
        $pdo->exec(
            "ALTER TABLE `{$table}`
             ADD UNIQUE KEY `uniq_result` (`student_id`, `subject_id`, `term`, `session`)"
        );
        echo "  added unique key uniq_result(student_id, subject_id, term, session)\n";
    } catch (Throwable $e) {
        /* Duplicates may still remain if a concurrent write landed, or the
           account lacks ALTER. Report it; a re-run will finish the job. */
        echo "  could not add unique key: " . $e->getMessage() . "\n";
        echo "  re-run this migration after the remaining duplicates are cleared.\n";
    }
};
