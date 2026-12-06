<?php
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../includes/split_layout.php';

$activeSess     = getActiveSession();
$currentSession = $activeSess->name ?? getSetting('current_session', date('Y') . '/' . (date('Y') + 1));
$schoolAdmEmail = getSetting('school_admissions_email', getSetting('school_email', 'admissions@hwebschool.com'));
$schoolPhone    = getSetting('school_phone', '+234 800 HWEB SCH');
$heroSub        = getSetting('landing_hero_subtitle', 'Where academic excellence meets character development. Providing a world-class education rooted in strong values, preparing students for global success.');

// Admission mode: 'online' (form open) or 'offline' (instructions + downloadable form)
$admMode         = strtolower(trim((string) getSetting('admission_mode', 'online')));
$admOffline      = ($admMode === 'offline');
$admInstructions = trim((string) getSetting('admission_instructions_text', ''));
$admInstrFile    = trim((string) getSetting('admission_instructions_file', ''));
$admFormFile     = trim((string) getSetting('admission_form_file', ''));

$layoutCfg = [
    'page_title'      => 'Admission Portal',
    'brand_subtitle'  => 'Admissions Office · ' . $currentSession,
    'brand_url'       => '/',
    'hero_title_html' => 'Shaping future<br>leaders through<br>quality learning.',
    'hero_desc'       => $heroSub,
    'eyebrow'         => $admOffline ? 'Admissions information' : 'Start your application',
    'panel_title'     => $admOffline ? 'Admissions are currently offline.' : 'Welcome to the Application Portal.',
    'right_max_width' => 'max-w-[540px]',
    'seo_index'       => true,
    'seo_path'        => '/admission',
    'seo_title'       => 'Admissions – ' . getSetting('school_name', SITE_NAME) . ' | Apply Online',
    'seo_description' => $admOffline
        ? 'Admission information, requirements and downloadable registration form for Nursery, Primary (Basic 1–6), JSS 1–3 and SSS 1–3. Online registration for ' . $currentSession . ' is currently closed.'
        : 'Start your application for Nursery, Primary (Basic 1–6), Junior Secondary (JSS 1–3) or Senior Secondary (SSS 1–3) at ' . getSetting('school_name', SITE_NAME) . ', or check the status of an application you already submitted.',
    'seo_keywords'    => [
        'school admission Abuja',
        'nursery admission Abuja',
        'primary school admission Nigeria',
        'JSS 1 admission Abuja',
        'SS 1 admission Abuja',
        'school admission form ' . $currentSession,
    ],
    'seo_faq'         => [
        ['q' => 'How do I apply for admission?', 'a' => 'Complete the online application form, submit the required details, then use the Check Status page to track the application.'],
        ['q' => 'Which classes are open for admission?', 'a' => 'Nursery and Kindergarten, Primary (Basic 1–6), Junior Secondary (JSS 1–3) and Senior Secondary (SSS 1–3), subject to available spaces.'],
        ['q' => 'What if online admission is closed?', 'a' => 'Follow the published admission instructions, download the registration form, or contact the admissions office directly.'],
    ],
];
$t = render_split_page_start($layoutCfg);
?>

<?php if ($admOffline): ?>
    <?php /* ---------- OFFLINE MODE ---------- */ ?>

    <p class="text-[15px] leading-[1.7] text-[#7a7a7a] mb-6">
        Online registration is not open for <?php echo htmlspecialchars($currentSession, ENT_QUOTES, 'UTF-8'); ?>.
        Please follow the instructions below to apply in person, or download the registration form.
    </p>

    <?php if ($admInstructions !== ''): ?>
    <div class="border border-[#e6e8ec] rounded-xl p-5 mb-6 bg-[#fafbfc]">
        <div class="text-xs font-semibold tracking-wider uppercase text-brand-blue mb-3">
            Admission Instructions
        </div>
        <div class="text-sm text-[#5a6678] leading-relaxed whitespace-pre-line"><?php echo htmlspecialchars($admInstructions, ENT_QUOTES, 'UTF-8'); ?></div>
    </div>
    <?php endif; ?>

    <?php if ($admInstrFile !== '' || $admFormFile !== ''): ?>
    <div class="space-y-3 mb-6">
        <?php if ($admFormFile !== ''): ?>
        <a href="/uploads/settings/<?php echo rawurlencode($admFormFile); ?>" download
           class="flex items-center justify-between gap-3 px-5 py-4 rounded-xl bg-brand-blue hover:bg-brand-blue-dark transition-colors no-underline">
            <span class="flex items-center gap-3">
                <i class="fas fa-file-pdf text-lg" style="color: <?php echo $t['btn_fg']; ?>;"></i>
                <span class="text-[14.5px] font-semibold" style="color: <?php echo $t['btn_fg']; ?>;">Download Registration Form</span>
            </span>
            <i class="fas fa-download text-sm" style="color: <?php echo $t['btn_fg']; ?>;"></i>
        </a>
        <?php endif; ?>

        <?php if ($admInstrFile !== ''): ?>
        <a href="/uploads/settings/<?php echo rawurlencode($admInstrFile); ?>" download
           class="flex items-center justify-between gap-3 px-5 py-4 rounded-xl border-2 border-[#d7dbe2] hover:bg-gray-50 transition-colors no-underline">
            <span class="flex items-center gap-3">
                <i class="fas fa-file-lines text-lg text-brand-blue"></i>
                <span class="text-[14.5px] font-semibold text-brand-blue">Download Prospectus / Instructions</span>
            </span>
            <i class="fas fa-download text-sm text-brand-blue"></i>
        </a>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($admInstrFile === '' && $admFormFile === '' && $admInstructions === ''): ?>
    <div class="border border-[#e6e8ec] rounded-xl p-5 mb-6 bg-[#fafbfc]">
        <p class="text-sm text-[#5a6678] m-0 leading-relaxed">
            Please contact the admissions office for application details and forms.
        </p>
    </div>
    <?php endif; ?>

    <a href="/admission/status"
       class="block text-center py-3.5 rounded-xl border-2 border-[#d7dbe2] text-brand-blue text-[14.5px] font-semibold hover:bg-gray-50 transition-colors">
        I already applied — Check status
    </a>

    <?php if ($admInstructions !== ''): ?>
    <div class="mt-6 p-4 rounded-xl bg-amber-50 border border-amber-200 flex items-start gap-3">
        <i class="fas fa-circle-info text-amber-600 mt-0.5"></i>
        <p class="text-xs text-amber-800 m-0 leading-relaxed">
            Applications submitted before online registration closed are unaffected. Use
            <strong>Check status</strong> to review an existing application.
        </p>
    </div>
    <?php endif; ?>

