<?php
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../includes/split_layout.php';

$db = new Database();

// Admission mode guard: when the school runs admissions offline, the online
// application form must not accept or render submissions.
$admMode    = strtolower(trim((string) getSetting('admission_mode', 'online')));
$admOffline = ($admMode === 'offline');

if ($admOffline) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        setFlashAndReload(
            'Online registration is currently closed. Please follow the instructions on the admission page.',
            'error'
        );
    }
    header('Location: /admission');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_application'])) {
    $first_name          = trim($_POST['first_name'] ?? '');
    $last_name           = trim($_POST['last_name'] ?? '');
    $dob                 = $_POST['date_of_birth'] ?? '';
    $gender              = $_POST['gender'] ?? '';
    $intended_class      = $_POST['intended_class'] ?? '';
    $previous_school     = trim($_POST['previous_school'] ?? '');
    $parent_name         = trim($_POST['parent_name'] ?? '');
    $parent_email        = trim($_POST['parent_email'] ?? '');
    $parent_phone        = trim($_POST['parent_phone'] ?? '');
    $parent_relationship = $_POST['parent_relationship'] ?? 'Parent / Guardian';
    $address             = trim($_POST['address'] ?? '');

    if (empty($first_name) || empty($last_name) || empty($dob) || empty($gender) || empty($intended_class) || empty($parent_name) || empty($parent_email) || empty($parent_phone)) {
        setFlashAndReload("Please fill in all required fields.", "error", null, $_POST);
    } elseif (!filter_var($parent_email, FILTER_VALIDATE_EMAIL)) {
        setFlashAndReload("Please enter a valid email address.", "error", null, $_POST);
    } else {
        $app_no = generateApplicationNo();
        $uuid   = bin2hex(random_bytes(16));

        $db->query("INSERT INTO admissions (uuid, application_no, first_name, last_name, date_of_birth, gender, intended_class, previous_school, parent_name, parent_email, parent_phone, parent_relationship, address)
                    VALUES (:uuid, :app, :fn, :ln, :dob, :gender, :cls, :prev, :pn, :pe, :pp, :pr, :addr)");
        $db->bind(':uuid', $uuid);
        $db->bind(':app', $app_no);
        $db->bind(':fn', $first_name);
        $db->bind(':ln', $last_name);
        $db->bind(':dob', $dob);
        $db->bind(':gender', $gender);
        $db->bind(':cls', $intended_class);
        $db->bind(':prev', $previous_school);
        $db->bind(':pn', $parent_name);
        $db->bind(':pe', $parent_email);
        $db->bind(':pp', $parent_phone);
        $db->bind(':pr', $parent_relationship);
        $db->bind(':addr', $address);

        if ($db->execute()) {
            setFlashAndReload(
                "Application submitted! Your application number is: <strong>" . htmlspecialchars($app_no, ENT_QUOTES, 'UTF-8') . "</strong>",
                "success"
            );
        } else {
            setFlashAndReload("An error occurred while submitting your application. Please try again.", "error", null, $_POST);
        }
    }
}

$activeSess     = getActiveSession();
$currentSession = $activeSess->name ?? getSetting('current_session', date('Y') . '/' . (date('Y') + 1));
$currentTerm    = $activeSess->term ?? getSetting('current_term', 'First Term');
$announceText   = getSetting('landing_announcement_text', 'Academic Session Enrolment is Ongoing');
$endTs = (!empty($activeSess->end_date) && strtotime($activeSess->end_date) > time())
    ? strtotime($activeSess->end_date . ' 23:59:59')
    : 0;

$admissionClasses = getFilteredClasses('', 'FIELD(section, "Primary", "Junior Secondary", "Senior Secondary"), class_name ASC');
$seenClassNames = [];
foreach ($admissionClasses as $ac) {
    if (!in_array($ac->class_name, $seenClassNames, true)) {
        $seenClassNames[] = $ac->class_name;
    }
}

