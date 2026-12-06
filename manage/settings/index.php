<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Academic session management now lives on its own page: /manage/settings/sessions

// Fetch active session for the read-only summary on the Academic tab
$activeSess = getActiveSession();

// Handle Form Submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_settings'])) {
    foreach($_POST['settings'] as $key => $value) {
        $db->query("INSERT INTO system_settings (setting_key, setting_value) VALUES (:key, :val) 
                    ON DUPLICATE KEY UPDATE setting_value = :val");
        $db->bind(':key', $key);
        $db->bind(':val', $value);
        $db->execute();
    }
    
    // Handle File Uploads (Logo/Signatures)
    $files = ['school_logo', 'proprietor_sig', 'principal_sig', 'vice_principal_sig', 'registrar_sig', 'teacher_sig'];
    $imageExt = ['png', 'jpg', 'jpeg', 'webp'];
    foreach($files as $f) {
        if(isset($_FILES[$f]) && $_FILES[$f]['error'] == 0) {
            $ext = strtolower(pathinfo($_FILES[$f]['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, $imageExt, true)) {
                $_SESSION['flash_msg'] = "Rejected upload for {$f}: only PNG, JPG or WEBP images are allowed.";
                $_SESSION['flash_type'] = "error";
                continue;
            }
            if ((int) $_FILES[$f]['size'] > 4 * 1024 * 1024) {
                $_SESSION['flash_msg'] = "Rejected upload for {$f}: image exceeds the 4 MB limit.";
                $_SESSION['flash_type'] = "error";
                continue;
            }
            $filename = "SETTING_" . strtoupper($f) . "_" . uniqid() . "." . $ext;
            if (!move_uploaded_file($_FILES[$f]['tmp_name'], "../../uploads/settings/" . $filename)) {
                $_SESSION['flash_msg'] = "Could not store the uploaded file for {$f}.";
                $_SESSION['flash_type'] = "error";
                continue;
            }

            $db->query("INSERT INTO system_settings (setting_key, setting_value) VALUES (:key, :val) 
                        ON DUPLICATE KEY UPDATE setting_value = :val");
            $db->bind(':key', $f);
            $db->bind(':val', $filename);
            $db->execute();
        }
    }

    // Hero photo on the public landing page (Landing Page tab).
    // Stored in uploads/settings; index.php resolves it through landing_hero_image.
    if (isset($_FILES['landing_hero_image_file']) && $_FILES['landing_hero_image_file']['error'] == 0) {
        $up = $_FILES['landing_hero_image_file'];
        $ext = strtolower(pathinfo($up['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $imageExt, true)) {
            $_SESSION['flash_msg'] = "Hero photo not saved: only PNG, JPG or WEBP images are allowed.";
            $_SESSION['flash_type'] = "error";
        } elseif ((int) $up['size'] > 4 * 1024 * 1024) {
            $_SESSION['flash_msg'] = "Hero photo not saved: the image exceeds the 4 MB limit.";
            $_SESSION['flash_type'] = "error";
        } elseif (@getimagesize($up['tmp_name']) === false) {
            $_SESSION['flash_msg'] = "Hero photo not saved: the file is not a readable image.";
            $_SESSION['flash_type'] = "error";
        } else {
            $heroDir = __DIR__ . '/../../uploads/settings/';
            if (!is_dir($heroDir)) { @mkdir($heroDir, 0775, true); }
            $heroFile = "LANDING_HERO_" . uniqid() . "." . $ext;
            if (move_uploaded_file($up['tmp_name'], $heroDir . $heroFile)) {
                $db->query("INSERT INTO system_settings (setting_key, setting_value) VALUES (:key, :val)
                            ON DUPLICATE KEY UPDATE setting_value = :val");
                $db->bind(':key', 'landing_hero_image');
                $db->bind(':val', 'uploads/settings/' . $heroFile);
                $db->execute();
            } else {
                $_SESSION['flash_msg'] = "Hero photo not saved: could not store the uploaded file.";
                $_SESSION['flash_type'] = "error";
            }
        }
    }

    // Remove a signature image (checkbox on the Signatories tab)
    if (!empty($_POST['remove_sig']) && is_array($_POST['remove_sig'])) {
        $allowedRoles = ['proprietor', 'principal', 'vice_principal', 'registrar'];
        foreach ($_POST['remove_sig'] as $role) {
            $role = preg_replace('/[^a-z_]/', '', strtolower((string) $role));
            if (!in_array($role, $allowedRoles, true)) {
                continue;
            }
            $key = $role . '_sig';
            $db->query("SELECT setting_value FROM system_settings WHERE setting_key = :k LIMIT 1");
            $db->bind(':k', $key);
            $row = $db->single();
            if ($row && !empty($row->setting_value)) {
                $path = "../../uploads/settings/" . $row->setting_value;
                if (is_file($path)) {
                    @unlink($path);
                }
            }
            $db->query("INSERT INTO system_settings (setting_key, setting_value) VALUES (:key, '')
                        ON DUPLICATE KEY UPDATE setting_value = ''");
            $db->bind(':key', $key);
            $db->execute();
        }
    }

    // Admission documents (offline instruction sheet / registration form PDF)
    $admDocs = [
        'admission_instructions_file' => ['pdf', 'doc', 'docx'],
        'admission_form_file'         => ['pdf'],
    ];
    foreach ($admDocs as $key => $allowedExt) {
        if (!isset($_FILES[$key]) || $_FILES[$key]['error'] !== 0) {
            continue;
        }
        $originalName = $_FILES[$key]['name'];
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExt, true)) {
            $_SESSION['flash_msg'] = "Rejected upload for {$key}: allowed types are " . strtoupper(implode(', ', $allowedExt)) . ".";
            $_SESSION['flash_type'] = "error";
            continue;
        }
        // 8 MB cap
        if ((int) $_FILES[$key]['size'] > 8 * 1024 * 1024) {
            $_SESSION['flash_msg'] = "Rejected upload for {$key}: file exceeds the 8 MB limit.";
            $_SESSION['flash_type'] = "error";
            continue;
        }
        $safeKey  = preg_replace('/[^a-z0-9_]/i', '', $key);
        $filename = "ADMISSION_" . strtoupper($safeKey) . "_" . uniqid() . "." . $ext;
        if (move_uploaded_file($_FILES[$key]['tmp_name'], "../../uploads/settings/" . $filename)) {
            $db->query("INSERT INTO system_settings (setting_key, setting_value) VALUES (:key, :val)
                        ON DUPLICATE KEY UPDATE setting_value = :val");
            $db->bind(':key', $key);
            $db->bind(':val', $filename);
            $db->execute();
        }
    }

    // Remove an uploaded admission document
    if (!empty($_POST['remove_admission_doc'])) {
        $removeKey = preg_replace('/[^a-z0-9_]/i', '', (string) $_POST['remove_admission_doc']);
        if (in_array($removeKey, ['admission_instructions_file', 'admission_form_file'], true)) {
            $db->query("SELECT setting_value FROM system_settings WHERE setting_key = :k LIMIT 1");
            $db->bind(':k', $removeKey);
            $row = $db->single();
            if ($row && !empty($row->setting_value)) {
                $path = "../../uploads/settings/" . $row->setting_value;
                if (is_file($path)) {
                    @unlink($path);
                }
            }
            $db->query("INSERT INTO system_settings (setting_key, setting_value) VALUES (:key, '')
                        ON DUPLICATE KEY UPDATE setting_value = ''");
            $db->bind(':key', $removeKey);
            $db->execute();
        }
    }

    $_SESSION['flash_msg'] = "System configurations updated successfully!";
    $_SESSION['flash_type'] = "success";
    header("Location: ./");
    exit();
}

// Fetch All Settings
$db->query("SELECT * FROM system_settings");
$raw_settings = $db->resultSet();
$settings = [];
foreach($raw_settings as $s) { $settings[$s->setting_key] = $s->setting_value; }

render_header("System Settings");
?>

<div class="space-y-6">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h1 class="text-xl md:text-2xl font-bold tracking-tight" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Institutional System Settings</h1>
                <p class="text-xs text-slate-500">Configure global standards, academic limits, fee rules, and campus branding</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                <i class="fas fa-shield-halved text-emerald-600"></i> Root Access Verified
            </span>
        </div>
    </div>

    <form action="" method="POST" enctype="multipart/form-data">
        <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">
            
            <!-- Sidebar Navigation -->
            <div class="space-y-1.5">
                <button type="button" onclick="switchTab('campus')" class="tab-btn active w-full text-left px-4 h-11 rounded-xl text-xs font-bold tracking-wider flex items-center transition-all bg-brand-blue text-white border border-brand-blue shadow-sm" id="btn-campus">
                    <i class="fas fa-school mr-2.5 text-xs text-[#FDC801]"></i> Campus Identity
                </button>
                <button type="button" onclick="switchTab('academic')" class="tab-btn w-full text-left px-4 h-11 rounded-xl text-xs font-bold tracking-wider flex items-center transition-all bg-white border border-[#E6E8EC] text-slate-600 hover:text-brand-blue hover:bg-slate-50 shadow-sm" id="btn-academic">
                    <i class="fas fa-graduation-cap mr-2.5 text-xs"></i> Academic Cycle
                </button>
                <button type="button" onclick="switchTab('finance')" class="tab-btn w-full text-left px-4 h-11 rounded-xl text-xs font-bold tracking-wider flex items-center transition-all bg-white border border-[#E6E8EC] text-slate-600 hover:text-brand-blue hover:bg-slate-50 shadow-sm" id="btn-finance">
                    <i class="fas fa-credit-card mr-2.5 text-xs"></i> Finance Logic
                </button>
                <button type="button" onclick="switchTab('report')" class="tab-btn w-full text-left px-4 h-11 rounded-xl text-xs font-bold tracking-wider flex items-center transition-all bg-white border border-[#E6E8EC] text-slate-600 hover:text-brand-blue hover:bg-slate-50 shadow-sm" id="btn-report">
                    <i class="fas fa-file-lines mr-2.5 text-xs"></i> Report Standards
                </button>
                <button type="button" onclick="switchTab('signatories')" class="tab-btn w-full text-left px-4 h-11 rounded-xl text-xs font-bold tracking-wider flex items-center transition-all bg-white border border-[#E6E8EC] text-slate-600 hover:text-brand-blue hover:bg-slate-50 shadow-sm" id="btn-signatories">
                    <i class="fas fa-pen-nib mr-2.5 text-xs"></i> Signatories
                </button>
                <button type="button" onclick="switchTab('security')" class="tab-btn w-full text-left px-4 h-11 rounded-xl text-xs font-bold tracking-wider flex items-center transition-all bg-white border border-[#E6E8EC] text-slate-600 hover:text-brand-blue hover:bg-slate-50 shadow-sm" id="btn-security">
                    <i class="fas fa-shield-alt mr-2.5 text-xs"></i> Digital Security
                </button>
                <button type="button" onclick="switchTab('admission')" class="tab-btn w-full text-left px-4 h-11 rounded-xl text-xs font-bold tracking-wider flex items-center transition-all bg-white border border-[#E6E8EC] text-slate-600 hover:text-brand-blue hover:bg-slate-50 shadow-sm" id="btn-admission">
                    <i class="fas fa-user-plus mr-2.5 text-xs"></i> Admission Standards
                </button>
                <button type="button" onclick="switchTab('admission-mode')" class="tab-btn w-full text-left px-4 h-11 rounded-xl text-xs font-bold tracking-wider flex items-center transition-all bg-white border border-[#E6E8EC] text-slate-600 hover:text-brand-blue hover:bg-slate-50 shadow-sm" id="btn-admission-mode">
                    <i class="fas fa-door-open mr-2.5 text-xs"></i> Admissions Mode
                </button>
                <button type="button" onclick="switchTab('portal-colors')" class="tab-btn w-full text-left px-4 h-11 rounded-xl text-xs font-bold tracking-wider flex items-center transition-all bg-white border border-[#E6E8EC] text-slate-600 hover:text-brand-blue hover:bg-slate-50 shadow-sm" id="btn-portal-colors">
                    <i class="fas fa-palette mr-2.5 text-xs"></i> Portal Colors
                </button>
                <button type="button" onclick="switchTab('landing')" class="tab-btn w-full text-left px-4 h-11 rounded-xl text-xs font-bold tracking-wider flex items-center transition-all bg-white border border-[#E6E8EC] text-slate-600 hover:text-brand-blue hover:bg-slate-50 shadow-sm" id="btn-landing">
                    <i class="fas fa-desktop mr-2.5 text-xs"></i> Landing Page
                </button>
                <button type="button" onclick="switchTab('maintenance')" class="tab-btn w-full text-left px-4 h-11 rounded-xl text-xs font-bold tracking-wider flex items-center transition-all bg-white border border-[#E6E8EC] text-slate-600 hover:text-brand-blue hover:bg-slate-50 shadow-sm" id="btn-maintenance">
                    <i class="fas fa-wrench mr-2.5 text-xs"></i> Maintenance &amp; Mode
                </button>

                <div class="pt-4">
                    <button type="submit" name="update_settings" class="w-full bg-brand-blue hover:bg-brand-blue/90 text-white h-11 rounded-xl font-bold text-xs tracking-wider transition-all shadow-sm flex items-center justify-center gap-2">
                        <i class="fas fa-floppy-disk text-[#FDC801]"></i> Save All Changes
                    </button>
                    <p class="text-[10px] text-center text-slate-400 mt-2 font-medium">Affects all live portals &amp; subsystems</p>
                </div>
            </div>

            <!-- Tab Content -->
            <div class="lg:col-span-3">
                
                <!-- Campus Tab -->
                <div id="tab-campus" class="tab-content space-y-6">
                    <div class="bg-white p-6 rounded-15 border border-slate-100 shadow-sm">
                        <h3 class="text-lg font-medium text-slate-900 mb-6">Campus Identity</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-5 items-start">
                            <div class="flex flex-col gap-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">School Name</label>
                                <input type="text" name="settings[school_name]" value="<?php echo htmlspecialchars($settings['school_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" class="w-full h-[46px] bg-slate-50 border border-slate-100 rounded-15 px-4 text-sm text-slate-700 outline-none focus:border-primary/30 transition-all">
                            </div>
                            <div class="flex flex-col gap-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">School Motto</label>
                                <input type="text" name="settings[school_motto]" value="<?php echo htmlspecialchars($settings['school_motto'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" class="w-full h-[46px] bg-slate-50 border border-slate-100 rounded-15 px-4 text-sm text-slate-700 outline-none focus:border-primary/30 transition-all">
                            </div>
                            <div class="flex flex-col gap-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">School Email</label>
                                <input type="email" name="settings[school_email]" value="<?php echo htmlspecialchars($settings['school_email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" class="w-full h-[46px] bg-slate-50 border border-slate-100 rounded-15 px-4 text-sm text-slate-700 outline-none focus:border-primary/30 transition-all">
                            </div>
                            <div class="flex flex-col gap-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Admissions Email</label>
                                <input type="email" name="settings[school_admissions_email]" value="<?php echo htmlspecialchars($settings['school_admissions_email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" class="w-full h-[46px] bg-slate-50 border border-slate-100 rounded-15 px-4 text-sm text-slate-700 outline-none focus:border-primary/30 transition-all">
                            </div>
                            <div class="flex flex-col gap-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">School Phone (primary)</label>
                                <input type="text" name="settings[school_phone]" value="<?php echo htmlspecialchars($settings['school_phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="+234 800 000 0000" class="w-full h-[46px] bg-slate-50 border border-slate-100 rounded-15 px-4 text-sm text-slate-700 outline-none focus:border-primary/30 transition-all">
                            </div>
                            <div class="flex flex-col gap-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">School Phone (secondary)</label>
                                <input type="text" name="settings[school_phone_2]" value="<?php echo htmlspecialchars($settings['school_phone_2'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Optional — leave blank to hide" class="w-full h-[46px] bg-slate-50 border border-slate-100 rounded-15 px-4 text-sm text-slate-700 outline-none focus:border-primary/30 transition-all">
                            </div>
                            <div class="flex flex-col gap-2 md:col-span-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">School Address</label>
                                <input type="text" name="settings[school_address]" value="<?php echo htmlspecialchars($settings['school_address'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" class="w-full h-[46px] bg-slate-50 border border-slate-100 rounded-15 px-4 text-sm text-slate-700 outline-none focus:border-primary/30 transition-all">
                            </div>
                            <div class="flex flex-col gap-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">School Short Name / Acronym</label>
                                <input type="text" name="settings[school_short_name]" value="<?php echo htmlspecialchars($settings['school_short_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" maxlength="20" placeholder="OGWNPS" class="w-full h-[46px] bg-slate-50 border border-slate-100 rounded-15 px-4 text-sm text-slate-700 outline-none focus:border-primary/30 transition-all">
                            </div>
                            <div class="flex flex-col gap-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Year Founded</label>
                                <input type="number" name="settings[school_founded_year]" value="<?php echo htmlspecialchars($settings['school_founded_year'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" min="1900" max="2100" placeholder="1985" class="w-full h-[46px] bg-slate-50 border border-slate-100 rounded-15 px-4 text-sm text-slate-700 outline-none focus:border-primary/30 transition-all">
                            </div>
                            <div class="flex flex-col gap-2 md:col-span-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">School Logo</label>
                                <div class="flex items-center gap-3 flex-wrap p-3 bg-slate-50 border border-slate-100 rounded-15 min-h-[56px]">
                                    <?php $logoFile = trim((string) ($settings['school_logo'] ?? '')); ?>
                                    <?php if ($logoFile !== '' && is_file(__DIR__ . '/../../uploads/settings/' . $logoFile)): ?>
                                        <img src="/uploads/settings/<?php echo rawurlencode($logoFile); ?>?v=<?php echo filemtime(__DIR__ . '/../../uploads/settings/' . $logoFile); ?>"
                                             alt="Current school logo" class="w-10 h-10 object-contain bg-white rounded-lg border border-slate-200 p-1">
                                        <span class="text-[11px] text-emerald-700 font-semibold break-all"><?php echo htmlspecialchars($logoFile, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php else: ?>
                                        <span class="text-[11px] text-slate-400"><i class="fas fa-image mr-1.5"></i>No logo uploaded</span>
                                    <?php endif; ?>
                                </div>
                                <input type="file" name="school_logo" accept="image/png,image/jpeg,image/webp" data-upload="image" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-2.5 text-sm text-slate-500">
                                <p class="text-[10px] text-slate-400 m-0">PNG, JPG or WEBP. Used in the header, footer and search/AI previews.</p>
                            </div>
                        </div>
                        <p class="text-[10px] text-slate-400 mt-5 flex items-start gap-1.5">
                            <i class="fas fa-circle-info mt-0.5"></i>
                            <span>Both phone numbers appear in the public footer. A value that is not a dialable number still displays, but is not clickable.</span>
                        </p>
                    </div>
                </div>

                <!-- Academic Tab -->
                <div id="tab-academic" class="tab-content hidden space-y-6">
                    <!-- School Level -->
                    <div class="bg-white p-6 rounded-15 border border-slate-100 shadow-sm">
                        <h3 class="text-lg font-medium text-slate-900 mb-6">School Configuration</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                            <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">School Level</label>
                                <select name="settings[school_level]" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none h-[45px]">
                                    <option value="both" <?php echo ($settings['school_level'] ?? 'both') == 'both' ? 'selected' : ''; ?>>Primary &amp; Secondary (Both)</option>
                                    <option value="primary" <?php echo ($settings['school_level'] ?? 'both') == 'primary' ? 'selected' : ''; ?>>Primary Only</option>
                                    <option value="secondary" <?php echo ($settings['school_level'] ?? 'both') == 'secondary' ? 'selected' : ''; ?>>Secondary Only (JSS + SSS)</option>
                                </select>
                                <p class="text-[10px] text-slate-400 font-semibold mt-1">Filters classes, subjects, fees across all portals.</p>
                            </div>
                            <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Active Session</label>
                                <div class="bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm font-medium text-slate-900 flex items-center justify-between gap-3">
                                    <span class="flex items-center gap-3">
                                        <span class="w-2 h-2 rounded-full <?php echo $activeSess ? 'bg-emerald-500' : 'bg-slate-300'; ?>"></span>
                                        <?php echo $activeSess ? htmlspecialchars($activeSess->name . ' — ' . $activeSess->term) : 'None set'; ?>
                                    </span>
                                    <a href="/manage/settings/sessions" class="text-[10px] font-bold text-brand-blue hover:underline tracking-wider no-underline shrink-0">
                                        Manage <i class="fas fa-arrow-right text-[9px]"></i>
                                    </a>
                                </div>
                                <p class="text-[10px] text-slate-400 font-semibold mt-1">Sessions are managed on a dedicated page.</p>
                            </div>
                        </div>
                    </div>

                    <!-- Academic Sessions shortcut -->
                    <div class="bg-white p-6 rounded-15 border border-slate-100 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div class="flex items-center gap-4">
                            <div class="w-11 h-11 rounded-xl bg-blue-50 text-brand-blue flex items-center justify-center shrink-0">
                                <i class="fas fa-calendar-days"></i>
                            </div>
                            <div>
                                <h3 class="text-base font-medium text-slate-900 m-0">Academic Sessions</h3>
                                <p class="text-[12px] text-slate-500 m-0 mt-0.5">Create, edit and activate academic cycles with start and end dates.</p>
                            </div>
                        </div>
                        <a href="/manage/settings/sessions"
                           class="inline-flex items-center gap-1.5 px-4 h-11 rounded-xl bg-white hover:bg-slate-50 border border-[#E6E8EC] text-slate-700 text-xs font-bold transition-all shadow-sm shrink-0 no-underline">
                            <span>Open Session Manager</span>
                            <i class="fas fa-chevron-right text-[10px] text-slate-400"></i>
                        </a>
                    </div>

                    <!-- Assessment Structure shortcut -->
                    <div class="bg-white p-6 rounded-15 border border-slate-100 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div class="flex items-center gap-4">
                            <div class="w-11 h-11 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center shrink-0">
                                <i class="fas fa-layer-group"></i>
                            </div>
                            <div>
                                <h3 class="text-base font-medium text-slate-900 m-0">Assessment Structure</h3>
                                <p class="text-[12px] text-slate-500 m-0 mt-0.5">Number of tests and exams per level (Nursery, Primary, Junior, Senior) and the score for each.</p>
                            </div>
                        </div>
                        <a href="/manage/results/assessment-structure"
                           class="inline-flex items-center gap-1.5 px-4 h-11 rounded-xl bg-white hover:bg-slate-50 border border-[#E6E8EC] text-slate-700 text-xs font-bold transition-all shadow-sm shrink-0 no-underline">
                            <span>Open Assessment Structure</span>
                            <i class="fas fa-chevron-right text-[10px] text-slate-400"></i>
                        </a>
                    </div>
                </div>

                <!-- Finance Tab -->
                <div id="tab-finance" class="tab-content hidden space-y-6">
                    <div class="bg-white p-6 rounded-15 border border-slate-100 shadow-sm">
                        <h3 class="text-lg font-medium text-slate-900 mb-6">Finance Logic</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                             <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Currency Symbol</label>
                                <input type="text" name="settings[currency]" value="<?php echo $settings['currency'] ?? '₦'; ?>" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none">
                            </div>
                            <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Enable Part Payments</label>
                                <select name="settings[allow_part_payment]" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none h-[45px]">
                                    <option value="Yes" <?php echo ($settings['allow_part_payment'] ?? '') == 'Yes' ? 'selected' : ''; echo ''; ?>>Yes</option>
                                    <option value="No" <?php echo ($settings['allow_part_payment'] ?? '') == 'No' ? 'selected' : ''; echo ''; ?>>No</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Report Card Tab -->
                <div id="tab-report" class="tab-content hidden space-y-6">
                    <div class="bg-white p-6 rounded-15 border border-slate-100 shadow-sm">
                        <h3 class="text-lg font-medium text-slate-900 mb-6">Report Standards</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                            <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Show Class Position</label>
                                <select name="settings[show_position]" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none h-[45px]">
                                    <option value="Yes" class="bg-dark" <?php echo ($settings['show_position'] ?? 'Yes') === 'Yes' ? 'selected' : ''; ?>>Yes (Ranked)</option>
                                    <option value="No" class="bg-dark" <?php echo ($settings['show_position'] ?? 'Yes') === 'No' ? 'selected' : ''; ?>>No (Summary Only)</option>
                                </select>
                            </div>
                            <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Default Principal's Remark</label>
                                <input type="text" name="settings[principal_default_remark]" value="<?php echo htmlspecialchars($settings['principal_default_remark'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g. Good terminal result. Keep it up." class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none focus:border-primary/30 transition-all">
                            </div>
                        </div>
                        <p class="text-[11px] text-slate-500 mt-5 flex items-start gap-2">
                            <i class="fas fa-circle-info text-brand-blue mt-0.5"></i>
                            <span>Signature images and names are managed on the <strong>Signatories</strong> tab.</span>
                        </p>
                    </div>
                </div>

                <!-- Signatories Tab -->
                <div id="tab-signatories" class="tab-content hidden space-y-6">
                    <div class="bg-white p-6 rounded-15 border border-slate-100 shadow-sm">
                        <h3 class="text-lg font-medium text-slate-900 mb-2">Signatories</h3>
                        <p class="text-[13px] text-slate-500 mb-6">
                            Names and signatures printed on report cards, class registers and official documents.
                            Upload a transparent PNG for the cleanest result.
                        </p>

                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                            <?php
                            require_once __DIR__ . '/../../includes/signatories.php';
                            foreach (signatory_roles() as $role => $meta):
                                $currentName = $settings[$role . '_name'] ?? '';
                                $currentSig  = $settings[$role . '_sig'] ?? '';
                                $sigExists   = $currentSig !== '' && is_file(__DIR__ . '/../../uploads/settings/' . $currentSig);
                            ?>
                            <div class="border border-slate-100 rounded-15 p-5 bg-slate-50/60 flex flex-col">
                                <div class="flex items-center gap-2 mb-4">
                                    <span class="w-8 h-8 rounded-lg bg-brand-blue/10 text-brand-blue flex items-center justify-center">
                                        <i class="fas fa-pen-nib text-xs"></i>
                                    </span>
                                    <div>
                                        <div class="text-sm font-semibold text-slate-900"><?php echo htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <div class="text-[10px] text-slate-400 font-medium"><?php echo htmlspecialchars($meta['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    </div>
                                </div>

                                <div class="space-y-3 flex-1">
                                    <div class="space-y-1.5">
                                        <label class="text-[10px] font-medium text-slate-500 tracking-wider">Full Name</label>
                                        <input type="text" name="settings[<?php echo $role; ?>_name]"
                                               value="<?php echo htmlspecialchars($currentName, ENT_QUOTES, 'UTF-8'); ?>"
                                               placeholder="e.g. Mrs. A. B. Bello"
                                               class="w-full bg-white border border-slate-200 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none focus:border-primary/30 transition-all">
                                    </div>

                                    <div class="space-y-1.5">
                                        <label class="text-[10px] font-medium text-slate-500 tracking-wider">Signature Image</label>
                                        <div class="flex items-center gap-3 p-3 bg-white border border-slate-200 rounded-15 min-h-[64px]">
                                            <?php if ($sigExists): ?>
                                                <img src="/uploads/settings/<?php echo rawurlencode($currentSig); ?>?v=<?php echo filemtime(__DIR__ . '/../../uploads/settings/' . $currentSig); ?>"
                                                     alt="<?php echo htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8'); ?> signature"
                                                     class="h-10 w-auto max-w-[140px] object-contain">
                                                <span class="text-[10px] text-emerald-700 font-semibold break-all"><?php echo htmlspecialchars($currentSig, ENT_QUOTES, 'UTF-8'); ?></span>
                                            <?php else: ?>
                                                <span class="text-[11px] text-slate-400"><i class="fas fa-image mr-1.5"></i>No signature uploaded</span>
                                            <?php endif; ?>
                                        </div>
                                        <input type="file" name="<?php echo $role; ?>_sig" accept="image/png,image/jpeg,image/webp" data-upload="image"
                                               class="w-full bg-white border border-slate-200 rounded-15 px-3 py-2.5 text-xs text-slate-600 outline-none">
                                        <p class="text-[10px] text-slate-400 m-0">PNG, JPG or WEBP &middot; transparent background recommended</p>
                                    </div>
                                </div>

                                <?php if ($sigExists): ?>
                                <label class="mt-3 inline-flex items-center gap-2 text-[11px] font-semibold text-red-700 cursor-pointer">
                                    <input type="checkbox" name="remove_sig[]" value="<?php echo $role; ?>" class="w-3.5 h-3.5 rounded border-red-300">
                                    Remove <?php echo htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8'); ?> signature
                                </label>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <p class="text-[11px] text-slate-500 mt-6 flex items-start gap-2">
                            <i class="fas fa-circle-info text-brand-blue mt-0.5"></i>
                            <span>Leave a name blank to hide it. If no signature image is uploaded, only the printed name and title appear.</span>
                        </p>
                    </div>
                </div>

                 <!-- Security Tab -->
                <div id="tab-security" class="tab-content hidden space-y-6">
                    <div class="bg-white p-6 rounded-15 border border-slate-100 shadow-sm">
                        <h3 class="text-lg font-medium text-slate-900 mb-6">Digital Security</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                             <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Passwords Min Length</label>
                                <input type="number" name="settings[min_password]" value="<?php echo $settings['min_password'] ?? 8; ?>" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none">
                            </div>
                             <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Session Timeout (Mins)</label>
                                <input type="number" name="settings[session_timeout]" value="<?php echo $settings['session_timeout'] ?? 60; ?>" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Admission Standards Tab -->
                <div id="tab-admission" class="tab-content hidden space-y-6">
                    <div class="bg-white p-6 rounded-15 border border-slate-100 shadow-sm">
                        <h3 class="text-lg font-medium text-slate-900 mb-6">Admission Standards</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                             <div class="space-y-2">
                                 <label class="text-[10px] font-medium text-slate-500 tracking-wider">Prefix Letter(s)</label>
                                 <input type="text" name="settings[adm_prefix]" value="<?php echo $settings['adm_prefix'] ?? 'ADM'; ?>" placeholder="e.g. HWEB" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none">
                             </div>
                             <div class="space-y-2">
                                 <label class="text-[10px] font-medium text-slate-500 tracking-wider">Year Format</label>
                                 <select name="settings[adm_year_format]" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none h-[45px]">
                                     <option value="YY" <?php echo ($settings['adm_year_format'] ?? '') == 'YY' ? 'selected' : ''; echo ''; ?>>Short (25)</option>
                                     <option value="YYYY" <?php echo ($settings['adm_year_format'] ?? '') == 'YYYY' ? 'selected' : ''; echo ''; ?>>Long (2025)</option>
                                 </select>
                             </div>
                             <div class="space-y-2">
                                 <label class="text-[10px] font-medium text-slate-500 tracking-wider">Numeric Digits</label>
                                 <select name="settings[adm_digits]" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none h-[45px]">
                                     <?php for($i=3; $i<=6; $i++): ?>
                                     <option value="<?php echo $i; ?>" <?php echo ($settings['adm_digits'] ?? 4) == $i ? 'selected' : ''; echo ''; ?>><?php echo $i; ?> Digits</option>
                                     <?php endfor; ?>
                                 </select>
                             </div>
                             <div class="space-y-2">
                                 <label class="text-[10px] font-medium text-slate-500 tracking-wider">Generation Type</label>
                                 <select name="settings[adm_type]" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none h-[45px]">
                                     <option value="Sequential" <?php echo ($settings['adm_type'] ?? '') == 'Sequential' ? 'selected' : ''; echo ''; ?>>Sequential (001, 002...)</option>
                                     <option value="Random" <?php echo ($settings['adm_type'] ?? '') == 'Random' ? 'selected' : ''; echo ''; ?>>Random Number</option>
                                 </select>
                             </div>
                        </div>
                    </div>
                </div>

                <!-- Admissions Mode Tab -->
                <?php
                    $admMode        = $settings['admission_mode'] ?? 'online';
                    $admInstructions = trim((string) ($settings['admission_instructions_text'] ?? ''));
                    $admInstrFile   = trim((string) ($settings['admission_instructions_file'] ?? ''));
                    $admFormFile    = trim((string) ($settings['admission_form_file'] ?? ''));
                ?>
                <div id="tab-admission-mode" class="tab-content hidden space-y-6">
                    <div class="bg-white p-6 rounded-15 border border-slate-100 shadow-sm">
                        <h3 class="text-lg font-medium text-slate-900 mb-2">Admissions Mode</h3>
                        <p class="text-xs text-slate-500 mb-6">
                            Choose how the public admission portal behaves. Online registration lets guardians apply through the
                            website. Offline mode closes the form and instead shows your instructions and an optional registration
                            form for download.
                        </p>

                        <div>
                            <label class="text-[10px] font-medium text-slate-500 tracking-wider">Admission Mode</label>
                            <select name="settings[admission_mode]" class="w-full h-[46px] bg-slate-50 border border-slate-100 rounded-15 px-4 text-sm text-slate-700 outline-none focus:border-primary/30 transition-all mt-2">
                                <option value="online" <?php echo $admMode !== 'offline' ? 'selected' : ''; ?>>Online Registration — guardians apply on the portal</option>
                                <option value="offline" <?php echo $admMode === 'offline' ? 'selected' : ''; ?>>Offline / Walk-in — form closed, show instructions + download</option>
                            </select>
                            <p class="text-[11px] text-slate-400 mt-1.5 m-0">
                                <?php echo $admMode === 'offline'
                                    ? 'Currently closed: visitors see your instructions and may download a registration form.'
                                    : 'Currently open: guardians complete and submit the application form directly on the portal.'; ?>
                            </p>
                        </div>

                        <div class="mt-6">
                            <label class="text-[10px] font-medium text-slate-500 tracking-wider">Instructions / Notice (shown in both modes)</label>
                            <textarea name="settings[admission_instructions_text]" rows="5"
                                      class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none"
                                      placeholder="e.g. Collect and submit forms at the school office, Monday to Friday, 8am - 4pm."><?php echo htmlspecialchars($admInstructions, ENT_QUOTES, 'UTF-8'); ?></textarea>
                        </div>
                    </div>

                    <div class="bg-white p-6 rounded-15 border border-slate-100 shadow-sm">
                        <h3 class="text-lg font-medium text-slate-900 mb-2">Downloadable Documents</h3>
                        <p class="text-xs text-slate-500 mb-6">
                            Uploaded files appear on the admission page as download links. The registration form is only shown in
                            offline mode.
                        </p>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <!-- Instructions file -->
                            <div class="space-y-3">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Prospectus / Instructions</label>
                                <?php if ($admInstrFile !== ''): ?>
                                    <div class="flex items-center justify-between gap-3 p-3 rounded-xl bg-emerald-50 border border-emerald-200">
                                        <a href="/uploads/settings/<?php echo rawurlencode($admInstrFile); ?>" target="_blank" rel="noopener"
                                           class="text-xs font-semibold text-emerald-800 hover:underline truncate">
                                            <i class="fas fa-file-arrow-down mr-1"></i>
                                            <?php echo htmlspecialchars($admInstrFile, ENT_QUOTES, 'UTF-8'); ?>
                                        </a>
                                    </div>
                                <?php else: ?>
                                    <p class="text-xs text-slate-400 py-1 m-0"><i class="fas fa-circle-info mr-1"></i> No file uploaded.</p>
                                <?php endif; ?>
                                <input type="file" name="admission_instructions_file" accept=".pdf,.doc,.docx" data-upload="document"
                                       class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-2.5 text-xs text-slate-600 outline-none">
                                <p class="text-[10px] text-slate-400 m-0">PDF, DOC or DOCX &middot; max 8 MB</p>
                            </div>

                            <!-- Registration form -->
                            <div class="space-y-3">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Registration Form (Offline)</label>
                                <?php if ($admFormFile !== ''): ?>
                                    <div class="flex items-center justify-between gap-3 p-3 rounded-xl bg-emerald-50 border border-emerald-200">
                                        <a href="/uploads/settings/<?php echo rawurlencode($admFormFile); ?>" target="_blank" rel="noopener"
                                           class="text-xs font-semibold text-emerald-800 hover:underline truncate">
                                            <i class="fas fa-file-pdf mr-1"></i>
                                            <?php echo htmlspecialchars($admFormFile, ENT_QUOTES, 'UTF-8'); ?>
                                        </a>
                                    </div>
                                <?php else: ?>
                                    <p class="text-xs text-slate-400 py-1 m-0"><i class="fas fa-circle-info mr-1"></i> No file uploaded.</p>
                                <?php endif; ?>
                                <input type="file" name="admission_form_file" accept=".pdf" data-upload="document"
                                       class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-2.5 text-xs text-slate-600 outline-none">
                                <p class="text-[10px] text-slate-400 m-0">PDF only &middot; max 8 MB</p>
                            </div>
                        </div>

                        <?php if ($admInstrFile !== '' || $admFormFile !== ''): ?>
                        <div class="mt-6 pt-4 border-t border-slate-100">
                            <p class="text-[10px] font-medium text-slate-500 tracking-wider mb-2">Remove an uploaded document</p>
                            <div class="flex flex-wrap gap-2">
                                <?php if ($admInstrFile !== ''): ?>
                                <button type="submit" name="remove_admission_doc" value="admission_instructions_file"
                                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-red-50 border border-red-200 text-[11px] font-semibold text-red-700 hover:bg-red-100 transition-colors"
                                        onclick="return confirm('Remove the instructions document?');">
                                    <i class="fas fa-trash text-[10px]"></i> Instructions
                                </button>
                                <?php endif; ?>
                                <?php if ($admFormFile !== ''): ?>
                                <button type="submit" name="remove_admission_doc" value="admission_form_file"
                                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-red-50 border border-red-200 text-[11px] font-semibold text-red-700 hover:bg-red-100 transition-colors"
                                        onclick="return confirm('Remove the registration form?');">
                                    <i class="fas fa-trash text-[10px]"></i> Registration Form
                                </button>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Portal Colors Tab -->
                <div id="tab-portal-colors" class="tab-content hidden space-y-6">
                    <div class="bg-white p-6 rounded-15 border border-slate-100 shadow-sm">
                        <h3 class="text-lg font-medium text-slate-900 mb-2">Portal Colors</h3>
                        <p class="text-[13px] text-slate-500 mb-6">These colors drive the public site, all four portals and printed documents.</p>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                            <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Primary Color</label>
                                <div class="flex gap-3 items-center">
                                    <input type="color" name="settings[portal_primary_color]" value="<?php echo $settings['portal_primary_color'] ?? '#166534'; ?>" class="w-12 h-12 rounded-lg border border-slate-200 cursor-pointer">
                                    <input type="text" name="settings[portal_primary_color]" value="<?php echo $settings['portal_primary_color'] ?? '#166534'; ?>" class="flex-1 bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none focus:border-primary/30 transition-all font-mono">
                                </div>
                            </div>
                            <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Secondary Color</label>
                                <div class="flex gap-3 items-center">
                                    <input type="color" name="settings[portal_secondary_color]" value="<?php echo $settings['portal_secondary_color'] ?? '#d97706'; ?>" class="w-12 h-12 rounded-lg border border-slate-200 cursor-pointer">
                                    <input type="text" name="settings[portal_secondary_color]" value="<?php echo $settings['portal_secondary_color'] ?? '#d97706'; ?>" class="flex-1 bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none focus:border-primary/30 transition-all font-mono">
                                </div>
                            </div>
                            <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Accent Color</label>
                                <div class="flex gap-3 items-center">
                                    <input type="color" name="settings[portal_accent_color]" value="<?php echo $settings['portal_accent_color'] ?? '#dc2626'; ?>" class="w-12 h-12 rounded-lg border border-slate-200 cursor-pointer">
                                    <input type="text" name="settings[portal_accent_color]" value="<?php echo $settings['portal_accent_color'] ?? '#dc2626'; ?>" class="flex-1 bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none focus:border-primary/30 transition-all font-mono">
                                </div>
                            </div>
                            <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Background Color</label>
                                <div class="flex gap-3 items-center">
                                    <input type="color" name="settings[portal_bg_color]" value="<?php echo $settings['portal_bg_color'] ?? '#fefce8'; ?>" class="w-12 h-12 rounded-lg border border-slate-200 cursor-pointer">
                                    <input type="text" name="settings[portal_bg_color]" value="<?php echo $settings['portal_bg_color'] ?? '#fefce8'; ?>" class="flex-1 bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none focus:border-primary/30 transition-all font-mono">
                                </div>
                            </div>
                            <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Font Family</label>
                                <select name="settings[portal_font_family]" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none h-[45px]">
                                    <option value="Jost" <?php echo ($settings['portal_font_family'] ?? 'Jost') == 'Jost' ? 'selected' : ''; ?>>Jost &amp; Marcellus (Modern &amp; Editorial)</option>
                                </select>
                            </div>
                            <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Custom Logo URL</label>
                                <input type="text" name="settings[portal_logo_url]" value="<?php echo $settings['portal_logo_url'] ?? ''; ?>" placeholder="https://yourdomain.com/logo.png" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none focus:border-primary/30 transition-all">
                            </div>
                        </div>
                        <!-- Preview -->
                        <div class="mt-8 p-8 rounded-3xl border border-slate-100" style="background: <?php echo $settings['portal_bg_color'] ?? '#fefce8'; ?>;">
                            <p class="text-[10px] font-medium text-slate-500 tracking-wider mb-3">Live Preview</p>
                            <div class="flex gap-4 items-center flex-wrap">
                                <div class="w-12 h-12 rounded-xl shadow-lg flex items-center justify-center text-white font-medium text-sm" style="background: <?php echo $settings['portal_primary_color'] ?? '#166534'; ?>;">A</div>
                                <div class="w-12 h-12 rounded-xl shadow-lg flex items-center justify-center text-white font-medium text-sm" style="background: <?php echo $settings['portal_secondary_color'] ?? '#d97706'; ?>;">B</div>
                                <div class="w-12 h-12 rounded-xl shadow-lg flex items-center justify-center text-white font-medium text-sm" style="background: <?php echo $settings['portal_accent_color'] ?? '#dc2626'; ?>;">C</div>
                                <span class="text-sm" style="color: <?php echo $settings['portal_primary_color'] ?? '#166534'; ?>;">Primary Text</span>
                                <span class="text-sm" style="color: <?php echo $settings['portal_secondary_color'] ?? '#d97706'; ?>;">Secondary Text</span>
                                <div class="w-20 h-10 rounded-xl" style="background: <?php echo $settings['portal_bg_color'] ?? '#fefce8'; ?>; border: 1px solid #ddd;"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Landing Page Tab -->
                <div id="tab-landing" class="tab-content hidden space-y-6">
                    <div class="bg-white p-6 rounded-15 border border-slate-100 shadow-sm">
                        <h3 class="text-lg font-medium text-slate-900 mb-2">Landing Page Content</h3>
                        <p class="text-[13px] text-slate-500 mb-6">These fields control the public home page. Leave a field blank to keep the built-in default.</p>

                        <!-- School Owners -->
                        <h4 class="text-[10px] font-medium text-primary tracking-wider mb-4">School Owners</h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-12">
                            <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Proprietors Name</label>
                                <input type="text" name="settings[landing_proprietors_name]" value="<?php echo htmlspecialchars($settings['landing_proprietors_name'] ?? 'Mr and Mrs Juliana Oviam Ahonsi', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Mr and Mrs Juliana Oviam Ahonsi" class="w-full h-[46px] bg-slate-50 border border-slate-100 rounded-15 px-4 text-sm text-slate-700 outline-none">
                            </div>
                            <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Hero Photo</label>
                                <input type="file" name="landing_hero_image_file" accept="image/png,image/jpeg,image/webp" data-upload="image" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-2.5 text-sm text-slate-500">
                                <p class="text-[10px] text-slate-400 m-0">
                                    Currently: <strong><?php echo htmlspecialchars(trim((string) ($settings['landing_hero_image'] ?? '')) !== '' ? $settings['landing_hero_image'] : 'pupils_primary_group.jpg', ENT_QUOTES, 'UTF-8'); ?></strong>
                                    &middot; PNG, JPG or WEBP, max 4 MB. Replaces the photo beside the headline.
                                </p>
                            </div>
                        </div>

                        <!-- Hero Section -->
                        <h4 class="text-[10px] font-medium text-primary tracking-wider mb-4">Hero Section</h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-12">
                            <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Headline Line 1</label>
                                <input type="text" name="settings[landing_hero_title_1]" value="<?php echo htmlspecialchars($settings['landing_hero_title_1'] ?? 'Developing the Total Child', ENT_QUOTES, 'UTF-8'); ?>" placeholder="Developing the Total Child" class="w-full h-[46px] bg-slate-50 border border-slate-100 rounded-15 px-4 text-sm text-slate-700 outline-none">
                            </div>
                            <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Headline Line 2 (gold)</label>
                                <input type="text" name="settings[landing_hero_title_2]" value="<?php echo htmlspecialchars($settings['landing_hero_title_2'] ?? 'to Their Full Potential.', ENT_QUOTES, 'UTF-8'); ?>" placeholder="to Their Full Potential." class="w-full h-[46px] bg-slate-50 border border-slate-100 rounded-15 px-4 text-sm text-slate-700 outline-none">
                            </div>
                        </div>
                        <div class="grid grid-cols-1 gap-6 mb-12">
                            <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Intro Paragraph</label>
                                <textarea name="settings[landing_hero_subtitle]" rows="3" placeholder="Leave blank to show the default welcome paragraph" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none resize-none"><?php echo htmlspecialchars((string) ($settings['landing_hero_subtitle'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-12">
                            <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Primary Button Text</label>
                                <input type="text" name="settings[landing_hero_cta_1_text]" value="<?php echo htmlspecialchars($settings['landing_hero_cta_1_text'] ?? 'Enrol Your Ward', ENT_QUOTES, 'UTF-8'); ?>" class="w-full h-[46px] bg-slate-50 border border-slate-100 rounded-15 px-4 text-sm text-slate-700 outline-none">
                            </div>
                            <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Secondary Button Text</label>
                                <input type="text" name="settings[landing_hero_cta_2_text]" value="<?php echo htmlspecialchars($settings['landing_hero_cta_2_text'] ?? 'Student Login', ENT_QUOTES, 'UTF-8'); ?>" class="w-full h-[46px] bg-slate-50 border border-slate-100 rounded-15 px-4 text-sm text-slate-700 outline-none">
                            </div>
                        </div>

                        <!-- Stats Section -->
                        <h4 class="text-[10px] font-medium text-primary tracking-wider mb-4 mt-8">Hero Stats</h4>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-12">
                            <div class="grid grid-cols-2 gap-4 p-4 bg-slate-50 rounded-15 border border-slate-100">
                                <div class="space-y-1">
                                    <label class="text-[9px] font-medium text-slate-500 tracking-wider">Stat 1 Value</label>
                                    <input type="text" name="settings[landing_stat_1_value]" value="<?php echo $settings['landing_stat_1_value'] ?? '500+'; ?>" class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700 outline-none text-center">
                                </div>
                                <div class="space-y-1">
                                    <label class="text-[9px] font-medium text-slate-500 tracking-wider">Stat 1 Label</label>
                                    <input type="text" name="settings[landing_stat_1_label]" value="<?php echo $settings['landing_stat_1_label'] ?? 'Students'; ?>" class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700 outline-none text-center">
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-4 p-4 bg-slate-50 rounded-15 border border-slate-100">
                                <div class="space-y-1">
                                    <label class="text-[9px] font-medium text-slate-500 tracking-wider">Stat 2 Value</label>
                                    <input type="text" name="settings[landing_stat_2_value]" value="<?php echo $settings['landing_stat_2_value'] ?? '98%'; ?>" class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700 outline-none text-center">
                                </div>
                                <div class="space-y-1">
                                    <label class="text-[9px] font-medium text-slate-500 tracking-wider">Stat 2 Label</label>
                                    <input type="text" name="settings[landing_stat_2_label]" value="<?php echo $settings['landing_stat_2_label'] ?? 'Pass Rate'; ?>" class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700 outline-none text-center">
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-4 p-4 bg-slate-50 rounded-15 border border-slate-100">
                                <div class="space-y-1">
                                    <label class="text-[9px] font-medium text-slate-500 tracking-wider">Stat 3 Value</label>
                                    <input type="text" name="settings[landing_stat_3_value]" value="<?php echo $settings['landing_stat_3_value'] ?? '40+'; ?>" class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700 outline-none text-center">
                                </div>
                                <div class="space-y-1">
                                    <label class="text-[9px] font-medium text-slate-500 tracking-wider">Stat 3 Label</label>
                                    <input type="text" name="settings[landing_stat_3_label]" value="<?php echo $settings['landing_stat_3_label'] ?? 'Years Legacy'; ?>" class="w-full bg-white border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700 outline-none text-center">
                                </div>
                            </div>
                        </div>

                        <!-- Announcement Bar -->
                        <h4 class="text-[10px] font-medium text-primary tracking-wider mb-4 mt-8">Announcement Bar</h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-12">
                            <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Announcement Text</label>
                                <input type="text" name="settings[landing_announcement_text]" value="<?php echo $settings['landing_announcement_text'] ?? 'Academic Session Enrolment is Ongoing'; ?>" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none">
                            </div>
                            <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Phone Number</label>
                                <input type="text" name="settings[landing_announcement_phone]" value="<?php echo $settings['landing_announcement_phone'] ?? '+234 800 HWEB SCH'; ?>" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none">
                            </div>
                        </div>

                        <!-- CTA Banner -->
                        <h4 class="text-[10px] font-medium text-primary tracking-wider mb-4 mt-8">CTA Banner</h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Title</label>
                                <input type="text" name="settings[landing_cta_title]" value="<?php echo $settings['landing_cta_title'] ?? 'Ready to Give Your Child the Best?'; ?>" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none">
                            </div>
                            <div class="space-y-2">
                                <label class="text-[10px] font-medium text-slate-500 tracking-wider">Button Text</label>
                                <input type="text" name="settings[landing_cta_btn_text]" value="<?php echo $settings['landing_cta_btn_text'] ?? 'Apply Online Now'; ?>" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none">
                            </div>
                        </div>
                        <div class="mt-5 space-y-2">
                            <label class="text-[10px] font-medium text-slate-500 tracking-wider">Subtitle</label>
                            <textarea name="settings[landing_cta_subtitle]" rows="2" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none resize-none"><?php echo $settings['landing_cta_subtitle'] ?? 'Enrol your ward for the academic session. Limited spaces available for JSS 1 and SS 1 intake.'; ?></textarea>
                        </div>
                    </div>
                </div>

                <!-- Maintenance & Features Tab -->
                <div id="tab-maintenance" class="tab-content hidden space-y-6">
                    <div class="bg-white p-6 rounded-15 border border-slate-100 shadow-sm">
                        <h3 class="text-lg font-medium text-slate-900 mb-6">System Maintenance</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                             <div class="space-y-2">
                                 <label class="text-[10px] font-medium text-slate-500 tracking-wider">Maintenance Mode</label>
                                 <select name="settings[maintenance_mode]" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none h-[45px]">
                                     <option value="No" <?php echo ($settings['maintenance_mode'] ?? 'No') == 'No' ? 'selected' : ''; echo ''; ?>>Inactive (Live)</option>
                                     <option value="Yes" <?php echo ($settings['maintenance_mode'] ?? 'No') == 'Yes' ? 'selected' : ''; echo ''; ?>>Active (Restricted Access)</option>
                                 </select>
                             </div>
                             <div class="space-y-2">
                                 <label class="text-[10px] font-medium text-slate-500 tracking-wider">Feature Roller Mode</label>
                                 <select name="settings[feature_roller_mode]" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none h-[45px]">
                                     <option value="Standard" <?php echo ($settings['feature_roller_mode'] ?? 'Standard') == 'Standard' ? 'selected' : ''; echo ''; ?>>Standard (Public Modules Only)</option>
                                     <option value="Advanced" <?php echo ($settings['feature_roller_mode'] ?? 'Standard') == 'Advanced' ? 'selected' : ''; echo ''; ?>>Advanced (Internal/Beta Features)</option>
                                 </select>
                             </div>
                             <div class="space-y-2">
                                 <label class="text-[10px] font-medium text-slate-500 tracking-wider">Developer Access Token</label>
                                 <input type="text" name="settings[dev_access_key]" value="<?php echo $settings['dev_access_key'] ?? 'hweb_dev_root'; ?>" class="w-full bg-slate-50 border border-slate-100 rounded-15 px-4 py-3 text-sm text-slate-700 outline-none focus:border-primary/30 transition-all">
                                 <p class="text-[10px] text-slate-400 font-semibold mt-1">Usage: ?dev_access=YOUR_KEY</p>
                             </div>
                             <div class="p-6 bg-rose-50 rounded-15 border border-rose-100 flex items-start gap-4">
                                <div class="w-10 h-10 bg-rose-100 rounded-lg flex items-center justify-center text-rose-600 flex-shrink-0">
                                    <i data-lucide="alert-triangle" class="w-5 h-5"></i>
                                </div>
                                <div>
                                    <h4 class="text-sm font-medium text-rose-800">Safety Warning</h4>
                                    <p class="text-[11px] text-rose-600 mt-1">Maintenance mode blocks all non-administrative users. Use with caution during school hours.</p>
                                </div>
                             </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </form>
</div>

<script>
    function switchTab(tab) {
        document.querySelectorAll('.tab-content').forEach(c => c.classList.add('hidden'));
        document.querySelectorAll('.tab-btn').forEach(b => {
            b.classList.remove('bg-brand-blue', 'text-white', 'border-brand-blue');
            b.classList.add('bg-white', 'text-slate-600', 'border-[#E6E8EC]', 'hover:text-brand-blue', 'hover:bg-slate-50');
            const icon = b.querySelector('i');
            if (icon) icon.classList.remove('text-[#FDC801]');
        });
        const content = document.getElementById('tab-' + tab);
        if(content) content.classList.remove('hidden');
        const btn = document.getElementById('btn-' + tab);
        if(btn) {
            btn.classList.add('bg-brand-blue', 'text-white', 'border-brand-blue');
            btn.classList.remove('bg-white', 'text-slate-600', 'border-[#E6E8EC]', 'hover:text-brand-blue', 'hover:bg-slate-50');
            const icon = btn.querySelector('i');
            if (icon) icon.classList.add('text-[#FDC801]');
        }
    }
</script>

<?php render_footer(); ?>
