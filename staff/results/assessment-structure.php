<?php
/**
 * Staff → Results → Assessment Structure
 *
 * Route: /staff/results/assessment-structure
 *
 * The CLASS TEACHER can set the scoring shape for the classes they own — the
 * same screen the admin sees in Manage → Results → Assessment Structure, but
 * scoped to their own classes only.
 *
 * Ownership is `classes.class_teacher_id` (the authority the rest of the staff
 * portal already uses for attendance). A teacher who is not a class teacher of
 * any class sees an explanation, never another class's settings.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Assessment.php';
require_once __DIR__ . '/../layout.php';

/*
 * NOTE: includes/assessment_structure_ui.php is NOT required here.
 *
 * It is a render partial (table + one modal per class + JS), not a library.
 * Loading it at the top executed it before $asRows existed, printing the
 * "No classes" empty state above the page layout and making the real
 * include further down a no-op. It is required once, at the render point.
 */

confirmStaffLogin();

$db       = new Database();
$staffId  = (int) $_SESSION['staff_id'];
$staffName = trim((string) ($_SESSION['staff_name'] ?? 'Teacher'));

/* Classes this teacher is the class teacher of. */
$myClasses = [];
try {
    $stmt = $db->pdo()->prepare("
        SELECT id, class_name, arm, section,
               test_count, exam_count, test_max, exam_max,
               pass_mark, free_result_check, assessment_set_by, assessment_set_at
        FROM `classes`
        WHERE class_teacher_id = ?
        ORDER BY id ASC");
    $stmt->execute([$staffId]);
    $myClasses = $stmt->fetchAll(PDO::FETCH_OBJ) ?: [];
} catch (Throwable $e) {
    $myClasses = [];
}

$myIds = array_map(static fn($c) => (int) $c->id, $myClasses);

$asError  = '';
$asOpenId = 0;
$asReopen = [];

// ---------------------------------------------------------------- POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['class_id'])) {
    $classId   = (int) $_POST['class_id'];

    // Refuse a class this teacher does not own — never trust the form field.
    if (!in_array($classId, $myIds, true)) {
        $_SESSION['flash_msg']  = 'You can only change the structure for your own class.';
        $_SESSION['flash_type'] = 'error';
        header('Location: /staff/results/assessment-structure');
        exit();
    }

    $testCount = (int) ($_POST['test_count'] ?? 0);
    $examCount = (int) ($_POST['exam_count'] ?? 1);

    $testMax = [];
    for ($i = 0; $i < $testCount; $i++) { $testMax[] = (float) ($_POST['test_max'][$i] ?? 0); }
    $examMax = [];
    for ($i = 0; $i < $examCount; $i++) { $examMax[] = (float) ($_POST['exam_max'][$i] ?? 0); }

    /*
     * Result viewing is PAID when the school switches it on, so a teacher can
     * never grant free access. The staff form does not post `free_result_check`,
     * so preserve whatever the ADMIN set rather than reading the (absent) field
     * — this makes the control admin-only in practice.
     */
    $currentFree = 0;
    foreach ($myClasses as $mc) {
        if ((int) $mc->id === $classId) { $currentFree = (int) ($mc->free_result_check ?? 0); break; }
    }

    [$ok, $err] = AssessmentScheme::saveClass(
        $classId,
        [
            'test_count'        => $testCount,
            'exam_count'        => $examCount,
            'test_max'          => $testMax,
            'exam_max'          => $examMax,
            'pass_mark'         => $_POST['pass_mark'] ?? 40,
            'free_result_check' => $currentFree === 1,
        ],
        $db,
        ['actor' => 'staff:' . $staffId]
    );

    if ($ok) {
        logActivity('staff', $staffId, 'Updated assessment structure for class #' . $classId);
        $_SESSION['flash_msg']  = 'Assessment structure saved.';
        $_SESSION['flash_type'] = 'success';
        header('Location: /staff/results/assessment-structure');
        exit();
    }

    $asError  = $err;
    $asOpenId = $classId;
    $asReopen = [
        'test_count'        => $testCount,
        'exam_count'        => $examCount,
        'test_max'          => $testMax,
        'exam_max'          => $examMax,
        'pass_mark'         => (float) ($_POST['pass_mark'] ?? 40),
        'free_result_check' => $currentFree === 1,
    ];
}

/* Build the rows array the shared partial expects (class_id => scheme). */
$asRows = [];
foreach ($myClasses as $c) {
    $scheme = AssessmentScheme::forClass($c, $db);
    $scheme['label']   = trim($c->class_name . ' ' . trim((string) ($c->arm ?? '')));
    $scheme['section'] = (string) ($c->section ?? '');
    $scheme['set_by']  = (string) ($c->assessment_set_by ?? '');
    $scheme['set_at']  = (string) ($c->assessment_set_at ?? '');
    $asRows[(int) $c->id] = $scheme;
}

$asPostUrl  = '/staff/results/assessment-structure';
$asEmptyMsg = 'You are not a class teacher yet, so there is no score structure to set. '
            . 'Ask the school office to make you the class teacher of your class.';

/*
 * Free result access is an ADMIN-only decision. The staff portal shows no
 * "View results free" control at all — when result payment is enabled every
 * learner must buy a scratch card, and a class teacher cannot exempt anyone.
 */
$asShowFree = false;

/*
 * Card list instead of the admin's dense table: a teacher only owns a few
 * classes, and the card reads far better on a phone. The admin page keeps
 * the table (it has to scan all 14 classes at once).
 */
$asLayout = 'cards';

/*
 * Success feedback is NOT rendered inline here.
 *
 * This page used to pull flash_msg out of the session and print its own
 * coloured banner above the page. Every portal layout already calls
 * displayFlash(), which renders the same message as the top-right toast —
 * so the inline copy was a duplicate, styled differently, in the wrong
 * place. Leaving the value in the session lets the theme toast render it.
 */

render_header('Assessment Structure');
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Assessment Structure</h2>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">Set how your class is scored &mdash; number of tests, exams and their marks.</p>
        </div>
    </div>
    <a href="/staff/results" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm no-underline">
        <i class="fas fa-arrow-left text-xs"></i> Results
    </a>
</div>

<?php if ($asError !== '' && $asOpenId === 0): ?>
    <div class="mb-5 px-4 py-3 rounded-xl text-[13px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">
        <?php echo htmlspecialchars($asError, ENT_QUOTES, 'UTF-8'); ?>
    </div>
<?php endif; ?>

<?php
/* Single include of the shared renderer, now that every variable it needs
   ($asRows, $asPostUrl, $asOpenId, $asReopen, $asError, $asEmptyMsg) exists. */
require __DIR__ . '/../../includes/assessment_structure_ui.php';
?>

<?php render_footer(); ?>