$layoutCfg = [
    'page_title'       => 'Online Application',
    'brand_subtitle'   => 'Admissions Office',
    'brand_url'        => '/admission',
    'hero_title_html'  => 'Begin your<br>application.',
    'hero_desc'        => 'Enter student and guardian details below to submit an admission application for ' . $currentSession . '.',
    'eyebrow'          => 'Apply',
    'panel_title'      => 'Start Application',
    'right_max_width'  => 'max-w-[600px]',
    'enable_tomselect' => true,
];
$t = render_split_page_start($layoutCfg);
?>

<!-- ─── Marquee Programme Updates ──────────────────── -->
<div class="mb-5">
    <div style="background:#f8f9fb; border:1px solid #e6e8ec; border-radius:10px 10px 0 0; font-size:12px; color:#5a6678; display:flex; align-items:center; padding:0; overflow:hidden;">
        <div style="flex:1; overflow:hidden; padding:8px 0; width:0; min-width:0;">
            <div class="marquee-track" style="white-space:nowrap; display:inline-block; will-change:transform;">
                <span><span style="color:<?php echo $t['primary']; ?>;font-weight:700;">●</span> <?php echo htmlspecialchars($announceText . ' (' . $currentSession . ')', ENT_QUOTES, 'UTF-8'); ?> — Primary, JSS 1–3 &amp; SS 1–3</span>
                <span style="margin-left:40px;"><span style="color:<?php echo $t['primary']; ?>;font-weight:700;">●</span> <?php echo htmlspecialchars($announceText . ' (' . $currentSession . ')', ENT_QUOTES, 'UTF-8'); ?> — Primary, JSS 1–3 &amp; SS 1–3</span>
            </div>
        </div>
    </div>
    <div style="display:flex; align-items:center; justify-content:space-between; padding:6px 12px; font-size:11px; color:#5a6678; border:1px solid #e6e8ec; border-top:0; border-radius:0 0 10px 10px; background:#fff;">
        <span>Intake: <strong><?php echo htmlspecialchars($currentSession . ' · ' . $currentTerm, ENT_QUOTES, 'UTF-8'); ?></strong></span>
        <?php if ($endTs > 0): ?>
            <span id="countdownDisplay" style="font-weight:700; font-size:12.5px; color:<?php echo $t['accent']; ?>; font-variant-numeric:tabular-nums;"></span>
        <?php else: ?>
            <span style="font-weight:700; font-size:12px; color:<?php echo $t['primary']; ?>;">OPEN FOR ENROLMENT</span>
        <?php endif; ?>
    </div>
</div>

<?php if ($endTs > 0): ?>
<script>
(function() {
    var target = <?php echo (int)$endTs; ?>;
    var el = document.getElementById('countdownDisplay');
    if (!target || !el) return;
    function updateCountdown() {
        var diff = Math.max(0, target - Math.floor(Date.now() / 1000));
        if (diff <= 0) { el.textContent = 'OPEN'; return; }
        var days = Math.floor(diff / 86400);
        var hours = Math.floor((diff % 86400) / 3600);
        var mins = Math.floor((diff % 3600) / 60);
        var secs = diff % 60;
        var out = days > 0 ? days + 'd ' : '';
        out += String(hours).padStart(2, '0') + 'h ' + String(mins).padStart(2, '0') + 'm ' + String(secs).padStart(2, '0') + 's';
        el.textContent = out;
        setTimeout(updateCountdown, 1000);
    }
    updateCountdown();
})();
</script>
<?php endif; ?>

