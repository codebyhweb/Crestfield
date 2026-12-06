<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Assessment.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

// Canonical path: /manage/results/view-class/{class uuid}
adminRouteCanonicalize('view-class.php');
$classUuid = adminRouteIdentifier('view-class.php');
if ($classUuid === '') {
    redirect('/manage/results', 'Select a class.', 'error');
}

$db = new Database();

// Fetch Class Info
$db->query("SELECT * FROM classes WHERE uuid = :uuid LIMIT 1");
$db->bind(':uuid', $classUuid);
$class = $db->single();

if (!$class) { 
    redirect('/manage/results', 'Class record not found.', 'error'); 
}
$classId = (int) $class->id;
$className = trim($class->class_name . ' ' . ($class->arm ?? ''));

/*
 * TERM + SESSION are first-class here.
 *
 * The sheet used to load EVERY result row for the class, whatever term or
 * session it belonged to, and "Sync All Changes" only ever UPDATEd rows that
 * already existed. A term with no saved rows therefore looked empty AND could
 * not be saved (0 rows updated), while the report cards — which DO filter on
 * term + session + status='Approved' — showed zero for everyone.
 *
 * Selection order: explicit ?term=/?session=, then the active term/session.
 */
$termOptions    = ['First Term', 'Second Term', 'Third Term'];
$term           = trim((string) ($_GET['term'] ?? '')) ?: activeTerm();
if (!in_array($term, $termOptions, true)) { $term = $termOptions[0]; }

$sessionList    = [];
try {
    $db->query("SELECT name FROM academic_sessions ORDER BY name DESC");
    foreach (($db->resultSet() ?: []) as $s) { $sessionList[] = (string) $s->name; }
} catch (Throwable $e) { /* ignore */ }
$session = trim((string) ($_GET['session'] ?? '')) ?: activeSession();
if (!in_array($session, $sessionList, true)) { $sessionList[] = $session; }

/*
 * MARK SCOPE — every reader of this screen must agree.
 *
 * `results.status` is 'Draft' on rows created by older screens, 'Submitted'
 * after a save, and 'Approved' after Publish. The report card treats anything
 * that is not 'Draft' as a real mark, so the sheet must load the same set —
 * filtering on 'Approved' here (the July-2026 version did) made saved-but-
 * unpublished marks invisible AND un-deletable, which is exactly the report
 * "the score is there but Delete does nothing".
 */
$markScopeSql = "status <> 'Draft'";

/*
 * ONE SUBJECT AT A TIME (server-side).
 *
 * The whole class × curriculum grid was posted in a single request: 24 learners
 * × 18 subjects × 3 columns = ~1,300 fields. PHP's `max_input_vars` (often 1000,
 * sometimes 3000) silently drops everything past the limit, so only part of the
 * sheet arrived and the save could not be completed — the "Sync says success
 * but nothing saved" report.
 *
 * The sheet is now scoped to ONE subject per request. The subject picker is a
 * plain GET link, so:
 *   - the POST stays tiny (≈ learners × 3 fields),
 *   - nothing is truncated on any host, whatever max_input_vars is set to,
 *   - switching subjects is a normal navigation, so no unsaved-edit juggling.
 */
