<?php
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../includes/portal_theme.php';

// Shared portal theme & colors (fetched dynamically from SQL system_settings)
$portalTheme     = portal_shell_theme();
$portalPrimary   = $portalTheme['primary'];
$portalSecondary = $portalTheme['secondary'];
$portalAccent    = $portalTheme['accent'];
$portalBg        = $portalTheme['bg'];
$isLight         = $portalTheme['is_light'];
$textColor       = $portalTheme['text_on_primary'];
$mutedColor      = $portalTheme['muted_on_primary'];

if (!function_exists('isActive')) {
    function isActive(string $path, bool $exact = false): bool
    {
        $current = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $current = rtrim($current, '/');
        $path    = rtrim($path, '/');
        if ($exact) {
            return ($current === $path || $current === $path . '/index' || $current === $path . '/index.php');
        }
        return (strpos($current, $path) === 0);
    }
}

if (!function_exists('manage_render_menu_items')) {
    function manage_render_menu_items(): void
    {
        $dashActive = isActive('/manage/dashboard', true);
        $stuActive  = isActive('/manage/students');
        $admActive  = isActive('/manage/admissions');
        $stfActive  = isActive('/manage/staff');
        $parActive  = isActive('/manage/parents', true);
        $acaActive  = isActive('/manage/academics');
        $resActive  = isActive('/manage/results');
        $attActive  = isActive('/manage/attendance');
        $ttActive   = isActive('/manage/timetable');
        $finActive  = (isActive('/manage/finance') || isActive('/manage/billing') || isActive('/manage/payments'));
        $comActive  = (isActive('/manage/announcements') || isActive('/manage/communication'));
        $repActive  = isActive('/manage/reports');
        $setActive  = (isActive('/manage/settings') && !isActive('/manage/users'));
        // Admin accounts + admin roles are their own nav group, not part of Settings.
        $admUsersActive = (isActive('/manage/users/admins') || isActive('/manage/users/admin-roles'));

        /*
         * Menu visibility is driven by the signed-in admin's role permissions
         * (Admin Roles → the module checkboxes). A module the role cannot VIEW
         * is not rendered. super_admin always sees everything.
         */
        $can = static function (string $module): bool {
            return portalCan($module, 'admin', 'can_view');
        };
        ?>
        <li>
            <a href="/manage/dashboard" class="<?php echo $dashActive ? 'active' : ''; ?>">
                <i class="fas fa-home"></i> Dashboard
            </a>
        </li>

        <?php if ($can('students') || $can('admissions')): ?>
        <li style="padding:14px 20px 4px; font-size:10px; color:rgba(255,255,255,0.35); text-transform:uppercase; letter-spacing:1.5px; font-weight:600;">STUDENTS &amp; ADMISSIONS</li>
        <?php if ($can('students')): ?>
        <li>
            <a href="javascript:void(0)" onclick="toggleSubMenu('students', this)" class="sub-toggle <?php echo $stuActive ? 'open active' : ''; ?>">
                <i class="fas fa-user-graduate"></i> Students <i class="fas fa-chevron-down ml-auto text-[10px] transition-transform"></i>
            </a>
            <ul class="sub-menu" id="sub-students" style="<?php echo $stuActive ? 'display:block;' : 'display:none;'; ?>">
                <li>
                    <a href="/manage/students" class="<?php echo isActive('/manage/students', true) ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Students
                    </a>
                </li>
                <li>
                    <a href="/manage/students/add" class="<?php echo isActive('/manage/students/add') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Admit Student
                    </a>
                </li>
            </ul>
        </li>
        <?php endif; ?>
        <?php if ($can('admissions')): ?>
        <li>
            <a href="/manage/admissions" class="<?php echo $admActive ? 'active' : ''; ?>">
                <i class="fas fa-graduation-cap"></i> Admissions
            </a>
        </li>
        <?php endif; ?>
        <?php endif; ?>

        <li style="padding:14px 20px 4px; font-size:10px; color:rgba(255,255,255,0.35); text-transform:uppercase; letter-spacing:1.5px; font-weight:600;">STAFF &amp; ACADEMICS</li>
        <?php if ($can('staff')): ?>
        <li>
            <a href="javascript:void(0)" onclick="toggleSubMenu('staff', this)" class="sub-toggle <?php echo $stfActive ? 'open active' : ''; ?>">
                <i class="fas fa-chalkboard-teacher"></i> Teachers &amp; Staff <i class="fas fa-chevron-down ml-auto text-[10px] transition-transform"></i>
            </a>
            <ul class="sub-menu" id="sub-staff" style="<?php echo $stfActive ? 'display:block;' : 'display:none;'; ?>">
                <li>
                    <a href="/manage/staff" class="<?php echo isActive('/manage/staff', true) ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> All Staff
                    </a>
                </li>
                <li>
                    <a href="/manage/staff/add" class="<?php echo isActive('/manage/staff/add') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Onboard Staff
                    </a>
                </li>
                <li>
                    <a href="/manage/staff/academic-assign" class="<?php echo isActive('/manage/staff/academic-assign') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Assign Academics
                    </a>
                </li>
                <li>
                    <a href="/manage/users/roles" class="<?php echo isActive('/manage/users/roles') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Staff Roles
                    </a>
                </li>
                <li>
                    <a href="/manage/users/role-assign" class="<?php echo isActive('/manage/users/role-assign') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Assign Staff Roles
                    </a>
                </li>
            </ul>
        </li>
        <?php endif; ?>
        <?php if ($can('parents')): ?>
        <li>
            <a href="/manage/parents" class="<?php echo $parActive ? 'active' : ''; ?>">
                <i class="fas fa-users"></i> Parents
            </a>
        </li>
        <?php endif; ?>
        <?php if ($can('academics')): ?>
        <li>
            <a href="javascript:void(0)" onclick="toggleSubMenu('academics', this)" class="sub-toggle <?php echo $acaActive ? 'open active' : ''; ?>">
                <i class="fas fa-book"></i> Academics <i class="fas fa-chevron-down ml-auto text-[10px] transition-transform"></i>
            </a>
            <ul class="sub-menu" id="sub-academics" style="<?php echo $acaActive ? 'display:block;' : 'display:none;'; ?>">
                <li>
                    <a href="/manage/academics/classes" class="<?php echo isActive('/manage/academics/classes') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Classes
                    </a>
                </li>
                <li>
                    <a href="/manage/academics/subjects" class="<?php echo isActive('/manage/academics/subjects') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Subjects
                    </a>
                </li>
                <li>
                    <a href="/manage/academics/class-subjects" class="<?php echo isActive('/manage/academics/class-subjects') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Subject Mapping
                    </a>
                </li>
                <li>
                    <a href="/manage/academics/promotion" class="<?php echo isActive('/manage/academics/promotion') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Promotion Wizard
                    </a>
                </li>
                <li>
                    <a href="/manage/academics/materials" class="<?php echo isActive('/manage/academics/materials') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Learning Materials
                    </a>
                </li>
            </ul>
        </li>
        <?php endif; ?>
        <?php if ($can('results')): ?>
        <li>
            <a href="javascript:void(0)" onclick="toggleSubMenu('results', this)" class="sub-toggle <?php echo $resActive ? 'open active' : ''; ?>">
                <i class="fas fa-file-alt"></i> Results <i class="fas fa-chevron-down ml-auto text-[10px] transition-transform"></i>
            </a>
            <ul class="sub-menu" id="sub-results" style="<?php echo $resActive ? 'display:block;' : 'display:none;'; ?>">
                <li>
                    <a href="/manage/results" class="<?php echo isActive('/manage/results', true) ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Result Registry
                    </a>
                </li>
                <li>
                    <a href="/manage/results/settings" class="<?php echo isActive('/manage/results/settings') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Result Settings
                    </a>
                </li>
                <li>
                    <a href="/manage/results/assessment-structure" class="<?php echo isActive('/manage/results/assessment-structure') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Assessment Structure
                    </a>
                </li>
            </ul>
        </li>
        <?php endif; ?>
        <?php if ($can('attendance')): ?>
        <li>
            <a href="javascript:void(0)" onclick="toggleSubMenu('attendance', this)" class="sub-toggle <?php echo $attActive ? 'open active' : ''; ?>">
                <i class="fas fa-calendar-check"></i> Attendance <i class="fas fa-chevron-down ml-auto text-[10px] transition-transform"></i>
            </a>
            <ul class="sub-menu" id="sub-attendance" style="<?php echo $attActive ? 'display:block;' : 'display:none;'; ?>">
                <li>
                    <a href="/manage/attendance" class="<?php echo isActive('/manage/attendance', true) ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Overview
                    </a>
                </li>
                <li>
                    <a href="/manage/attendance/history" class="<?php echo isActive('/manage/attendance/history') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Attendance Logs
                    </a>
                </li>
            </ul>
        </li>
        <?php endif; ?>
        <?php if ($can('timetable')): ?>
        <li>
            <a href="javascript:void(0)" onclick="toggleSubMenu('timetable', this)" class="sub-toggle <?php echo $ttActive ? 'open active' : ''; ?>">
                <i class="fas fa-clock"></i> Timetable <i class="fas fa-chevron-down ml-auto text-[10px] transition-transform"></i>
            </a>
            <ul class="sub-menu" id="sub-timetable" style="<?php echo $ttActive ? 'display:block;' : 'display:none;'; ?>">
                <li>
                    <a href="/manage/timetable" class="<?php echo isActive('/manage/timetable', true) ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Master View
                    </a>
                </li>
                <li>
                    <a href="/manage/timetable/setup" class="<?php echo isActive('/manage/timetable/setup') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Timetable Setup
                    </a>
                </li>
                <li>
                    <a href="/manage/timetable/teacher-view" class="<?php echo isActive('/manage/timetable/teacher-view') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Staff Schedules
                    </a>
                </li>
            </ul>
        </li>
        <?php endif; ?>

        <?php if ($can('fees') || $can('communication')): ?>
        <li style="padding:14px 20px 4px; font-size:10px; color:rgba(255,255,255,0.35); text-transform:uppercase; letter-spacing:1.5px; font-weight:600;">FINANCE &amp; COMMS</li>
        <?php endif; ?>
        <?php if ($can('fees')): ?>
        <li>
            <a href="javascript:void(0)" onclick="toggleSubMenu('finance', this)" class="sub-toggle <?php echo $finActive ? 'open active' : ''; ?>">
                <i class="fas fa-credit-card"></i> Finance <i class="fas fa-chevron-down ml-auto text-[10px] transition-transform"></i>
            </a>
            <ul class="sub-menu" id="sub-finance" style="<?php echo $finActive ? 'display:block;' : 'display:none;'; ?>">
                <li>
                    <a href="/manage/finance" class="<?php echo isActive('/manage/finance', true) ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Overview
                    </a>
                </li>
                <li>
                    <a href="/manage/finance/setup" class="<?php echo isActive('/manage/finance/setup') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Fee Setup
                    </a>
                </li>
                <li>
                    <a href="/manage/finance/collect" class="<?php echo isActive('/manage/finance/collect') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Record Payment
                    </a>
                </li>
                <li>
                    <a href="/manage/finance/logs" class="<?php echo isActive('/manage/finance/logs') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Collection Logs
                    </a>
                </li>
                <li>
                    <a href="/manage/finance/receipts" class="<?php echo isActive('/manage/finance/receipts') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Transfer Receipts
                    </a>
                </li>
                <li>
                    <a href="/manage/finance/debtors" class="<?php echo isActive('/manage/finance/debtors') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Debtors List
                    </a>
                </li>
                <li>
                    <a href="/manage/billing" class="<?php echo isActive('/manage/billing') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Platform Billing
                    </a>
                </li>
                <li>
                    <a href="/manage/payments/settings" class="<?php echo isActive('/manage/payments') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Payment Settings
                        <?php if ($can('results_access') || $can('fees')): ?>
                            <i class="fas fa-user-shield ml-1 text-[9px]" style="color:#FDC801;" title="Result access switch is Super Admin only"></i>
                        <?php endif; ?>
                    </a>
                </li>
            </ul>
        </li>
        <li>
            <a href="javascript:void(0)" onclick="toggleSubMenu('comms', this)" class="sub-toggle <?php echo $comActive ? 'open active' : ''; ?>">
                <i class="fas fa-bullhorn"></i> Communication <i class="fas fa-chevron-down ml-auto text-[10px] transition-transform"></i>
            </a>
            <ul class="sub-menu" id="sub-comms" style="<?php echo $comActive ? 'display:block;' : 'display:none;'; ?>">
                <li>
                    <a href="/manage/announcements" class="<?php echo isActive('/manage/announcements', true) ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Notice Board
                    </a>
                </li>
                <li>
                    <a href="/manage/announcements/create" class="<?php echo isActive('/manage/announcements/create') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Create Notice
                    </a>
                </li>
                <li>
                    <a href="/manage/communication" class="<?php echo isActive('/manage/communication', true) ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Message Center
                    </a>
                </li>
            </ul>
        </li>
        <?php endif; ?>

        <?php if ($can('reports') || $can('settings') || $can('users')): ?>
        <li style="padding:14px 20px 4px; font-size:10px; color:rgba(255,255,255,0.35); text-transform:uppercase; letter-spacing:1.5px; font-weight:600;">SYSTEM &amp; SETTINGS</li>
        <?php endif; ?>
        <?php if ($can('reports')): ?>
        <li>
            <a href="javascript:void(0)" onclick="toggleSubMenu('reports', this)" class="sub-toggle <?php echo $repActive ? 'open active' : ''; ?>">
                <i class="fas fa-chart-pie"></i> Analytics <i class="fas fa-chevron-down ml-auto text-[10px] transition-transform"></i>
            </a>
            <ul class="sub-menu" id="sub-reports" style="<?php echo $repActive ? 'display:block;' : 'display:none;'; ?>">
                <li>
                    <a href="/manage/reports" class="<?php echo isActive('/manage/reports', true) ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> System Health
                    </a>
                </li>
                <li>
                    <a href="/manage/reports/academic" class="<?php echo isActive('/manage/reports/academic') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Academic Trends
                    </a>
                </li>
                <li>
                    <a href="/manage/reports/finance" class="<?php echo isActive('/manage/reports/finance') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Financial Audits
                    </a>
                </li>
            </ul>
        </li>
        <?php endif; ?>
        <?php if ($can('users')): ?>
        <li style="padding:14px 20px 4px; font-size:10px; color:rgba(255,255,255,0.35); text-transform:uppercase; letter-spacing:1.5px; font-weight:600;">ADMINISTRATION</li>
        <li>
            <a href="javascript:void(0)" onclick="toggleSubMenu('admins', this)" class="sub-toggle <?php echo $admUsersActive ? 'open active' : ''; ?>">
                <i class="fas fa-user-shield"></i> Administrators <i class="fas fa-chevron-down ml-auto text-[10px] transition-transform"></i>
            </a>
            <ul class="sub-menu" id="sub-admins" style="<?php echo $admUsersActive ? 'display:block;' : 'display:none;'; ?>">
                <li>
                    <a href="/manage/users/admins" class="<?php echo isActive('/manage/users/admins') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Admin Accounts
                    </a>
                </li>
                <li>
                    <a href="/manage/users/admin-roles" class="<?php echo isActive('/manage/users/admin-roles') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Admin Roles
                    </a>
                </li>
            </ul>
        </li>
        <?php endif; ?>
        <?php if ($can('settings')): ?>
        <li>
            <a href="javascript:void(0)" onclick="toggleSubMenu('settings', this)" class="sub-toggle <?php echo $setActive ? 'open active' : ''; ?>">
                <i class="fas fa-cog"></i> Settings <i class="fas fa-chevron-down ml-auto text-[10px] transition-transform"></i>
            </a>
            <ul class="sub-menu" id="sub-settings" style="<?php echo $setActive ? 'display:block;' : 'display:none;'; ?>">
                <li>
                    <a href="/manage/settings" class="<?php echo isActive('/manage/settings', true) ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> School Profile
                    </a>
                </li>
                <li>
                    <a href="/manage/settings/sessions" class="<?php echo isActive('/manage/settings/sessions') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Academic Sessions
                    </a>
                </li>
                <li>
                    <a href="/manage/settings/security" class="<?php echo isActive('/manage/settings/security') ? 'active' : ''; ?>" style="padding-left:44px !important; font-size:13px;">
                        <span class="w-1 h-1 rounded-full bg-white/30 inline-block mr-2 transition-colors"></span> Security Centre
                    </a>
                </li>
            </ul>
        </li>
        <?php endif; ?>
        <?php
    }
}

