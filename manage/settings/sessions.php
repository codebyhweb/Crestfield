<?php
/**
 * Academic Sessions — dedicated management page
 * Canonical path: /manage/settings/sessions
 *
 * Separated out of System Settings so the Academic Cycle tab stays focused on
 * school configuration. Provides a list plus add/edit modals.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();
$backUrl = '/manage/settings/sessions';

/** Re-sync system_settings with whichever session is active. */
function syncActiveSessionToSettings(Database $db, object $active): void
{
    foreach (['current_session' => $active->name, 'current_term' => $active->term] as $key => $value) {
        $db->query("INSERT INTO system_settings (setting_key, setting_value) VALUES (:k, :v)
                    ON DUPLICATE KEY UPDATE setting_value = :v2");
        $db->bind(':k', $key);
        $db->bind(':v', $value);
        $db->bind(':v2', $value);
        $db->execute();
    }
}

/**
 * Count the learners still enrolled under a session name.
 *
 * Promotion is what advances student_academic.current_session; until it runs the
 * cohort still belongs to the old session, so a rollover must not silently
 * orphan them.
 *
 * Graduates are excluded: a learner who finished the school keeps
 * current_class='Graduated' (and status='Alumni') forever, so counting them
 * would block the year from ever being closed.
 */
function enrolledInSession(Database $db, string $name): int
{
    try {
        $db->query("SELECT COUNT(*) AS c
                    FROM student_academic sa
                    LEFT JOIN students s ON s.id = sa.student_id
                    WHERE sa.current_session = :s
                      AND (sa.current_class IS NULL OR sa.current_class <> 'Graduated')
                      AND (s.status IS NULL OR s.status NOT IN ('Alumni', 'Graduated'))");
        $db->bind(':s', $name);
        return (int) ($db->single()->c ?? 0);
    } catch (Throwable $e) {
        return 0;
    }
}

/** Next session name in the 2026/2027 → 2027/2028 shape. */
function nextSessionName(string $name): string
{
    $parts = explode('/', $name);
    if (count($parts) === 2 && is_numeric($parts[0]) && is_numeric($parts[1])) {
        return ((int) $parts[0] + 1) . '/' . ((int) $parts[1] + 1);
    }
    return $name;
}

/** Fetch a single session row by id. */
function findSession(Database $db, int $id): ?object
{
    $db->query("SELECT * FROM academic_sessions WHERE id = :id LIMIT 1");
    $db->bind(':id', $id);
    $row = $db->single();
    return $row ?: null;
}

$terms = ['First Term', 'Second Term', 'Third Term'];

/* =========================================================================
 * POST handlers
 * ====================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ---- Create --------------------------------------------------------
    if ($action === 'create_session') {
        $name  = trim($_POST['name'] ?? '');
        $term  = in_array($_POST['term'] ?? '', $terms, true) ? $_POST['term'] : 'First Term';
        $start = ($_POST['start_date'] ?? '') ?: null;
        $end   = ($_POST['end_date'] ?? '') ?: null;
        // A session without a dash reads as "2026/2027".
        $name = str_replace(' ', '', $name);

        if ($name === '') {
            setFlashAndReload('A session name is required (e.g. 2026/2027).', 'error', $backUrl);
        }
        if (!preg_match('#^\d{4}/\d{4}$#', $name)) {
            setFlashAndReload('Session name must look like 2026/2027.', 'error', $backUrl);
        }
        if ($start && $end && strtotime($end) <= strtotime($start)) {
            setFlashAndReload('The end date must be after the start date.', 'error', $backUrl);
        }

        $db->query("SELECT id FROM academic_sessions WHERE name = :n AND term = :t LIMIT 1");
        $db->bind(':n', $name);
        $db->bind(':t', $term);
        if ($db->single()) {
            setFlashAndReload("{$name} — {$term} already exists.", 'error', $backUrl);
        }

        $db->query("INSERT INTO academic_sessions (uuid, name, term, start_date, end_date, is_active, status)
                    VALUES (:uuid, :name, :term, :start, :end, 0, 'upcoming')");
        $db->bind(':uuid', bin2hex(random_bytes(16)));
        $db->bind(':name', $name);
        $db->bind(':term', $term);
        $db->bind(':start', $start);
        $db->bind(':end', $end);
        $db->execute();

        logActivity('admin', $_SESSION['admin_id'] ?? 0, "Created academic session {$name} — {$term}");
        setFlashAndReload("{$name} — {$term} created.", 'success', $backUrl);
    }

    // ---- Update --------------------------------------------------------
    if ($action === 'update_session') {
        $id = (int) ($_POST['session_id'] ?? 0);
        $existing = findSession($db, $id);
        if (!$existing) {
            setFlashAndReload('That session no longer exists.', 'error', $backUrl);
        }

        $name  = str_replace(' ', '', trim($_POST['name'] ?? ''));
        $term  = in_array($_POST['term'] ?? '', $terms, true) ? $_POST['term'] : $existing->term;
        $start = ($_POST['start_date'] ?? '') ?: null;
        $end   = ($_POST['end_date'] ?? '') ?: null;

        if (!preg_match('#^\d{4}/\d{4}$#', $name)) {
            setFlashAndReload('Session name must look like 2026/2027.', 'error', $backUrl);
        }
        if ($start && $end && strtotime($end) <= strtotime($start)) {
            setFlashAndReload('The end date must be after the start date.', 'error', $backUrl);
        }

        // Reject a duplicate (name, term) other than this row.
        $db->query("SELECT id FROM academic_sessions WHERE name = :n AND term = :t AND id <> :id LIMIT 1");
        $db->bind(':n', $name);
        $db->bind(':t', $term);
        $db->bind(':id', $id);
        if ($db->single()) {
            setFlashAndReload("{$name} — {$term} already exists.", 'error', $backUrl);
        }

        $db->query("UPDATE academic_sessions
                       SET name = :name, term = :term, start_date = :start, end_date = :end
                     WHERE id = :id");
        $db->bind(':name', $name);
        $db->bind(':term', $term);
        $db->bind(':start', $start);
        $db->bind(':end', $end);
        $db->bind(':id', $id);
        $db->execute();

        // Keep the live settings in step when the active row was edited.
        $updated = findSession($db, $id);
        if ($updated && (int) $updated->is_active === 1) {
            syncActiveSessionToSettings($db, $updated);
        }

        logActivity('admin', $_SESSION['admin_id'] ?? 0, "Updated academic session #{$id} to {$name} — {$term}");
        setFlashAndReload("Session updated to {$name} — {$term}.", 'success', $backUrl);
    }

    // ---- Activate ------------------------------------------------------
    if ($action === 'activate_session') {
        $id = (int) ($_POST['session_id'] ?? 0);
        $target = findSession($db, $id);
        if (!$target) {
            setFlashAndReload('That session no longer exists.', 'error', $backUrl);
        }

        $db->beginTransaction();
        try {
            $db->query("UPDATE academic_sessions SET is_active = 0, status = CASE WHEN status = 'active' THEN 'completed' ELSE status END");
            $db->execute();

            $db->query("UPDATE academic_sessions SET is_active = 1, status = 'active' WHERE id = :id");
            $db->bind(':id', $id);
            $db->execute();

            syncActiveSessionToSettings($db, $target);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            error_log('activate session failed: ' . $e->getMessage());
            setFlashAndReload('Could not activate that session.', 'error', $backUrl);
        }

        logActivity('admin', $_SESSION['admin_id'] ?? 0, "Activated academic session {$target->name} — {$target->term}");
        setFlashAndReload("{$target->name} — {$target->term} is now the active session.", 'success', $backUrl);
    }

    /*
     * ---- Delete ---------------------------------------------------------
     *
     * An academic session is a structural record, not a list item. Deleting it
     * would leave every result, report domain and fee structure of that year
     * orphaned with no term to belong to, so deletion is only ever allowed for
     * an EMPTY future term that holds no data and no learners.
     */
    if ($action === 'delete_session') {
        $id = (int) ($_POST['session_id'] ?? 0);
        $target = findSession($db, $id);
        if (!$target) {
            setFlashAndReload('That session no longer exists.', 'error', $backUrl);
        }
        if ((int) $target->is_active === 1) {
            setFlashAndReload('The active session cannot be deleted. Activate another one first.', 'error', $backUrl);
        }
        if (($target->status ?? '') === 'completed') {
            setFlashAndReload(
                "{$target->name} — {$target->term} has already run and is kept for historical records. "
                . 'Completed sessions cannot be deleted.',
                'error',
                $backUrl
            );
        }

        $blockers = [];

        // Learners still attached to this session name.
        $learners = enrolledInSession($db, $target->name);
        if ($learners > 0) { $blockers[] = $learners . ' enrolled learner(s)'; }

        // Any recorded data keyed by the session name.
        foreach (['results' => 'result record(s)', 'student_reports' => 'report card record(s)',
                  'fee_structures' => 'fee structure(s)', 'attendance' => 'attendance record(s)'] as $table => $label) {
            if ($db->hasColumn($table, 'session')) {
                $db->query("SELECT COUNT(*) AS c FROM `{$table}` WHERE session = :s");
                $db->bind(':s', $target->name);
                $n = (int) ($db->single()->c ?? 0);
                if ($n > 0) { $blockers[] = $n . ' ' . $label; }
            }
        }

        if ($blockers) {
            setFlashAndReload(
                "{$target->name} — {$target->term} cannot be deleted — it is still referenced by "
                . implode(', ', $blockers) . '.',
                'error',
                $backUrl
            );
        }

        $db->query("DELETE FROM academic_sessions WHERE id = :id");
        $db->bind(':id', $id);
        $db->execute();

        logActivity('admin', $_SESSION['admin_id'] ?? 0, "Deleted empty academic session {$target->name} — {$target->term}");
        setFlashAndReload("Empty session {$target->name} — {$target->term} deleted.", 'success', $backUrl);
    }

    // ---- Advance to the next term (inside the same session) --------------
    //
    // First Term → Second Term → Third Term all live under ONE session name, so
    // closing a term is just moving the active row forward. After Third Term
    // there is nothing to advance to — that is a session rollover (below).
    if ($action === 'advance_term') {
        $id = (int) ($_POST['session_id'] ?? 0);
        $target = findSession($db, $id);
        if (!$target) {
            setFlashAndReload('That session no longer exists.', 'error', $backUrl);
        }
        if ((int) $target->is_active !== 1) {
            setFlashAndReload('Only the active session can be advanced. Activate it first.', 'error', $backUrl);
        }

        $idx = array_search($target->term, $terms, true);
        if ($idx === false || $idx >= count($terms) - 1) {
            setFlashAndReload(
                ($target->term === 'Third Term')
                    ? 'Third Term is the last term of ' . $target->name . '. Use "End Session" to roll over to the next academic year.'
                    : 'Could not work out the next term.',
                'error',
                $backUrl
            );
        }
        $nextTerm = $terms[$idx + 1];

        $db->beginTransaction();
        try {
            // Mark the term being closed, then open the next one in the same session.
            $db->query("UPDATE academic_sessions SET is_active = 0, status = 'completed' WHERE id = :id");
            $db->bind(':id', $id);
            $db->execute();

            $db->query("SELECT id FROM academic_sessions WHERE name = :n AND term = :t LIMIT 1");
            $db->bind(':n', $target->name);
            $db->bind(':t', $nextTerm);
            $nextRow = $db->single();

            if ($nextRow) {
                $db->query("UPDATE academic_sessions SET is_active = 1, status = 'active' WHERE id = :id");
                $db->bind(':id', (int) $nextRow->id);
                $db->execute();
                $nextId = (int) $nextRow->id;
            } else {
                /*
                 * Every term of the year shares the same academic year start/end,
                 * so the new row inherits them rather than being left dateless.
                 */
                $db->query("INSERT INTO academic_sessions (uuid, name, term, is_active, status, start_date, end_date)
                            VALUES (:uuid, :name, :term, 1, 'active', :start, :end)");
                $db->bind(':uuid', bin2hex(random_bytes(16)));
                $db->bind(':name', $target->name);
                $db->bind(':term', $nextTerm);
                $db->bind(':start', $target->start_date ?? null);
                $db->bind(':end', $target->end_date ?? null);
                $db->execute();
                $nextId = (int) $db->lastInsertId();
            }

            $activated = findSession($db, $nextId);
            if ($activated) { syncActiveSessionToSettings($db, $activated); }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            error_log('advance term failed: ' . $e->getMessage());
            setFlashAndReload('Could not advance to ' . $nextTerm . '.', 'error', $backUrl);
        }

        logActivity('admin', $_SESSION['admin_id'] ?? 0, "Closed {$target->name} {$target->term}; opened {$nextTerm}");
        setFlashAndReload("{$target->term} closed. {$target->name} — {$nextTerm} is now active.", 'success', $backUrl);
    }

    // ---- End the session (only after Third Term) ------------------------
    //
    // This is the ONE place the academic year rolls over. It refuses to run
    // while learners are still enrolled under the closing session, because
    // promotion (not this button) is what moves them into the new year.
    if ($action === 'end_session') {
        $id = (int) ($_POST['session_id'] ?? 0);
        $target = findSession($db, $id);
        if (!$target) {
            setFlashAndReload('That session no longer exists.', 'error', $backUrl);
        }
        if ((int) $target->is_active !== 1) {
            setFlashAndReload('Only the active session can be ended.', 'error', $backUrl);
        }
        if ($target->term !== 'Third Term') {
            setFlashAndReload(
                'A session can only be ended from Third Term. Currently on ' . $target->term . ' — advance the terms first.',
                'error',
                $backUrl
            );
        }

        $stillEnrolled = enrolledInSession($db, $target->name);
        if ($stillEnrolled > 0) {
            setFlashAndReload(
                "{$stillEnrolled} learner(s) are still enrolled under {$target->name}. "
                . 'Run the Promotion Wizard for this cohort first, then end the session.',
                'error',
                '/manage/academics/promotion'
            );
        }

        $newName = trim($_POST['next_name'] ?? '') ?: nextSessionName($target->name);
        if (!preg_match('#^\d{4}/\d{4}$#', $newName)) {
            setFlashAndReload('The new session name must look like ' . nextSessionName($target->name) . '.', 'error', $backUrl);
        }
        if ($newName === $target->name) {
            setFlashAndReload('The new session must have a different name from ' . $target->name . '.', 'error', $backUrl);
        }

        $db->beginTransaction();
        try {
            $db->query("UPDATE academic_sessions SET is_active = 0, status = 'completed' WHERE id = :id");
            $db->bind(':id', $id);
            $db->execute();

            $db->query("SELECT id FROM academic_sessions WHERE name = :n AND term = 'First Term' LIMIT 1");
            $db->bind(':n', $newName);
            $newRow = $db->single();

            if ($newRow) {
                $db->query("UPDATE academic_sessions SET is_active = 1, status = 'active', term = 'First Term' WHERE id = :id");
                $db->bind(':id', (int) $newRow->id);
                $db->execute();
                $newId = (int) $newRow->id;
            } else {
                $db->query("INSERT INTO academic_sessions (uuid, name, term, is_active, status)
                            VALUES (:uuid, :name, 'First Term', 1, 'active')");
                $db->bind(':uuid', bin2hex(random_bytes(16)));
                $db->bind(':name', $newName);
                $db->execute();
                $newId = (int) $db->lastInsertId();
            }

            $activated = findSession($db, $newId);
            if ($activated) { syncActiveSessionToSettings($db, $activated); }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            error_log('end session failed: ' . $e->getMessage());
            setFlashAndReload('Could not roll over to ' . $newName . '.', 'error', $backUrl);
        }

        logActivity('admin', $_SESSION['admin_id'] ?? 0, "Ended session {$target->name}; {$newName} First Term is now active");
        setFlashAndReload("{$target->name} closed. {$newName} — First Term is now the active session.", 'success', $backUrl);
    }

    // ---- Sync from system_settings ------------------------------------
    if ($action === 'sync_sessions') {
        $name = trim(getSetting('current_session', date('Y') . '/' . (date('Y') + 1)));
        $term = in_array(getSetting('current_term', 'First Term'), $terms, true)
            ? getSetting('current_term', 'First Term')
            : 'First Term';

        $db->query("SELECT id FROM academic_sessions WHERE name = :n AND term = :t LIMIT 1");
        $db->bind(':n', $name);
        $db->bind(':t', $term);
        $existing = $db->single();

        $db->beginTransaction();
        try {
            if (!$existing) {
                $db->query("INSERT INTO academic_sessions (uuid, name, term, is_active, status)
                            VALUES (:uuid, :name, :term, 0, 'upcoming')");
                $db->bind(':uuid', bin2hex(random_bytes(16)));
                $db->bind(':name', $name);
                $db->bind(':term', $term);
                $db->execute();
            }
            $db->query("UPDATE academic_sessions SET is_active = 0, status = CASE WHEN status = 'active' THEN 'completed' ELSE status END");
            $db->execute();
            $db->query("UPDATE academic_sessions SET is_active = 1, status = 'active' WHERE name = :n AND term = :t");
            $db->bind(':n', $name);
            $db->bind(':t', $term);
            $db->execute();
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            setFlashAndReload('Could not synchronise from settings.', 'error', $backUrl);
        }

        setFlashAndReload("{$name} — {$term} synchronised from system settings.", 'success', $backUrl);
    }
}

/* =========================================================================
 * Data
 * ====================================================================== */
$db->query("SELECT * FROM academic_sessions ORDER BY name DESC, FIELD(term, 'First Term', 'Second Term', 'Third Term')");
$sessions = $db->resultSet() ?: [];

$activeSessionRow = null;
foreach ($sessions as $s) {
    if ((int) $s->is_active === 1) { $activeSessionRow = $s; break; }
}

$totalSessions = count($sessions);

/*
 * Term progress for the active cycle.
 *
 * One session name runs First → Second → Third Term; the year ends after the
 * third. This strip is what tells an admin "where are we" and "what is next".
 */
$activeTermIdx = 0;
$activeTermNo  = 0;
$isLastTerm    = false;
$enrolledNow   = 0;
$nextSessionNameValue = '';
if ($activeSessionRow) {
    $i = array_search($activeSessionRow->term, $terms, true);
    $activeTermIdx = ($i === false) ? 0 : (int) $i;
    $activeTermNo  = $activeTermIdx + 1;
    $isLastTerm    = $activeTermIdx >= count($terms) - 1;
    $enrolledNow   = enrolledInSession($db, $activeSessionRow->name);
    $nextSessionNameValue = nextSessionName($activeSessionRow->name);
}
render_header('Academic Sessions');
?>

<div class="space-y-6">

    <!-- Header -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h1 class="text-xl md:text-2xl font-bold tracking-tight" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Academic Sessions</h1>
                <p class="text-xs text-slate-500">Create, edit and activate academic cycles. Only one session is active at a time.</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/manage/settings" class="inline-flex items-center gap-1.5 px-3.5 h-11 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all no-underline">
                <i class="fas fa-arrow-left text-xs"></i> System Settings
            </a>
            <button type="button" onclick="openSessionModal('create')"
                    class="inline-flex items-center gap-1.5 px-4 h-11 rounded-xl bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-bold tracking-wider transition-all shadow-sm">
                <i class="fas fa-plus text-[#FDC801]"></i> New Session
            </button>
        </div>
    </div>

    <!-- Current session banner -->
    <div class="bg-white p-5 rounded-15 border border-[#E6E8EC] shadow-sm flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-4">
            <span class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                <i class="fas fa-calendar-check"></i>
            </span>
            <div>
                <p class="text-[10px] font-bold text-slate-400 tracking-wider m-0">Active Session</p>
                <p class="text-sm font-bold text-brand-blue m-0 mt-0.5">
                    <?php echo $activeSessionRow ? htmlspecialchars($activeSessionRow->name . ' — ' . $activeSessionRow->term) : 'None set'; ?>
                </p>
            </div>
        </div>
        <div class="flex items-center gap-3">
            <span class="text-[10px] font-semibold text-slate-400"><?php echo $totalSessions; ?> session<?php echo $totalSessions === 1 ? '' : 's'; ?> on record</span>
            <form method="POST" class="m-0">
                <input type="hidden" name="action" value="sync_sessions">
                <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 text-[10px] font-bold tracking-wider transition-all">
                    <i class="fas fa-rotate text-[10px]"></i> Sync from Settings
                </button>
            </form>
        </div>
    </div>

    <!-- Term progress + end-of-year action -->
    <?php if ($activeSessionRow): ?>
    <div class="bg-white rounded-15 border border-[#E6E8EC] shadow-sm p-5">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <p class="text-[10px] font-bold text-slate-400 tracking-wider m-0">Academic Cycle Progress</p>
                <p class="text-sm font-bold text-brand-blue m-0 mt-1">
                    <?php echo htmlspecialchars($activeSessionRow->name); ?>
                    <span class="text-slate-400 font-medium">· Term <?php echo $activeTermNo; ?> of 3</span>
                </p>
            </div>
            <div class="flex items-center gap-2">
                <?php if (!$isLastTerm): ?>
                    <form method="POST" class="m-0" onsubmit="return confirm('Close <?php echo htmlspecialchars($activeSessionRow->term . ' of ' . $activeSessionRow->name, ENT_QUOTES); ?> and open <?php echo htmlspecialchars($terms[$activeTermIdx + 1], ENT_QUOTES); ?>?');">
                        <input type="hidden" name="action" value="advance_term">
                        <input type="hidden" name="session_id" value="<?php echo (int) $activeSessionRow->id; ?>">
                        <button type="submit" class="inline-flex items-center gap-1.5 px-4 h-10 rounded-xl bg-brand-blue hover:bg-brand-blue/90 text-white text-[11px] font-bold tracking-wider transition-all shadow-sm">
                            <i class="fas fa-forward text-[10px]"></i> Close Term &amp; Open <?php echo htmlspecialchars($terms[$activeTermIdx + 1]); ?>
                        </button>
                    </form>
                <?php else: ?>
                    <button type="button" onclick="openEndSessionModal()"
                            class="inline-flex items-center gap-1.5 px-4 h-10 rounded-xl bg-[#006808] hover:bg-[#006808]/90 text-white text-[11px] font-bold tracking-wider transition-all shadow-sm">
                        <i class="fas fa-flag-checkered text-[10px]"></i> End Session
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Pace strip -->
        <div class="mt-4 flex items-center gap-2">
            <?php foreach ($terms as $ti => $t): ?>
                <?php
                    $done   = $ti < $activeTermIdx;
                    $now    = $ti === $activeTermIdx;
                    $barCol = $done ? '#006808' : ($now ? '#FDC801' : '#E6E8EC');
                    $txtCol = ($done || $now) ? '#012047' : '#9aa3b0';
                ?>
                <div class="flex-1">
                    <div class="h-1.5 rounded-full" style="background:<?php echo $barCol; ?>;"></div>
                    <p class="text-[10px] font-bold tracking-wider m-0 mt-1.5" style="color:<?php echo $txtCol; ?>;">
                        <?php echo htmlspecialchars($t); ?>
                        <?php if ($done): ?><span class="font-medium" style="color:#006808;"> · done</span><?php endif; ?>
                        <?php if ($now): ?><span class="font-medium" style="color:#b58900;"> · current</span><?php endif; ?>
                    </p>
                </div>
            <?php endforeach; ?>
        </div>

        <p class="text-[11px] text-slate-500 m-0 mt-3">
            <?php if (!$isLastTerm): ?>
                Closing <?php echo htmlspecialchars($activeSessionRow->term); ?> opens <strong><?php echo htmlspecialchars($terms[$activeTermIdx + 1]); ?></strong> under the same session (<?php echo htmlspecialchars($activeSessionRow->name); ?>).
            <?php elseif ($enrolledNow > 0): ?>
                <span style="color:#b45309;"><i class="fas fa-triangle-exclamation text-[10px]"></i>
                    <?php echo $enrolledNow; ?> learner(s) are still enrolled under <?php echo htmlspecialchars($activeSessionRow->name); ?>.
                    Promote the cohort first, then end the session.</span>
            <?php else: ?>
                Third Term is closed. Ending the session rolls the school into <strong><?php echo htmlspecialchars($nextSessionNameValue); ?></strong>, starting at First Term.
            <?php endif; ?>
        </p>
    </div>
    <?php endif; ?>

    <!-- Sessions table -->
    <div class="bg-white rounded-15 border border-[#E6E8EC] shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-[13px] border-collapse">
                <thead>
                    <tr class="bg-slate-50/80 border-b border-[#E6E8EC]">
                        <th class="text-left py-3.5 px-5 text-[10px] font-bold text-slate-500 tracking-wider">Session</th>
                        <th class="text-left py-3.5 px-4 text-[10px] font-bold text-slate-500 tracking-wider">Term</th>
                        <th class="text-left py-3.5 px-4 text-[10px] font-bold text-slate-500 tracking-wider">Start</th>
                        <th class="text-left py-3.5 px-4 text-[10px] font-bold text-slate-500 tracking-wider">End</th>
                        <th class="text-left py-3.5 px-4 text-[10px] font-bold text-slate-500 tracking-wider">Status</th>
                        <th class="text-right py-3.5 px-5 text-[10px] font-bold text-slate-500 tracking-wider">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E6E8EC]">
                    <?php if (empty($sessions)): ?>
                        <tr>
                            <td colspan="6" class="py-16 text-center text-slate-400 text-sm">
                                <i class="fas fa-calendar-times text-2xl block mb-3 opacity-30"></i>
                                No academic sessions yet. Create one to get started.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($sessions as $s):
                            $isActive = (int) $s->is_active === 1;
                            $status = $isActive ? 'active' : ($s->status ?: 'upcoming');
                            $badge = $status === 'active'
                                ? 'bg-emerald-100 text-emerald-700'
                                : ($status === 'completed' ? 'bg-slate-100 text-slate-500' : 'bg-blue-100 text-blue-700');
                        ?>
                        <tr class="hover:bg-slate-50/60 transition-colors <?php echo $isActive ? 'bg-emerald-50/30' : ''; ?>">
                            <td class="py-4 px-5">
                                <span class="font-bold text-brand-blue"><?php echo htmlspecialchars($s->name); ?></span>
                                <?php if ($isActive): ?>
                                    <span class="ml-2 px-1.5 py-0.5 bg-emerald-100 text-emerald-700 text-[9px] font-bold rounded">NOW</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-4 px-4 text-slate-600 font-medium"><?php echo htmlspecialchars($s->term); ?></td>
                            <td class="py-4 px-4 text-slate-500"><?php echo $s->start_date ? date('d M Y', strtotime($s->start_date)) : '—'; ?></td>
                            <td class="py-4 px-4 text-slate-500"><?php echo $s->end_date ? date('d M Y', strtotime($s->end_date)) : '—'; ?></td>
                            <td class="py-4 px-4">
                                <span class="px-2.5 py-1 rounded-lg text-[10px] font-bold tracking-wider <?php echo $badge; ?>">
                                    <?php echo ucfirst($status); ?>
                                </span>
                            </td>
                            <td class="py-4 px-5 text-right whitespace-nowrap">
                                <?php if (!$isActive): ?>
                                    <form method="POST" class="inline m-0" onsubmit="return confirm('Activate <?php echo htmlspecialchars($s->name . ' — ' . $s->term, ENT_QUOTES); ?>? The current session will be marked completed.');">
                                        <input type="hidden" name="action" value="activate_session">
                                        <input type="hidden" name="session_id" value="<?php echo (int) $s->id; ?>">
                                        <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-emerald-50 text-emerald-700 rounded-lg text-[10px] font-bold tracking-wider hover:bg-emerald-100 transition-all">
                                            <i class="fas fa-play text-[9px]"></i> Activate
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <button type="button"
                                        onclick='openSessionModal("edit", <?php echo htmlspecialchars(json_encode([
                                            'id' => (int) $s->id,
                                            'name' => $s->name,
                                            'term' => $s->term,
                                            'start_date' => $s->start_date,
                                            'end_date' => $s->end_date,
                                        ]), ENT_QUOTES); ?>)'
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-slate-100 text-slate-600 rounded-lg text-[10px] font-bold tracking-wider hover:bg-slate-200 transition-all">
                                    <i class="fas fa-pen text-[9px]"></i> Edit
                                </button>
                                <?php if (!$isActive): ?>
                                    <form method="POST" class="inline m-0" onsubmit="return confirm('Delete <?php echo htmlspecialchars($s->name . ' — ' . $s->term, ENT_QUOTES); ?>?');">
                                        <input type="hidden" name="action" value="delete_session">
                                        <input type="hidden" name="session_id" value="<?php echo (int) $s->id; ?>">
                                        <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-rose-50 text-rose-600 rounded-lg text-[10px] font-bold tracking-wider hover:bg-rose-100 transition-all">
                                            <i class="fas fa-trash text-[9px]"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add / Edit modal -->
