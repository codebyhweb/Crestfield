<?php
/**
 * Shared split-screen layout for Admissions Apply/Status and Portal Auth pages.
 * Dynamically uses SQL system_settings colors, school identity, and Jost typography.
 */

require_once __DIR__ . '/../core/functions.php';

function split_layout_theme(): array
{
    $siteName       = getSetting('school_name', SITE_NAME);
    $schoolMotto    = getSetting('school_motto', 'Excellence, Integrity, Innovation');
    $primaryColor   = getPortalColor('portal_primary_color', '#166534');
    $secondaryColor = getPortalColor('portal_secondary_color', '#d97706');
    $accentColor    = getPortalColor('portal_accent_color', '#dc2626');
    $bgColor        = getPortalColor('portal_bg_color', '#fefce8');
    $primaryDark    = adjustBrightness($primaryColor, -22);

    $primaryIsLight   = isLightColor($primaryColor);
    $secondaryIsLight = isLightColor($secondaryColor);

    $portalLogoUrl = trim((string)getSetting('portal_logo_url', ''));
    $schoolLogo    = trim((string)getSetting('school_logo', ''));
    $logoSrc       = '';
    if ($portalLogoUrl !== '') {
        $logoSrc = $portalLogoUrl;
    } elseif ($schoolLogo !== '' && file_exists(__DIR__ . '/../uploads/settings/' . $schoolLogo)) {
        $logoSrc = '/uploads/settings/' . rawurlencode($schoolLogo);
    }

    $words = preg_split('/\s+/', trim($siteName));
    $initials = '';
    if (count($words) >= 2) {
        $initials = strtoupper(substr($words[0], 0, 1) . substr($words[1], 0, 1));
    } else {
        $caps = preg_replace('/[^A-Z]/', '', $siteName);
        $initials = strlen($caps) >= 2 ? substr($caps, 0, 2) : strtoupper(substr($siteName, 0, 2));
    }
    if ($initials === '') {
        $initials = 'HS';
    }

    return [
        'site_name'       => $siteName,
        'school_motto'    => $schoolMotto,
        'primary'         => $primaryColor,
        'primary_dark'    => $primaryDark,
        'secondary'       => $secondaryColor,
        'accent'          => $accentColor,
        'bg'              => $bgColor,
        'dark_gold'       => $secondaryIsLight ? adjustBrightness($secondaryColor, -40) : $secondaryColor,
        'left_fg'         => $primaryIsLight ? '#0f172a' : '#ffffff',
        'left_muted'      => $primaryIsLight ? '#334155' : 'rgba(255,255,255,0.78)',
        'left_subtle'     => $primaryIsLight ? '#64748b' : 'rgba(255,255,255,0.52)',
        'btn_fg'          => $primaryIsLight ? '#0f172a' : '#ffffff',
        'logo_src'        => $logoSrc,
        'initials'        => $initials,
        'primary_is_light'=> $primaryIsLight,
    ];
}

