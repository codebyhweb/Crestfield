<?php
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../core/Impersonation.php';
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

function render_header(string $title = "Educator Dashboard", bool $showNav = true)
{
    global $portalTheme, $portalPrimary, $portalSecondary, $portalAccent, $portalBg, $isLight, $textColor, $mutedColor;

    if (empty($portalTheme)) {
        $portalTheme = portal_shell_theme();
    }

    $staffName = trim((string) ($_SESSION['staff_name'] ?? 'Educator'));

    /*
     * Menu visibility is driven by the staff role's permissions
     * (Manage → Teachers & Staff → Staff Roles). A module the role cannot
     * VIEW is not rendered. Roles with no rows at all see nothing.
     */
    $staffCan = static function (string $module): bool {
        return portalCan($module, 'staff', 'can_view');
    };

    /*
     * Attendance is a CLASS TEACHER duty, so the menu entry is only shown when
     * the signed-in teacher is the class teacher of at least one class. This
     * mirrors the server-side guard on /staff/attendance — a subject teacher
     * who merely has classes assigned does not get an entry that opens a
     * locked page.
     */
    $attendanceClasses = [];
    try {
        $navDb = new Database();
        $attendanceClasses = staffAttendanceClasses($navDb, (int) ($_SESSION['staff_id'] ?? 0));
    } catch (Throwable $e) {
        $attendanceClasses = [];
    }

    $navGroups = [
        [
            'section' => null,
            'items'   => [
                [
                    'type'   => 'link',
                    'label'  => 'Dashboard',
                    'href'   => '/staff/dashboard',
                    'icon'   => 'layout-dashboard',
                    'active' => isActive('/staff/dashboard', true),
                ],
            ],
        ],
        [
            'section' => 'Academics',
            'items'   => array_values(array_filter([
                $staffCan('academics') ? [
                    'type'   => 'link',
                    'label'  => 'My Classes',
                    'href'   => '/staff/academics/classes',
                    'icon'   => 'users',
                    'active' => isActive('/staff/academics/classes') || isActive('/staff/academics/class-view'),
                ] : null,
                $staffCan('academics') ? [
                    'type'   => 'link',
                    'label'  => 'Subjects',
                    'href'   => '/staff/academics/subjects',
                    'icon'   => 'book',
                    'active' => isActive('/staff/academics/subjects') || isActive('/staff/academics/subject-view') || isActive('/staff/academics/performance'),
                ] : null,
                $staffCan('materials') ? [
                    'type'   => 'group',
                    'id'     => 'materials',
                    'label'  => 'Materials',
                    'icon'   => 'folder-open',
                    'active' => isActive('/staff/materials'),
                    'links'  => [
                        ['label' => 'All Resources',      'href' => '/staff/materials',                   'active' => isActive('/staff/materials', true)],
                        ['label' => 'Post Assignment',    'href' => '/staff/materials/create-assignment', 'active' => isActive('/staff/materials/create-assignment')],
                        ['label' => 'Create Lesson Note', 'href' => '/staff/materials/create-note',       'active' => isActive('/staff/materials/create-note')],
                    ],
                ] : null,
                $staffCan('timetable') ? [
                    'type'   => 'link',
                    'label'  => 'Timetable',
                    'href'   => '/staff/timetable',
                    'icon'   => 'calendar-clock',
                    'active' => isActive('/staff/timetable'),
                ] : null,
            ])),
        ],
        [
            'section' => 'Activities',
            'items'   => array_values(array_filter([
                /*
                 * Attendance is a CLASS TEACHER duty: showing it to every
                 * teacher who has a class assignment just ends in a locked
                 * empty page. The class-teacher check is the same one the
                 * attendance page enforces server-side.
                 */
                ($staffCan('attendance') && !empty($attendanceClasses ?? [])) ? [
                    'type'   => 'link',
                    'label'  => 'Attendance',
                    'href'   => '/staff/attendance',
                    'icon'   => 'calendar-check',
                    'active' => isActive('/staff/attendance'),
                ] : null,
                /*
                 * "My Students" lists every learner in the class(es) where the
                 * teacher is the CLASS TEACHER (`classes.class_teacher_id`) —
                 * the same authority as attendance. It is hidden for teachers
                 * with no class so it never opens an empty page.
                 */
                ($staffCan('academics') && !empty($attendanceClasses ?? [])) ? [
                    'type'   => 'link',
                    'label'  => 'My Students',
                    'href'   => '/staff/students/my-students',
                    'icon'   => 'graduation-cap',
                    'active' => isActive('/staff/students/my-students') || isActive('/staff/students/view'),
                ] : null,
                $staffCan('results') ? [
                    'type'   => 'link',
                    'label'  => 'Academic Results',
                    'href'   => '/staff/results',
                    'icon'   => 'award',
                    /*
                     * `isActive()` is a PREFIX match, so the plain
                     * isActive('/staff/results') also lit up while the teacher
                     * was on /staff/results/assessment-structure — two items
                     * highlighted at once. An exact match keeps the parent item
                     * exclusive; the sub-page owns its own flag below.
                     */
                    'active' => isActive('/staff/results', true) || isActive('/staff/academics/assessment-entry'),
                ] : null,
                /*
                 * Class teachers set the scoring shape for their own class.
                 * `staffIsClassTeacher()` is the same authority attendance uses,
                 * so a teacher with no class never sees a dead menu item.
                 */
                ($staffCan('results') && !empty($attendanceClasses)) ? [
                    'type'   => 'link',
                    'label'  => 'Score Structure',
                    'href'   => '/staff/results/assessment-structure',
                    /*
                     * Sidebar icons are rendered as LUCIDE names
                     * (portal_render_nav_items → data-lucide). 'sliders-h' is
                     * the Font Awesome name and Lucide has no such icon, so it
                     * rendered as an empty <i>. The Lucide equivalent is
                     * 'sliders-horizontal'.
                     */
                    'icon'   => 'sliders-horizontal',
                    'active' => isActive('/staff/results/assessment-structure'),
                ] : null,
                $staffCan('communication') ? [
                    'type'   => 'link',
                    'label'  => 'Announcements',
                    'href'   => '/staff/announcements',
                    'icon'   => 'megaphone',
                    'active' => isActive('/staff/announcements'),
                ] : null,
            ])),
        ],
        [
            'section' => 'Account',
            'items'   => [
                [
                    'type'   => 'group',
                    'id'     => 'profile',
                    'label'  => 'My Profile',
                    'icon'   => 'user',
                    'active' => isActive('/staff/profile'),
                    'links'  => [
                        ['label' => 'Profile Overview',    'href' => '/staff/profile',          'active' => isActive('/staff/profile', true)],
                        ['label' => 'Edit Portfolio',      'href' => '/staff/profile/edit',     'active' => isActive('/staff/profile/edit')],
                        ['label' => 'Settings & Security', 'href' => '/staff/profile/settings', 'active' => isActive('/staff/profile/settings')],
                        ['label' => 'Password Rotation',   'href' => '/staff/profile/security', 'active' => isActive('/staff/profile/security')],
                        ['label' => 'HR Documents Vault',  'href' => '/staff/profile/vault',    'active' => isActive('/staff/profile/vault')],
                    ],
                ],
            ],
        ],
    ];

    // Drop any section whose items were all filtered out by permissions.
    $navGroups = array_values(array_filter($navGroups, static function ($g) {
        return !empty($g['items']);
    }));

    portal_render_app_shell_start([
        'theme'         => $portalTheme,
        'show_nav'      => $showNav,
        'title'         => $title,
        'portal_label'  => 'Staff Portal',
        'home_url'      => '/staff/dashboard',
        'user_name'     => $staffName,
        'user_sub'      => 'Academic Educator',
        'session_label' => 'Active Session',
        'logout_url'    => '/staff/auth/logout',
        'nav_groups'    => $navGroups,
        'bell_title'    => 'Educator Alerts',
        'bell_href'     => '/staff/announcements',
        'bell_links'    => [
            ['label' => 'Attendance',   'href' => '/staff/attendance',    'icon' => 'fa-clipboard-check'],
            ['label' => 'Academic Results',      'href' => '/staff/results',       'icon' => 'fa-award'],
            ['label' => 'Announcements & Memos', 'href' => '/staff/announcements', 'icon' => 'fa-bullhorn'],
        ],
        'profile_links' => [
            ['label' => 'My Profile',          'href' => '/staff/profile',          'icon' => 'fa-user'],
            ['label' => 'Settings & Security', 'href' => '/staff/profile/settings', 'icon' => 'fa-key'],
            ['label' => 'Teaching Timetable',  'href' => '/staff/timetable',        'icon' => 'fa-calendar-alt'],
        ],
    ]);
}

