<?php
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/public_sections.php';
require_once __DIR__ . '/site_identity.php';
?>
<?php
/**
 * Returns the current page slug for active nav highlighting
 */
function currentPageSlug() {
    $uri = $_SERVER['REQUEST_URI'] ?? '/';
    $path = parse_url($uri, PHP_URL_PATH);
    $path = trim((string)$path, '/');
    return $path ?: 'home';
}
$currentPage = currentPageSlug();

// Single source of truth: values saved in Manage → Settings (system_settings).
// Blank or missing rows fall back to .env instead of a hard-coded placeholder.
$identity       = site_identity();
$siteName       = $identity['name'];
$primaryColor   = $identity['primary'];
$secondaryColor = $identity['secondary'];
$accentColor    = $identity['accent'];
$bgColor        = $identity['background'];
$darkColor      = adjustBrightness($primaryColor, -35);
$announceText   = getSetting('landing_announcement_text', 'Academic Session Enrolment is Ongoing');
$announcePhone  = getSetting('landing_announcement_phone', $identity['phone']);
$schoolMotto    = $identity['motto'];
$foundedYear    = $identity['founded_year'];
$schoolAddress  = $identity['address'];
$schoolPhone    = $identity['phone'];
$schoolPhone2   = $identity['phone_2'];
$schoolEmail    = $identity['email'];
$schoolAdmEmail = $identity['admissions_email'];
$shortName      = $identity['short_name'];
$shortDisplay   = $identity['short_name'];
$fontFamily     = getSetting('portal_font_family', 'Jost');
$fontStack      = "Jost, sans-serif";
$logoSrc        = $identity['logo_src'];
$initials       = $identity['initials'];
$phoneLinks     = site_phone_links();
$emailLinks     = site_email_links();

// Contrast-aware color helpers
$primaryIsLight   = isLightColor($primaryColor);
$secondaryIsLight = isLightColor($secondaryColor);
$bgIsLight        = isLightColor($bgColor);
$headerTextColor  = $primaryIsLight ? '#0f172a' : '#ffffff';
$headerTextMuted  = $primaryIsLight ? '#475569' : 'rgba(255,255,255,0.75)';
$secondaryBtnText = $secondaryIsLight ? '#0f172a' : '#ffffff';
$secondaryOnLight = $secondaryIsLight ? adjustBrightness($secondaryColor, -40) : $secondaryColor;
$ctaBannerText    = $secondaryIsLight ? $primaryColor : '#ffffff';
$ctaBannerMuted   = $secondaryIsLight ? adjustBrightness($primaryColor, 20) : 'rgba(255,255,255,0.88)';
$ctaBannerBtnBg   = $primaryColor;
$ctaBannerBtnText = $primaryIsLight ? '#0f172a' : '#ffffff';

$activeSess     = getActiveSession();
$currentSession = $activeSess->name ?? getSetting('current_session', date('Y') . '/' . (date('Y') + 1));
$currentTerm    = $activeSess->term ?? getSetting('current_term', 'First Term');

$pageTitle = $pageTitle ?? ($siteName . ' – ' . $schoolMotto);

// Streamlined navigation for OGWNPS (authentic to school offerings)
$navItems = [
    'home' => ['label' => 'Home', 'url' => '/'],
    'about' => ['label' => 'About Us', 'url' => '/about'],
    'academics' => ['label' => 'Academics', 'url' => '/academics'],
    'admission' => ['label' => 'Admissions', 'url' => '/admission'],
    'gallery' => ['label' => 'Gallery', 'url' => '/gallery'],
    'contact' => ['label' => 'Contact', 'url' => '/contact'],
];

