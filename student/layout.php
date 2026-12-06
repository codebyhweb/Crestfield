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

function render_student_header($title = "Student Portal")
{
    global $portalTheme;

    if (empty($portalTheme)) {
        $portalTheme = portal_shell_theme();
    }

    $studentName    = trim((string) ($_SESSION['student_name'] ?? 'Student'));
    // Live active cycle, not the sign-in snapshot — otherwise the portal chrome
    // keeps advertising a term the school has already closed.
    $currentSession = trim((string) currentSessionName());
    $currentTerm    = trim((string) currentTermName());
    $studentSub     = trim((string) ($_SESSION['student_code'] ?? $portalTheme['site_name']));

    $navGroups = [
        [
            'section' => null,
            'items'   => [
                [
                    'type'   => 'link',
                    'label'  => 'Dashboard',
                    'href'   => '/student/dashboard',
                    'icon'   => 'home',
                    'active' => isActive('/student/dashboard', true),
                ],
                [
                    'type'   => 'link',
                    'label'  => 'My Profile',
                    'href'   => '/student/profile',
                    'icon'   => 'user',
                    'active' => isActive('/student/profile'),
                ],
            ],
        ],
        [
            'section' => 'Academics',
            'items'   => [
                [
                    'type'   => 'link',
                    'label'  => 'Academic Results',
                    'href'   => '/student/academics/results',
                    'icon'   => 'award',
                    'active' => isActive('/student/academics/results') || isActive('/student/academics/result_detail'),
                ],
                [
                    'type'   => 'link',
                    'label'  => 'Performance',
                    'href'   => '/student/academics/analytics',
                    /* Lucide has 'bar-chart-3' only in older sets; 'chart-column' is the current name. */
                    'icon'   => 'chart-column',
                    'active' => isActive('/student/academics/analytics'),
                ],
                [
                    'type'   => 'link',
                    'label'  => 'Timetable',
                    'href'   => '/student/academics/timetable',
                    'icon'   => 'calendar-days',
                    'active' => isActive('/student/academics/timetable'),
                ],
                [
                    'type'   => 'link',
                    'label'  => 'Assignments',
                    'href'   => '/student/academics/assignments',
                    'icon'   => 'clipboard-list',
                    'active' => isActive('/student/academics/assignments') || isActive('/student/academics/assignment_detail') || isActive('/student/academics/assignment_submit'),
                ],
                [
                    'type'   => 'link',
                    'label'  => 'Learning Materials',
                    'href'   => '/student/academics/materials',
                    'icon'   => 'book-open',
                    'active' => isActive('/student/academics/materials'),
                ],
                [
                    'type'   => 'link',
                    'label'  => 'Attendance',
                    'href'   => '/student/academics/attendance',
                    'icon'   => 'calendar-check',
                    'active' => isActive('/student/academics/attendance'),
                ],
            ],
        ],
        [
            'section' => 'School Fees',
            'items'   => [
                [
                    'type'   => 'link',
                    'label'  => 'Fees & Bills',
                    'href'   => '/student/finance/fees',
                    /* 'file-invoice-dollar' is a Font Awesome name; Lucide's is 'receipt'. */
                    'icon'   => 'receipt',
                    'active' => isActive('/student/finance/fees') || isActive('/student/finance/receipt'),
                ],
                [
                    'type'   => 'link',
                    'label'  => 'Pay School Fees',
                    'href'   => '/student/finance/pay',
                    'icon'   => 'credit-card',
                    'active' => isActive('/student/finance/pay'),
                ],
            ],
        ],
        [
            'section' => 'Other Payments',
            'items'   => [
                [
                    'type'   => 'link',
                    'label'  => 'My Wallet',
                    'href'   => '/student/finance/wallet',
                    'icon'   => 'wallet',
                    'active' => isActive('/student/finance/wallet') || isActive('/student/finance/deposit'),
                ],
            ],
        ],
        [
            'section' => 'Services',
            'items'   => [
                [
                    'type'   => 'link',
                    'label'  => 'Announcements',
                    'href'   => '/student/communication/announcements',
                    'icon'   => 'megaphone',
                    'active' => isActive('/student/communication/announcements'),
                ],
                [
                    'type'   => 'link',
                    'label'  => 'Messages',
                    'href'   => '/student/communication/messages',
                    'icon'   => 'message-square',
                    'active' => isActive('/student/communication/messages'),
                ],
                [
                    'type'   => 'link',
                    'label'  => 'Account Settings',
                    'href'   => '/student/settings',
                    'icon'   => 'settings',
                    'active' => isActive('/student/settings'),
                ],
            ],
        ],
    ];

    portal_render_app_shell_start([
        'theme'         => $portalTheme,
        'show_nav'      => true,
        'title'         => (string) $title,
        'portal_label'  => 'Student Portal',
        'home_url'      => '/student/dashboard',
        'user_name'     => $studentName,
        'user_sub'      => $studentSub,
        'session_label' => 'Academic Session',
        'session_value' => $currentSession . ' · ' . $currentTerm,
        'logout_url'    => '/student/auth/logout',
        'nav_groups'    => $navGroups,
        'bell_title'    => 'Student Notices',
        'bell_href'     => '/student/communication/announcements',
        'bell_links'    => [
            ['label' => 'Announcements',     'href' => '/student/communication/announcements', 'icon' => 'fa-bullhorn'],
            ['label' => 'Pending Tasks',     'href' => '/student/academics/assignments',       'icon' => 'fa-tasks'],
            ['label' => 'Educator Messages', 'href' => '/student/communication/messages',      'icon' => 'fa-comments'],
        ],
        'profile_links' => [
            ['label' => 'My Profile',       'href' => '/student/profile',           'icon' => 'fa-user'],
            ['label' => 'Account Settings', 'href' => '/student/settings',          'icon' => 'fa-key'],
            ['label' => 'Academic Results', 'href' => '/student/academics/results', 'icon' => 'fa-graduation-cap'],
        ],
    ]);
}

