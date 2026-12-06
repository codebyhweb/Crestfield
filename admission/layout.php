<?php
require_once __DIR__ . '/../core/functions.php';

/**
 * Get portal color dynamically from system settings
 */
function portalColor($key, $default) {
    $val = getSetting($key, $default);
    return $val ?: $default;
}

$portalPrimary = portalColor('portal_primary_color', '#166534');
$portalSecondary = portalColor('portal_secondary_color', '#d97706');
$portalAccent = portalColor('portal_accent_color', '#dc2626');
$portalBg = portalColor('portal_bg_color', '#fefce8');
$portalDarkBg = portalColor('portal_dark_bg', '#020617');
$schoolName = getSetting('school_name', SITE_NAME);

function render_admission_header($title = "Admission Portal") {
    global $portalPrimary, $portalSecondary, $portalAccent;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Content-Security-Policy" content="script-src 'self' 'unsafe-inline' 'unsafe-eval' https: data: blob:; connect-src 'self' https:; object-src 'none';">
    <title><?php echo $title; ?> - <?php echo $GLOBALS['schoolName']; ?> Admission</title>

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
                            primary: '<?php echo $portalPrimary; ?>',
                            secondary: '<?php echo $portalSecondary; ?>',
                            accent: '<?php echo $portalAccent; ?>',
                            dark: '<?php echo $GLOBALS['portalDarkBg']; ?>',
                            brand: {
                                blue: '<?php echo $portalPrimary; ?>',
                                'blue-dark': '<?php echo $portalPrimary; ?>',
                                gold: '<?php echo $portalSecondary; ?>',
                                darkgold: '<?php echo $portalSecondary; ?>',
                            },
                        },
                        fontFamily: {
                            sans: ['Jost', 'sans-serif'],
                            serif: ['Marcellus', 'serif'],
                        },
                        borderRadius: { '4xl': '2rem', '5xl': '2.5rem' },
                        animation: {
                            'float': 'float 6s ease-in-out infinite',
                            'pulse-slow': 'pulse 4s cubic-bezier(0.4, 0, 0.6, 1) infinite',
                        },
                        keyframes: {
                            float: {
                                '0%, 100%': { transform: 'translateY(0px)' },
                                '50%': { transform: 'translateY(-10px)' },
                            }
                        }
                    }
                }
            };
        }
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Jost:wght@400;500;600;700&family=Marcellus&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        .glass {
            background: rgba(255, 255, 255, 0.75);
            backdrop-filter: blur(16px);
            border: 1px solid <?php echo $portalPrimary; ?>15;
        }
        .glass-dark {
            background: rgba(15, 23, 42, 0.6);
            backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 0.08);
        }
        .primary-gradient {
            background: linear-gradient(135deg, <?php echo $portalPrimary; ?> 0%, <?php echo $portalPrimary; ?>CC 50%, <?php echo $portalPrimary; ?>99 100%);
        }
        .secondary-gradient {
            background: linear-gradient(135deg, <?php echo $portalSecondary; ?> 0%, <?php echo $portalSecondary; ?>CC 50%, <?php echo $portalSecondary; ?>99 100%);
        }
        .text-gradient {
            background: linear-gradient(135deg, <?php echo $portalPrimary; ?> 0%, <?php echo $portalSecondary; ?> 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        body {
            background-color: <?php echo $GLOBALS['portalBg']; ?>;
            color: #0f172a;
            font-family: Jost, sans-serif;
        }
        .scrollbar-hide::-webkit-scrollbar { display: none; }
        .scrollbar-hide { -ms-overflow-style: none; scrollbar-width: none; }
    </style>
                    <style>
        /* Global 15px border radius enforcement */
        [class*="rounded-"]:not(.rounded-full), .rounded {
            border-radius: 15px !important;
        }
        
                /* Global Input Styling to match the Gender Select */
        input:not([type="checkbox"]):not([type="radio"]):not([type="submit"]):not([type="file"]):not([type="hidden"]), select, textarea {
            background-color: #f8fafc !important;
            color: #1e293b !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 15px !important;
            height: 45px !important;
            padding-top: 0 !important;
            padding-bottom: 0 !important;
            outline: none !important;
            transition: all 0.2s ease-in-out !important;
            box-shadow: none !important;
        }

        /* Default horizontal padding only when not explicitly overridden by utility classes */
        input:not([type="checkbox"]):not([type="radio"]):not([type="submit"]):not([type="file"]):not([type="hidden"]):not([class*="pl-"]), 
        select:not([class*="pl-"]), 
        textarea:not([class*="pl-"]) {
            padding-left: 1rem;
        }
        input:not([type="checkbox"]):not([type="radio"]):not([type="submit"]):not([type="file"]):not([type="hidden"]):not([class*="pr-"]), 
        select:not([class*="pr-"]), 
        textarea:not([class*="pr-"]) {
            padding-right: 1rem;
        }

        /* Ensure left padding utility classes are strictly respected */
        input[class*="pl-6"], select[class*="pl-6"] { padding-left: 1.5rem !important; }
        input[class*="pl-7"], select[class*="pl-7"] { padding-left: 1.75rem !important; }
        input[class*="pl-8"], select[class*="pl-8"] { padding-left: 2rem !important; }
        input[class*="pl-9"], select[class*="pl-9"] { padding-left: 2.25rem !important; }
        input[class*="pl-10"], select[class*="pl-10"] { padding-left: 2.5rem !important; }
        input[class*="pl-11"], select[class*="pl-11"] { padding-left: 2.75rem !important; }
        input[class*="pl-12"], select[class*="pl-12"] { padding-left: 3rem !important; }
        input[class*="pl-14"], select[class*="pl-14"] { padding-left: 3.5rem !important; }
        input[class*="pl-16"], select[class*="pl-16"] { padding-left: 4rem !important; }
        input[class*="pl-20"], select[class*="pl-20"] { padding-left: 5rem !important; }
        input[class*="pl-24"], select[class*="pl-24"] { padding-left: 6rem !important; }

        @media (min-width: 1024px) {
            input[class*="lg:pl-12"], select[class*="lg:pl-12"] { padding-left: 3rem !important; }
            input[class*="lg:pl-14"], select[class*="lg:pl-14"] { padding-left: 3.5rem !important; }
        }

        /* Ensure right padding utility classes are strictly respected */
        input[class*="pr-4"], select[class*="pr-4"] { padding-right: 1rem !important; }
        input[class*="pr-6"], select[class*="pr-6"] { padding-right: 1.5rem !important; }
        input[class*="pr-8"], select[class*="pr-8"] { padding-right: 2rem !important; }
        input[class*="pr-10"], select[class*="pr-10"] { padding-right: 2.5rem !important; }
        input[class*="pr-12"], select[class*="pr-12"] { padding-right: 3rem !important; }
        input[class*="pr-14"], select[class*="pr-14"] { padding-right: 3.5rem !important; }
        input[class*="pr-16"], select[class*="pr-16"] { padding-right: 4rem !important; }
        input[class*="pr-20"], select[class*="pr-20"] { padding-right: 5rem !important; }
        input[class*="pr-24"], select[class*="pr-24"] { padding-right: 6rem !important; }

                /* Automatic protection: any input paired with an absolute left icon gets generous breathing room (52px+) */
        .relative:has(> [data-lucide].left-3) > input,
        .relative:has(> [data-lucide].left-4) > input,
        .relative:has(> svg.left-3) > input,
        .relative:has(> svg.left-4) > input,
        .relative:has(> i.left-3) > input,
        .relative:has(> i.left-4) > input,
        .relative:has(> .absolute.left-3) > input,
        .relative:has(> .absolute.left-4) > input,
        .relative:has(> .absolute.left-0) > input,
        .relative:has(> .absolute.inset-y-0.left-0) > input,
        .relative > [data-lucide].left-3 ~ input,
        .relative > [data-lucide].left-4 ~ input,
        .relative > svg.left-3 ~ input,
        .relative > svg.left-4 ~ input,
        .relative > i.left-3 ~ input,
        .relative > i.left-4 ~ input,
        .relative > .absolute.left-3 ~ input,
        .relative > .absolute.left-4 ~ input,
        .relative > .absolute.left-0 ~ input,
        .relative > .absolute.inset-y-0.left-0 ~ input,
        .relative > input:has(~ [data-lucide].left-3),
        .relative > input:has(~ [data-lucide].left-4),
        .relative > input:has(~ svg.left-3),
        .relative > input:has(~ svg.left-4),
        .relative > input:has(~ i.left-3),
        .relative > input:has(~ i.left-4) {
            padding-left: 3.25rem !important; /* 52px */
        }

        .relative:has(> [data-lucide].left-5) > input,
        .relative:has(> svg.left-5) > input,
        .relative:has(> i.left-5) > input,
        .relative:has(> .absolute.left-5) > input,
        .relative > [data-lucide].left-5 ~ input,
        .relative > svg.left-5 ~ input,
        .relative > i.left-5 ~ input,
        .relative > .absolute.left-5 ~ input,
        .relative > input:has(~ [data-lucide].left-5),
        .relative > input:has(~ svg.left-5),
        .relative > input:has(~ i.left-5) {
            padding-left: 3.75rem !important; /* 60px */
        }

        /* Automatic protection for right-side icons */
        .relative:has(> [data-lucide].right-3) > input,
        .relative:has(> [data-lucide].right-4) > input,
        .relative:has(> svg.right-3) > input,
        .relative:has(> svg.right-4) > input,
        .relative:has(> i.right-3) > input,
        .relative:has(> i.right-4) > input,
        .relative:has(> .absolute.right-3) > input,
        .relative:has(> .absolute.right-4) > input,
        .relative > [data-lucide].right-3 ~ input,
        .relative > [data-lucide].right-4 ~ input,
        .relative > svg.right-3 ~ input,
        .relative > svg.right-4 ~ input,
        .relative > i.right-3 ~ input,
        .relative > i.right-4 ~ input,
        .relative > input:has(~ [data-lucide].right-3),
        .relative > input:has(~ [data-lucide].right-4),
        .relative > input:has(~ svg.right-3),
        .relative > input:has(~ svg.right-4),
        .relative > input:has(~ i.right-3),
        .relative > input:has(~ i.right-4) {
            padding-right: 3rem !important; /* 48px */
        }

        /* Ensure icons positioned inside inputs stay visible and allow clicking through to input */
        .relative > [data-lucide].absolute,
        .relative > svg.lucide.absolute,
        .relative > i.absolute,
        .relative > .absolute > [data-lucide],
        .relative > .absolute > svg.lucide,
        .relative > .absolute > i {
            z-index: 10 !important;
            pointer-events: none !important;
        }

        textarea {
            height: auto !important;
            min-height: 80px !important;
            padding-top: 0.75rem !important;
            padding-bottom: 0.75rem !important;
        }
        input:focus, select:focus, textarea:focus {
            border-color: rgba(22, 101, 52, 0.4) !important;
            background-color: #ffffff !important;
        }

        /* Action Buttons Loading & Disabled States */
        .btn-loading,
        button.is-loading,
        button[aria-busy="true"],
        a.is-loading {
            position: relative !important;
            pointer-events: none !important;
            cursor: not-allowed !important;
            opacity: 0.75 !important;
            user-select: none !important;
            -webkit-user-select: none !important;
            transition: opacity 0.2s ease, transform 0.2s ease !important;
        }

        .btn-spinner {
            display: inline-block !important;
            width: 1.15em !important;
            height: 1.15em !important;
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

        button:disabled,
        button[disabled],
        .btn:disabled,
        .btn[disabled],
        [aria-disabled="true"] {
            opacity: 0.6 !important;
            cursor: not-allowed !important;
            pointer-events: none !important;
            box-shadow: none !important;
            transform: none !important;
        }
    </style>
</head>
<body class="min-h-screen">

<!-- Navigation -->
<nav class="sticky top-0 z-50 bg-white/90 backdrop-blur-xl border-b border-slate-200 shadow-sm">
    <div class="container mx-auto px-6">
        <div class="flex items-center justify-between h-20">
            <a href="/admission/apply" class="flex items-center gap-2 group">
                <div class="w-11 h-11 primary-gradient rounded-xl flex items-center justify-center shadow-lg transition-all duration-300 group-hover:scale-105" style="box-shadow: 0 4px 14px <?php echo $portalPrimary; ?>30;">
                    <i data-lucide="edit-3" class="text-white w-6 h-6"></i>
                </div>
                <div class="leading-tight">
                    <span class="text-lg font-semibold tracking-tight block -mb-0.5" style="color: <?php echo $portalPrimary; ?>;">Admissions</span>
                    <span class="text-[10px] font-medium tracking-[0.25em] block" style="color: <?php echo $portalSecondary; ?>;"><?php echo $GLOBALS['schoolName']; ?></span>
                </div>
            </a>
            
            <div class="hidden md:flex items-center gap-6">
                <a href="/admission/apply" class="text-sm font-semibold transition-all px-4 py-2 rounded-xl" style="color: <?php echo $portalPrimary; ?>; background: <?php echo $portalPrimary; ?>08;">
                    <i data-lucide="edit-3" class="w-3.5 h-3.5 inline mr-1.5"></i>Apply Now
                </a>
                <a href="/admission/status" class="text-sm font-semibold text-slate-600 hover:<?php echo $portalPrimary; ?> transition-all px-4 py-2 rounded-xl hover:bg-slate-50">
                    <i data-lucide="search" class="w-3.5 h-3.5 inline mr-1.5"></i>Check Status
                </a>
                <a href="/" class="text-sm font-semibold text-slate-500 hover:text-slate-700 transition-all">
                    <i data-lucide="arrow-left" class="w-3.5 h-3.5 inline mr-1"></i>Back to Home
                </a>
            </div>
            
            <button class="md:hidden p-2 rounded-xl hover:bg-slate-50 text-slate-600 transition-all h-[45px]" onclick="document.getElementById('mobile-adm-menu').classList.toggle('hidden')">
                <i data-lucide="menu" class="w-6 h-6"></i>
            </button>
        </div>
    </div>
    <div id="mobile-adm-menu" class="hidden md:hidden border-t border-slate-100 bg-white px-6 py-4 space-y-1">
        <a href="/admission/apply" class="flex items-center gap-3 px-4 py-3 rounded-xl hover:bg-slate-50 text-sm font-semibold text-slate-700"><i data-lucide="edit-3" class="w-4 h-4" style="color: <?php echo $portalPrimary; ?>;"></i> Apply Now</a>
        <a href="/admission/status" class="flex items-center gap-3 px-4 py-3 rounded-xl hover:bg-slate-50 text-sm font-semibold text-slate-700"><i data-lucide="search" class="w-4 h-4" style="color: <?php echo $portalPrimary; ?>;"></i> Check Status</a>
        <a href="/" class="flex items-center gap-3 px-4 py-3 rounded-xl hover:bg-slate-50 text-sm font-semibold text-slate-700"><i data-lucide="arrow-left" class="w-4 h-4"></i> Back to Home</a>
    </div>
</nav>

<main class="pb-20">
<?php displayFlash(); ?>
<?php
}

function render_admission_footer() {
?>
</main>

<footer class="border-t border-slate-200 bg-white py-8 px-6">
    <div class="container mx-auto text-center">
        <p class="text-xs text-slate-400">&copy; <?php echo date('Y'); ?> <?php echo $GLOBALS['schoolName']; ?> Admissions Office. All rights reserved.</p>
    </div>
</footer>

<script>
    lucide.createIcons();
</script>
    <script src="/assets/js/actions.js"></script>
<?php if (function_exists('portal_render_password_toggle_script')) { portal_render_password_toggle_script(); } ?>
</body>
</html>
<?php
}
?>