$isActive = function($key) use ($currentPage) {
    if ($key === 'home') {
        return $currentPage === 'home';
    }
    if ($key === 'about') {
        return in_array($currentPage, ['about', 'vision-mission', 'history', 'leadership', 'anthem', 'benefits', 'testimonials'], true);
    }
    if ($key === 'academics') {
        return $currentPage === 'academics'
            || $currentPage === 'programmes'
            || strpos($currentPage, 'programmes/') === 0
            || $currentPage === 'academic-experience';
    }
    if ($key === 'admission') {
        return in_array($currentPage, ['admission', 'admission/apply', 'admission/status', 'apply', 'eligibility', 'fees'], true);
    }
    if ($key === 'gallery') {
        return $currentPage === 'gallery';
    }
    if ($key === 'contact') {
        return $currentPage === 'contact';
    }
    return $currentPage === $key;
};

$isSubActive = function($url) use ($currentPage) {
    $slug = trim((string)$url, '/');
    return ($slug === '' && $currentPage === 'home') || ($slug !== '' && $currentPage === $slug);
};

// ── SEO defaults ───────────────────────────────────────────────────────────
// A page may override any of these before including this header. Anything it
// leaves unset is derived from the page slug so no public page ships without
// a unique title, description and canonical URL.
$seoPageDefaults = [
    'home'        => ['/', 'Nursery, Primary & Secondary School in Abuja', 'A private nursery, primary and secondary school offering a full academic foundation in ' . ($schoolAddress !== '' ? $schoolAddress : 'Abuja') . '.'],
    'about'       => ['/about', 'About Our School', 'Our heritage, mission, proprietors and the five mission statements that shape ' . $siteName . '.'],
    'academics'   => ['/academics', 'Academics & Curriculum', 'Nursery, Kindergarten, Primary (Basic 1–6), Junior Secondary (JSS 1–3) and Senior Secondary (SSS 1–3) programmes.'],
    'admission'   => ['/admission', 'Admissions', 'Admission requirements, fees, process and online application for Nursery, Primary and Secondary places.'],
    'gallery'     => ['/gallery', 'Photo Gallery', 'A genuine look at classrooms, pupils, assembly devotions and campus life.'],
    'contact'     => ['/contact', 'Contact Us', 'Visit, call or email the school for admissions, campus tours and academic enquiries.'],
    'privacy'     => ['/privacy', 'Privacy Policy', 'How we collect, use and protect personal information on this website.'],
    'terms'       => ['/terms', 'Terms of Service', 'The terms governing use of this website and our public services.'],
];
$seoDefault = $seoPageDefaults[$currentPage]
    ?? $seoPageDefaults[explode('/', $currentPage)[0]]
    ?? ['/' . $currentPage, ucwords(str_replace(['-', '/'], [' ', ' '], $currentPage)), ''];

if (!isset($seoTitle) || trim((string) $seoTitle) === '') {
    $seoTitle = ($currentPage === 'home')
        ? $siteName . ' – Nursery, Primary & Secondary School in Abuja'
        : $seoDefault[1] . ' | ' . $siteName;
}
if (!isset($seoDescription) || trim((string) $seoDescription) === '') {
    $seoDescription = $seoDefault[2] !== ''
        ? $seoDefault[2]
        : $siteName . ' — ' . $schoolMotto . '.';
}
if (!isset($seoPath) || trim((string) $seoPath) === '') {
    $seoPath = $seoDefault[0];
}
if (!isset($seoKeywords)) {
    $seoKeywords = [
        'school in Abuja',
        $seoDefault[1] . ' Abuja',
        'nursery primary secondary school Nigeria',
        $siteName,
    ];
}
if (!isset($seoIndex)) {
    // Anything reaching header.php is a public marketing page by definition;
    // the portals never include this file.
    $seoIndex = true;
}
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Content-Security-Policy" content="script-src 'self' 'unsafe-inline' 'unsafe-eval' https: data: blob:; connect-src 'self' https:; object-src 'none';">
    <title><?php echo htmlspecialchars((string) $seoTitle, ENT_QUOTES, 'UTF-8'); ?></title>