function render_student_footer()
{
    portal_render_app_shell_end(true);
}

/**
 * Canonical page header — matches the Manage and Staff portals exactly.
 * Gold bar + Marcellus title + muted subtitle, with optional right-side actions.
 *
 * @param string      $title
 * @param string      $subtitle
 * @param string|null $actions  Pre-rendered HTML for the right-hand action area.
 * @return void
 */
function student_page_header(string $title, string $subtitle = '', ?string $actions = null): void
{
    ?>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3 min-w-0">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div class="min-w-0">
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;"><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></h2>
                <?php if ($subtitle !== ''): ?>
                    <p class="m-0 mt-1 text-[#5a6678] text-sm"><?php echo htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8'); ?></p>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($actions !== null && $actions !== ''): ?>
            <div class="flex items-center gap-2 flex-wrap"><?php echo $actions; ?></div>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Stat card matching the Manage portal.
 */
function student_stat_card(string $icon, string $value, string $label, string $bg = '#eef2f7', string $fg = 'var(--brand-blue)'): string
{
    return '<div class="stat-card">'
        . '<div class="ic" style="background:' . htmlspecialchars($bg, ENT_QUOTES, 'UTF-8') . ';color:' . htmlspecialchars($fg, ENT_QUOTES, 'UTF-8') . ';">'
        . '<i class="fas ' . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . '"></i></div>'
        . '<div class="min-w-0"><div class="stat-number">' . $value . '</div>'
        . '<div class="stat-label">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</div></div>'
        . '</div>';
}

/**
 * Empty state block matching the Manage portal.
 */
function student_empty_state(string $icon, string $message): string
{
    return '<div class="text-center py-10 text-[#9aa3b0]">'
        . '<i class="fas ' . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . ' text-3xl mb-3 block opacity-40"></i>'
        . '<p class="m-0 text-sm">' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p></div>';
}
