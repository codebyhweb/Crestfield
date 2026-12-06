<?php
/**
 * Manage → Results → Bulk report card print sheet
 * Canonical path: /manage/results/print-cards/{class uuid}
 * Optional query: ?term=First Term&session=2026/2027
 *
 * WHAT CHANGED AND WHY
 * --------------------
 * This page used to own a COMPLETELY SEPARATE report-card template, so the
 * admin printout looked nothing like the card parents and learners see, and it
 * drifted every time the real template changed. It now renders the parent
 * portal's card (parent/academics/report_card.php) for each learner in the
 * class, so there is exactly ONE report-card design in the codebase.
 *
 * Each card is wrapped in its own .rc-page container with a page break, so a
 * class of 40 still prints 40 clean A4 pages.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Assessment.php';

confirmAdminLogin();

$db = new Database();

adminRouteCanonicalize('print-cards.php', ['uuid']);
$classUuid = adminRouteIdentifier('print-cards.php', ['uuid']);
if ($classUuid === '') {
    redirect('/manage/results', 'Select a class.', 'error');
}

$term    = trim((string) ($_GET['term'] ?? '')) ?: activeTerm();
$session = trim((string) ($_GET['session'] ?? ($_GET['sess'] ?? ''))) ?: activeSession();

$db->query("SELECT c.*, TRIM(CONCAT_WS(' ', st.first_name, st.last_name)) AS teacher_name
            FROM classes c
            LEFT JOIN staff st ON st.id = c.class_teacher_id
            WHERE c.uuid = :uuid LIMIT 1");
$db->bind(':uuid', $classUuid);
$class = $db->single();
if (!$class) {
    redirect('/manage/results', 'Class not found.', 'error');
}
$classId   = (int) $class->id;
$className = trim(($class->class_name ?? '') . ' ' . ($class->arm ?? ''));

/* Same cohort rule the class-reports screen uses. */
$printAll      = ((string) ($_GET['all'] ?? '')) === '1';
$singleStudent = $printAll ? 0 : (int) ($_GET['student'] ?? 0);

if ($singleStudent > 0) {
    /*
     * Single-learner mode, used by the "Print" button on
     * /manage/results/view-report. The learner is fetched directly (the id came
     * from an already-authorised admin page) so a learner temporarily missing
     * from the cohort join can still have a card printed.
     */
    $db->query("SELECT s.id, s.first_name, s.last_name FROM students s WHERE s.id = :sid LIMIT 1");
    $db->bind(':sid', $singleStudent);
    $one = $db->single();
    $students = $one ? [$one] : [];
} else {
    $db->query("SELECT s.id, s.first_name, s.last_name
                FROM students s
                JOIN student_academic sa ON sa.student_id = s.id
                WHERE sa.class_id = :cid
                   OR (sa.current_class = :cname AND (sa.arm = :arm OR :arm = ''))
                ORDER BY s.last_name ASC, s.first_name ASC");
    $db->bind(':cid', $classId);
    $db->bind(':cname', (string) $class->class_name);
    $db->bind(':arm', (string) ($class->arm ?? ''));
    $students = $db->resultSet() ?: [];
}

/* ?auto=1 opens the browser print dialog once the sheet has painted. */
$autoPrint = ((string) ($_GET['auto'] ?? '')) === '1';

$template = __DIR__ . '/../../parent/academics/report_card.php';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Report Cards — <?php echo htmlspecialchars($className); ?></title>
<style>
    @page { size: A4 portrait; margin: 0; }
    html, body { margin: 0; padding: 0; background: #5b626c; }
    .rc-page { page-break-after: always; break-after: page; }
    .rc-page:last-child { page-break-after: auto; break-after: auto; }
    .rc-toolbar {
        font-family: system-ui, sans-serif; max-width: 210mm; margin: 0 auto;
        padding: 14px 18px; display: flex; justify-content: space-between; align-items: center;
        gap: 12px; color: #fff;
    }
    .rc-toolbar a, .rc-toolbar button {
        font-size: 13px; font-weight: 600; padding: 9px 16px; border-radius: 8px;
        text-decoration: none; cursor: pointer; border: 0;
    }
    .rc-toolbar a { background: #fff; color: #012047; }
    .rc-toolbar button { background: #012047; color: #fff; }
    @media print {
        html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; }
        .rc-toolbar { display: none !important; }
        /*
         * ONE LEARNER PER SHEET.
         *
         * Each card is its own full A4 box, so the wrapper must not add chrome
         * or a gap: break strictly after every card, and never let a card be
         * split across two pages.
         */
        .rc-page {
            page-break-after: always !important;
            break-after: page !important;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
            margin: 0 !important;
            padding: 0 !important;
            background: #fff !important;
        }
        .rc-page:last-child {
            page-break-after: auto !important;
            break-after: auto !important;
        }
        .rc-page .no-print { display: none !important; }
        /* The card itself owns the page geometry. */
        .rc-page .report-sheet { margin: 0 !important; box-shadow: none !important; }
    }
</style>
</head>
<body>

<div class="rc-toolbar">
    <div>
        <strong><?php echo htmlspecialchars($className); ?></strong>
        &middot; <?php echo htmlspecialchars($term); ?>
        &middot; <?php echo htmlspecialchars($session); ?>
        &middot; <?php echo count($students); ?> card(s)
    </div>
    <div style="display:flex;gap:8px">
        <a href="<?php echo htmlspecialchars(adminManageUrl('results/class-reports', $classUuid)
            . '?term=' . rawurlencode($term) . '&session=' . rawurlencode($session)); ?>">&larr; Class Reports</a>
        <button type="button" onclick="window.print()">Print / Save PDF</button>
    </div>
</div>

<?php if (empty($students) || !is_file($template)): ?>
    <div class="rc-page">
        <div style="max-width:210mm;margin:24px auto;background:#fff;padding:48px;text-align:center;font-family:system-ui,sans-serif;">
            <h2 style="margin:0 0 8px;">No report cards to print</h2>
            <p style="color:#64748b;margin:0;">
                <?php echo empty($students)
                    ? 'No learners are linked to this class yet.'
                    : 'The report card template could not be located.'; ?>
            </p>
        </div>
    </div>
<?php else: ?>
    <?php foreach ($students as $stu): ?>
        <div class="rc-page">
            <?php
            /*
             * The shared template reads these globals in admin mode: it skips
             * the parent session guard and the result-card paywall, resolves
             * the learner by id, and keeps every calculation/layout identical
             * to the parent portal.
             */
            $GLOBALS['REPORT_CARD_ADMIN'] = true;
            $GLOBALS['ADMIN_STUDENT_ID']  = (int) $stu->id;
            $GLOBALS['ADMIN_TERM']        = $term;
            $GLOBALS['ADMIN_SESSION']     = $session;
            $GLOBALS['ADMIN_CLASS_UUID']  = $classUuid;

            include $template;

            unset($GLOBALS['REPORT_CARD_ADMIN'], $GLOBALS['ADMIN_STUDENT_ID'],
                  $GLOBALS['ADMIN_TERM'], $GLOBALS['ADMIN_SESSION'], $GLOBALS['ADMIN_CLASS_UUID']);
            ?>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

</body>
<?php if ($autoPrint && !empty($students)): ?>
<script>
    // Wait for the report sheet to lay out (fonts/images) before the dialog.
    window.addEventListener('load', function () {
        setTimeout(function () { window.print(); }, 400);
    });
</script>
<?php endif; ?>
</html>