<?php
// SEO / AEO / AI-overview metadata. Pages may pre-set $seoTitle, $seoDescription,
// $seoPath, $seoKeywords, $seoFaq, $seoImage, $seoIndex before including this file.
require __DIR__ . '/seo_head.php';
?>

    <!-- Favicon -->
    <link rel="icon" type="image/png" sizes="32x32" href="/assets/img/favicon.png?v=3">
    <link rel="icon" type="image/png" sizes="16x16" href="/assets/img/favicon.png?v=3">
    <link rel="shortcut icon" type="image/x-icon" href="/favicon.ico?v=3">
    <link rel="apple-touch-icon" href="/assets/img/favicon.png?v=3">

    <!-- Tailwind Play CDN JIT (single source of utilities) -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        if (typeof tailwind !== 'undefined') {
            tailwind.config = {
                theme: {
                    extend: {
                        colors: {
                            primary: '<?php echo $primaryColor; ?>',
                            'primary-light': '<?php echo adjustBrightness($primaryColor, 40); ?>',
                            'primary-dark': '<?php echo adjustBrightness($primaryColor, -30); ?>',
                            secondary: '<?php echo $secondaryColor; ?>',
                            'secondary-light': '<?php echo adjustBrightness($secondaryColor, 40); ?>',
                            accent: '<?php echo $accentColor; ?>',
                            cream: '<?php echo $bgColor; ?>',
                            dark: '<?php echo $darkColor; ?>',
                            'brand-blue': '<?php echo $primaryColor; ?>',
                            'brand-dark': '<?php echo $darkColor; ?>',
                            'brand-gold': '<?php echo $secondaryColor; ?>',
                            'brand-gold-text': '<?php echo $secondaryOnLight; ?>',
                            'brand-accent': '<?php echo $accentColor; ?>',
                            'brand-light': '<?php echo $bgColor; ?>',
                            'brand-gray': '#475569',
                            'brand-border': '#e2e8f0',
                        },
                        fontFamily: {
                            sans: ['Jost', 'sans-serif'],
                            serif: ['Marcellus', 'serif'],
                        },
                        borderRadius: {
                            '4xl': '2rem',
                            '5xl': '2.5rem',
                        }
                    }
                }
            };
        }
    </script>
    <!-- Google Fonts (Jost & Marcellus) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Jost:wght@400;500;600;700&family=Marcellus&display=swap" rel="stylesheet">
    <!-- Font Awesome & Lucide Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        :root {
            --brand-blue: <?php echo htmlspecialchars($primaryColor, ENT_QUOTES, 'UTF-8'); ?>;
            --brand-blue-dark: <?php echo htmlspecialchars($darkColor, ENT_QUOTES, 'UTF-8'); ?>;
            --brand-gold: <?php echo htmlspecialchars($secondaryColor, ENT_QUOTES, 'UTF-8'); ?>;
            --brand-accent: <?php echo htmlspecialchars($accentColor ?? '#D60000', ENT_QUOTES, 'UTF-8'); ?>;
            --brand-bg: <?php echo htmlspecialchars($bgColor ?? '#F4F5F8', ENT_QUOTES, 'UTF-8'); ?>;
        }
        body {
            font-family: <?php echo $fontStack; ?>;
            background-color: #ffffff;
            color: #475569;
        }
        .no-scroll {
            overflow: hidden;
        }
        /* Mobile Sidebar Overlay & Drawer */
        .sidebar-overlay {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.55);
            backdrop-filter: blur(2px);
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.25s ease;
            z-index: 60;
        }
        .sidebar-overlay.active {
            opacity: 1;
            pointer-events: auto;
        }
        .mobile-sidebar {
            position: fixed;
            top: 0;
            right: 0;
            height: 100vh;
            width: min(320px, 88vw);
            background: <?php echo $primaryIsLight ? '#0f172a' : $primaryColor; ?>;
            transform: translateX(100%);
            transition: transform 0.28s ease;
            z-index: 70;
            display: flex;
            flex-direction: column;
            box-shadow: -10px 0 35px rgba(0,0,0,0.25);
        }
        .mobile-sidebar.open {
            transform: translateX(0);
        }
        .sidebar-nav {
            display: flex;
            flex-direction: column;
            padding: 16px 18px;
            gap: 4px;
            flex: 1;
            overflow-y: auto;
        }
        .sidebar-nav a.sidebar-link,
        .sidebar-nav summary {
            color: rgba(255, 255, 255, 0.88);
            padding: 10px 14px;
            border-radius: 10px;
            font-size: 15px;
            font-weight: 500;
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            justify-content: space-between;
            cursor: pointer;
            list-style: none;
        }
        .sidebar-nav summary::-webkit-details-marker {
            display: none;
        }
        .sidebar-nav a.sidebar-link:hover,
        .sidebar-nav a.sidebar-link.active,
        .sidebar-nav details[open] > summary,
        .sidebar-nav summary.active {
            background: rgba(255, 255, 255, 0.12);
            color: <?php echo $secondaryColor; ?>;
        }
        .sidebar-submenu {
            display: flex;
            flex-direction: column;
            gap: 2px;
            padding: 6px 0 6px 14px;
            margin-left: 12px;
            border-left: 1px solid rgba(255, 255, 255, 0.16);
        }
        .sidebar-submenu a {
            color: rgba(255, 255, 255, 0.74);
            padding: 7px 12px;
            border-radius: 8px;
            font-size: 13.5px;
            transition: all 0.2s ease;
        }
        .sidebar-submenu a:hover,
        .sidebar-submenu a.sub-active {
            background: rgba(255, 255, 255, 0.08);
            color: #ffffff;
            font-weight: 600;
        }
        .sidebar-cta {
            padding: 14px 18px 22px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
        }
        .menu-btn .close-icon { display: none; }
        .menu-btn.open .menu-icon { display: none; }
        .menu-btn.open .close-icon { display: block; }

        /* Shared utility helpers for existing inner public pages */
        .hero-gradient {
            background:
                radial-gradient(ellipse at 20% 50%, <?php echo $primaryColor; ?>15 0%, transparent 60%),
                radial-gradient(ellipse at 80% 20%, <?php echo $secondaryColor; ?>10 0%, transparent 50%),
                radial-gradient(ellipse at 50% 80%, <?php echo $accentColor; ?>08 0%, transparent 50%);
        }
        .primary-gradient,
        .green-gradient {
            background: linear-gradient(135deg, <?php echo $primaryColor; ?> 0%, <?php echo adjustBrightness($primaryColor, -20); ?> 100%);
        }
        .secondary-gradient {
            background: linear-gradient(135deg, <?php echo $secondaryColor; ?> 0%, <?php echo adjustBrightness($secondaryColor, -15); ?> 100%);
        }
        .text-gradient {
            background: linear-gradient(135deg, <?php echo $primaryColor; ?> 0%, <?php echo $secondaryColor; ?> 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        .glass {
            background: rgba(255, 255, 255, 0.82);
            backdrop-filter: blur(14px);
            border: 1px solid <?php echo $primaryColor; ?>18;
        }
        .btn-loading,
        button.is-loading,
        button[aria-busy="true"],
        a.is-loading {
            position: relative !important;
            pointer-events: none !important;
            cursor: not-allowed !important;
            opacity: 0.75 !important;
        }
        .btn-spinner {
            display: inline-block !important;
            width: 1.1em !important;
            height: 1.1em !important;
            border: 2px solid currentColor !important;
            border-right-color: transparent !important;
            border-radius: 50% !important;
            animation: btn-spin 0.65s linear infinite !important;
            vertical-align: -0.15em !important;
            flex-shrink: 0 !important;
        }
        @keyframes btn-spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
    </style>
</head>
<body class="bg-white text-brand-gray antialiased">
<?php displayFlash(); ?>

<!-- Mobile sidebar overlay -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>
<aside class="mobile-sidebar" id="mobileSidebar" aria-label="Mobile Navigation">
    <div class="flex items-center justify-between px-5 py-4 border-b border-white/10">
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-full border border-brand-gold bg-white flex items-center justify-center overflow-hidden shrink-0">
                <?php if ($logoSrc !== ''): ?>
                    <img src="<?php echo htmlspecialchars($logoSrc, ENT_QUOTES, 'UTF-8'); ?>"
                         alt="<?php echo htmlspecialchars($shortDisplay, ENT_QUOTES, 'UTF-8'); ?>"
                         class="w-[85%] h-[85%] object-contain"
                         onerror="this.onerror=null; this.src='/uploads/settings/school_logo.png';">
                <?php else: ?>
                    <span class="text-xs font-bold text-[#006808]"><?php echo htmlspecialchars($shortDisplay, ENT_QUOTES, 'UTF-8'); ?></span>
                <?php endif; ?>
            </div>
            <div>
                <div class="font-serif text-white text-sm font-semibold"><?php echo htmlspecialchars($shortDisplay, ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="text-[10px] text-white/55 tracking-widest uppercase truncate max-w-[165px]"><?php echo htmlspecialchars($schoolMotto, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
        </div>
        <button class="menu-btn text-white text-2xl leading-none px-1" id="closeBtn" aria-label="Close menu">&times;</button>
    </div>

    <nav class="sidebar-nav">
        <?php foreach ($navItems as $key => $item):
            $active = $isActive($key);
        ?>
            <?php if (isset($item['sub'])): ?>
                <details <?php echo $active ? 'open' : ''; ?>>
                    <summary class="<?php echo $active ? 'active' : ''; ?>">
                        <span><?php echo htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <i data-lucide="chevron-down" class="w-4 h-4 opacity-75"></i>
                    </summary>
                    <div class="sidebar-submenu">
                        <?php foreach ($item['sub'] as $sub): ?>
                            <a href="<?php echo $sub['url']; ?>" class="<?php echo $isSubActive($sub['url']) ? 'sub-active' : ''; ?>">
                                <?php echo htmlspecialchars($sub['label'], ENT_QUOTES, 'UTF-8'); ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php else: ?>
                <a href="<?php echo $item['url']; ?>" class="sidebar-link <?php echo $active ? 'active' : ''; ?>">
                    <?php echo htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8'); ?>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-cta space-y-2">
        <a href="/admission/apply" class="block w-full text-center px-5 py-3 rounded-lg bg-brand-gold text-sm font-bold" style="color: <?php echo $secondaryBtnText; ?>;">Apply now</a>
        <a href="/signin" class="block w-full text-center px-5 py-2.5 rounded-lg border border-white/25 text-white text-xs font-semibold"><i class="fas fa-right-to-bracket mr-1.5"></i> Sign In</a>
        <a href="/admission/status" class="block w-full text-center px-5 py-2.5 rounded-lg border border-white/25 text-white text-xs font-semibold">Check Admission Status</a>
    </div>
</aside>

<!-- Announcement bar (Manage -> Settings -> Landing Page) -->
<?php if (trim((string) $announceText) !== ''): ?>
<div class="bg-brand-blue text-white text-[12.5px]">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6 py-2 flex flex-wrap items-center justify-center sm:justify-between gap-x-4 gap-y-1 text-center">
        <span class="flex items-center gap-2">
            <i class="fas fa-bullhorn text-brand-gold"></i>
            <span><?php echo htmlspecialchars($announceText, ENT_QUOTES, 'UTF-8'); ?></span>
        </span>
        <?php if (trim((string) $announcePhone) !== ''): ?>
            <a href="tel:<?php echo htmlspecialchars(preg_replace('/[^0-9+]/', '', (string) $announcePhone), ENT_QUOTES, 'UTF-8'); ?>"
               class="text-white/85 hover:text-brand-gold no-underline whitespace-nowrap">
                <i class="fas fa-phone mr-1"></i><?php echo htmlspecialchars($announcePhone, ENT_QUOTES, 'UTF-8'); ?>
            </a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- Header -->
<header class="bg-white border-b border-brand-border sticky top-0 z-50">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6 py-3 flex items-center justify-between gap-4">
        <a href="/" class="flex items-center gap-2.5 sm:gap-3 shrink-0 no-underline">
            <div class="w-10 h-10 rounded-full border-[1.5px] border-brand-gold bg-white flex items-center justify-center shrink-0 overflow-hidden shadow-xs">
                <?php if ($logoSrc !== ''): ?>
                    <img src="<?php echo htmlspecialchars($logoSrc, ENT_QUOTES, 'UTF-8'); ?>"
                         alt="<?php echo htmlspecialchars($shortDisplay, ENT_QUOTES, 'UTF-8'); ?>"
                         class="w-[85%] h-[85%] object-contain"
                         onerror="if(this.src.indexOf('logo.png')!==-1){this.src='/uploads/settings/school_logo.png';}else if(this.src.indexOf('school_logo.png')!==-1){this.src='/assets/img/logo.jpg';}else{this.style.display='none';}">
                <?php else: ?>
                    <span class="text-sm font-bold text-[#006808]"><?php echo htmlspecialchars($shortDisplay, ENT_QUOTES, 'UTF-8'); ?></span>
                <?php endif; ?>
            </div>
            <div class="leading-tight">
                <div class="font-serif text-base sm:text-lg font-bold text-[#006808]">
                    <span class="hidden sm:inline"><?php echo htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8'); ?></span>
                    <span class="sm:hidden font-bold tracking-tight text-[#006808] text-base"><?php echo htmlspecialchars($shortDisplay, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
                <div class="text-[9.5px] text-[#718096] tracking-widest uppercase hidden sm:block font-medium"><?php echo htmlspecialchars($schoolMotto, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
        </a>

        <nav class="hidden lg:flex items-center gap-5" aria-label="Main Navigation">
            <?php foreach ($navItems as $key => $item):
                $active = $isActive($key);
            ?>
                <?php if (isset($item['sub'])): ?>
                    <div class="relative group">
                        <a href="<?php echo $item['url']; ?>"
                           class="inline-flex items-center gap-1 text-sm pb-1 border-b-2 transition-colors <?php echo $active ? 'text-brand-blue border-brand-gold font-semibold' : 'font-medium text-brand-gray border-transparent hover:border-brand-gold hover:text-brand-blue'; ?>">
                            <span><?php echo htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <i data-lucide="chevron-down" class="w-3.5 h-3.5 transition-transform duration-200 group-hover:rotate-180"></i>
                        </a>
                        <div class="absolute top-full left-0 pt-2 w-64 opacity-0 invisible translate-y-1 group-hover:opacity-100 group-hover:visible group-hover:translate-y-0 group-focus-within:opacity-100 group-focus-within:visible group-focus-within:translate-y-0 transition-all duration-200 z-50">
                            <div class="bg-white rounded-xl border border-brand-border shadow-xl p-2 space-y-0.5 max-h-[75vh] overflow-y-auto">
                                <?php foreach ($item['sub'] as $sub):
                                    $subActive = $isSubActive($sub['url']);
                                ?>
                                    <a href="<?php echo $sub['url']; ?>"
                                       class="flex items-center gap-2.5 px-3.5 py-2.5 rounded-lg text-[13.5px] transition-colors <?php echo $subActive ? 'bg-brand-light text-brand-blue font-semibold' : 'font-medium text-brand-gray hover:bg-brand-light hover:text-brand-blue'; ?>">
                                        <i data-lucide="<?php echo $sub['icon']; ?>" class="w-4 h-4 text-brand-gold-text shrink-0"></i>
                                        <span><?php echo htmlspecialchars($sub['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <a href="<?php echo $item['url']; ?>"
                       class="text-sm pb-1 border-b-2 transition-colors <?php echo $active ? 'text-brand-blue border-brand-gold font-semibold' : 'font-medium text-brand-gray border-transparent hover:border-brand-gold hover:text-brand-blue'; ?>">
                        <?php echo htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8'); ?>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>

            <div class="flex items-center gap-2.5 pl-1">
                <div class="relative group">
                    <a href="/signin"
                       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-brand-border text-brand-blue text-xs font-semibold hover:border-brand-blue transition-colors"
                       aria-haspopup="true" aria-expanded="false">
                        <i class="fas fa-user-lock text-[11px]"></i> Sign In
                        <i data-lucide="chevron-down" class="w-3 h-3"></i>
                    </a>
                    <div class="absolute right-0 top-full pt-2 w-[248px] opacity-0 invisible translate-y-1 group-hover:opacity-100 group-hover:visible group-hover:translate-y-0 group-focus-within:opacity-100 group-focus-within:visible group-focus-within:translate-y-0 transition-all duration-200 z-50">
                        <div class="bg-white rounded-xl border border-brand-border shadow-xl p-2">
                            <div class="px-3 pt-1.5 pb-2 text-[10px] font-bold tracking-widest uppercase text-slate-400">Sign in to your portal</div>
                            <a href="/student/auth/login" class="flex items-start gap-2.5 px-3 py-2.5 rounded-lg hover:bg-brand-light no-underline">
                                <i class="fas fa-graduation-cap text-brand-gold-text mt-0.5"></i>
                                <span class="leading-tight">
                                    <span class="block text-[13.5px] font-semibold text-brand-blue">Student Portal</span>
                                    <span class="block text-[11px] text-slate-500">Results, timetable, fees</span>
                                </span>
                            </a>
                            <a href="/parent/auth/login" class="flex items-start gap-2.5 px-3 py-2.5 rounded-lg hover:bg-brand-light no-underline">
                                <i class="fas fa-people-roof text-brand-gold-text mt-0.5"></i>
                                <span class="leading-tight">
                                    <span class="block text-[13.5px] font-semibold text-brand-blue">Parent Portal</span>
                                    <span class="block text-[11px] text-slate-500">Ward progress &amp; fees</span>
                                </span>
                            </a>
                            <?php /* Staff and Administrator logins are intentionally NOT
                                     advertised on the public site. Direct URLs still work:
                                     /staff/auth/login and /manage/login. */ ?>
                            <div class="border-t border-brand-border mt-1.5 pt-2">
                                <a href="/student/claim" class="block px-3 py-2 rounded-lg text-[12px] font-semibold text-brand-blue hover:bg-brand-light no-underline">
                                    First time? Claim your student account &rarr;
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                <a href="/admission/apply" class="px-4 py-2.5 rounded-lg bg-brand-blue text-sm font-semibold hover:opacity-90 transition-opacity" style="color: <?php echo $headerTextColor; ?>;">
                    Apply now
                </a>
            </div>
        </nav>

        <button class="menu-btn lg:hidden flex items-center justify-center w-10 h-10 rounded-lg border border-brand-border" id="menuBtn" aria-label="Open menu">
            <svg class="menu-icon" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="<?php echo $primaryColor; ?>" stroke-width="2" stroke-linecap="round">
                <line x1="3" y1="6" x2="21" y2="6"></line>
                <line x1="3" y1="12" x2="21" y2="12"></line>
                <line x1="3" y1="18" x2="21" y2="18"></line>
            </svg>
            <svg class="close-icon" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="<?php echo $primaryColor; ?>" stroke-width="2" stroke-linecap="round">
                <line x1="18" y1="6" x2="6" y2="18"></line>
                <line x1="6" y1="6" x2="18" y2="18"></line>
            </svg>
        </button>
    </div>
</header>

<main>