function render_header(string $title = "Admin Dashboard", bool $showNav = true)
{
    global $portalTheme, $portalPrimary, $portalSecondary, $portalAccent, $portalBg, $isLight, $textColor, $mutedColor;

    if (empty($portalTheme)) {
        $portalTheme = portal_shell_theme();
    }

    $adminName      = trim((string) ($_SESSION['admin_name'] ?? 'Super Admin'));
    $adminInitials  = portal_name_initials($adminName, 'AD');
    $siteName       = $portalTheme['site_name'];
    $logoSrc        = $portalTheme['logo_src'];
    $schoolInitials = $portalTheme['initials'];
    $currentSession = $portalTheme['current_session'];
    $currentTerm    = $portalTheme['current_term'];
    $btnFg          = $portalTheme['btn_fg'];

    portal_render_head($portalTheme, $title);
    ?>
<body class="font-sans text-[#3a4250] bg-brand-bg antialiased m-0 min-h-screen">
<?php if ($showNav): ?>
    <!-- Desktop Sidebar -->
    <div class="sidebar hidden md:flex">
        <div class="sidebar-header flex items-center gap-3 text-left">
            <div class="w-10 h-10 rounded-full border-[1.5px] border-brand-gold flex items-center justify-center shrink-0 overflow-hidden bg-white">
                <?php if (!empty($logoSrc)): ?>
                    <img src="<?php echo htmlspecialchars($logoSrc, ENT_QUOTES, 'UTF-8'); ?>"
                         alt="<?php echo htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8'); ?>"
                         class="w-[85%] h-[85%] object-contain">
                <?php else: ?>
                    <span class="font-serif text-sm font-bold text-brand-blue">
                        <?php echo htmlspecialchars($schoolInitials, ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                <?php endif; ?>
            </div>
            <div class="leading-tight min-w-0">
                <div class="font-serif text-[15px] text-white truncate"><?php echo htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="text-[10.5px] text-white/45 tracking-wide uppercase mt-0.5 truncate">Administration</div>
            </div>
        </div>

        <ul class="sidebar-menu">
            <?php manage_render_menu_items(); ?>
        </ul>

        <div class="p-4 mx-1.5 border-t mt-auto" style="border-color: rgba(255,255,255,0.08);">
            <div class="flex items-center gap-3 mb-3">
                <div class="w-9 h-9 rounded-full bg-brand-gold flex items-center justify-center shrink-0">
                    <span class="font-serif text-sm font-bold" style="color: <?php echo htmlspecialchars($btnFg, ENT_QUOTES, 'UTF-8'); ?>;">
                        <?php echo htmlspecialchars($adminInitials, ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                </div>
                <div class="leading-tight min-w-0">
                    <div class="text-[13px] font-medium text-white truncate"><?php echo htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="text-[11px] text-white/50 truncate mt-0.5">Administrator</div>
                </div>
            </div>
            <a href="/manage/logout"
               class="block w-full text-center py-2 border border-white/10 rounded-lg text-[13px] font-medium text-white/70 hover:bg-white/10 hover:text-white transition-colors no-underline">
                Sign out
            </a>
        </div>
    </div>

    <!-- Mobile Backdrop & Sidebar -->
    <div id="mobileBackdrop" class="sidebar-backdrop md:hidden"></div>
    <div id="mobileSidebar" class="sidebar-mobile md:hidden">
        <div class="flex items-center justify-between px-5 py-5 shrink-0 border-b border-white/10">
            <a href="/manage/dashboard" class="flex items-center gap-3 no-underline min-w-0">
                <div class="w-10 h-10 rounded-full border-[1.5px] border-brand-gold flex items-center justify-center shrink-0 overflow-hidden bg-white">
                    <?php if (!empty($logoSrc)): ?>
                        <img src="<?php echo htmlspecialchars($logoSrc, ENT_QUOTES, 'UTF-8'); ?>"
                             alt="<?php echo htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8'); ?>"
                             class="w-[85%] h-[85%] object-contain">
                    <?php else: ?>
                        <span class="font-serif text-sm font-bold text-brand-blue">
                            <?php echo htmlspecialchars($schoolInitials, ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    <?php endif; ?>
                </div>
                <div class="leading-tight min-w-0">
                    <div class="font-serif text-[15px] text-white truncate">Administration</div>
                    <div class="text-[10.5px] text-white/45 tracking-wide uppercase mt-0.5 truncate">
                        <?php echo htmlspecialchars($currentSession, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                </div>
            </a>
            <button type="button" id="mobileMenuClose"
                    class="flex items-center justify-center w-8 h-8 rounded-lg text-white/70 hover:bg-white/10 transition-colors -mr-1"
                    aria-label="Close sidebar">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <ul class="sidebar-menu">
            <?php manage_render_menu_items(); ?>
        </ul>

        <div class="p-4 border-t border-white/10 mt-auto">
            <a href="/manage/logout"
               class="block w-full text-center py-2 border border-white/10 rounded-lg text-[13px] font-medium text-white/70 hover:bg-white/10 hover:text-white transition-colors no-underline">
                Sign out
            </a>
        </div>
    </div>

    <!-- Main Viewport -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto md:ml-[260px] ml-0">
        <header class="sticky top-0 z-20 flex items-center justify-between gap-4 px-4 sm:px-6 py-3.5 bg-white border-b border-[#E6E8EC]">
            <div class="flex items-center gap-3">
                <button id="mobileMenuBtn" type="button"
                        class="md:hidden text-brand-blue text-lg border-0 bg-transparent cursor-pointer p-1"
                        aria-label="Open sidebar menu">
                    <i class="fas fa-bars"></i>
                </button>
                <div class="hidden sm:block">
                    <span class="text-xs uppercase tracking-wider text-[#9aa3b0] font-semibold">Administrator</span>
                </div>
            </div>

            <div class="flex items-center gap-4">
                <div class="text-right hidden sm:block">
                    <div class="text-[11px] text-[#9aa3b0]">Active Session</div>
                    <div class="text-[13px] font-semibold text-brand-blue">
                        <?php echo htmlspecialchars($currentSession . ' · ' . $currentTerm, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                </div>

                <!-- Support Notification Bell -->
                <div class="relative support-bell-wrap">
                    <a href="/manage/announcements" aria-label="Notifications"
                       class="support-bell flex items-center justify-center w-10 h-10 rounded-full hover:bg-gray-100 transition-colors relative no-underline text-brand-blue">
                        <i class="fas fa-bell text-sm"></i>
                    </a>
                    <div class="support-bell-drop hidden absolute right-0 mt-2 w-72 bg-white rounded-2xl border border-[#eef0f3] shadow-xl z-50 overflow-hidden">
                        <div class="px-4 py-3 border-b border-[#eef0f3] flex items-center justify-between">
                            <span class="text-sm font-semibold text-brand-blue">Quick Controls</span>
                            <span class="text-[11px] text-[#9aa3b0]"><?php echo htmlspecialchars($currentTerm, ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <div class="py-1.5 text-[13px]">
                            <a href="/manage/admissions" class="flex items-center justify-between px-4 py-2.5 text-[#3a4250] hover:bg-gray-50 no-underline">
                                <span><i class="fas fa-user-plus w-4 text-center text-[#9aa3b0] mr-2"></i> Admissions Queue</span>
                                <span class="text-xs text-[#9aa3b0]">&rarr;</span>
                            </a>
                            <a href="/manage/announcements" class="flex items-center justify-between px-4 py-2.5 text-[#3a4250] hover:bg-gray-50 no-underline">
                                <span><i class="fas fa-bullhorn w-4 text-center text-[#9aa3b0] mr-2"></i> Notice Board</span>
                                <span class="text-xs text-[#9aa3b0]">&rarr;</span>
                            </a>
                            <a href="/manage/reports" class="flex items-center justify-between px-4 py-2.5 text-[#3a4250] hover:bg-gray-50 no-underline">
                                <span><i class="fas fa-chart-line w-4 text-center text-[#9aa3b0] mr-2"></i> System Health</span>
                                <span class="text-xs text-[#9aa3b0]">&rarr;</span>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- User Avatar Dropdown -->
                <div class="relative" id="avatarDropdown">
                    <button id="avatarBtn" type="button"
                            class="w-10 h-10 rounded-full bg-brand-blue flex items-center justify-center shrink-0 shadow-sm cursor-pointer hover:opacity-90 transition-opacity border-0">
                        <span class="font-serif text-sm font-bold text-brand-gold">
                            <?php echo htmlspecialchars($adminInitials, ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    </button>
                    <div id="dropdownMenu" class="hidden absolute right-0 top-full mt-2 w-52 bg-white border border-[#E6E8EC] rounded-xl shadow-lg py-1.5 z-50">
                        <div class="px-4 py-2 border-b border-[#E6E8EC] mb-1">
                            <div class="text-[13px] font-semibold text-brand-blue truncate"><?php echo htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8'); ?></div>
                            <div class="text-[11px] text-[#9aa3b0]">Administrator</div>
                        </div>
                        <a href="/manage/dashboard" class="flex items-center gap-2.5 px-4 py-2 text-sm text-[#3a4250] hover:bg-[#F4F5F8] transition-colors no-underline">
                            <i class="fas fa-home w-4 text-center text-[#9aa3b0]"></i> Dashboard
                        </a>
                        <a href="/manage/settings" class="flex items-center gap-2.5 px-4 py-2 text-sm text-[#3a4250] hover:bg-[#F4F5F8] transition-colors no-underline">
                            <i class="fas fa-sliders-h w-4 text-center text-[#9aa3b0]"></i> School Profile
                        </a>
                        <a href="/manage/users/roles" class="flex items-center gap-2.5 px-4 py-2 text-sm text-[#3a4250] hover:bg-[#F4F5F8] transition-colors no-underline">
                            <i class="fas fa-user-shield w-4 text-center text-[#9aa3b0]"></i> Roles &amp; Permissions
                        </a>
                        <a href="/manage/academics/classes" class="flex items-center gap-2.5 px-4 py-2 text-sm text-[#3a4250] hover:bg-[#F4F5F8] transition-colors no-underline">
                            <i class="fas fa-layer-group w-4 text-center text-[#9aa3b0]"></i> Classes
                        </a>
                        <a href="/manage/finance" class="flex items-center gap-2.5 px-4 py-2 text-sm text-[#3a4250] hover:bg-[#F4F5F8] transition-colors no-underline">
                            <i class="fas fa-wallet w-4 text-center text-[#9aa3b0]"></i> Finance Overview
                        </a>
                        <div class="border-t border-[#E6E8EC] mt-1 pt-1">
                            <a href="/manage/logout" class="flex items-center gap-2.5 px-4 py-2 text-sm text-red-600 hover:bg-red-50 transition-colors no-underline">
                                <i class="fas fa-sign-out-alt w-4 text-center"></i> Sign Out
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <div class="portal-content p-4 md:p-6 max-w-full w-full flex-1">
            <?php displayFlash(); ?>
<?php else: ?>
    <div class="min-h-screen w-full">
        <?php displayFlash(); ?>
<?php endif; ?>
<?php
}

function render_footer(bool $showNav = true)
{
    if ($showNav):
        ?>
        </div>
    </main>
<?php else: ?>
    </div>
<?php endif; ?>
<?php
    portal_render_scripts();
}