<div id="sessionModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4" style="background:rgba(1,32,71,.55);backdrop-filter:blur(3px);">
    <div class="bg-white w-full max-w-lg rounded-2xl shadow-2xl overflow-hidden" onclick="event.stopPropagation()">
        <form method="POST" id="sessionForm" class="m-0">
            <input type="hidden" name="action" id="modalAction" value="create_session">
            <input type="hidden" name="session_id" id="modalSessionId" value="">

            <div class="px-6 py-5 border-b border-[#E6E8EC] flex items-center justify-between">
                <div>
                    <h3 id="modalTitle" class="text-base font-bold m-0" style="color:var(--brand-blue);font-family:'Marcellus',serif;">New Academic Session</h3>
                    <p id="modalSubtitle" class="text-[11px] text-slate-500 m-0 mt-0.5">Define the academic cycle and its starting term.</p>
                </div>
                <button type="button" onclick="closeSessionModal()" class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center transition-all">
                    <i class="fas fa-times text-xs"></i>
                </button>
            </div>

            <div class="px-6 py-6 space-y-5">
                <div>
                    <label class="block text-[10px] font-bold text-slate-400 tracking-wider mb-1.5">Session Name <span class="text-rose-500">*</span></label>
                    <input type="text" name="name" id="modalName" required placeholder="2026/2027"
                           class="w-full bg-slate-50 border border-[#E6E8EC] rounded-xl px-4 h-11 text-sm text-slate-800 outline-none focus:border-brand-blue transition-all">
                    <p class="text-[10px] text-slate-400 mt-1 font-medium">Format: YYYY/YYYY</p>
                </div>

                <div>
                    <label class="block text-[10px] font-bold text-slate-400 tracking-wider mb-1.5">Term <span class="text-rose-500">*</span></label>
                    <select name="term" id="modalTerm" required
                            class="w-full bg-slate-50 border border-[#E6E8EC] rounded-xl px-4 h-11 text-sm text-slate-800 outline-none focus:border-brand-blue transition-all">
                        <?php foreach ($terms as $t): ?>
                            <option value="<?php echo $t; ?>"><?php echo $t; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 tracking-wider mb-1.5">Start Date</label>
                        <input type="date" name="start_date" id="modalStart"
                               class="w-full bg-slate-50 border border-[#E6E8EC] rounded-xl px-4 h-11 text-sm text-slate-800 outline-none focus:border-brand-blue transition-all">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 tracking-wider mb-1.5">End Date</label>
                        <input type="date" name="end_date" id="modalEnd"
                               class="w-full bg-slate-50 border border-[#E6E8EC] rounded-xl px-4 h-11 text-sm text-slate-800 outline-none focus:border-brand-blue transition-all">
                    </div>
                </div>
            </div>

            <div class="px-6 py-4 bg-slate-50 border-t border-[#E6E8EC] flex justify-end gap-3">
                <button type="button" onclick="closeSessionModal()" class="px-5 h-11 rounded-xl bg-white border border-[#E6E8EC] text-slate-600 text-xs font-semibold hover:bg-slate-50 transition-all">
                    Cancel
                </button>
                <button type="submit" class="px-6 h-11 rounded-xl bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-bold tracking-wider transition-all shadow-sm inline-flex items-center gap-2">
                    <i class="fas fa-check"></i> <span id="modalSubmitLabel">Create Session</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- End session (year rollover) modal -->
