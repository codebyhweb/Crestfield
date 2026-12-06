<?php
// Note: This file is included by checkMaintenanceMode() in core/functions.php
// We add a safety fallback for the IDE and standalone viewing
$school_name = $school_name ?? (function_exists('getSetting') ? getSetting('school_name', 'OGWNPS') : 'OGWNPS');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Institutional Maintenance | <?php echo $school_name; ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: { fontFamily: { sans: ['Jost', 'sans-serif'], serif: ['Marcellus', 'serif'] } } } };
    </script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Jost:wght@400;500;600;700&family=Marcellus&display=swap" rel="stylesheet">
    <style>
        body { font-family: Jost, sans-serif; background-color: #020617; }
        .glass { background: rgba(255, 255, 255, 0.03); backdrop-filter: blur(20px); }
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
<body class="flex items-center justify-center min-h-screen p-6">
    <div class="max-w-3xl w-full text-center space-y-12">
        <!-- Animated Hero -->
        <div class="relative inline-block">
            <div class="absolute inset-0 bg-rose-500/20 blur-[100px] rounded-15"></div>
            <div class="glass w-32 h-32 md:w-48 md:h-48 rounded-15 border border-white/10 flex items-center justify-center text-rose-500 relative animate-pulse">
                <i data-lucide="wrench" class="w-16 h-16 md:w-24 md:h-24"></i>
            </div>
        </div>

        <div class="space-y-6">
            <h1 class="text-5xl md:text-7xl font-semibold text-white tracking-tighter ">Registry <span class="text-rose-500">Lockdown</span></h1>
            <p class="text-slate-400 text-lg md:text-xl font-medium max-w-2xl mx-auto tracking-widest leading-relaxed">
                The institutional portal is currently undergoing architectural synchronization. 
                <span class="block mt-4 text-sm text-slate-500 font-medium ">Pedagogical access will be restored shortly.</span>
            </p>
        </div>

        <!-- Meta Grid -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div class="glass p-8 rounded-[2.5rem] border border-white/5 space-y-3">
                <i data-lucide="clock" class="w-6 h-6 text-indigo-400 mx-auto"></i>
                <h4 class="text-[10px] font-semibold text-white tracking-widest">Duration</h4>
                <p class="text-xs text-slate-500 font-medium ">~ 45 Minutes</p>
            </div>
            <div class="glass p-8 rounded-[2.5rem] border border-white/5 space-y-3">
                <i data-lucide="shield-check" class="w-6 h-6 text-emerald-400 mx-auto"></i>
                <h4 class="text-[10px] font-semibold text-white tracking-widest">Status</h4>
                <p class="text-xs text-slate-500 font-medium ">Core Update</p>
            </div>
            <div class="glass p-8 rounded-[2.5rem] border border-white/5 space-y-3">
                <i data-lucide="database" class="w-6 h-6 text-pink-400 mx-auto"></i>
                <h4 class="text-[10px] font-semibold text-white tracking-widest">Registry</h4>
                <p class="text-xs text-slate-500 font-medium ">Encrypted & Safe</p>
            </div>
        </div>
    </div>

    <script>lucide.createIcons();</script>
    <script src="/assets/js/actions.js"></script>
</body>
</html>
