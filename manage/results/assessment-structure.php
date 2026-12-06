<?php
/**
 * Manage → Results → Assessment Structure
 *
 * Route: /manage/results/assessment-structure
 *        (generic /manage/<module>/<action> fallback — no router edit needed)
 *
 * EVERY CLASS has its own scoring shape. There is no shared "level" or
 * "category" anymore: Primary 1 may run 2 tests + 1 exam while Primary 5 runs
 * 3 tests + 2 exams, each totalling 100.
 *
 * The class teacher can also edit the structure for the classes they own
 * (see staff/results/assessment-structure.php) — both screens share
 * includes/assessment_structure_ui.php so they cannot drift apart.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Assessment.php';
require_once __DIR__ . '/../layout.php';

/*
 * NOTE: includes/assessment_structure_ui.php is NOT required here.
 *
 * It is a *render* partial, not a class library: it prints the table, one
 * modal per class and the JS. Loading it up here executed it before
 * $asRows existed, which printed the "No classes have been created yet"
 * empty state above the page layout, and made the later include a no-op.
 * It is required exactly once, further down, next to render_footer().
 */

confirmAdminLogin();

$db = new Database();

$asError  = '';
$asOpenId = 0;
$asReopen = [];

// ---------------------------------------------------------------- POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['class_id'])) {
    $classId   = (int) $_POST['class_id'];
    $testCount = (int) ($_POST['test_count'] ?? 0);
    $examCount = (int) ($_POST['exam_count'] ?? 1);

    $testMax = [];
    for ($i = 0; $i < $testCount; $i++) { $testMax[] = (float) ($_POST['test_max'][$i] ?? 0); }
    $examMax = [];
    for ($i = 0; $i < $examCount; $i++) { $examMax[] = (float) ($_POST['exam_max'][$i] ?? 0); }

    [$ok, $err] = AssessmentScheme::saveClass(
        $classId,
        [
            'test_count'        => $testCount,
            'exam_count'        => $examCount,
            'test_max'          => $testMax,
            'exam_max'          => $examMax,
            'pass_mark'         => $_POST['pass_mark'] ?? 40,
            'free_result_check' => isset($_POST['free_result_check']),
        ],
        $db,
        ['actor' => 'admin:' . (int) ($_SESSION['admin_id'] ?? 0)]
    );

    if ($ok) {
        $name = '';
        try {
            $stmt = $db->pdo()->prepare("SELECT class_name FROM `classes` WHERE id = ? LIMIT 1");
            $stmt->execute([$classId]);
            $name = (string) ($stmt->fetchColumn() ?: '');
        } catch (Throwable $e) { $name = ''; }

        logActivity('admin', (int) ($_SESSION['admin_id'] ?? 0), 'Updated assessment structure for class #' . $classId);
        setFlashAndReload('Assessment structure saved for ' . ($name !== '' ? $name : 'class #' . $classId) . '.', 'success', '/manage/results/assessment-structure');
    }

    // Failed: reopen that class's modal with exactly what was typed.
    $asError  = $err;
    $asOpenId = $classId;
    $asReopen = [
        'test_count'        => $testCount,
        'exam_count'        => $examCount,
        'test_max'          => $testMax,
        'exam_max'          => $examMax,
        'pass_mark'         => (float) ($_POST['pass_mark'] ?? 40),
        'free_result_check' => isset($_POST['free_result_check']),
    ];
}

$asRows     = AssessmentScheme::allClasses($db);
$asPostUrl  = '/manage/results/assessment-structure';
$asEmptyMsg = 'No classes have been created yet.';

/*
 * Tiled cards (4-up on wide screens) instead of the dense table. An admin
 * scans all 14 classes at once, so the cards tile rather than stack.
 */
$asLayout = 'cards-grid';

render_header('Assessment Structure');
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Assessment Structure</h2>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">How each class is scored &mdash; number of tests, exams and their marks.</p>
        </div>
    </div>
    <div class="flex items-center gap-2">
        <span class="pill pill-info"><?php echo count($asRows); ?> class<?php echo count($asRows) === 1 ? '' : 'es'; ?></span>
        <a href="/manage/results" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm no-underline">
            <i class="fas fa-arrow-left text-xs"></i> Results
        </a>
    </div>
</div>

<?php if ($asError !== '' && $asOpenId === 0): ?>
    <div class="mb-5 px-4 py-3 rounded-xl text-[13px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">
        <?php echo htmlspecialchars($asError, ENT_QUOTES, 'UTF-8'); ?>
    </div>
<?php endif; ?>

<?php
/*
 * The only include of the shared renderer: $asRows / $asPostUrl / $asOpenId /
 * $asReopen / $asError / $asEmptyMsg are all defined by now.
 */
require __DIR__ . '/../../includes/assessment_structure_ui.php';
?>

<?php render_footer(); ?>