<?php else: ?>
    <?php /* ---------- ONLINE MODE ---------- */ ?>

    <p class="text-[15px] leading-[1.7] text-[#7a7a7a] mb-7">
        Start a new admission application for your ward, or check the status of an application you have already submitted.
    </p>

    <?php if ($admInstructions !== '' || $admInstrFile !== ''): ?>
    <div class="border border-[#e6e8ec] rounded-xl p-5 mb-6 bg-[#fafbfc]">
        <div class="text-xs font-semibold tracking-wider uppercase text-brand-blue mb-3">
            Admission Information
        </div>
        <?php if ($admInstructions !== ''): ?>
        <div class="text-sm text-[#5a6678] leading-relaxed whitespace-pre-line mb-3"><?php echo htmlspecialchars($admInstructions, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
        <?php if ($admInstrFile !== ''): ?>
        <a href="/uploads/settings/<?php echo rawurlencode($admInstrFile); ?>" download
           class="inline-flex items-center gap-2 text-xs font-semibold text-brand-blue hover:underline no-underline">
            <i class="fas fa-file-lines"></i> Download prospectus / instructions
        </a>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Requirements Box -->
    <div class="border border-[#e6e8ec] rounded-xl p-5 mb-6 bg-[#fafbfc]">
        <div class="text-xs font-semibold tracking-wider uppercase text-brand-blue mb-3.5">
            Before you begin, have ready
        </div>
        <div class="flex flex-col gap-3">
            <div class="flex items-center gap-3 text-sm text-[#5a6678]">
                <span class="text-emerald-600 font-bold shrink-0">✓</span>
                A valid parent/guardian email address &amp; phone number
            </div>
            <div class="flex items-center gap-3 text-sm text-[#5a6678]">
                <span class="text-emerald-600 font-bold shrink-0">✓</span>
                Student birth certificate &amp; previous school report card
            </div>
            <div class="flex items-center gap-3 text-sm text-[#5a6678]">
                <span class="text-emerald-600 font-bold shrink-0">✓</span>
                A recent passport photograph for registration
            </div>
        </div>
    </div>

    <!-- Call to Action Buttons -->
    <a href="/admission/apply"
       class="block text-center py-4 rounded-xl bg-brand-blue hover:bg-brand-blue-dark text-[15px] font-semibold mb-3 transition-colors shadow-sm"
       style="color: <?php echo $t['btn_fg']; ?>;">
        Start new application
    </a>
    <a href="/admission/status"
       class="block text-center py-3.5 rounded-xl border-2 border-[#d7dbe2] text-brand-blue text-[14.5px] font-semibold hover:bg-gray-50 transition-colors">
        I already applied — Check status
    </a>

<?php endif; ?>

<!-- Support Info -->
<p class="text-xs text-[#9aa3b0] text-center mt-6 leading-relaxed">
    <?php echo htmlspecialchars($currentSession, ENT_QUOTES, 'UTF-8'); ?> Admissions &middot; Support:
    <?php echo htmlspecialchars($schoolAdmEmail, ENT_QUOTES, 'UTF-8'); ?> &middot;
    <?php echo htmlspecialchars($schoolPhone, ENT_QUOTES, 'UTF-8'); ?>
    <br>
    <a href="/" class="inline-block mt-2 text-brand-blue font-semibold hover:underline">← Back to school website</a>
</p>

<?php render_split_page_end($layoutCfg); ?>

