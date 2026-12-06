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

function render_parent_header($title = "Parent Hub")
{
    global $portalTheme;

    if (empty($portalTheme)) {
        $portalTheme = portal_shell_theme();
    }

    $parentName = trim((string) ($_SESSION['parent_name'] ?? 'Parent / Guardian'));
    $parentId   = $_SESSION['parent_id'] ?? '000';

    $navGroups = [
        [
            'section' => null,
            'items'   => [
                [
                    'type'   => 'link',
                    'label'  => 'Dashboard',
                    'href'   => '/parent/dashboard',
                    'icon'   => 'home',
                    'active' => isActive('/parent/dashboard', true) || isActive('/parent/view_child'),
                ],
            ],
        ],
        [
            'section' => 'School Fees',
            'items'   => [
                [
                    'type'   => 'link',
                    'label'  => 'Fees & Bills',
                    'href'   => '/parent/finance/registry',
                    /* 'file-invoice-dollar' is a Font Awesome name; Lucide's is 'receipt'. */
                    'icon'   => 'receipt',
                    'active' => isActive('/parent/finance/registry') || isActive('/parent/finance/view_structure') || isActive('/parent/finance/receipt_view'),
                ],
                [
                    'type'   => 'link',
                    'label'  => 'Pay School Fees',
                    'href'   => '/parent/finance/payment',
                    'icon'   => 'credit-card',
                    'active' => isActive('/parent/finance/payment') || isActive('/parent/finance/pay'),
                ],
            ],
        ],
        [
            'section' => 'Other Payments',
            'items'   => [
                [
                    'type'   => 'link',
                    'label'  => 'Result Cards',
                    'href'   => '/parent/results/cards',
                    'icon'   => 'ticket',
                    'active' => isActive('/parent/results/cards'),
                ],
            ],
        ],
        [
            'section' => 'Services',
            'items'   => [
                [
                    'type'   => 'link',
                    'label'  => 'Bulletins',
                    'href'   => '/parent/communication/bulletin',
                    'icon'   => 'megaphone',
                    'active' => isActive('/parent/communication/bulletin'),
                ],
                [
                    'type'   => 'link',
                    'label'  => 'Messages',
                    'href'   => '/parent/communication/messages',
                    'icon'   => 'message-square',
                    'active' => isActive('/parent/communication/messages'),
                ],
                [
                    'type'   => 'link',
                    'label'  => 'Account Settings',
                    'href'   => '/parent/settings',
                    'icon'   => 'settings',
                    'active' => isActive('/parent/settings'),
                ],
            ],
        ],
    ];

    portal_render_app_shell_start([
        'theme'         => $portalTheme,
        'show_nav'      => true,
        'title'         => (string) $title,
        'portal_label'  => 'Parent Portal',
        'home_url'      => '/parent/dashboard',
        'user_name'     => $parentName,
        'user_sub'      => 'Parent ID: PR-' . $parentId,
        'session_label' => 'Active Session',
        'logout_url'    => '/parent/auth/logout',
        'nav_groups'    => $navGroups,
        'bell_title'    => 'Family Alerts',
        'bell_href'     => '/parent/communication/bulletin',
        'bell_links'    => [
            ['label' => 'School Bulletins',  'href' => '/parent/communication/bulletin', 'icon' => 'fa-bullhorn'],
            ['label' => 'Teacher Messages',  'href' => '/parent/communication/messages', 'icon' => 'fa-comments'],
            ['label' => 'School Fees',        'href' => '/parent/finance/registry',       'icon' => 'fa-receipt'],
        ],
        'profile_links' => [
            ['label' => 'Dashboard',        'href' => '/parent/dashboard',        'icon' => 'fa-th-large'],
            ['label' => 'Account Settings', 'href' => '/parent/settings',         'icon' => 'fa-user-cog'],
            ['label' => 'School Fees',      'href' => '/parent/finance/registry', 'icon' => 'fa-money-check-dollar'],
        ],
    ]);
}

function render_parent_footer()
{
    portal_render_app_shell_end(true);
}

/**
 * Canonical page header — matches the Manage, Staff and Student portals exactly.
 * Gold bar + Marcellus title + muted subtitle, with optional right-side actions.
 *
 * @param string      $title
 * @param string      $subtitle
 * @param string|null $actions  Pre-rendered HTML for the right-hand action area.
 * @return void
 */
function parent_page_header(string $title, string $subtitle = '', ?string $actions = null): void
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
function parent_stat_card(string $icon, string $value, string $label, string $bg = '#eef2f7', string $fg = 'var(--brand-blue)'): string
{
    return '<div class="stat-card">'
        . '<div class="ic" style="background:' . htmlspecialchars($bg, ENT_QUOTES, 'UTF-8') . ';color:' . htmlspecialchars($fg, ENT_QUOTES, 'UTF-8') . ';">'
        . '<i class="fas ' . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . '"></i></div>'
        . '<div style="min-width:0;flex:1 1 auto;"><div class="stat-number">' . $value . '</div>'
        . '<div class="stat-label">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</div></div>'
        . '</div>';
}

/**
 * Empty state block matching the Manage portal.
 */
function parent_empty_state(string $icon, string $message): string
{
    return '<div class="text-center py-10 text-[#9aa3b0]">'
        . '<i class="fas ' . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . ' text-3xl mb-3 block opacity-40"></i>'
        . '<p class="m-0 text-sm">' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p></div>';
}