<?php if ($activeSessionRow && $isLastTerm): ?>
<div id="endSessionModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4" style="background:rgba(1,32,71,.55);backdrop-filter:blur(3px);">
    <div class="bg-white w-full max-w-lg rounded-2xl shadow-2xl overflow-hidden" onclick="event.stopPropagation()">
        <form method="POST" class="m-0" onsubmit="return confirm('This closes <?php echo htmlspecialchars($activeSessionRow->name, ENT_QUOTES); ?> for good. Continue?');">
            <input type="hidden" name="action" value="end_session">
            <input type="hidden" name="session_id" value="<?php echo (int) $activeSessionRow->id; ?>">

            <div class="px-6 py-5 border-b border-[#E6E8EC] flex items-center justify-between">
                <div>
                    <h3 class="text-base font-bold m-0" style="color:var(--brand-blue);font-family:'Marcellus',serif;">End <?php echo htmlspecialchars($activeSessionRow->name); ?></h3>
                    <p class="text-[11px] text-slate-500 m-0 mt-0.5">Third Term is closed. Open the next academic year.</p>
                </div>
                <button type="button" onclick="closeEndSessionModal()" class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center transition-all">
                    <i class="fas fa-times text-xs"></i>
                </button>
            </div>

            <div class="px-6 py-6 space-y-5">
                <div>
                    <label class="block text-[10px] font-bold text-slate-400 tracking-wider mb-1.5">New Session Name <span class="text-rose-500">*</span></label>
                    <input type="text" name="next_name" required value="<?php echo htmlspecialchars($nextSessionNameValue, ENT_QUOTES); ?>"
                           class="w-full bg-slate-50 border border-[#E6E8EC] rounded-xl px-4 h-11 text-sm text-slate-800 outline-none focus:border-brand-blue transition-all">
                    <p class="text-[10px] text-slate-400 mt-1 font-medium">Starts at First Term. Format: YYYY/YYYY</p>
                </div>

                <div class="rounded-xl px-4 py-3" style="background:#fffbeb;border:1px solid #fde68a;">
                    <p class="text-[11px] m-0" style="color:#92400e;">
                        Ending a session does <strong>not</strong> move learners into the new class.
                        Run the <a href="/manage/academics/promotion" class="underline font-semibold">Promotion Wizard</a>
                        before this so every cohort lands in its next class.
                    </p>
                </div>
            </div>

            <div class="px-6 py-4 bg-slate-50 border-t border-[#E6E8EC] flex justify-end gap-3">
                <button type="button" onclick="closeEndSessionModal()" class="px-5 h-11 rounded-xl bg-white border border-[#E6E8EC] text-slate-600 text-xs font-semibold hover:bg-slate-50 transition-all">
                    Cancel
                </button>
                <button type="submit" class="px-6 h-11 rounded-xl bg-[#006808] hover:bg-[#006808]/90 text-white text-xs font-bold tracking-wider transition-all shadow-sm inline-flex items-center gap-2">
                    <i class="fas fa-flag-checkered"></i> End Session &amp; Start New Year
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
    const sessionModal = document.getElementById('sessionModal');

    const endSessionModal = document.getElementById('endSessionModal');
    function openEndSessionModal() {
        if (!endSessionModal) return;
        endSessionModal.classList.remove('hidden');
        endSessionModal.classList.add('flex');
    }
    function closeEndSessionModal() {
        if (!endSessionModal) return;
        endSessionModal.classList.add('hidden');
        endSessionModal.classList.remove('flex');
    }
    if (endSessionModal) {
        endSessionModal.addEventListener('click', function (e) {
            if (e.target === endSessionModal) closeEndSessionModal();
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !endSessionModal.classList.contains('hidden')) closeEndSessionModal();
        });
    }

    function openSessionModal(mode, data) {
        const isEdit = mode === 'edit';
        document.getElementById('modalAction').value = isEdit ? 'update_session' : 'create_session';
        document.getElementById('modalTitle').textContent = isEdit ? 'Edit Academic Session' : 'New Academic Session';
        document.getElementById('modalSubtitle').textContent = isEdit
            ? 'Update the cycle name, term or date range.'
            : 'Define the academic cycle and its starting term.';
        document.getElementById('modalSubmitLabel').textContent = isEdit ? 'Save Changes' : 'Create Session';
        document.getElementById('sessionForm').reset();

        if (isEdit && data) {
            document.getElementById('modalSessionId').value = data.id || '';
            document.getElementById('modalName').value = data.name || '';
            document.getElementById('modalTerm').value = data.term || 'First Term';
            document.getElementById('modalStart').value = data.start_date || '';
            document.getElementById('modalEnd').value = data.end_date || '';
        } else {
            document.getElementById('modalSessionId').value = '';
        }

        sessionModal.classList.remove('hidden');
        sessionModal.classList.add('flex');
        document.getElementById('modalName').focus();
    }

    function closeSessionModal() {
        sessionModal.classList.add('hidden');
        sessionModal.classList.remove('flex');
    }

    sessionModal.addEventListener('click', function (e) {
        if (e.target === sessionModal) closeSessionModal();
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !sessionModal.classList.contains('hidden')) closeSessionModal();
    });
</script>

<?php render_footer(); ?>