<form method="POST" class="space-y-4">
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
            <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">First Name <span class="text-red-500">*</span></label>
            <input type="text" name="first_name" placeholder="Student first name" required value="<?php echo htmlspecialchars($_POST['first_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                   class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[15px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
        </div>
        <div>
            <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">Last Name <span class="text-red-500">*</span></label>
            <input type="text" name="last_name" placeholder="Student last name" required value="<?php echo htmlspecialchars($_POST['last_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                   class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[15px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div>
            <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">Date of Birth <span class="text-red-500">*</span></label>
            <input type="date" name="date_of_birth" required value="<?php echo htmlspecialchars($_POST['date_of_birth'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                   class="w-full px-4 py-3 border border-[#d7dbe2] rounded-[9px] text-[15px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
        </div>
        <div>
            <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">Gender <span class="text-red-500">*</span></label>
            <select name="gender" required class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[15px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
                <option value="">— Select —</option>
                <option value="Male" <?php echo ($_POST['gender'] ?? '') === 'Male' ? 'selected' : ''; ?>>Male</option>
                <option value="Female" <?php echo ($_POST['gender'] ?? '') === 'Female' ? 'selected' : ''; ?>>Female</option>
            </select>
        </div>
        <div>
            <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">Intended Class <span class="text-red-500">*</span></label>
            <select name="intended_class" id="intended_class" required class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[15px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
                <option value="">— Select —</option>
                <?php foreach ($seenClassNames as $className): ?>
                    <option value="<?php echo htmlspecialchars($className, ENT_QUOTES, 'UTF-8'); ?>" <?php echo ($_POST['intended_class'] ?? '') === $className ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($className, ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div>
        <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">Previous School (Optional)</label>
        <input type="text" name="previous_school" placeholder="Name of previous school attended" value="<?php echo htmlspecialchars($_POST['previous_school'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
               class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[15px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
    </div>

    <div class="pt-2 border-t border-[#eef0f3]">
        <div class="text-[11px] font-semibold tracking-[0.12em] uppercase text-brand-darkgold mb-3">Parent / Guardian Details</div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">Parent / Guardian Name <span class="text-red-500">*</span></label>
                <input type="text" name="parent_name" placeholder="Full name" required value="<?php echo htmlspecialchars($_POST['parent_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                       class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[15px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
            </div>
            <div>
                <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">Relationship <span class="text-red-500">*</span></label>
                <select name="parent_relationship" required class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[15px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
                    <option value="Parent / Guardian" <?php echo ($_POST['parent_relationship'] ?? 'Parent / Guardian') === 'Parent / Guardian' ? 'selected' : ''; ?>>Parent / Guardian</option>
                    <option value="Guardian" <?php echo ($_POST['parent_relationship'] ?? '') === 'Guardian' ? 'selected' : ''; ?>>Guardian</option>
                    <option value="Sponsor" <?php echo ($_POST['parent_relationship'] ?? '') === 'Sponsor' ? 'selected' : ''; ?>>Sponsor</option>
                    <option value="Other" <?php echo ($_POST['parent_relationship'] ?? '') === 'Other' ? 'selected' : ''; ?>>Other</option>
                </select>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
            <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">Email <span class="text-red-500">*</span></label>
            <input type="email" name="parent_email" placeholder="you@example.com" required value="<?php echo htmlspecialchars($_POST['parent_email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                   class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[15px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
        </div>
        <div>
            <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">Phone Number <span class="text-red-500">*</span></label>
            <input type="tel" name="parent_phone" placeholder="+234 800 000 0000" required value="<?php echo htmlspecialchars($_POST['parent_phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                   class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[15px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
        </div>
    </div>

    <div>
        <label class="block text-[11px] font-semibold tracking-[0.07em] uppercase text-[#5a6678] mb-1.5">Residential Address</label>
        <input type="text" name="address" placeholder="Street, city, state" value="<?php echo htmlspecialchars($_POST['address'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
               class="w-full px-4 py-3.5 border border-[#d7dbe2] rounded-[9px] text-[15px] text-brand-blue bg-white focus:outline-none focus:border-brand-blue focus:ring-1 focus:ring-brand-blue">
    </div>

    <button id="applyButton" type="submit" name="submit_application"
            class="block w-full text-center py-3.5 rounded-xl bg-brand-blue hover:bg-brand-blue-dark text-[15px] font-semibold transition-colors shadow-sm"
            style="color: <?php echo $t['btn_fg']; ?>;">
        Submit Application →
    </button>
</form>

<p class="text-[13.5px] text-[#7a7a7a] text-center mt-5">
    Already applied? <a href="/admission/status" class="text-brand-blue font-semibold hover:underline">Check status</a>
    &nbsp;·&nbsp; <a href="/" class="text-[#5a6678] hover:text-brand-blue hover:underline">Back to home</a>
</p>

<?php render_split_page_end($layoutCfg); ?>
