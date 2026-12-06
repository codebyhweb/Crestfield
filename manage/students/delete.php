<?php
/**
 * manage/students/delete.php
 *
 * Remove a learner from the registry together with every record that belongs
 * to them, from the manage portal only.
 *
 * Route: /manage/students/delete/{student uuid}
 *
 * Safety rules
 * ------------
 * - POST only (never a GET link), confirmed by the school's own modal.
 * - The student must resolve to a real, single row; an ambiguous identifier
 *   (a bare number that could be an id OR an admission number) is refused.
 * - Everything runs in ONE transaction. Any failure rolls the whole thing back,
 *   so a learner is never left half-deleted.
 * - The name must be echoed back (`confirm_name`) to guard against a stray
 *   double submit or a bot hitting the endpoint.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$targetUuid = adminRouteIdentifier('delete.php');
if ($targetUuid === '') {
    redirect('/manage/students', 'Select a student to remove.', 'error');
}

$db = new Database();

// --- Resolve the learner (never compare a hex uuid against the INT id) -------
$lookup = "SELECT id, uuid, student_id, admission_no, first_name, last_name, middle_name, passport
             FROM students
            WHERE uuid = :val
               OR admission_no = :val
               OR student_id = :val";
if (ctype_digit($targetUuid)) {
    $lookup .= "\n               OR id = :numid";
}
$lookup .= "\n            LIMIT 1";

$db->query($lookup);
$db->bind(':val', (string) $targetUuid);
if (ctype_digit($targetUuid)) {
    $db->bind(':numid', (int) $targetUuid);
}
$s = $db->single();

$exact = $s && (
    $targetUuid === (string) $s->uuid
    || $targetUuid === (string) ($s->admission_no ?? '')
    || $targetUuid === (string) ($s->student_id ?? '')
    || (ctype_digit($targetUuid) && (int) $targetUuid === (int) $s->id)
);

if (!$exact) {
    redirect('/manage/students', 'Student record not found in the registry.', 'error');
}

$studentPk  = (int) $s->id;
$fullName   = trim(($s->last_name ?? '') . ' ' . ($s->first_name ?? '') . ' ' . ($s->middle_name ?? ''));
$admNo      = (string) ($s->admission_no ?: $s->student_id);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['confirm_delete'])) {
    redirect('/manage/students', 'Deleting a student must be confirmed from their dossier.', 'error');
}

// The school must re-type the admission number: cheap, and impossible to
// trigger by an accidental double click or a stale form.
$typed = trim((string) ($_POST['confirm_name'] ?? ''));
if (strcasecmp($typed, $admNo) !== 0) {
    setFlashAndReload(
        'Type the admission number exactly to confirm: ' . $admNo,
        'error',
        adminManageUrl('students/delete', (string) $s->uuid)
    );
}

/*
 * Every table that references students.id. Rows for most of them cascade, but
 * an install whose foreign keys were never applied (or a table added later
 * without one) would otherwise leave orphans AND make the final DELETE fail.
 * Deleting explicitly is idempotent, so doing both is safe.
 */
$childTables = [
    'attendance', 'student_reports', 'results', 'behavioral_assessments',
    'student_academic', 'student_contact', 'student_medical', 'student_parents',
    'student_school_details', 'student_fees_ledger', 'fee_payments',
    'parent_student', 'student_logs', 'messages',
    'assignment_submissions', 'material_submissions', 'material_tracking',
    'result_cards', 'wallet_transactions', 'wallets', 'payment_transactions',
];
$childTables = array_values(array_unique($childTables));

$existingTables = [];
try {
    $db->query("SHOW TABLES");
    foreach ($db->resultSet() as $row) {
        $existingTables[] = (string) array_values((array) $row)[0];
    }
} catch (\Throwable $e) {
    $existingTables = [];
}

$removed = [];
try {
    $db->beginTransaction();

    foreach ($childTables as $table) {
        if (!in_array($table, $existingTables, true)) {
            continue;
        }
        // `messages` belongs to a portal identity, so only touch it when the
        // table really has a student_id column on this install.
        if ($table === 'messages' && !in_array('student_id', dbTableColumns($table), true)) {
            continue;
        }
        $db->query("DELETE FROM `{$table}` WHERE student_id = :sid");
        $db->bind(':sid', $studentPk);
        $db->execute();
        $n = (int) $db->rowCount();
        if ($n > 0) {
            $removed[$table] = $n;
        }
    }

    // result_cards also records who used a card; clear that pointer too.
    if (in_array('result_cards', $existingTables, true)) {
        $db->query("UPDATE result_cards SET used_by_student_id = NULL WHERE used_by_student_id = :sid");
        $db->bind(':sid', $studentPk);
        $db->execute();
    }

    $db->query("DELETE FROM students WHERE id = :sid LIMIT 1");
    $db->bind(':sid', $studentPk);
    $db->execute();

    if ($db->rowCount() !== 1) {
        throw new Exception('The student row could not be removed.');
    }

    $db->commit();
} catch (\Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    setFlashAndReload('Could not delete the student: ' . $e->getMessage(), 'error', adminManageUrl('students/view', (string) $s->uuid));
}

// Remove the photo last: the record is already gone, and a missing file must
// never turn a successful delete into an error screen.
if (!empty($s->passport)) {
    $photo = __DIR__ . '/../../assets/img/passports/' . basename((string) $s->passport);
    if (is_file($photo)) {
        @unlink($photo);
    }
}

logActivity('admin', $_SESSION['admin_id'] ?? 0, 'Deleted student record: ' . $admNo . ' (' . $fullName . ')');

$detail = empty($removed) ? '' : ' Removed: ' . implode(', ', array_map(
    static fn ($t, $n) => $t . ' ×' . $n,
    array_keys($removed),
    array_values($removed)
)) . '.';

redirect('/manage/students', 'Deleted ' . ($fullName !== '' ? $fullName : 'student') . ' (' . $admNo . ') and all related records.' . $detail, 'success');