function render_footer(bool $showNav = true){
    portal_render_app_shell_end($showNav);
}

/**
 * Canonical page header — matches the Manage portal exactly.
 * Gold bar + Marcellus title + muted subtitle, with optional right-side actions.
 *
 * @param string      $title    Page title
 * @param string      $subtitle Short description under the title
 * @param string|null $actions  Raw HTML rendered on the right (buttons/links)
 */
function staff_page_header(string $title, string $subtitle = '', ?string $actions = null): void
{
    ?>
<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;"><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></h2>
            <?php if ($subtitle !== ''): ?>
            <p class="m-0 mt-1 text-[#5a6678] text-sm"><?php echo htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
        </div>
    </div>
    <?php if ($actions): ?>
    <div class="flex items-center gap-2"><?php echo $actions; ?></div>
    <?php endif; ?>
</div>
    <?php
}

/**
 * Stat card matching the Manage portal.
 *
 * @param string $icon    Font Awesome class, e.g. "fa-user-graduate"
 * @param string $value   Already-formatted value
 * @param string $label   Caption
 * @param string $bg      Icon background colour
 * @param string $fg      Icon foreground colour
 */
function staff_stat_card(string $icon, string $value, string $label, string $bg = '#eef2f7', string $fg = 'var(--brand-blue)'): void
{
    ?>
<div class="stat-card">
    <div class="ic" style="background:<?php echo $bg; ?>;color:<?php echo $fg; ?>;"><i class="fas <?php echo $icon; ?>"></i></div>
    <div style="min-width:0;flex:1 1 auto;">
        <div class="stat-number"><?php echo $value; ?></div>
        <div class="stat-label"><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></div>
    </div>
</div>
    <?php
}

/**
 * Consistent "empty state" block matching the Manage portal.
 */
function staff_empty_state(string $icon, string $message): void
{
    ?>
<div style="text-align:center; padding:48px; color:#9ca3af;">
    <i class="fas <?php echo $icon; ?>" style="font-size:32px; display:block; margin-bottom:12px; opacity:.4;"></i>
    <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
</div>
    <?php
}

/**
 * Status pill helper (colour by status text).
 */
function staff_status_pill(string $status): string
{
    $s = strtolower(trim($status));
    if (in_array($s, ['active', 'published', 'completed', 'present', 'graded'], true)) {
        return 'pill-green';
    }
    if (in_array($s, ['inactive', 'suspended', 'absent', 'failed', 'overdue'], true)) {
        return 'pill-red';
    }
    return 'pill-amber';
}