function render_split_page_start(array $cfg = []): array
{
    $t = split_layout_theme();
    $pageTitle      = $cfg['page_title'] ?? $t['site_name'];
    $brandSubtitle  = $cfg['brand_subtitle'] ?? $t['school_motto'];
    $brandUrl       = $cfg['brand_url'] ?? '/';
    $heroTitleHtml  = $cfg['hero_title_html'] ?? 'Welcome<br>back.';
    $heroDesc       = $cfg['hero_desc'] ?? 'Enter your credentials to proceed.';
    $eyebrow        = $cfg['eyebrow'] ?? 'Access';
    $panelTitle     = $cfg['panel_title'] ?? 'Sign In';
    $rightMaxWidth  = $cfg['right_max_width'] ?? 'max-w-[440px]';
    $enableTomSelect = !empty($cfg['enable_tomselect']);

    // SEO control. The admission funnel is public and indexable; every portal
    // sign-in screen is private and must stay out of search and AI answers.
    $seoIndex       = $cfg['seo_index'] ?? true;
    $seoTitle       = $cfg['seo_title'] ?? ($pageTitle . ' - ' . $t['site_name']);
    $seoDescription = $cfg['seo_description'] ?? '';
    $seoPath        = $cfg['seo_path'] ?? (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    $seoKeywords    = $cfg['seo_keywords'] ?? null;
    $seoFaq         = $cfg['seo_faq'] ?? null;
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle . ' - ' . $t['site_name'], ENT_QUOTES, 'UTF-8'); ?></title>
<?php require __DIR__ . '/seo_head.php'; ?>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '<?php echo $t['primary']; ?>',
                        secondary: '<?php echo $t['secondary']; ?>',
                        accent: '<?php echo $t['accent']; ?>',
                        'brand-blue': '<?php echo $t['primary']; ?>',
                        'brand-blue-dark': '<?php echo $t['primary_dark']; ?>',
                        'brand-gold': '<?php echo $t['secondary']; ?>',
                        'brand-darkgold': '<?php echo $t['dark_gold']; ?>',
                    },
                    fontFamily: {
                        sans: ['Jost', 'sans-serif'],
                        serif: ['Marcellus', 'serif'],
                    }
                }
            }
        }
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Jost:wght@400;500;600;700&family=Marcellus&display=swap" rel="stylesheet">
    <?php if ($enableTomSelect): ?>
        <link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.css" rel="stylesheet">
        <script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
    <?php endif; ?>
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        body {
            font-family: Jost, sans-serif;
        }
        @media (max-width: 767px) {
            .left-panel { min-height: 290px !important; padding: 2rem 1.5rem !important; }
            .right-panel { padding: 2rem 1.5rem !important; }
        }
        @media (min-width: 768px) {
            .left-panel { min-height: 100vh; }
            .right-panel { min-height: 100vh; }
        }
        /* Flash toast animations */
        @keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        @keyframes fadeOut { from { opacity: 1; } to { opacity: 0; transform: translateX(50px); } }
        .toast-slide-in { animation: slideIn 0.35s ease-out; }
        .toast-fade-out { animation: fadeOut 0.4s ease-in forwards; }

        /* Marquee Programme Updates */
        .marquee-track { animation: marqueeScroll 35s linear infinite; }
        .marquee-track:hover { animation-play-state: paused; }
        @keyframes marqueeScroll { 0% { transform: translateX(0); } 100% { transform: translateX(-50%); } }

        /* TomSelect overrides */
        .ts-wrapper { padding: 0 !important; border: none !important; background: transparent !important; box-shadow: none !important; position: relative !important; width: 100%; }
        .ts-wrapper .ts-control { border: 1px solid #d7dbe2 !important; border-radius: 9px !important; padding: 0.75rem 1rem !important; font-size: 15px !important; color: <?php echo $t['primary']; ?> !important; font-family: Jost, sans-serif !important; min-height: 48px !important; box-shadow: none !important; background: #ffffff !important; }
        .ts-wrapper.single .ts-control { display: flex; flex-wrap: nowrap; align-items: center; }
        .ts-wrapper.single .ts-control .item { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: calc(100% - 20px); flex-shrink: 0; }
        .ts-wrapper .ts-control input { font-size: 15px !important; color: <?php echo $t['primary']; ?> !important; min-width: 0 !important; font-family: Jost, sans-serif !important; }
        .ts-wrapper.focus .ts-control { border-color: <?php echo $t['primary']; ?> !important; box-shadow: 0 0 0 1px <?php echo $t['primary']; ?> !important; }
        .ts-dropdown { border-color: #d7dbe2 !important; border-radius: 0 0 9px 9px !important; font-family: Jost, sans-serif !important; font-size: 14px !important; color: #3a4250 !important; position: absolute; z-index: 99999; }
        .ts-wrapper .ts-dropdown .active { background: #eef0f3 !important; color: <?php echo $t['primary']; ?> !important; }
        .ts-wrapper .ts-dropdown .highlight { background: <?php echo $t['secondary']; ?>40 !important; }
    </style>
</head>
<body class="font-sans text-[#3a4250] bg-[#eef0f3] antialiased m-0">
<?php
displayFlash();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && function_exists('restoreFlashOldInput')) {
    $restoredOld = restoreFlashOldInput();
    if (!empty($restoredOld)) {
        $_POST = array_merge($_POST, $restoredOld);
    }
}
?>
<div class="min-h-screen flex flex-col md:flex-row bg-white">
    <!-- Left Branding Panel -->
    <div class="left-panel flex-1 basis-[380px] bg-brand-blue flex flex-col justify-between relative overflow-hidden p-10 md:p-14 lg:p-16" style="color: <?php echo $t['left_fg']; ?>;">
        <div class="absolute -right-[90px] -top-[90px] w-[280px] h-[280px] rounded-full border border-brand-gold/20 pointer-events-none"></div>
        <div class="absolute -left-[110px] -bottom-[120px] w-[260px] h-[260px] rounded-full bg-white/5 pointer-events-none"></div>

        <a href="<?php echo htmlspecialchars($brandUrl, ENT_QUOTES, 'UTF-8'); ?>" class="relative flex items-center gap-3.5 hover:opacity-90 transition-opacity w-fit">
            <div class="w-[54px] h-[54px] rounded-full border-2 border-brand-gold flex items-center justify-center shrink-0 overflow-hidden bg-white">
                <?php if ($t['logo_src'] !== ''): ?>
                    <img src="<?php echo htmlspecialchars($t['logo_src'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($t['site_name'], ENT_QUOTES, 'UTF-8'); ?>" class="w-[85%] h-[85%] object-contain">
                <?php else: ?>
                    <span class="text-base font-bold text-brand-blue"><?php echo htmlspecialchars($t['initials'], ENT_QUOTES, 'UTF-8'); ?></span>
                <?php endif; ?>
            </div>
            <div class="leading-tight">
                <div class="font-serif text-base font-semibold" style="color: <?php echo $t['left_fg']; ?>;"><?php echo htmlspecialchars($t['site_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="text-[11.5px] mt-0.5" style="color: <?php echo $t['left_subtle']; ?>;"><?php echo htmlspecialchars($brandSubtitle, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
        </a>

        <div class="relative my-10 md:my-8">
            <div class="w-[42px] h-[3px] bg-brand-gold mb-5"></div>
            <h1 class="font-serif text-3xl sm:text-4xl lg:text-[42px] font-semibold leading-[1.14] mb-3.5" style="color: <?php echo $t['left_fg']; ?>;">
                <?php echo $heroTitleHtml; ?>
            </h1>
            <p class="text-[15px] leading-[1.7] max-w-[400px] m-0" style="color: <?php echo $t['left_muted']; ?>;">
                <?php echo htmlspecialchars($heroDesc, ENT_QUOTES, 'UTF-8'); ?>
            </p>
        </div>

        <div class="relative text-xs hidden md:block" style="color: <?php echo $t['left_subtle']; ?>;">
            &copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($t['site_name'], ENT_QUOTES, 'UTF-8'); ?>. All rights reserved.
        </div>
    </div>

    <!-- Right Content Panel -->
    <div class="right-panel flex-1 basis-[480px] flex flex-col items-center justify-center p-10 md:p-14 lg:p-16 bg-white">
        <div class="w-full max-w-full flex-1 flex flex-col justify-center">
            <div class="text-xs tracking-[0.14em] uppercase text-brand-darkgold font-semibold mb-2"><?php echo htmlspecialchars($eyebrow, ENT_QUOTES, 'UTF-8'); ?></div>
            <h2 class="font-serif text-2xl sm:text-3xl font-semibold text-brand-blue mb-5"><?php echo htmlspecialchars($panelTitle, ENT_QUOTES, 'UTF-8'); ?></h2>
    <?php
    return $t;
}

function render_split_page_end(array $cfg = []): void
{
    $t = split_layout_theme();
    $enableTomSelect = !empty($cfg['enable_tomselect']);
    ?>
        </div>
        <div class="block md:hidden text-center text-xs text-[#9aa3b0] mt-8 pt-4 w-full">
            &copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($t['site_name'], ENT_QUOTES, 'UTF-8'); ?>. All rights reserved.
        </div>
    </div>
</div>

<script>
document.addEventListener('submit', function(e) {
    if (e.target && e.target.tagName === 'FORM') {
        var btn = e.target.querySelector('button[type="submit"], input[type="submit"]');
        if (btn && !btn.disabled) {
            if (!btn.dataset.processing) {
                btn.dataset.processing = 'true';
                setTimeout(function() {
                    btn.disabled = true;
                    btn.classList.add('opacity-70', 'cursor-not-allowed');
                    var spinner = '<svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-current inline-block" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>';
                    if (btn.tagName === 'BUTTON') {
                        btn.innerHTML = spinner + 'Processing...';
                    } else {
                        btn.value = 'Processing...';
                    }
                }, 10);
            }
        }
    }
});
<?php if ($enableTomSelect): ?>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('select').forEach(function(el) {
        if (el.closest('.ts-wrapper')) return;
        if (el.hasAttribute('data-ts') && el.getAttribute('data-ts') === 'false') return;
        try {
            new TomSelect(el, { create: false, maxOptions: 200, dropdownParent: 'body' });
        } catch (err) {}
    });
});
<?php endif; ?>
if (window.lucide) {
    lucide.createIcons();
}
</script>
<?php if (function_exists('portal_render_password_toggle_script')) { portal_render_password_toggle_script(); } ?>
</body>
</html>
    <?php
}

