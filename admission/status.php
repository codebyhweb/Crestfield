<?php
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../includes/split_layout.php';

$application = null;
$searched = false;
$lookupNo = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['check_status'])) {
    $app_no = trim($_POST['application_no'] ?? '');
    if ($app_no === '') {
        setFlashAndReload('Please enter your application number.', 'error', '/admission/status');
    }
    $found = checkAdmissionStatus($app_no);
    if (!$found) {
        setFlashAndReload('No matching application record was found. Please check your application number.', 'error', '/admission/status', $_POST);
    }
    setFlashAndReload('Application record retrieved.', 'success', '/admission/status?application_no=' . urlencode($app_no));
}

if (isset($_GET['application_no']) && trim((string) $_GET['application_no']) !== '') {
    $lookupNo = trim((string) $_GET['application_no']);
    $searched = true;
    $application = checkAdmissionStatus($lookupNo);
    if (!$application) {
        setFlashAndReload('No matching application record was found.', 'error', '/admission/status', ['application_no' => $lookupNo]);
    }
}

$layoutCfg = [
    'page_title'      => 'Admission Status',
    'brand_subtitle'  => 'Admissions Office',
    'brand_url'       => '/admission/',
    'hero_title_html' => 'Track your<br>application.',
    'hero_desc'       => 'Enter your application number to check your current admission review status.',
    'eyebrow'         => 'Status Check',
    'panel_title'     => 'Admission Status',
    'right_max_width' => 'max-w-[500px]',
];
$t = render_split_page_start($layoutCfg);
?>

<form method="POST" class="space-y-4">
    <div>
        <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">Application Number <span class="text-red-500">*</span></label>
        <input type="text" name="application_no" placeholder="e.g. APP/26/0001" required
               value="<?php echo htmlspecialchars($lookupNo !== '' ? $lookupNo : ($_POST['application_no'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
               class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[15px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
    </div>

    <button type="submit" name="check_status"
            class="block w-full text-center py-3.5 rounded-xl bg-brand-blue hover:bg-brand-blue-dark text-[15px] font-semibold transition-colors shadow-sm"
            style="color: <?php echo $t['btn_fg']; ?>;">
        Check Status →
    </button>
</form>

<?php if ($searched && $application):
    $badgeMap = [
        'Pending'    => 'bg-amber-100 text-amber-800 border-amber-200',
        'Approved'   => 'bg-emerald-100 text-emerald-800 border-emerald-200',
        'Rejected'   => 'bg-red-100 text-red-800 border-red-200',
        'Waitlisted' => 'bg-blue-100 text-blue-800 border-blue-200',
    ];
    $badgeCls = $badgeMap[$application->status] ?? $badgeMap['Pending'];
?>
<div class="mt-6">
    <div class="rounded-xl border border-[#d7dbe2] bg-[#f8f9fb] p-5 space-y-4">
        <div class="flex items-center justify-between gap-2 pb-3 border-b border-[#e6e8ec]">
            <div>
                <div class="text-xs uppercase tracking-wider text-[#7a7a7a]">Application No.</div>
                <div class="font-semibold text-brand-blue"><?php echo htmlspecialchars($application->application_no, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <span class="px-3 py-1 rounded-full text-xs font-semibold border <?php echo $badgeCls; ?>">
                <?php echo htmlspecialchars($application->status, ENT_QUOTES, 'UTF-8'); ?>
            </span>
        </div>

        <div class="grid grid-cols-2 gap-3 text-sm">
            <div>
                <div class="text-[11px] uppercase tracking-wider text-[#7a7a7a]">Student</div>
                <div class="font-medium text-brand-blue"><?php echo htmlspecialchars($application->last_name . ' ' . $application->first_name, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <div>
                <div class="text-[11px] uppercase tracking-wider text-[#7a7a7a]">Intended Class</div>
                <div class="font-medium text-brand-blue"><?php echo htmlspecialchars($application->intended_class, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <div>
                <div class="text-[11px] uppercase tracking-wider text-[#7a7a7a]">Parent / Guardian</div>
                <div class="font-medium text-brand-blue"><?php echo htmlspecialchars($application->parent_name, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
            <div>
                <div class="text-[11px] uppercase tracking-wider text-[#7a7a7a]">Submitted</div>
                <div class="font-medium text-brand-blue"><?php echo date('d M, Y', strtotime($application->created_at)); ?></div>
            </div>
        </div>

        <?php if (!empty($application->remarks)): ?>
        <div class="pt-3 border-t border-[#e6e8ec] text-xs text-[#5a6678]">
            <strong>Remarks:</strong> <?php echo nl2br(htmlspecialchars($application->remarks, ENT_QUOTES, 'UTF-8')); ?>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<p class="text-[13.5px] text-[#7a7a7a] text-center mt-5">
    Not yet applied? <a href="/admission/apply" class="text-brand-blue font-semibold hover:underline">Start application</a>
    &nbsp;·&nbsp; <a href="/" class="text-[#5a6678] hover:text-brand-blue hover:underline">Back to home</a>
</p>

<?php render_split_page_end($layoutCfg); ?>