$subjectList = [];
try {
    $db->query("SELECT sub.id, sub.subject_name
                FROM class_subjects cs
                JOIN subjects sub ON sub.id = cs.subject_id
                WHERE cs.class_id = :cid
                ORDER BY sub.subject_name ASC");
    $db->bind(':cid', $classId);
    foreach (($db->resultSet() ?: []) as $s) {
        $subjectList[] = (object) ['id' => (int) $s->id, 'name' => (string) $s->subject_name];
    }
} catch (Throwable $e) { /* schema not ready */ }

/*
 * PER-SUBJECT OVERVIEW.
 *
 * The sheet shows ONE subject at a time, so saved marks in other subjects are
 * invisible — an administrator reported "all the marks are gone" when the
 * scores were simply in a subject they had not selected (and, in one case, in
 * a subject that was not mapped to the class at all).
 *
 * This builds a saved/published count for EVERY subject of this class for the
 * selected term/session, so the overview below can prove where the marks are.
 * `$term`/`$session` are resolved further up in this file.
 */
$subjectSummary = [];
$orphanSummary  = [];
try {
    $db->query("SELECT sub.id, sub.subject_name,
                       COUNT(r.id) AS saved,
                       SUM(CASE WHEN r.status = 'Approved' THEN 1 ELSE 0 END) AS published
                FROM class_subjects cs
                JOIN subjects sub ON sub.id = cs.subject_id
                LEFT JOIN results r ON r.subject_id = sub.id
                     AND r.class_id = :cid1 AND r.term = :term1 AND r.session = :sess1
                     AND r.total_score > 0
                WHERE cs.class_id = :cid2
                GROUP BY sub.id, sub.subject_name
                ORDER BY sub.subject_name ASC");
    $db->bind(':cid1', $classId);
    $db->bind(':term1', $term);
    $db->bind(':sess1', $session);
    $db->bind(':cid2', $classId);
    foreach (($db->resultSet() ?: []) as $row) {
        $subjectSummary[] = (object) [
            'id'        => (int) $row->id,
            'name'      => (string) $row->subject_name,
            'saved'     => (int) $row->saved,
            'published' => (int) $row->published,
        ];
    }

    /*
     * ORPHANS: marks saved for this class whose subject is NOT in the class's
     * curriculum. These are invisible on every sheet (and on the report card
     * subject list) even though the result rows exist. Surfacing them is the
     * whole point of the overview — this is how a whole class's marks went
     * "missing" once already.
     */
    $db->query("SELECT sub.id, sub.subject_name, COUNT(r.id) AS saved
                FROM results r
                JOIN subjects sub ON sub.id = r.subject_id
                WHERE r.class_id = :cid AND r.term = :term AND r.session = :sess
                  AND r.total_score > 0
                  AND r.subject_id NOT IN (
                        SELECT cs.subject_id FROM class_subjects cs WHERE cs.class_id = :cid2
                  )
                GROUP BY sub.id, sub.subject_name
                ORDER BY sub.subject_name ASC");
    $db->bind(':cid', $classId);
    $db->bind(':term', $term);
    $db->bind(':sess', $session);
    $db->bind(':cid2', $classId);
    foreach (($db->resultSet() ?: []) as $row) {
        $orphanSummary[] = (object) [
            'id'    => (int) $row->id,
            'name'  => (string) $row->subject_name,
            'saved' => (int) $row->saved,
        ];
    }
} catch (Throwable $e) {
    /* An unmigrated schema degrades to "no overview", never a fatal. */
    $subjectSummary = [];
    $orphanSummary  = [];
}

$subjectId = (int) ($_GET['subject'] ?? 0);
/*
 * NO SUBJECT SELECTED  ->  NOTHING IS SHOWN.
 *
 * The sheet used to default to the first subject, which looked like data was
 * "missing" when it was really a different subject. Now the page renders an
 * explicit prompt until a subject is chosen, and nothing is listed or saved.
 */
$currentSubject = null;
foreach ($subjectList as $s) {
    if ($s->id === $subjectId) { $currentSubject = $s; break; }
}

$subjectIndex = 0;
foreach ($subjectList as $i => $s) {
    if ($s->id === $subjectId) { $subjectIndex = $i; break; }
}
$prevSubject = ($currentSubject && $subjectIndex > 0) ? $subjectList[$subjectIndex - 1] : null;
$nextSubject = ($currentSubject && isset($subjectList[$subjectIndex + 1])) ? $subjectList[$subjectIndex + 1] : null;

/* Keep POST -> redirect on the same scope, including the subject. */
$scopeQuery = '?term=' . rawurlencode($term)
            . '&session=' . rawurlencode($session)
            . ($currentSubject ? '&subject=' . rawurlencode((string) $subjectId) : '');

/*
 * Column maxima come from the CLASS structure (Manage → Results →
 * Assessment Structure), which is where the school sets how many tests and
 * exams each class writes and what each is out of.
 *
 * `results` stores every test in ca1..ca10 and every exam in `exam`,
 * exam2..exam10 (migration 021), so an 8-test / 2-exam class gets 10 real
 * columns. AssessmentScheme::writeColumns() owns the index → column mapping.
 */
$scheme     = AssessmentScheme::forClass($class, $db);
$testsMax   = $scheme['test_max'];                 // e.g. [10, 10, 10]
$examsMax   = $scheme['exam_max'];                 // e.g. [70]
$testCount  = (int) $scheme['test_count'];
$examCount  = (int) $scheme['exam_count'];
$visibleTests = $testCount;
$fmtMark = static fn($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
$exam_max   = (float) (array_sum($examsMax) ?: ($class->exam_max ?? 60));

/*
 * Which physical score columns this database actually has. ensureResultScoreColumns()
 * creates any missing ca4..ca10 / exam2..exam10 (migration 021) so a class
 * configured for 4 tests no longer crashes on save with
 *   SQLSTATE[42S22] 1054 Unknown column 'ca4'
 * — the exact error filling the production log. Anything that still cannot be
 * stored is folded into the legacy `exam` column.
 */
$resultColumns    = AssessmentScheme::ensureResultScoreColumns($db);
$missingScoreCols = [];
$scoreColumns     = [];
for ($i = 0; $i < $testCount; $i++)  { $scoreColumns[] = AssessmentScheme::testColumn($i); }
for ($i = 0; $i < $examCount; $i++)  { $scoreColumns[] = AssessmentScheme::examColumn($i); }
$scoreColumns = array_values(array_filter($scoreColumns));
if (!empty($resultColumns)) {
    foreach ($scoreColumns as $col) {
        if (!in_array(strtolower($col), $resultColumns, true)) { $missingScoreCols[] = $col; }
    }
    if (!empty($missingScoreCols)) {
        $scoreColumns = array_values(array_diff($scoreColumns, $missingScoreCols));
    }
}

// Helper: Compute Grade
function resolveGrade($total) {
    if ($total >= 70) return ['grade' => 'A', 'remarks' => 'Excellent'];
    if ($total >= 60) return ['grade' => 'B', 'remarks' => 'Very Good'];
    if ($total >= 50) return ['grade' => 'C', 'remarks' => 'Good'];
    if ($total >= 45) return ['grade' => 'D', 'remarks' => 'Fair'];
    if ($total >= 40) return ['grade' => 'E', 'remarks' => 'Pass'];
    return ['grade' => 'F', 'remarks' => 'Fail'];
}

// Handle Bulk Corrections
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['bulk_sync'])) {
    $results_to_sync = $_POST['results'] ?? [];
    $count = 0;
    $created = 0;
    $touched = 0;

    /*
     * NO "WHOLE SHEET MUST ARRIVE" GUARD.
     *
     * An earlier version refused the save when fewer fields arrived than the
     * form rendered, assuming `max_input_vars` truncation. That assumption was
     * wrong and destructive: a partial save (one corrected row, a filtered
     * view, or the single-row Delete) legitimately posts FEWER fields, so the
     * guard aborted with "Only N of M… nothing was saved" and the write — and
     * the Delete that lives below it — never ran at all.
     *
     * `max_input_vars` truncation is now escaped by design: the sheet is scoped
     * to ONE subject (~43 learners × 4 fields ≈ 172 inputs), far under the
     * smallest limit (1000). If a host lowered that further, the visible symptom
     * would be missing rows, not a bogus error. Every posted row is validated
     * individually below, so a short POST saves exactly what it contains.
     */

    if ($currentSubject === null) {
        setFlashAndReload('Choose a subject before saving.', 'error',
            adminManageUrl('results/view-class', $classUuid) . $scopeQuery);
    }

    if (empty($scoreColumns)) {
        setFlashAndReload(
            !empty($missingScoreCols)
                ? 'This class is set to more tests/exams than this database can store (' . implode(', ', $missingScoreCols) . ' missing). Reduce the assessment structure or run the upgrade at /migrate.'
                : 'This class has no tests or exams configured yet, so there is nothing to save.',
            'error',
            adminManageUrl('results/view-class', $classUuid) . $scopeQuery
        );
    }

    /*
     * UPSERT, exactly like the staff score-entry page.
     *
     * The old statement was `UPDATE ... WHERE id = :rid`, so:
     *   - a row that did not exist yet was silently skipped (the "Sync does
     *     not save" report), and
     *   - every posted row had to already exist for this class.
     *
     * `uniq_result` is (student_id, subject_id, term, session), so the natural
     * key is that tuple — NOT the posted row id, which may belong to another
     * term/session. We resolve student_id + subject_id from the row being
     * edited, then upsert on the real key.
     */
    $stmtCols = array_merge(
        ['uuid', 'student_id', 'subject_id', 'class_id'],
        $scoreColumns,
        ['total_score', 'grade', 'remarks', 'term', 'session', 'added_by', 'status']
    );
    $stmtVals = array_merge(
        ['v_uuid', 'v_student', 'v_subject', 'v_class'],
        array_map(static fn($c) => 'v_' . $c, $scoreColumns),
        ['v_total', 'v_grade', 'v_remarks', 'v_term', 'v_sess', 'v_by', 'v_status']
    );
    $stmtUpd = array_merge(
        ['class_id = VALUES(class_id)'],
        array_map(static fn($c) => "{$c} = VALUES({$c})", $scoreColumns),
        [
            'total_score = VALUES(total_score)',
            'grade = VALUES(grade)',
            'remarks = VALUES(remarks)',
            'added_by = VALUES(added_by)',
            /*
             * Report cards, the student portal and the parent portal all read
             * `status = 'Approved'` only. The old bulk sync left the column at
             * its previous value, which for rows created by an older screen was
             * 'Draft' — so every report card showed 0. Mirror the staff page:
             * a save marks the row 'Submitted'; the Publish bulk action sets
             * 'Approved'.
             */
            "status = CASE WHEN status = 'Approved' THEN 'Approved' ELSE 'Submitted' END",
        ]
    );

    try {
        /*
         * NOTE: the INSERT is prepared per row inside the loop below, because
         * each row decides between an UPDATE (a mark already exists) and an
         * INSERT. Preparing it here as well was harmless but misleading — and
         * `Database::query()` replaces the object's single statement, so a
         * statement prepared here was already destroyed by the loop's own
         * prepare() calls.
         */

        foreach ($results_to_sync as $key => $data) {
            /*
             * The key is `<studentId>_<subjectId>`. The subject MUST match the
             * one being edited — a stale page (or a hand-crafted POST) cannot
             * write marks into another subject.
             */
            if (!preg_match('/^(\d+)_(\d+)$/', (string) $key, $m)) { continue; }
            $studentId = (int) $m[1];
            $postedSubject = (int) $m[2];
            if ($studentId <= 0 || $postedSubject !== $subjectId) { continue; }

            /*
             * DELETE THIS LEARNER'S MARK (per-row Delete button).
             *
             * An admin removes a learner from a subject by clicking Delete on
             * that row. The flag rides along in the same per-row payload so a
             * single "Sync All" applies it to any row the admin flagged, and a
             * row flagged for deletion is NEVER re-created from the zeroed
             * inputs that are also posted with it.
             */
            if (!empty($data['__delete'])) {
                $del = $db->pdo()->prepare(
                    "DELETE FROM results
                      WHERE student_id = ? AND subject_id = ? AND term = ? AND session = ?"
                );
                $del->execute([$studentId, $subjectId, $term, $session]);
                $count += $del->rowCount();
                continue;
            }

            $postedTests = [];
            for ($i = 0; $i < $testCount; $i++) {
                $col = AssessmentScheme::testColumn($i);
                $postedTests[] = (float) ($data[$col] ?? 0);
            }
            $postedExams = [];
            for ($i = 0; $i < $examCount; $i++) {
                $col = AssessmentScheme::examColumn($i);
                $postedExams[] = (float) ($data[$col] ?? 0);
            }

            $set = AssessmentScheme::writeColumns($scheme, $postedTests, $postedExams);

            /*
             * DO NOT CREATE EMPTY ROWS.
             *
             * The grid is the full roster × curriculum, so 431 of 432 cells are
             * usually blank and post `0.00`. Upserting those created hundreds of
             * phantom `Draft` rows with total 0, grade F — which then showed up
             * as real marks in report cards, class averages and "entries
             * logged", and made the sync look like it saved the wrong thing.
             *
             * Rules:
             *  - A cell that is all zeros AND has no saved row  → skip entirely.
             *  - A cell that is all zeros but HAS a saved row    → update it
             *    (this is how an administrator clears a mark).
             */
            $allZero = ((float) $set['total'] === 0.0);

            /*
             * IMPORTANT: this lookup must use its OWN PDO statement, not
             * `$db->query()`. `Database::query()` REPLACES the object's single
             * prepared statement, so calling it inside this loop destroyed the
             * upsert statement prepared just above — every later bind()/execute()
             * then targeted the SELECT, producing
             *   SQLSTATE[HY093] Invalid parameter number
             * and nothing was ever saved.
             */
            $chk = $db->pdo()->prepare(
                "SELECT id FROM results
                  WHERE class_id = ? AND term = ? AND session = ?
                    AND student_id = ? AND subject_id = ? LIMIT 1"
            );
            $chk->execute([$classId, $term, $session, $studentId, $subjectId]);
            $existingRow = $chk->fetch(PDO::FETCH_OBJ);

            if ($allZero && !$existingRow) {
                continue;   // nothing entered, nothing to store
            }

            $colVals = $set['columns'];
            if (!empty($missingScoreCols)) {
                $extra = 0.0;
                foreach ($missingScoreCols as $mc) {
                    $extra += (float) ($colVals[$mc] ?? 0);
                    unset($colVals[$mc]);
                }
                if ($extra > 0 && isset($colVals['exam'])) {
                    $colVals['exam'] = round((float) $colVals['exam'] + $extra, 2);
                }
            }

            /*
             * OVERWRITE, NEVER APPEND.
             *
             * The upsert below relies on the unique key `uniq_result`
             * (student_id, subject_id, term, session) to turn a second save into
             * an UPDATE. Where that key was never applied, MySQL treats every
             * save as a fresh INSERT — the duplicate-row report.
             *
             * So: if a row already exists, UPDATE it by id. Only genuinely new
             * marks fall through to the INSERT ... ON DUPLICATE KEY UPDATE,
             * which stays as the safety net for the correct install.
             */
            if ($existingRow) {
                $updCols = array_merge(['class_id = :v_class'], array_map(static fn($c) => "{$c} = :v_{$c}", $scoreColumns), [
                    'total_score = :v_total',
                    'grade = :v_grade',
                    'remarks = :v_remarks',
                    'term = :v_term',
                    'session = :v_sess',
                    'added_by = :v_by',
                    "status = CASE WHEN status = 'Approved' THEN 'Approved' ELSE 'Submitted' END",
                ]);
                $db->query("UPDATE results SET " . implode(', ', $updCols) . " WHERE id = :v_id");
                $db->bind(':v_id', (int) $existingRow->id);

                /* Only the placeholders this UPDATE actually contains. */
                $bindKeys = array_merge(['v_class'],
                    array_map(static fn($c) => 'v_' . $c, $scoreColumns),
                    ['v_total', 'v_grade', 'v_remarks', 'v_term', 'v_sess', 'v_by']);
            } else {
                $db->query("INSERT INTO results (" . implode(', ', $stmtCols) . ")
                            VALUES (" . implode(', ', array_map(static fn($v) => ':' . $v, $stmtVals)) . ")
                            ON DUPLICATE KEY UPDATE " . implode(', ', $stmtUpd));
                $db->bind(':v_uuid', bin2hex(random_bytes(18)));

                /* Only the placeholders this INSERT actually contains. */
                $bindKeys = array_merge(['v_uuid', 'v_student', 'v_subject', 'v_class'],
                    array_map(static fn($c) => 'v_' . $c, $scoreColumns),
                    ['v_total', 'v_grade', 'v_remarks', 'v_term', 'v_sess', 'v_by', 'v_status']);
            }

            /*
             * Bind EXACTLY the placeholders the chosen statement uses.
             * Binding the union of both threw
             *   SQLSTATE[HY093] Invalid parameter number
             * because one statement's placeholder (v_uuid, or v_student) was
             * missing from the other's SQL.
             */
            $bindValues = ['v_uuid' => bin2hex(random_bytes(18))];
            $bindValues['v_student'] = $studentId;
            $bindValues['v_subject'] = $subjectId;
            $bindValues['v_class']   = $classId;
            foreach ($scoreColumns as $col) { $bindValues['v_' . $col] = $colVals[$col] ?? 0; }
            $bindValues['v_total']   = $set['total'];
            $bindValues['v_grade']   = $set['gradeInfo']['grade'];
            $bindValues['v_remarks'] = $set['gradeInfo']['remarks'];
            $bindValues['v_term']    = $term;
            $bindValues['v_sess']    = $session;
            /*
             * `results.added_by` is a FOREIGN KEY to `staff`, so it cannot hold
             * an admins.id — doing so raised
             *   SQLSTATE[23000] 1452 a foreign key constraint fails
             * and NOTHING was saved (the real reason "Sync" appeared to do
             * nothing). An administrator is not staff, so attribute the row to
             * NULL; `approved_by` (a real FK to `admins`) records the person
             * who publishes it.
             */
            $bindValues['v_by']     = null;
            /*
             * New rows default to 'Draft', which NOTHING reads — every portal
             * page and report card filters 'Approved'. A save therefore marks
             * the row 'Submitted'; the Publish bulk action promotes it.
             */
            $bindValues['v_status'] = 'Submitted';

            foreach ($bindKeys as $bk) {
                if (array_key_exists($bk, $bindValues)) {
                    $db->bind(':' . $bk, $bindValues[$bk]);
                }
            }
            $db->execute();
            $count++;
        }
    } catch (Throwable $e) {
        error_log('[manage/results/view-class] sync failed: ' . $e->getMessage());
        setFlashAndReload(
            'Could not save the marks. Please try again; if it keeps happening tell the school office.',
            'error',
            adminManageUrl('results/view-class', $classUuid) . $scopeQuery
        );
    }

    setFlashAndReload(
        $count > 0
            ? "Synchronized $count assessment mark(s) for $term ($session)."
            : 'Nothing to save — every row is empty. Enter a mark, or use Delete to remove a learner from this subject.',
        $count > 0 ? 'success' : 'warning',
        adminManageUrl('results/view-class', $classUuid) . $scopeQuery
    );
}

// Handle Bulk Actions (Lock/Unlock/Publish/Unpublish)
/*
 * WHY THIS BLOCK WAS REWRITTEN
 * ----------------------------
 * Two independent defects made every bulk action a no-op while still flashing
 * "applied successfully":
 *
 * 1. The rows are the FULL roster × curriculum grid, so a learner/subject with
 *    no saved mark yet is rendered with `value=""`. Unselected rows still post
 *    `selected_results[]=""`, the old `intval()` filter dropped only the empty
 *    ones, and — more importantly — no row had a real id to act on.
 * 2. The action was applied with `WHERE id IN (...)`. A cell that has no saved
 *    row has NO id, so it could never be selected or updated. Nothing changed,
 *    yet `rowCount()` was reported back as a success.
 *
 * Delete has also been removed from this screen (results are withdrawn with
 * Unpublish; removal is a data-integrity operation that does not belong on a
 * bulk toolbar).
 *
 * The grid now posts the same `<studentId>_<subjectId>` key the sync uses, so
 * actions resolve through (student, subject, term, session) — exactly like a
 * save — and a cell with no row is created when a state flag is needed.
 */
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['bulk_action'])) {
    $action  = (string) ($_POST['action_type'] ?? '');
    $allowed = ['lock', 'unlock', 'publish', 'unpublish', 'delete'];

    $scopeUrl = adminManageUrl('results/view-class', $classUuid) . $scopeQuery;

    if (!in_array($action, $allowed, true)) {
        setFlashAndReload('Choose a bulk action to apply.', 'error', $scopeUrl);
    }

    /* Resolve the posted keys into real (student, subject) pairs. */
    /*
     * The selection arrives as ONE field: "54_149,54_150,...". It used to be an
     * array of `selected_results[]` inputs, but each one costs an input variable
     * and PHP drops fields beyond `max_input_vars`. A single CSV field keeps the
     * POST at 1 input var regardless of how many rows are selected.
     */
    $rawSelection = $_POST['selected_results'] ?? '';
    if (is_array($rawSelection)) { $rawSelection = implode(',', $rawSelection); }

    $pairs = [];
    foreach (explode(',', (string) $rawSelection) as $key) {
        $key = trim($key);
        if (preg_match('/^(\d+)_(\d+)$/', $key, $m)) {
            $sid = (int) $m[1];
            $sub = (int) $m[2];
            if ($sid > 0 && $sub > 0) {
                $pairs[$sid . '_' . $sub] = [$sid, $sub];
            }
        }
    }

    if (empty($pairs)) {
        setFlashAndReload('Select at least one assessment row first.', 'error', $scopeUrl);
    }

    $studentIds = array_values(array_unique(array_column($pairs, 0)));
    $subjectIds = array_values(array_unique(array_column($pairs, 1)));
    $inStu = implode(',', array_map('intval', $studentIds));
    $inSub = implode(',', array_map('intval', $subjectIds));

    /*
     * Lock protection: a locked row may not be re-published, re-locked or
     * deleted until it is explicitly unlocked. Unpublish is allowed
     * (withdrawing is a corrective action that should always be possible).
     */
    if (in_array($action, ['lock', 'publish', 'delete'], true)) {
        $db->query("SELECT COUNT(*) AS c FROM results
                    WHERE class_id = :cid AND term = :term AND session = :sess
                      AND student_id IN ($inStu) AND subject_id IN ($inSub)
                      AND COALESCE(is_locked, 0) = 1");
        $db->bind(':cid', $classId);
        $db->bind(':term', $term);
        $db->bind(':sess', $session);
        $lockedCount = (int) ($db->single()->c ?? 0);
        if ($lockedCount > 0) {
            setFlashAndReload(
                "{$lockedCount} selected row(s) are locked. Unlock them first.",
                'error',
                $scopeUrl
            );
        }
    }

    /* Which of the selected pairs already have a row? */
    $db->query("SELECT id, student_id, subject_id FROM results
                WHERE class_id = :cid AND term = :term AND session = :sess
                  AND student_id IN ($inStu) AND subject_id IN ($inSub)");
    $db->bind(':cid', $classId);
    $db->bind(':term', $term);
    $db->bind(':sess', $session);
    $existing = [];
    foreach (($db->resultSet() ?: []) as $row) {
        $existing[(int) $row->student_id . '_' . (int) $row->subject_id] = (int) $row->id;
    }

    $affected = 0;

    /* 1. Update every row that already exists. */
    $existingIds = array_values($existing);
    if ($existingIds) {
        $inIds = implode(',', array_map('intval', $existingIds));
        switch ($action) {
            case 'lock':
                $db->query("UPDATE results SET is_locked = 1 WHERE class_id = :cid AND id IN ($inIds)");
                break;
            case 'unlock':
                $db->query("UPDATE results SET is_locked = 0 WHERE class_id = :cid AND id IN ($inIds)");
                break;
            case 'publish':
                // Publishing is a two-flag operation: every learner/parent page
                // filters status = 'Approved'.
                $db->query("UPDATE results SET is_published = 1, status = 'Approved'
                            WHERE class_id = :cid AND id IN ($inIds)");
                break;
            case 'unpublish':
                $db->query("UPDATE results SET is_published = 0,
                                   status = CASE WHEN status = 'Approved' THEN 'Submitted' ELSE status END
                            WHERE class_id = :cid AND id IN ($inIds)");
                break;
            case 'delete':
                /*
                 * Deletion is scoped to THIS class + term + session only, so it
                 * can never remove another term's marks. A row that has no
                 * saved record simply has nothing to delete.
                 */
                $db->query("DELETE FROM results WHERE class_id = :cid AND id IN ($inIds)");
                break;
        }
        $db->bind(':cid', $classId);
        $db->execute();
        $affected += (int) $db->rowCount();
    }

    /*
     * 2. Create a placeholder row for selected cells that have no marks yet.
     *
     * Publish/Unpublish only make sense on a real row, so they apply to
     * existing rows. Lock/Unlock DO need a row (there is nothing to lock
     * otherwise), so a zeroed row is created — the total stays 0 and the sheet
     * still shows an empty cell.
     */
    if ($action === 'lock' || $action === 'unlock') {
        $flag = $action === 'lock' ? 1 : 0;
        $insertCols = ['uuid', 'student_id', 'subject_id', 'class_id', 'total_score', 'term', 'session', 'is_locked', 'added_by'];
        foreach ($scoreColumns as $col) { $insertCols[] = $col; }
        $insertSql = "INSERT INTO results (" . implode(',', $insertCols) . ") VALUES ("
            . implode(',', array_fill(0, count($insertCols), '?')) . ")
            ON DUPLICATE KEY UPDATE is_locked = VALUES(is_locked)";

        $pdo = $db->pdo();
        $stmt = $pdo->prepare($insertSql);
        foreach ($pairs as $k => [$sid, $sub]) {
            if (isset($existing[$k])) { continue; }   // already updated above
            $vals = [
                bin2hex(random_bytes(18)), $sid, $sub, $classId, 0, $term, $session, $flag, null,
            ];
            foreach ($scoreColumns as $col) { $vals[] = 0; }
            try {
                $stmt->execute($vals);
                $affected++;
            } catch (Throwable $e) {
                error_log('[manage/results/view-class] bulk row create failed: ' . $e->getMessage());
            }
        }
    }

    $label = ucfirst($action);
    logActivity('admin', $_SESSION['admin_id'] ?? 0, "Bulk '{$action}' on {$affected} result row(s) in {$className} ({$term} {$session}).");

    setFlashAndReload(
        $affected > 0
            ? "{$label} applied to {$affected} mark(s) for {$term} ({$session})."
            : "Nothing changed — the selected mark(s) already have that state.",
        $affected > 0 ? 'success' : 'warning',
        $scopeUrl
    );
}

/*
 * Marks for THIS class + term + session + SUBJECT.
 */
$existingByStudent = [];
if ($currentSubject !== null) {
    /*
     * ONE ROW PER LEARNER — even on a duplicated install.
     *
     * `results` is supposed to hold a single row per (student, subject, term,
     * session), but an install where that unique key was never applied can
     * carry duplicates. Keeping only the FIRST row per learner (newest id
     * first) is purely cosmetic here — the report card has its own collapse
     * rule — but it stops the same learner appearing twice in the sheet and
     * being saved twice in one POST.
     */
    $db->query("SELECT * FROM results
                WHERE class_id = :cid AND term = :term AND session = :sess AND subject_id = :sub
                  AND $markScopeSql
                ORDER BY id DESC");
    $db->bind(':cid', $classId);
    $db->bind(':term', $term);
    $db->bind(':sess', $session);
    $db->bind(':sub', $subjectId);
    foreach (($db->resultSet() ?: []) as $r) {
        $sid = (int) $r->student_id;
        if (isset($existingByStudent[$sid])) { continue; }   // keep the newest
        $existingByStudent[$sid] = $r;
    }
}

/* Roster for this class (same rule the report cards use). */
$db->query("SELECT s.id, s.first_name, s.last_name, s.admission_no, s.student_id
            FROM students s
            JOIN student_academic sa ON sa.student_id = s.id
            WHERE sa.class_id = :cid1 OR (sa.current_class = :cname AND (sa.arm = :arm OR :arm = ''))
            ORDER BY s.last_name ASC, s.first_name ASC");
$db->bind(':cid1', $classId);
$db->bind(':cname', (string) $class->class_name);
$db->bind(':arm', (string) ($class->arm ?? ''));
$roster = $db->resultSet() ?: [];

/* Backwards-compatible alias used by the markup below. */
$classSubjects = array_map(static fn($s) => (object) ['id' => $s->id, 'subject_name' => $s->name], $subjectList);

/*
 * One row per learner for the selected subject. A learner with no saved mark
 * yet still gets a row (blank but editable) instead of disappearing.
 */
$results = [];
foreach ($roster as $stu) {
    $row = $existingByStudent[(int) $stu->id] ?? null;
    $results[] = (object) [
        'id'           => $row ? (int) $row->id : 0,
        'student_id'   => (int) $stu->id,
        'subject_id'   => $subjectId,
        'subject_name' => $currentSubject ? $currentSubject->name : '',
        'first_name'   => (string) $stu->first_name,
        'last_name'    => (string) $stu->last_name,
        'admission_no' => (string) ($stu->admission_no ?? ''),
        'reg_no'       => (string) ($stu->student_id ?? ''),
        'total_score'  => $row ? (float) $row->total_score : 0.0,
        'grade'        => $row->grade ?? '',
        'status'       => $row->status ?? '',
        'is_locked'    => $row->is_locked ?? 0,
        'is_published' => $row->is_published ?? 0,
        '_row'         => $row,
    ];
}

/* How many marks are saved for this subject, and how many are publishable. */
$savedCount = 0;
$approvedCount = 0;
foreach ($existingByStudent as $r) {
    if ((float) $r->total_score > 0) { $savedCount++; }
    if (($r->status ?? '') === 'Approved') { $approvedCount++; }
}

render_header($className . " Master Scoresheet");
?>

<!-- Page Header with Gold Bar Accent -->
<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                <?php echo htmlspecialchars($className); ?> &mdash; Master Scoresheet
            </h2>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">
                <?php echo $currentSubject ? htmlspecialchars($currentSubject->name) : 'No subject'; ?>
                <span class="text-slate-400">&middot;</span>
                <span class="font-semibold text-brand-blue"><?php echo htmlspecialchars($term); ?> &middot; <?php echo htmlspecialchars($session); ?></span>
            </p>
        </div>
    </div>
    <div class="flex items-center gap-2">
        <a href="/manage/results" title="Back to oversight"
           class="inline-flex items-center justify-center w-9 h-9 rounded-xl bg-white border border-[#E6E8EC] text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
            <i class="fas fa-arrow-left text-xs"></i>
        </a>
    </div>
</div>

<!-- SCOPE + BULK TOOLBAR ---------------------------------------------------
     Term / Session / Subject and the bulk actions live together in one bar.
     Every control is a SERVER round-trip (a GET form for the filters, a POST
     form for bulk/sync), so nothing depends on client-side state.
     ---------------------------------------------------------------------- -->
<div class="card p-4 mb-5">

    <!-- Filters: plain GET, applied by the browser's own form submit -->
    <form method="GET" class="flex flex-wrap items-end gap-3 m-0">
        <div class="flex-1 min-w-[150px]">
            <label for="termSel" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Academic Term</label>
            <select id="termSel" name="term" onchange="this.form.submit()"
                    class="w-full bg-slate-50 border border-[#E6E8EC] rounded-lg px-3 py-2 text-xs font-semibold text-slate-700 outline-none focus:border-brand-blue">
                <?php foreach ($termOptions as $t): ?>
                    <option value="<?php echo htmlspecialchars($t, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $t === $term ? 'selected' : ''; ?>><?php echo htmlspecialchars($t); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="flex-1 min-w-[140px]">
            <label for="sessionSel" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Session</label>
            <select id="sessionSel" name="session" onchange="this.form.submit()"
                    class="w-full bg-slate-50 border border-[#E6E8EC] rounded-lg px-3 py-2 text-xs font-semibold text-slate-700 outline-none focus:border-brand-blue">
                <?php foreach ($sessionList as $sess): ?>
                    <option value="<?php echo htmlspecialchars($sess, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $sess === $session ? 'selected' : ''; ?>><?php echo htmlspecialchars($sess); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="flex-[2] min-w-[220px]">
            <label for="subjectSel" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                Curriculum Subject <span class="text-red-500">*</span>
            </label>
            <select id="subjectSel" name="subject" required onchange="this.form.submit()"
                    class="w-full bg-slate-50 border border-[#E6E8EC] rounded-lg px-3 py-2 text-xs font-semibold text-slate-700 outline-none focus:border-brand-blue">
                <option value="">— Select Subject —</option>
                <?php foreach ($subjectList as $s): ?>
                    <option value="<?php echo (int) $s->id; ?>" <?php echo $s->id === $subjectId ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($s->name); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <noscript><button type="submit" class="px-4 py-2 bg-brand-blue text-white rounded-lg text-xs font-bold">Load</button></noscript>
    </form>

    <?php if ($currentSubject): ?>
    <!-- Bulk actions (server-side POST; selection is carried in a hidden field) -->
    <form id="bulkActionForm" method="POST" class="mt-3 pt-3 border-t border-[#E6E8EC] flex flex-wrap items-center justify-between gap-3 m-0">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="selected_results" id="selectedResultsField" value="">
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Bulk</span>
            <select name="action_type" required
                    class="bg-slate-50 border border-[#E6E8EC] rounded-lg px-3 py-1.5 text-xs text-slate-700 outline-none focus:border-brand-blue">
                <option value="">Choose action…</option>
                <option value="lock">Lock</option>
                <option value="unlock">Unlock</option>
                <option value="publish">Publish</option>
                <option value="unpublish">Unpublish</option>
                <option value="delete">Delete</option>
            </select>
            <button type="submit" name="bulk_action"
                    class="px-4 py-1.5 bg-white border border-[#E6E8EC] text-brand-blue rounded-lg text-xs font-bold hover:bg-slate-50 transition-all shadow-sm">
                Apply
            </button>
            <span class="text-xs text-slate-500 ml-1"><strong id="selectedCount" class="text-brand-blue">0</strong> selected</span>
            <?php if ($savedCount > 0 && $approvedCount === 0): ?>
                <?php /*
                 * Marks are SAVED but not PUBLISHED.
                 *
                 * Every report card, the student portal and the parent portal read
                 * `status = 'Approved'` only, and only the bulk Publish action sets
                 * it. Without this prompt an administrator sees a full scoresheet,
                 * ticks "select all", then finds one (or no) subject on the card and
                 * concludes the marks were lost. They are not — they are waiting.
                 */ ?>
                <button type="submit" name="bulk_action"
                        onclick="var f=this.form;f.querySelector('select[name=action_type]').value='publish';"
                        class="px-3 py-1.5 rounded-lg text-xs font-bold text-white border-0 cursor-pointer shadow-sm" style="background:#006808;">
                    <i class="fas fa-globe mr-1"></i> Publish all <?php echo $savedCount; ?>
                </button>
            <?php endif; ?>
        </div>
        <span class="text-xs text-slate-400">
            <?php if ($savedCount > 0 && $approvedCount > 0 && $approvedCount < $savedCount): ?>
                <span class="text-amber-700 font-semibold"><?php echo $savedCount - $approvedCount; ?> not published — not yet on report cards.</span>
            <?php elseif ($savedCount > 0 && $approvedCount === 0): ?>
                <span class="text-amber-700 font-semibold">Not published yet — report cards will not show these marks.</span>
            <?php endif; ?>
            <?php echo $savedCount; ?> saved &middot; <?php echo $approvedCount; ?> published &middot; <?php echo count($roster); ?> learner<?php echo count($roster) === 1 ? '' : 's'; ?>
        </span>
    </form>
    <?php endif; ?>

    <?php if ($currentSubject): ?>
    <div class="mt-3 pt-3 border-t border-[#E6E8EC] flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-3 text-[12.5px] text-[#5a6678]">
            <span><i class="fas fa-layer-group mr-1" style="color:var(--brand-blue);"></i>
                <strong style="color:var(--brand-blue);"><?php echo htmlspecialchars($scheme['label'], ENT_QUOTES, 'UTF-8'); ?></strong></span>
            <span><?php echo $testCount; ?> test (<?php echo implode(' + ', array_map($fmtMark, $testsMax)) ?: '0'; ?>)</span>
            <span><?php echo $examCount; ?> exam (<?php echo implode(' + ', array_map($fmtMark, $examsMax)) ?: '0'; ?>)</span>
            <span>= <strong style="color:var(--brand-blue);"><?php echo $fmtMark(AssessmentScheme::total($scheme)); ?></strong></span>
        </div>
        <div class="flex items-center gap-1.5">
            <?php if ($prevSubject): ?>
                <a href="?term=<?php echo rawurlencode($term); ?>&session=<?php echo rawurlencode($session); ?>&subject=<?php echo (int) $prevSubject->id; ?>"
                   class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-white border border-[#E6E8EC] text-[11px] font-semibold text-brand-blue hover:bg-slate-50"
                   title="<?php echo htmlspecialchars($prevSubject->name); ?>">
                    <i class="fas fa-chevron-left text-[9px]"></i> Prev
                </a>
            <?php endif; ?>
            <span class="text-[11px] font-mono text-slate-400"><?php echo $subjectIndex + 1; ?>/<?php echo count($subjectList); ?></span>
            <?php if ($nextSubject): ?>
                <a href="?term=<?php echo rawurlencode($term); ?>&session=<?php echo rawurlencode($session); ?>&subject=<?php echo (int) $nextSubject->id; ?>"
                   class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-white border border-[#E6E8EC] text-[11px] font-semibold text-brand-blue hover:bg-slate-50"
                   title="<?php echo htmlspecialchars($nextSubject->name); ?>">
                    Next <i class="fas fa-chevron-right text-[9px]"></i>
                </a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php if (!empty($missingScoreCols)): ?>
<div class="mb-5 px-4 py-2.5 rounded-xl border border-amber-200 bg-amber-50 text-[12.5px] text-amber-800">
    <i class="fas fa-triangle-exclamation mr-1.5"></i>
    This class asks for <?php echo $testCount; ?> tests and <?php echo $examCount; ?> exams, but this database cannot store
    <?php echo htmlspecialchars(implode(', ', $missingScoreCols), ENT_QUOTES, 'UTF-8'); ?>.
    Those marks are combined into the Exam column figure above so the total stays correct.
</div>
<?php endif; ?>

<?php if (!$currentSubject): ?>
    <!-- No subject selected: show the per-subject overview so no marks hide. -->
    <?php
    $ovTotalSaved = 0;
    $ovTotalPublished = 0;
    $ovWithMarks = 0;
    foreach ($subjectSummary as $s) {
        $ovTotalSaved += $s->saved;
        $ovTotalPublished += $s->published;
        if ($s->saved > 0) { $ovWithMarks++; }
    }
    $ovOrphanSaved = 0;
    foreach ($orphanSummary as $o) { $ovOrphanSaved += $o->saved; }
    ?>

    <?php if (!empty($orphanSummary)): ?>
        <div class="mb-5 px-4 py-3 rounded-xl border border-rose-200 bg-rose-50 text-[12.5px] text-rose-800">
            <p class="m-0 mb-2 font-bold"><i class="fas fa-triangle-exclamation mr-1.5"></i>
                <?php echo $ovOrphanSaved; ?> mark<?php echo $ovOrphanSaved === 1 ? '' : 's'; ?>
                belong to a subject that is NOT in this class's curriculum.
            </p>
            <p class="m-0 mb-2">
                They are saved, but they can never appear on a score sheet or report card until the subject is
                mapped to this class. Map it under <strong>Academics &rarr; Class Subjects</strong>.
            </p>
            <ul class="m-0 pl-5">
                <?php foreach ($orphanSummary as $o): ?>
                    <li><?php echo htmlspecialchars($o->name); ?> — <?php echo (int) $o->saved; ?> mark(s)</li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="card p-0 overflow-hidden">
        <div class="px-5 py-4 border-b border-[#E6E8EC] flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-base font-bold m-0" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                    Subjects &amp; Marks
                </h3>
                <p class="m-0 mt-0.5 text-xs text-[#5a6678]">
                    <?php echo htmlspecialchars($term . ' · ' . $session); ?> ·
                    <?php echo $ovTotalSaved; ?> mark<?php echo $ovTotalSaved === 1 ? '' : 's'; ?> in
                    <?php echo $ovWithMarks; ?> of <?php echo count($subjectSummary); ?> subject<?php echo count($subjectSummary) === 1 ? '' : 's'; ?>
                </p>
            </div>
            <span class="text-xs text-slate-500">
                <strong style="color:#006808;"><?php echo $ovTotalPublished; ?></strong> published
            </span>
        </div>

        <?php if (empty($subjectSummary)): ?>
            <div class="p-10 text-center">
                <div class="w-14 h-14 rounded-full mx-auto mb-4 flex items-center justify-center" style="background:#eef2f7; color:var(--brand-blue);">
                    <i class="fas fa-book-open text-xl"></i>
                </div>
                <h3 class="text-base font-bold m-0 mb-2" style="color:var(--brand-blue); font-family:'Marcellus',serif;">No subjects mapped yet</h3>
                <p class="text-sm text-[#5a6678] m-0">
                    No subjects are mapped to <?php echo htmlspecialchars($className); ?>. Map them under <strong>Academics &rarr; Class Subjects</strong>.
                </p>
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table>
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th style="text-align:center;">Marks Saved</th>
                            <th style="text-align:center;">Published</th>
                            <th style="text-align:center;">State</th>
                            <th style="text-align:right;">Open</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($subjectSummary as $s): ?>
                            <?php
                            $isOpen = $s->id === $subjectId;
                            if ($s->saved === 0) {
                                $statePill = 'pill-warning';
                                $stateText = 'No marks';
                            } elseif ($s->published >= $s->saved) {
                                $statePill = 'pill-success';
                                $stateText = 'Published';
                            } elseif ($s->published > 0) {
                                $statePill = 'pill-warning';
                                $stateText = 'Partly published';
                            } else {
                                $statePill = 'pill-warning';
                                $stateText = 'Not published';
                            }
                            $openUrl = '?term=' . rawurlencode($term) . '&session=' . rawurlencode($session) . '&subject=' . (int) $s->id;
                            ?>
                            <tr<?php echo $isOpen ? ' style="background:#f0f7f0;"' : ''; ?>>
                                <td class="font-semibold text-slate-800">
                                    <?php echo htmlspecialchars($s->name); ?>
                                    <?php if ($isOpen): ?><span class="text-[10px] font-normal text-slate-400">(open)</span><?php endif; ?>
                                </td>
                                <td class="text-center font-mono font-bold" style="color:<?php echo $s->saved > 0 ? 'var(--brand-blue)' : '#b6bfcc'; ?>;">
                                    <?php echo (int) $s->saved; ?>
                                </td>
                                <td class="text-center font-mono" style="color:<?php echo $s->published > 0 ? '#006808' : '#b6bfcc'; ?>;">
                                    <?php echo (int) $s->published; ?>
                                </td>
                                <td class="text-center"><span class="pill <?php echo $statePill; ?>"><?php echo $stateText; ?></span></td>
                                <td style="text-align:right;">
                                    <a href="<?php echo $openUrl; ?>"
                                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-brand-blue text-white text-[11px] font-bold no-underline hover:bg-[#022c61]">
                                        <i class="fas fa-pen-to-square text-[10px]" style="color:#FDC801;"></i> <?php echo $s->saved > 0 ? 'Open' : 'Enter'; ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php else: ?>

<!-- Master Scoresheet Table -->
<form id="syncForm" action="" method="POST">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="bulk_sync" value="1">
    <div class="card p-0 overflow-hidden mb-6">
        <div class="p-4 border-b border-[#E6E8EC] bg-white flex flex-wrap items-center justify-between gap-3">
            <h3 class="font-bold text-brand-blue text-sm m-0" style="font-family:'Marcellus',serif;">
                <?php echo htmlspecialchars($currentSubject->name); ?> &mdash; Assessment Entries
            </h3>
            <span class="text-xs text-slate-500 font-semibold">
                <?php echo $testCount + $examCount; ?> column<?php echo ($testCount + $examCount) === 1 ? '' : 's'; ?>
                &middot; <?php echo count($roster); ?> learner<?php echo count($roster) === 1 ? '' : 's'; ?>
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[900px]">
                <thead>
                    <tr class="bg-slate-50/80 border-b border-[#E6E8EC] text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-3 px-3 text-center w-12">
                            <input type="checkbox" id="selectAll" class="w-4 h-4 rounded border-slate-300 text-brand-blue">
                        </th>
                        <th class="py-3 px-4">Student</th>
                        <th class="py-3 px-3">Admission No.</th>
                        <?php for ($i = 0; $i < $testCount; $i++): ?>
                            <th class="py-3 px-3 text-center" style="width: 90px;">Test <?php echo $i + 1; ?> (<?php echo $fmtMark($testsMax[$i] ?? 0); ?>)</th>
                        <?php endfor; ?>
                        <?php for ($i = 0; $i < $examCount; $i++): ?>
                            <th class="py-3 px-3 text-center" style="width: 95px;">Exam<?php echo $examCount > 1 ? ' ' . ($i + 1) : ''; ?> (<?php echo $fmtMark($examsMax[$i] ?? 0); ?>)</th>
                        <?php endfor; ?>
                        <th class="py-3 px-3 text-center" style="width: 90px;">Total</th>
                        <th class="py-3 px-3 text-center" style="width: 70px;">Grade</th>
                        <th class="py-3 px-4 text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E6E8EC] text-xs">
                    <?php if (empty($results)): ?>
                        <tr>
                            <td colspan="<?php echo 6 + $testCount + $examCount; ?>" class="py-12 text-center text-slate-400">
                                <i class="fas fa-folder-open text-2xl mb-2 block opacity-30"></i>
                                No learners are linked to this class yet.<br>
                                <span class="text-[11px]">Add learners under Students &rarr; Admissions.</span>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($results as $r):
                            $fullName = trim(($r->first_name ?? '') . ' ' . ($r->last_name ?? ''));
                            $adm = $r->admission_no !== '' ? $r->admission_no : ($r->reg_no !== '' ? $r->reg_no : '—');
                            $tot = (float) $r->total_score;
                            $scoreClass = $tot >= 70 ? 'bg-emerald-50 text-emerald-700 border-emerald-200' :
                                         ($tot >= 50 ? 'bg-blue-50 text-blue-700 border-blue-200' :
                                         ($tot >= 40 ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-rose-50 text-rose-700 border-rose-200'));
                            $cellKey = (int) $r->student_id . '_' . (int) $r->subject_id;
                            $stored  = $r->id > 0 ? AssessmentScheme::scores($scheme, $r->_row) : ['tests' => [], 'exams' => []];
                        ?>
                            <tr class="hover:bg-slate-50/60 transition-colors row-item">
                                <td class="py-2.5 px-3 text-center">
                                    <?php /* `name` is added at submit time — see confirmBulkAction(). */ ?>
                                    <input type="checkbox" data-key="<?php echo $cellKey; ?>"
                                           class="record-cb w-4 h-4 rounded border-slate-300 text-brand-blue">
                                </td>
                                <td class="py-2.5 px-4">
                                    <div class="font-bold text-brand-blue"><?php echo htmlspecialchars($fullName); ?></div>
                                </td>
                                <td class="py-2.5 px-3">
                                    <span class="text-[11px] font-mono text-slate-500"><?php echo htmlspecialchars($adm); ?></span>
                                </td>
                                <?php for ($i = 0; $i < $testCount; $i++): $col = AssessmentScheme::testColumn($i); ?>
                                    <td class="py-2 px-3 text-center">
                                        <input type="number" step="0.5" min="0" max="<?php echo $fmtMark($testsMax[$i] ?? 0); ?>" 
                                               name="results[<?php echo $cellKey; ?>][<?php echo $col; ?>]" value="<?php echo (float) ($stored['tests'][$i] ?? 0); ?>" 
                                               class="score-input w-16 py-1 px-1.5 text-center text-xs font-mono border border-[#E6E8EC] rounded-lg bg-[#f8fafc] outline-none focus:border-brand-blue focus:bg-white">
                                    </td>
                                <?php endfor; ?>
                                <?php for ($i = 0; $i < $examCount; $i++): $col = AssessmentScheme::examColumn($i); ?>
                                    <td class="py-2 px-3 text-center">
                                        <input type="number" step="0.5" min="0" max="<?php echo $fmtMark($examsMax[$i] ?? 0); ?>" 
                                               name="results[<?php echo $cellKey; ?>][<?php echo $col; ?>]" value="<?php echo (float) ($stored['exams'][$i] ?? 0); ?>" 
                                               class="score-input w-16 py-1 px-1.5 text-center text-xs font-mono font-bold text-brand-blue border border-[#E6E8EC] rounded-lg bg-[#f8fafc] outline-none focus:border-brand-blue focus:bg-white">
                                    </td>
                                <?php endfor; ?>
                                <td class="py-2.5 px-3 text-center font-mono font-bold text-brand-blue row-total">
                                    <?php echo $fmtMark($tot); ?>
                                </td>
                                <td class="py-2.5 px-3 text-center">
                                    <span class="inline-block px-2 py-0.5 rounded text-[11px] font-bold border <?php echo $scoreClass; ?> row-grade">
                                        <?php echo htmlspecialchars($r->grade !== '' ? $r->grade : '—'); ?>
                                    </span>
                                </td>
                                <td class="py-2.5 px-4 text-center">
                                    <div class="inline-flex items-center gap-1 justify-center">
                                        <?php if (!empty($r->is_locked)): ?>
                                            <span class="pill pill-danger" style="font-size:10px;"><i class="fas fa-lock"></i></span>
                                        <?php endif; ?>
                                        <?php if ((string) $r->status === 'Approved'): ?>
                                            <span class="pill pill-green" style="font-size:10px;"><i class="fas fa-globe"></i></span>
                                        <?php elseif ((string) $r->status === 'Submitted'): ?>
                                            <span class="pill pill-amber" style="font-size:10px;">Submitted</span>
                                        <?php elseif ($r->id > 0): ?>
                                            <span class="pill pill-amber" style="font-size:10px;">Draft</span>
                                        <?php else: ?>
                                            <span class="text-[10px] text-slate-400">—</span>
                                        <?php endif; ?>

                                        <?php /*
                                            Per-row DELETE (only for a row that exists).
                                            It posts a flag inside the same row payload, so
                                            "Sync All" removes THAT learner's mark for this
                                            subject only. This is how the office drops a
                                            learner who no longer offers the subject, instead
                                            of leaving a stale mark on the report card.
                                        */ ?>
                                        <?php if ($r->id > 0): ?>
                                            <input type="hidden" value="0"
                                                   name="results[<?php echo $cellKey; ?>][__delete]"
                                                   id="del_<?php echo $cellKey; ?>">
                                            <button type="button"
                                                    onclick="return hwebMarkDelete('<?php echo $cellKey; ?>', <?php echo htmlspecialchars(json_encode($fullName), ENT_QUOTES, 'UTF-8'); ?>)"
                                                    class="ml-1 inline-flex items-center justify-center w-6 h-6 rounded-md border border-rose-200 bg-rose-50 text-rose-600 hover:bg-rose-100 transition-colors cursor-pointer"
                                                    title="Remove this learner's mark for this subject">
                                                <i class="fas fa-trash-can text-[10px]"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="p-3 border-t border-[#E6E8EC] bg-white flex flex-wrap items-center justify-between gap-2">
            <span class="text-xs text-slate-500">
                <i class="fas fa-circle-info mr-1 text-slate-400"></i>
                Saving writes <strong><?php echo htmlspecialchars($currentSubject->name); ?></strong> only.
            </span>
            <button type="submit"
                    class="inline-flex items-center gap-1.5 px-4 py-2 bg-brand-blue hover:bg-[#022c61] text-white rounded-xl text-xs font-bold transition-all shadow-sm cursor-pointer">
                <i class="fas fa-save text-[#FDC801]"></i> Sync All
            </button>
        </div>
    </div>
</form>
<?php endif; ?>

<script>
/* <section id="syncForm"> */
function hwebMarkDelete(cellKey, learnerName) {
    if (!window.confirm('Remove ' + learnerName + "'s mark for this subject?\n\nThis deletes the mark for this subject only and cannot be undone.")) {
        return false;
    }
    var flag = document.getElementById('del_' + cellKey);
    if (flag) { flag.value = '1'; }

    /* Dim the row so it is obvious it will be removed on save. */
    var cb = document.querySelector('.record-cb[data-key="' + cellKey + '"]');
    var tr = cb ? cb.closest('tr') : null;
    if (tr) {
        tr.style.opacity = '0.45';
        tr.style.textDecoration = 'line-through';
    }

    /* A single-row delete does not need the whole sheet: submit it straight away. */
    var form = document.getElementById('syncForm');
    if (form) { form.submit(); }
    return true;
}
/*
 * Thin progressive enhancement only — the page is fully usable without it.
 *
 * No page structure, data or saving depends on JavaScript:
 *   - filters are a plain GET <form> submit,
 *   - saving is a plain POST of the score inputs,
 *   - bulk actions are a plain POST with one hidden field.
 *
 * What JS adds: select-all, the "N selected" counter, a submit guard, and live
 * total/grade feedback while typing.
 */
(function () {
    'use strict';

    var syncForm   = document.getElementById('syncForm');
    var bulkForm   = document.getElementById('bulkActionForm');
    var selectAll  = document.getElementById('selectAll');
    var counter    = document.getElementById('selectedCount');
    var bulkField  = document.getElementById('selectedResultsField');
    var boxes      = Array.prototype.slice.call(document.querySelectorAll('.record-cb'));

    /* ---- selection ------------------------------------------------ */
    function selectedKeys() {
        return boxes.filter(function (cb) { return cb.checked; })
                    .map(function (cb) { return cb.getAttribute('data-key'); })
                    .filter(Boolean);
    }

    function refreshSelection() {
        var keys = selectedKeys();
        if (counter) { counter.textContent = keys.length; }
        if (bulkField) { bulkField.value = keys.join(','); }   // one field = 1 input var
        if (selectAll) {
            selectAll.checked = keys.length > 0 && keys.length === boxes.length;
            selectAll.indeterminate = keys.length > 0 && keys.length < boxes.length;
        }
    }

    if (selectAll) {
        selectAll.addEventListener('change', function () {
            boxes.forEach(function (cb) { cb.checked = selectAll.checked; });
            refreshSelection();
        });
    }
    boxes.forEach(function (cb) { cb.addEventListener('change', refreshSelection); });
    refreshSelection();

    /* ---- bulk submit guard ---------------------------------------- */
    if (bulkForm) {
        bulkForm.addEventListener('submit', function (e) {
            var act  = (bulkForm.querySelector('select[name="action_type"]') || {}).value || '';
            var keys = selectedKeys();

            if (!act)          { e.preventDefault(); alert('Choose a bulk action first.'); return; }
            if (!keys.length)  { e.preventDefault(); alert('Select at least one learner first.'); return; }

            /* Re-sync the hidden field in case the DOM changed after the last event. */
            if (bulkField) { bulkField.value = keys.join(','); }

            var msg = act === 'delete'
                ? 'DELETE ' + keys.length + ' mark(s)?\n\nThis cannot be undone.'
                : 'Apply "' + act + '" to ' + keys.length + ' mark(s)?';
            if (!window.confirm(msg)) { e.preventDefault(); }
        });
    }

    /* ---- live total + grade --------------------------------------- */
    function gradeOf(total) {
        if (total >= 70) { return 'A'; }
        if (total >= 60) { return 'B'; }
        if (total >= 50) { return 'C'; }
        if (total >= 45) { return 'D'; }
        if (total >= 40) { return 'E'; }
        return 'F';
    }

    if (!syncForm) { return; }

    Array.prototype.forEach.call(syncForm.querySelectorAll('tr.row-item'), function (tr) {
        var inputs = Array.prototype.slice.call(tr.querySelectorAll('.score-input'));
        var totalCell = tr.querySelector('.row-total');
        var gradeCell = tr.querySelector('.row-grade');
        if (!inputs.length) { return; }

        function recalc() {
            var total = 0;
            inputs.forEach(function (inp) {
                var max = parseFloat(inp.getAttribute('max')) || 100;
                var v = parseFloat(inp.value);
                if (isNaN(v)) { v = 0; }
                total += Math.max(0, Math.min(max, v));
            });
            total = Math.round(Math.min(100, total) * 100) / 100;

            if (totalCell) { totalCell.textContent = (total % 1 === 0) ? String(total) : total.toFixed(2); }
            if (gradeCell) { gradeCell.textContent = total > 0 ? gradeOf(total) : '—'; }
        }

        inputs.forEach(function (inp) { inp.addEventListener('input', recalc); });
        recalc();
    });
})();
</script>

<?php render_footer(); ?>
