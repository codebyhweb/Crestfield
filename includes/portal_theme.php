<?php
/**
 * Shared Portal Theme, SQL Settings & Shell Assets Helper
 * Dynamically loads school branding, colors, logo, and academic session from SQL.
 */

if (!function_exists('portal_name_initials')) {
    function portal_name_initials(?string $name, string $fallback = 'U'): string
    {
        $clean = trim((string) $name);
        if ($clean === '') {
            return $fallback;
        }
        $words = preg_split('/\s+/', $clean);
        $initials = '';
        foreach ($words as $w) {
            if ($w !== '') {
                $initials .= strtoupper(substr($w, 0, 1));
                if (strlen($initials) >= 2) {
                    break;
                }
            }
        }
        return $initials !== '' ? $initials : $fallback;
    }
}

if (!function_exists('portal_shell_theme')) {
    function portal_shell_theme(): array
    {
        $primary   = getPortalColor('portal_primary_color', '#006808');
        $secondary = getPortalColor('portal_secondary_color', '#FDC801');
        $accent    = getPortalColor('portal_accent_color', '#D60000');
        $bg        = getPortalColor('portal_bg_color', '#F4F5F8');

        $primaryDark = adjustBrightness($primary, -20);
        $darkGold    = getPortalColor('portal_darkgold_color', '#B45309');
        $isLight     = isLightColor($primary);
        $secIsLight  = isLightColor($secondary);

        $defaultSiteName = defined('SITE_NAME') ? SITE_NAME : "Oviajul God's Wisdom School";
        $siteName      = trim((string) getSetting('school_name', $defaultSiteName));
        $schoolMotto   = trim((string) getSetting('school_motto', 'God gives wisdom we impact lives together'));
        $schoolEmail   = trim((string) getSetting('school_email', ''));
        $schoolPhone   = trim((string) getSetting('school_phone', ''));
        $schoolAddress = trim((string) getSetting('school_address', 'Dutse Baupma, Abuja'));
        $schoolLevel   = function_exists('getSchoolLevel')
            ? trim((string) getSchoolLevel())
            : trim((string) getSetting('school_level', 'Nursery & Primary'));

        $portalLogoUrl = trim((string) getSetting('portal_logo_url', ''));
        $schoolLogo    = trim((string) getSetting('school_logo', ''));
        $logoSrc       = '';
        if ($portalLogoUrl !== '') {
            $logoSrc = $portalLogoUrl;
        } elseif ($schoolLogo !== '') {
            $logoSrc = (strpos($schoolLogo, '/') === 0 || preg_match('#^https?://#i', $schoolLogo))
                ? $schoolLogo
                : '/uploads/settings/' . ltrim($schoolLogo, '/');
        } elseif (file_exists(__DIR__ . '/../assets/img/logo.png')) {
            $logoSrc = '/assets/img/logo.png';
        } else {
            $logoSrc = '/assets/img/favicon.png';
        }

        $faviconSrc = trim((string) getSetting('portal_favicon_url', ''));
        if ($faviconSrc === '') {
            $faviconSrc = '/assets/img/favicon.png';
        }

        $activeSessionObj = function_exists('getActiveSession') ? getActiveSession() : null;
        $currentSession   = ($activeSessionObj && !empty($activeSessionObj->name))
            ? $activeSessionObj->name
            : (date('Y') . '/' . (date('Y') + 1));
        $currentTerm      = ($activeSessionObj && !empty($activeSessionObj->term))
            ? $activeSessionObj->term
            : 'First Term';

        $featureMode = getSetting('feature_roller_mode', 'Standard');

        return [
            'primary'           => $primary,
            'primary_dark'      => $primaryDark,
            'secondary'         => $secondary,
            'dark_gold'         => $darkGold,
            'accent'            => $accent,
            'bg'                => $bg,
            'border'            => '#E6E8EC',
            'is_light'          => $isLight,
            'sec_is_light'      => $secIsLight,
            'text_on_primary'   => contrastText($primary),
            'muted_on_primary'  => contrastMuted($primary),
            'btn_fg'            => $secIsLight ? ($isLight ? '#0f172a' : '#0f172a') : '#ffffff',
            'hero_badge_bg'     => $isLight ? 'rgba(15,23,42,0.08)' : 'rgba(255,255,255,0.10)',
            'sb_text'           => $isLight ? '#0f172a' : '#ffffff',
            'sb_nav_text'       => $isLight ? '#475569' : 'rgba(255,255,255,0.72)',
            'sb_nav_hover_bg'   => $isLight ? 'rgba(15,23,42,0.06)' : 'rgba(255,255,255,0.08)',
            'sb_nav_hover_text' => $isLight ? '#0f172a' : '#ffffff',
            'sb_active_bg'      => $secondary . '26',
            'sb_active_text'    => $isLight ? '#0f172a' : '#ffffff',
            'sb_section_label'  => $isLight ? '#64748b' : 'rgba(255,255,255,0.38)',
            'sb_border'         => $isLight ? 'rgba(15,23,42,0.12)' : 'rgba(255,255,255,0.10)',
            'sb_sub_text'       => $isLight ? '#475569' : 'rgba(255,255,255,0.55)',
            'sb_signout_text'   => $isLight ? '#334155' : 'rgba(255,255,255,0.75)',
            'site_name'         => $siteName !== '' ? $siteName : $defaultSiteName,
            'school_motto'      => $schoolMotto,
            'school_email'      => $schoolEmail,
            'school_phone'      => $schoolPhone,
            'school_address'    => $schoolAddress,
            'school_level'      => $schoolLevel,
            'logo_src'          => $logoSrc,
            'favicon_src'       => $faviconSrc,
            'initials'          => portal_name_initials($siteName, 'OG'),
            'current_session'   => $currentSession,
            'current_term'      => $currentTerm,
            'feature_mode'      => $featureMode,
        ];
    }
}

if (!function_exists('portal_render_head')) {
    function portal_render_head(array $theme, string $pageTitle): void
    {
        $esc = static function ($v): string {
            return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        };
        ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="Content-Security-Policy" content="script-src 'self' 'unsafe-inline' 'unsafe-eval' https: data: blob:; connect-src 'self' https:; object-src 'none';">
    <title><?php echo $esc($pageTitle); ?> - <?php echo $esc($theme['site_name']); ?></title>
    <link rel="icon" type="image/png" sizes="32x32" href="<?php echo $esc(!empty($theme['favicon_src']) ? $theme['favicon_src'] : '/assets/img/favicon.png'); ?>?v=3">
    <link rel="icon" type="image/png" sizes="16x16" href="<?php echo $esc(!empty($theme['favicon_src']) ? $theme['favicon_src'] : '/assets/img/favicon.png'); ?>?v=3">
    <link rel="shortcut icon" type="image/x-icon" href="/favicon.ico?v=3">
    <link rel="apple-touch-icon" href="<?php echo $esc(!empty($theme['favicon_src']) ? $theme['favicon_src'] : '/assets/img/favicon.png'); ?>?v=3">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Jost:wght@400;500;600;700&family=Marcellus&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <script src="https://unpkg.com/lucide@latest"></script>
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
    <style>
        :root {
            --brand-blue: <?php echo $esc($theme['primary']); ?>;
            --brand-blue-dark: <?php echo $esc($theme['primary_dark']); ?>;
            --brand-gold: <?php echo $esc($theme['secondary']); ?>;
            --brand-darkgold: <?php echo $esc($theme['dark_gold']); ?>;
            --brand-accent: <?php echo $esc($theme['accent']); ?>;
            --brand-bg: <?php echo $esc($theme['bg']); ?>;
            --brand-border: <?php echo $esc($theme['border']); ?>;
            --sb-text: <?php echo $esc($theme['sb_text']); ?>;
            --sb-nav-text: <?php echo $esc($theme['sb_nav_text']); ?>;
            --sb-nav-hover-bg: <?php echo $esc($theme['sb_nav_hover_bg']); ?>;
            --sb-nav-hover-text: <?php echo $esc($theme['sb_nav_hover_text']); ?>;
            --sb-active-bg: <?php echo $esc($theme['sb_active_bg']); ?>;
            --sb-active-text: <?php echo $esc($theme['sb_active_text']); ?>;
            --sb-section-label: <?php echo $esc($theme['sb_section_label']); ?>;
            --sb-border: <?php echo $esc($theme['sb_border']); ?>;
            --sb-sub-text: <?php echo $esc($theme['sb_sub_text']); ?>;
            --sb-signout-text: <?php echo $esc($theme['sb_signout_text']); ?>;
        }

        /* TomSelect overrides: neutralize copied classes on .ts-wrapper */
        .ts-wrapper { padding: 0 !important; border: none !important; background: transparent !important; box-shadow: none !important; position: relative !important; height: auto !important; min-height: 0 !important; }
        .ts-wrapper .ts-control { border-color: #d7dbe2; border-radius: 0.75rem; padding: 0.65rem 1rem; font-size: 14px; color: #0f172a; font-family: 'Jost', sans-serif; min-height: 45px; box-shadow: none; background: #ffffff; }
        .ts-wrapper.single .ts-control { display: flex; flex-wrap: nowrap; align-items: center; }
        .ts-wrapper.single .ts-control .item { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: calc(100% - 20px); flex-shrink: 0; }
        .ts-wrapper .ts-control input { font-size: 14px; color: #0f172a; min-width: 0 !important; }
        .ts-wrapper.focus .ts-control { border-color: var(--brand-blue); box-shadow: 0 0 0 1px var(--brand-blue); }

        /*
         * SELECT WIDTH.
         * A <select> inside a flex row had no width of its own, so it shrank to
         * its longest OPTION TEXT already rendered — leaving a 77px stub that
         * clipped "Primary 2" to "Pri...". Give every select a sensible floor
         * and let TomSelect's wrapper follow, so the chosen label is always
         * readable. A page can still shrink one with .select-compact.
         */
        .ts-wrapper { min-width: 150px; }
        .ts-wrapper.single .ts-control .item { min-width: 0; }
        form select, .ts-wrapper { max-width: 100%; }
        .select-compact,
        .select-compact + .ts-wrapper { min-width: 0 !important; }
        /* Keep select text from being clipped mid-word by a tight cell. */
        .ts-wrapper .ts-control .item,
        form select { text-overflow: ellipsis; overflow: hidden; }

        /*
         * RADIO / CHECKBOX “peer” INDICATORS.
         * Tailwind only generates `peer-checked:*` when it can SEE the class at
         * build time. Portal pages load the CDN build which scans the DOM, but
         * the toggle boxes are siblings of a visually hidden input, so the
         * checked state was never painted and every P/A/L/E button stayed grey.
         * Mirror the needed states with plain CSS that cannot be purged.
         */
        .peer:checked ~ .peer-checked\:bg-emerald-50 { background-color: #ecfdf5 !important; border-color: #10b981 !important; color: #047857 !important; }
        .peer:checked ~ .peer-checked\:bg-rose-50 { background-color: #fff1f2 !important; border-color: #f43f5e !important; color: #be123c !important; }
        .peer:checked ~ .peer-checked\:bg-amber-50 { background-color: #fffbeb !important; border-color: #f59e0b !important; color: #b45309 !important; }
        .peer:checked ~ .peer-checked\:bg-blue-50 { background-color: #eff6ff !important; border-color: #3b82f6 !important; color: #1d4ed8 !important; }
        .peer:checked ~ .peer-checked\:bg-emerald-500 { background-color: #10b981 !important; border-color: #059669 !important; color: #ffffff !important; }
        .peer:checked ~ .peer-checked\:bg-rose-500 { background-color: #f43f5e !important; border-color: #e11d48 !important; color: #ffffff !important; }
        .peer:checked ~ .peer-checked\:bg-amber-400 { background-color: #fbbf24 !important; border-color: #d97706 !important; color: #1f2937 !important; }
        .peer:checked ~ .peer-checked\:bg-blue-600 { background-color: #2563eb !important; border-color: #1d4ed8 !important; color: #ffffff !important; }
        .peer:checked ~ .peer-checked\:text-white { color: #ffffff !important; }
        .peer:checked ~ .peer-checked\:border-emerald-600 { border-color: #059669 !important; }
        .peer:checked ~ .peer-checked\:border-rose-600 { border-color: #e11d48 !important; }
        .peer:checked ~ .peer-checked\:border-amber-500 { border-color: #f59e0b !important; }
        .peer:checked ~ .peer-checked\:border-blue-700 { border-color: #1d4ed8 !important; }
        .peer:checked ~ .peer-checked\:text-slate-900 { color: #0f172a !important; }
        .peer:focus-visible ~ * { outline: 2px solid var(--brand-blue); outline-offset: 2px; }
        /*
         * Dropdown positioning.
         * TomSelect copies the control's utility classes onto the wrapper, so a
         * copied `bottom`/`transform` (or a short viewport) pushed the open list
         * partly off-screen — the first rows were unreachable and looked like
         * "the select is not scrolling / not clicking". Pin it under the control
         * and cap its height so the list always scrolls inside the page.
         */
        .ts-wrapper { --ts-dropdown-height: 260px; }
        .ts-dropdown { border-color: #d7dbe2; border-radius: 0 0 0.75rem 0.75rem; font-family: 'Jost', sans-serif; font-size: 13.5px; color: #3a4250; position: absolute !important; top: 100% !important; bottom: auto !important; left: 0; right: 0; transform: none !important; z-index: 99999; background: #ffffff; max-height: var(--ts-dropdown-height); overflow: hidden; box-shadow: 0 12px 28px rgba(1,32,71,.14); }
        .ts-dropdown .ts-dropdown-content { max-height: calc(var(--ts-dropdown-height) - 8px); overflow-y: auto; overscroll-behavior: contain; }
        .ts-wrapper.dropdown-active { z-index: 1000; }
        /*
         * Not enough room below the control -> open upwards instead of clipping.
         * When flipped up the list is bottom-anchored, so the scroll box must sit
         * at the BOTTOM of the panel for the current item to stay next to the
         * field. Reversing the flex column does that in every browser.
         */
        .ts-wrapper.dropdown-above .ts-dropdown { top: auto !important; bottom: 100% !important; border-radius: 0.75rem 0.75rem 0 0; margin: 0 0 0.25rem; display: flex; flex-direction: column-reverse; }
        .ts-wrapper.dropdown-above .ts-dropdown > .ts-dropdown-content { flex: 0 1 auto; min-height: 0; order: 1; }
        .ts-wrapper.dropdown-above .ts-dropdown > .spinner,
        .ts-wrapper.dropdown-above .ts-dropdown > .no-results { order: 0; }
        .ts-wrapper .ts-dropdown .active { background: #eef0f3; color: #0f172a; }
        .ts-wrapper .ts-dropdown .highlight { background: color-mix(in srgb, var(--brand-gold) 28%, transparent); }

        @keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        @keyframes fadeOut { from { opacity: 1; } to { opacity: 0; transform: translateX(50px); } }
        .toast-slide-in { animation: slideIn 0.35s ease-out; }
        .toast-fade-out { animation: fadeOut 0.4s ease-in forwards; }

        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }

        /* Legacy fixed sidebar — retained only for pages that do NOT use the
           app-shell (portal_render_app_shell_start). Inside the shell the
           <aside class="sidebar"> is a normal flex child, so it must not be
           pulled out of flow. The shell marks its root with .app-shell. */
        .sidebar { width: 260px; background: var(--brand-blue); color: white; display: flex; flex-direction: column; position: fixed; top: 0; left: 0; bottom: 0; z-index: 30; overflow-y: auto; }
        .app-shell .sidebar { position: static; top: auto; left: auto; bottom: auto; width: auto; height: auto; z-index: auto; overflow-y: auto; }
        .sidebar-header { padding: 22px 20px; text-align: center; border-bottom: 1px solid rgba(255,255,255,0.08); }
        .sidebar-header h1 { font-family: 'Marcellus', serif; font-size: 1.4rem; color: var(--brand-gold); margin: 0; }
        .sidebar-header p { font-size: 0.7rem; color: rgba(255,255,255,0.5); letter-spacing: 2px; text-transform: uppercase; margin-top: 4px; }
        .sidebar-menu { list-style: none; padding: 4px 0 20px; }
        .sidebar-menu li a { display: flex; align-items: center; gap: 12px; padding: 11px 20px; color: rgba(255,255,255,0.7); text-decoration: none; font-size: 14px; font-weight: 500; transition: all 0.2s; border-left: 3px solid transparent; cursor: pointer; }
        .sidebar-menu li a:hover, .sidebar-menu li a.active { background: rgba(255,255,255,0.06); color: white; border-left-color: var(--brand-gold); }
        .sidebar-menu li a i { width: 18px; text-align: center; font-size: 15px; }
        .sidebar-menu .sub-menu { list-style: none; padding: 0; }
        .sidebar-menu .sub-menu li a { padding-left: 44px !important; font-size: 13px; color: rgba(255,255,255,0.55); border-left-color: transparent; }
        .sidebar-menu .sub-menu li a:hover, .sidebar-menu .sub-menu li a.active { color: white; background: rgba(255,255,255,0.04); border-left-color: color-mix(in srgb, var(--brand-gold) 35%, transparent); }
        .sidebar-menu .sub-toggle .fa-chevron-down { transition: transform 0.25s ease; }
        .sidebar-menu .sub-toggle.open .fa-chevron-down { transform: rotate(180deg); }

        .sidebar-backdrop { position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 40; opacity: 0; pointer-events: none; transition: opacity 0.3s ease; }
        .sidebar-backdrop.open { opacity: 1; pointer-events: auto; }
        .sidebar-mobile { position: fixed; top: 0; left: 0; bottom: 0; width: 280px; z-index: 50; transform: translateX(-100%); transition: transform 0.3s ease; display: flex; flex-direction: column; background: var(--brand-blue); overflow-y: auto; overflow-x: hidden; }
        .sidebar-mobile.open { transform: translateX(0); }
        /* Keep the drawer's nav scrollable so a long menu (all sub-menus open)
           can never push Sign out off the bottom of the screen.
           Covers both shapes: <ul class="sidebar-menu"> (manage) and
           <nav class="flex-1"> (staff / student / parent). */
        .sidebar-mobile > .sidebar-menu,
        .sidebar-mobile > nav { flex: 1 1 auto; min-height: 0; overflow-y: auto; overscroll-behavior: contain; -webkit-overflow-scrolling: touch; }
        .sidebar-mobile > div, .sidebar-mobile > a { flex: 0 0 auto; }
        .sidebar::-webkit-scrollbar, .sidebar-mobile::-webkit-scrollbar { display: none; }

        .card { background: white; border-radius: 16px; padding: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05), 0 1px 2px rgba(0,0,0,0.03); margin-bottom: 20px; border: 1px solid var(--brand-border); overflow: visible !important; }
        .card h2 { font-family: 'Marcellus', serif; font-size: 1.3rem; color: var(--brand-blue); margin-bottom: 16px; }
        .card h3 { font-family: 'Marcellus', serif; font-size: 1.1rem; color: var(--brand-blue); margin-bottom: 12px; }

        table { width: 100%; border-collapse: collapse; margin-top: 8px; font-size: 13.5px; }
        table th { background: #F8F9FA; padding: 12px 14px; text-align: left; font-weight: 700; font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; color: #5a6678; border-bottom: 1px solid var(--brand-border); }
        table td { padding: 12px 14px; border-bottom: 1px solid var(--brand-border); color: #3a4250; vertical-align: middle; }
        table tr:hover td { background: #F8F9FA; }

        form label { display: block; margin-top: 12px; font-size: 13px; font-weight: 600; color: #5a6678; }
        form input, form select, form textarea { width: 100%; padding: 10px 12px; margin-top: 4px; border: 1px solid #d7dbe2; border-radius: 8px; font-size: 14px; color: var(--brand-blue); font-family: 'Jost', sans-serif; background: white; transition: border-color 0.2s; }
        form input:focus, form select:focus, form textarea:focus { outline: none; border-color: var(--brand-blue); box-shadow: 0 0 0 1px var(--brand-blue); }
/* Default styling only applies to submit buttons that do not opt out via a
   utility background class. Without these :not() guards, Tailwind utilities
   (bg-white and friends) lose to this rule and buttons render invisible. */
button[type="submit"]:not([class*="bg-"]) { padding: 9px 20px; background: var(--brand-blue); color: white; border: none; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; transition: background 0.2s; font-family: 'Jost', sans-serif; display: inline-flex; align-items: center; justify-content: center; gap: 6px; white-space: nowrap; line-height: 1.25; }
button[type="submit"]:not([class*="bg-"]):hover { background: var(--brand-blue-dark); }

        .stat-card { background: white; border: 1px solid var(--brand-border); border-radius: 12px; padding: 16px 18px; box-shadow: 0 1px 3px rgba(0,0,0,0.06); display: flex; align-items: center; gap: 14px; min-width: 0; }
        .stat-card > div:not(.ic) { min-width: 0; flex: 1 1 auto; }
        .stat-card .ic { width: 44px; height: 44px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0; }
        /* clamp() keeps the figure readable on a phone without spilling out of
           a 2-up card grid; the old fixed 2rem / 12px pair overflowed on
           small screens because "Attendance Rate" / "Subjects Enrolled" wrap
           under a 32px numeral. Shrink the icon + padding with the viewport. */
        .stat-card .stat-number { font-family: 'Marcellus', serif; font-size: clamp(1.15rem, 4.4vw, 2rem); font-weight: 700; color: var(--brand-blue); overflow-wrap: anywhere; line-height: 1.1; }
        .stat-card .stat-label { font-size: clamp(9.5px, 2.2vw, 12px); color: #7a7a7a; margin-top: 4px; text-transform: uppercase; letter-spacing: 0.4px; overflow-wrap: anywhere; line-height: 1.25; }
        @media (max-width: 480px) {
            .stat-card { padding: 12px 12px; gap: 10px; align-items: flex-start; }
            .stat-card .ic { width: 34px; height: 34px; border-radius: 10px; font-size: 14px; }
            .stat-card .stat-number { font-size: clamp(1.05rem, 5vw, 1.35rem); }
            .stat-card .stat-label { letter-spacing: 0.2px; }
        }
        @media (max-width: 360px) {
            .stat-card { flex-direction: column; align-items: flex-start; gap: 6px; }
            .stat-card .stat-number { font-size: 1.1rem; }
            .stat-card .stat-label { font-size: 9px; }
        }

        .pill { display: inline-flex; align-items: center; gap: 5px; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap; }
        .pill-green { background: #e7f6ee; color: #1F8A5B; }
        .pill-red { background: #fdecea; color: #DC3545; }
        .pill-blue { background: #e8f0fb; color: #3B82F6; }
        .pill-amber { background: #fdf2e4; color: #b45309; }
        .pill-gray { background: #eef0f3; color: #5a6678; }

        /*
         * Buttons.
         * .btn-view is the canonical action button across all portals.
         * It must beat the global `button { ... }` reset, hence the !important
         * on the properties that reset touches (font-size, padding, radius).
         */
        .btn-view {
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 6px !important;
            background: var(--brand-blue) !important;
            color: #ffffff !important;
            padding: 8px 16px !important;
            border: 0 !important;
            border-radius: 10px !important;
            font-size: 13px !important;
            font-weight: 600 !important;
            line-height: 1.3 !important;
            text-decoration: none !important;
            cursor: pointer !important;
            transition: background .15s, opacity .15s, transform .15s !important;
            white-space: nowrap !important;
        }
        .btn-view:hover { opacity: .92 !important; transform: translateY(-1px) !important; color: #ffffff !important; }
        .btn-view:active { transform: translateY(0) !important; }
        .btn-view i { font-size: 11px !important; }
        .btn-view[disabled],
        .btn-view.is-disabled { opacity: .45 !important; cursor: not-allowed !important; transform: none !important; }

        /* Secondary (neutral) variant. */
        .btn-view.btn-muted { background: #eef0f3 !important; color: #5a6678 !important; }
        .btn-view.btn-muted:hover { background: #e3e6ec !important; color: #3a4250 !important; }

        /* Danger variant. */
        .btn-view.btn-danger { background: #fdecea !important; color: #DC3545 !important; }
        .btn-view.btn-danger:hover { background: #fbd9d5 !important; }

        .quick-link { width: 100%; display: flex; align-items: center; gap: 10px; padding: 11px 14px; border: 1px solid #d7dbe2; border-radius: 10px; background: #fafbfc; color: var(--brand-blue); font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: none; transition: all .15s; }
        .quick-link:hover { border-color: var(--brand-blue); background: white; box-shadow: 0 2px 8px rgba(1,32,71,.08); }
        .quick-link .ic { width: 34px; height: 34px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 14px; flex-shrink: 0; }
        .ov-row { display: flex; justify-content: space-between; align-items: center; padding: 10px 12px; border-radius: 8px; font-size: 13px; }

        /* Universal Modal Overlay System (Bulletproof for all portals) */
        .modal-overlay,
        div[id$="Modal"],
        div[id$="-modal"],
        div[id="gradingModal"],
        div[id="composeModal"],
        div[id="allocModal"],
        div[id="createRoleModal"],
        div[id="editRoleModal"],
        div[id="uploadModal"],
        div[id="new-msg-modal"],
        div[id="review-modal"] {
            position: fixed !important;
            inset: 0 !important;
            background: rgba(1, 32, 71, 0.65) !important;
            backdrop-filter: blur(4px);
            -webkit-backdrop-filter: blur(4px);
            z-index: 99999 !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            padding: 1.5rem !important;
        }

        .modal-overlay.hidden,
        div[id$="Modal"].hidden,
        div[id$="-modal"].hidden,
        div[id="gradingModal"].hidden,
        div[id="composeModal"].hidden,
        div[id="allocModal"].hidden,
        div[id="createRoleModal"].hidden,
        div[id="editRoleModal"].hidden,
        div[id="uploadModal"].hidden,
        div[id="new-msg-modal"].hidden,
        div[id="review-modal"].hidden,
        .modal-overlay[style*="display: none"],
        div[id$="Modal"][style*="display: none"],
        div[id$="-modal"][style*="display: none"] {
            display: none !important;
            visibility: hidden !important;
            opacity: 0 !important;
            pointer-events: none !important;
        }

        .modal-overlay.open,
        .modal-overlay:not(.hidden):not([style*="display: none"]),
        div[id$="Modal"].open,
        div[id$="Modal"]:not(.hidden):not([style*="display: none"]),
        div[id$="-modal"].open,
        div[id$="-modal"]:not(.hidden):not([style*="display: none"]) {
            display: flex !important;
            visibility: visible !important;
            opacity: 1 !important;
            pointer-events: auto !important;
        }

        .modal-box {
            background: #ffffff !important;
            border-radius: 20px !important;
            padding: 24px 28px !important;
            width: 100% !important;
            max-width: 620px !important;
            max-height: 90vh !important;
            overflow-y: auto !important;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.35) !important;
            position: relative !important;
            z-index: 100000 !important;
            border: 1px solid rgba(226, 232, 240, 0.8) !important;
        }
        .modal-box h3 { font-family: 'Marcellus', serif; font-size: 1.25rem; color: var(--brand-blue); margin: 0 0 16px; }
        .modal-close { float: right; background: none; border: none; font-size: 24px; cursor: pointer; color: #9ca3af; padding: 0; line-height: 1; transition: color 0.15s; }
        .modal-close:hover { color: #dc2626; }

        .badge-verified { display: inline-block; padding: 2px 8px; border-radius: 4px; font-size: 12px; font-weight: 600; color: white; background: #1F8A5B; }
        .badge-not-verified { display: inline-block; padding: 2px 8px; border-radius: 4px; font-size: 12px; font-weight: 600; color: white; background: #DC3545; }
        .badge-has-record { display: inline-block; padding: 2px 8px; border-radius: 4px; font-size: 12px; font-weight: 600; color: white; background: #3B82F6; }
        .badge-no-record { display: inline-block; padding: 2px 8px; border-radius: 4px; font-size: 12px; font-weight: 600; color: #5a6678; background: #E6E8EC; }

        /* Global Custom Scrollbar */
        ::-webkit-scrollbar { width: 8px; height: 8px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        * { scrollbar-width: thin; scrollbar-color: #cbd5e1 transparent; }

        .portal-sidebar-surface { background-color: var(--brand-blue); color: var(--sb-text); border-color: var(--sb-border); }
        .portal-nav-link { color: var(--sb-nav-text); transition: background-color 0.15s ease, color 0.15s ease; }
        .portal-nav-link:hover { background-color: var(--sb-nav-hover-bg); color: var(--sb-nav-hover-text); }
        .portal-nav-link.is-active { background-color: var(--sb-active-bg); color: var(--sb-active-text); font-weight: 600; }
        .portal-nav-link.is-active .portal-nav-accent { color: var(--brand-gold); }
        .portal-nav-section { color: var(--sb-section-label); }
        .portal-nav-sub { color: var(--sb-sub-text); }
        .portal-nav-sub:hover { color: var(--sb-nav-hover-text); }
        .portal-nav-sub.is-active { color: var(--brand-gold); font-weight: 600; }

        /* Backward-compatible portal helper classes */
        body { font-family: 'Jost', sans-serif; color: #3a4250; }
        .rounded-15 { border-radius: 15px; }
        .text-primary { color: var(--brand-blue); }
        .bg-primary { background-color: var(--brand-blue); color: <?php echo $esc($theme['text_on_primary']); ?>; }
        .text-accent-tint { color: var(--brand-gold); }
        .border-primary { border-color: var(--brand-blue); }

        /* ------------------------------------------------------------------
         * Legacy token normalization.
         *
         * Older pages were written against the pre-theme palette (slate-*,
         * `border-slate-100`, `bg-white p-6` cards, `data-lucide` icons,
         * fixed `h-[45px]` controls). Rather than editing ~40 files, remap the
         * few classes those pages rely on so they inherit the current look.
         *
         * These are scoped to the portal content area so the public site and
         * print documents are untouched.
         * ------------------------------------------------------------------ */

        .portal-content .border-slate-100,
        .portal-content .border-slate-200 { border-color: var(--brand-border) !important; }

        .portal-content .text-slate-900,
        .portal-content .text-slate-800 { color: #3a4250 !important; }
        .portal-content .text-slate-700,
        .portal-content .text-slate-600 { color: #5a6678 !important; }
        .portal-content .text-slate-500,
        .portal-content .text-slate-400 { color: #9aa3b0 !important; }
        .portal-content .text-slate-300 { color: #c7cdd6 !important; }

        .portal-content .bg-slate-50,
        .portal-content .bg-slate-50\/60,
        .portal-content .bg-slate-50\/70 { background-color: #f7f8fa !important; }
        .portal-content .bg-slate-100 { background-color: #eef0f3 !important; }

        /* Cards written as raw utility soup become theme cards. */
        .portal-content > .bg-white.rounded-15,
        .portal-content > div > .bg-white.rounded-15 {
            background: #ffffff !important;
            border: 1px solid var(--brand-border) !important;
            border-radius: 16px !important;
            box-shadow: 0 1px 3px rgba(0,0,0,.05) !important;
        }

        /* Legacy fixed heights fought the form controls; let padding win. */
        .portal-content .h-\[45px\] { height: 44px !important; }

        /* Lucide icons that were never upgraded render at the right size. */
        .portal-content svg.lucide { width: 16px; height: 16px; stroke-width: 2; }

        input[type="text"],
        input[type="email"],
        input[type="password"],
        input[type="number"],
        input[type="date"],
        input[type="time"],
        input[type="url"],
        input[type="tel"],
        select:not(.ts-hidden-accessible) {
            min-height: 45px;
        }
        /*
         * A control that opts into a compact height must keep it. Pages use
         * `h-[38px]` on inline filter selects; the blanket min-height above was
         * forcing them back to 45px and breaking the row alignment.
         * NOTE: TomSelect adds `ts-hidden-accessible` to the native select, so
         * `select:not(...)` never matches a converted control — and `.ts-control`
         * carries its own min-height:45px. Both have to be cleared.
         */
        :is(input, select, textarea)[class*="h-["] { min-height: 0 !important; }
        .ts-wrapper[class*="h-"] > .ts-control,
        .ts-wrapper:has(> select[class*="h-"]) > .ts-control {
            min-height: 0 !important;
            padding-top: 0 !important;
            padding-bottom: 0 !important;
            display: flex;
            align-items: center;
        }
        /* Carry any h-[Npx] utility from the wrapper/select onto the control. */
        .ts-wrapper.h-\[38px\] > .ts-control,
        .ts-wrapper:has(> select.h-\[38px\]) > .ts-control { height: 38px !important; }
        .ts-wrapper.h-\[36px\] > .ts-control,
        .ts-wrapper:has(> select.h-\[36px\]) > .ts-control { height: 36px !important; }
        .ts-wrapper.h-\[40px\] > .ts-control,
        .ts-wrapper:has(> select.h-\[40px\]) > .ts-control { height: 40px !important; }
        .ts-wrapper.h-\[42px\] > .ts-control,
        .ts-wrapper:has(> select.h-\[42px\]) > .ts-control { height: 42px !important; }
        .relative:has(input[class*="pl-1"]):not(:has(.ts-wrapper)) input {
            padding-left: 2.85rem !important;
        }

        /* Action button loading state */
        .btn-loading { opacity: 0.72 !important; cursor: not-allowed !important; pointer-events: none !important; transition: all 0.2s ease; }
        .btn-spinner { width: 14px; height: 14px; border: 2px solid currentColor; border-bottom-color: transparent; border-radius: 50%; display: inline-block; vertical-align: middle; animation: btn-spin 0.6s linear infinite; }
        @keyframes btn-spin { to { transform: rotate(360deg); } }

        /* A4 Print Rules */
        @page { size: A4; margin: 15mm; }
        @media print {
            html, body {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                background: white !important;
                margin: 0 !important;
                padding: 0 !important;
                min-width: auto !important;
                width: 100% !important;
                height: auto !important;
                overflow: visible !important;
            }
            *, *::before, *::after { box-shadow: none !important; text-shadow: none !important; }
            nav, header, footer, aside,
            .sidebar, .sidebar-mobile, .sidebar-backdrop,
            .no-print, [class*="no-print"], .print\:hidden,
            button:not(.print\:block), [onclick*="print"] {
                display: none !important;
            }
            main, .main-content, [class*="p-4"][class*="max-w-full"],
            body > div:not(.sidebar):not(.sidebar-mobile) {
                margin: 0 !important;
                padding: 0 !important;
                max-width: 100% !important;
                width: 100% !important;
                height: auto !important;
                overflow: visible !important;
            }
            .print-sheet, .sheet, .a4-sheet, [class*="receipt"], [class*="receipt-container"], .print-area,
            .print-sheet *, .sheet *, .a4-sheet *, [class*="receipt"] *, .print-area * {
                visibility: visible;
            }
            .print-sheet, .sheet, .a4-sheet, [class*="receipt-container"] {
                position: static !important;
                width: 100% !important;
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0.7in !important;
                box-shadow: none !important;
                border: none !important;
                border-radius: 0 !important;
                background: white !important;
            }
            * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            img { max-width: 100% !important; page-break-inside: avoid; }
            tr, td, th { page-break-inside: avoid; }
        }

        .sidebar-link-active { background: <?php echo $esc($theme['primary']); ?>12; color: <?php echo $esc($theme['primary']); ?>; }
        .text-glow { text-shadow: 0 0 18px <?php echo $esc($theme['primary']); ?>30; }

        <?php if (isLightColor($theme['bg'])): ?>
        /* Light-surface compatibility for legacy glass/dark subpages */
        .portal-content .glass,
        .portal-content .glass-card {
            background: #ffffff !important;
            border: 1px solid #E6E8EC !important;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04) !important;
        }
        .portal-content .bg-white\/5 { background-color: #f8fafc !important; }
        .portal-content .bg-white\/10 { background-color: #f1f5f9 !important; }
        .portal-content .border-white\/5,
        .portal-content .border-white\/10 { border-color: #E6E8EC !important; }
        .portal-content .divide-white\/5 > :not([hidden]) ~ :not([hidden]) { border-color: #f1f3f6 !important; }
        .portal-content :is(h1, h2, h3, h4, h5, h6, p, span, div, td, th, label, strong).text-white:not([class*="bg-"]) {
            color: #0f172a;
        }
        .portal-content :is(.portal-hero, .bg-primary, .bg-brand-blue, .bg-slate-900, .bg-slate-800, a[class*="bg-primary"], a[class*="bg-brand-blue"], a[class*="bg-indigo-"], a[class*="bg-emerald-"], a[class*="bg-red-"], button[class*="bg-primary"], button[class*="bg-brand-blue"], button[class*="bg-indigo-"], button[class*="bg-emerald-"], button[class*="bg-red-"]) :is(h1, h2, h3, h4, h5, h6, p, span, div, i).text-white,
        .portal-content :is(.portal-hero, .bg-primary, .bg-brand-blue, .bg-slate-900, .bg-slate-800).text-white {
            color: #ffffff;
        }
        <?php else: ?>
        .portal-content .glass { background: rgba(255, 255, 255, 0.04); backdrop-filter: blur(14px); border: 1px solid rgba(255, 255, 255, 0.08); }
        .portal-content .glass-card { background: linear-gradient(135deg, rgba(255,255,255,0.06) 0%, rgba(255,255,255,0.02) 100%); backdrop-filter: blur(10px); border: 1px solid rgba(255,255,255,0.06); }
        <?php endif; ?>
    </style>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        brand: {
                            blue: '<?php echo $esc($theme['primary']); ?>',
                            gold: '<?php echo $esc($theme['secondary']); ?>',
                            darkgold: '<?php echo $esc($theme['dark_gold']); ?>',
                            bg: '<?php echo $esc($theme['bg']); ?>',
                            border: '<?php echo $esc($theme['border']); ?>'
                        },
                        primary: '<?php echo $esc($theme['primary']); ?>',
                        secondary: '<?php echo $esc($theme['secondary']); ?>',
                        accent: '<?php echo $esc($theme['accent']); ?>',
                        dark: '#0f172a'
                    },
                    fontFamily: {
                        sans: ['Jost', 'sans-serif'],
                        serif: ['Marcellus', 'serif']
                    },
                    borderRadius: {
                        '15': '15px',
                        '20': '20px',
                        '30': '30px',
                        '40': '40px'
                    }
                }
            }
        };
    </script>
</head>
        <?php
    }
}

if (!function_exists('portal_render_scripts')) {
    function portal_render_scripts(): void
    {
        ?>
<script>
    if (window.lucide && typeof window.lucide.createIcons === 'function') {
        lucide.createIcons();
    }

    // Portal mobile drawer. Single source of truth: open/close are idempotent
    // (never toggle), so a duplicated listener can not cancel itself out.
    function portalSidebarOpen() {
        var sidebar = document.getElementById('mobileSidebar');
        var backdrop = document.getElementById('mobileBackdrop');
        if (!sidebar || !backdrop) return;
        sidebar.classList.add('open');
        backdrop.classList.add('open');
    }

    function portalSidebarClose() {
        var sidebar = document.getElementById('mobileSidebar');
        var backdrop = document.getElementById('mobileBackdrop');
        if (!sidebar || !backdrop) return;
        sidebar.classList.remove('open');
        backdrop.classList.remove('open');
    }

    function portalSidebarToggle() {
        var sidebar = document.getElementById('mobileSidebar');
        if (!sidebar) return;
        if (sidebar.classList.contains('open')) { portalSidebarClose(); } else { portalSidebarOpen(); }
    }

    // Back-compat: templates call toggleMobileSidebar() from inline onclick.
    function toggleMobileSidebar() { portalSidebarToggle(); }

    // Bind once, using a flag so a second script block can never add a duplicate.
    window.portalSidebarBind = function () {
        var backdrop = document.getElementById('mobileBackdrop');
        var closeBtn = document.getElementById('mobileMenuClose');
        var openBtn  = document.getElementById('mobileMenuBtn');
        if (openBtn && !openBtn.dataset.bound) {
            openBtn.dataset.bound = '1';
            openBtn.addEventListener('click', portalSidebarToggle);
        }
        if (backdrop && !backdrop.dataset.bound) {
            backdrop.dataset.bound = '1';
            backdrop.addEventListener('click', portalSidebarClose);
        }
        if (closeBtn && !closeBtn.dataset.bound) {
            closeBtn.dataset.bound = '1';
            closeBtn.addEventListener('click', portalSidebarClose);
        }
    };
    window.portalSidebarBind();
    document.addEventListener('DOMContentLoaded', window.portalSidebarBind);

    // Escape also dismisses the drawer.
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { portalSidebarClose(); }
    });

    window.portalSidebarBreakpoint = function () {
        if (window.innerWidth >= 768) { portalSidebarClose(); }
    };
    window.addEventListener('resize', window.portalSidebarBreakpoint);

    function toggleHeaderDropdown() {
        var dd = document.getElementById('headerDropdown');
        if (!dd) return;
        dd.classList.toggle('hidden');
    }

    document.addEventListener('click', function (e) {
        var dd = document.getElementById('headerDropdown');
        var btn = e.target.closest('[onclick="toggleHeaderDropdown()"]');
        if (dd && !btn && !dd.contains(e.target)) {
            dd.classList.add('hidden');
        }
    });

    (function () {
        document.querySelectorAll('.support-bell-wrap').forEach(function (wrap) {
            var bell = wrap.querySelector('.support-bell');
            var drop = wrap.querySelector('.support-bell-drop');
            if (!bell || !drop) return;
            bell.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                var isHidden = drop.classList.contains('hidden');
                document.querySelectorAll('.support-bell-drop').forEach(function (d) { d.classList.add('hidden'); });
                if (isHidden) drop.classList.remove('hidden');
            });
        });
        document.addEventListener('click', function () {
            document.querySelectorAll('.support-bell-drop').forEach(function (d) { d.classList.add('hidden'); });
        });
    })();

    function toggleNavGroup(groupId) {
        var sub = document.getElementById(groupId);
        var chev = document.getElementById(groupId + '-chev');
        if (!sub) return;
        sub.classList.toggle('hidden');
        if (chev) chev.classList.toggle('rotate-180');
    }

    // Sub-menu accordion toggle — only ONE group may be open at a time.
    // Opening a group collapses whichever sibling was previously open, so the
    // sidebar never grows long enough to push the footer links off-screen.
    window.toggleSubMenu = function(id, btn) {
        var toggle = btn || (window.event ? (window.event.currentTarget || (window.event.target ? window.event.target.closest('.sub-toggle') : null)) : null);
        var sub = null;
        if (toggle && toggle.nextElementSibling && toggle.nextElementSibling.classList.contains('sub-menu')) {
            sub = toggle.nextElementSibling;
        } else if (id) {
            sub = document.getElementById('sub-' + id);
            if (sub && !toggle) toggle = sub.previousElementSibling;
        }
        if (!sub) return;
        var isOpen = (sub.style.display === 'block' || (!sub.style.display && getComputedStyle(sub).display === 'block'));

        // Collapse every other open group first.
        if (!isOpen) {
            var scope = toggle ? toggle.parentNode.parentNode : sub.parentNode;
            var siblings = (scope && scope.querySelectorAll) ? scope.querySelectorAll('.sub-menu') : [];
            Array.prototype.forEach.call(siblings, function (other) {
                if (other === sub) return;
                if (other.style.display === 'block' || (!other.style.display && getComputedStyle(other).display === 'block')) {
                    other.style.display = 'none';
                    var otherToggle = other.previousElementSibling;
                    if (otherToggle && otherToggle.classList) { otherToggle.classList.remove('open'); }
                }
            });
        }

        sub.style.display = isOpen ? 'none' : 'block';
        if (toggle) toggle.classList.toggle('open', !isOpen);
    };

    // Global Pagination Logic
    window.currentPage = 1;
    window.rowsPerPage = 15;
    window.updatePagination = function(tableId = 'dataTable') {
        const table = document.getElementById(tableId);
        if (!table) return;
        const tbody = table.querySelector('tbody');
        if (!tbody) return;
        const rows = Array.from(tbody.querySelectorAll('tr'));
        let visibleRows = rows.filter(r => r.getAttribute('data-match') !== 'false');
        const totalRecords = visibleRows.length;
        const totalPages = Math.ceil(totalRecords / window.rowsPerPage) || 1;
        if (window.currentPage > totalPages) window.currentPage = 1;
        if (window.currentPage < 1) window.currentPage = 1;
        const startIdx = (window.currentPage - 1) * window.rowsPerPage;
        const endIdx = startIdx + window.rowsPerPage;
        let sn = 1;
        rows.forEach(r => {
            if (r.getAttribute('data-match') === 'false') {
                r.style.display = 'none';
            } else {
                if (sn - 1 >= startIdx && sn - 1 < endIdx) {
                    r.style.display = '';
                } else {
                    r.style.display = 'none';
                }
                sn++;
            }
        });
        renderPaginationControls(table, window.currentPage, totalPages, totalRecords);
    };

    function renderPaginationControls(table, activePage, totalPages, totalRecords) {
        let container = table.nextElementSibling;
        if (!container || !container.classList.contains('pagination-container')) {
            container = document.createElement('div');
            container.className = 'pagination-container';
            container.style.cssText = 'display:flex; justify-content:space-between; align-items:center; padding:14px 20px; margin-top:12px; border-top:1px solid #E6E8EC; font-size:12.5px; color:#5a6678; flex-wrap:wrap; gap:12px; background:#F8F9FA; border-radius:0 0 16px 16px;';
            table.parentNode.insertBefore(container, table.nextSibling);
        }
        let html = `<div>Showing Page <span style="font-weight:700; color:var(--brand-blue);">${activePage}</span> of <span style="font-weight:700; color:var(--brand-blue);">${totalPages}</span> (<span style="font-weight:700; color:var(--brand-blue);">${totalRecords}</span> total records)</div>`;
        if (totalPages > 1) {
            html += `<div style="display:flex; align-items:center; gap:4px;">`;
            if (activePage > 1) {
                html += `<button type="button" onclick="changePage(-1, '${table.id}')" style="padding:6px 12px; border:1px solid #d7dbe2; background:#fff; color:var(--brand-blue); font-weight:600; border-radius:8px; font-size:12px; cursor:pointer; display:inline-flex; align-items:center; gap:4px;"><i class="fas fa-chevron-left" style="font-size:10px;"></i> Prev</button>`;
            } else {
                html += `<button type="button" disabled style="padding:6px 12px; border:1px solid #E6E8EC; background:#F4F5F8; color:#9aa3b0; font-weight:600; border-radius:8px; font-size:12px; cursor:not-allowed; opacity:0.6;"><i class="fas fa-chevron-left" style="font-size:10px;"></i> Prev</button>`;
            }
            let startP = Math.max(1, activePage - 2);
            let endP = Math.min(totalPages, activePage + 2);
            for (let p = startP; p <= endP; p++) {
                if (p === activePage) {
                    html += `<span style="padding:6px 12px; font-weight:700; background:var(--brand-blue); color:white; border-radius:8px; font-size:12px;">${p}</span>`;
                } else {
                    html += `<button type="button" onclick="window.currentPage=${p}; updatePagination('${table.id}');" style="padding:6px 12px; font-weight:600; background:#fff; border:1px solid #d7dbe2; color:var(--brand-blue); border-radius:8px; font-size:12px; cursor:pointer;">${p}</button>`;
                }
            }
            if (activePage < totalPages) {
                html += `<button type="button" onclick="changePage(1, '${table.id}')" style="padding:6px 12px; border:1px solid #d7dbe2; background:#fff; color:var(--brand-blue); font-weight:600; border-radius:8px; font-size:12px; cursor:pointer; display:inline-flex; align-items:center; gap:4px;">Next <i class="fas fa-chevron-right" style="font-size:10px;"></i></button>`;
            } else {
                html += `<button type="button" disabled style="padding:6px 12px; border:1px solid #E6E8EC; background:#F4F5F8; color:#9aa3b0; font-weight:600; border-radius:8px; font-size:12px; cursor:not-allowed; opacity:0.6;">Next <i class="fas fa-chevron-right" style="font-size:10px;"></i></button>`;
            }
            html += `</div>`;
        }
        container.innerHTML = html;
    }

    window.changePage = function(delta, tableId) {
        window.currentPage += delta;
        updatePagination(tableId);
    };

    document.addEventListener('DOMContentLoaded', function () {
        // Mobile sidebar: reuse the shared, idempotent binder. The old code here
        // added its OWN open/close listeners, so combined with the inline
        // onclick="toggleMobileSidebar()" every tap toggled twice and the drawer
        // could not be dismissed (it stayed pinned over the page on phones).
        if (window.portalSidebarBind) { window.portalSidebarBind(); }

        // Avatar dropdown
        var avatarBtn = document.getElementById('avatarBtn');
        var dropdown = document.getElementById('dropdownMenu');
        if (avatarBtn && dropdown) {
            avatarBtn.addEventListener('click', function(e){
                e.stopPropagation();
                dropdown.classList.toggle('hidden');
            });
            document.addEventListener('click', function(){
                dropdown.classList.add('hidden');
            });
            dropdown.addEventListener('click', function(e){
                e.stopPropagation();
            });
        }

        // Universal Modal Helper Functions
        window.openModal = function(id) {
            var m = document.getElementById(id);
            if (!m) return;
            m.classList.remove('hidden');
            m.classList.add('open');
            m.style.display = 'flex';
            if (typeof TomSelect !== 'undefined') {
                m.querySelectorAll('select:not(.no-ts)').forEach(function(el) {
                    if (el.tomselect) {
                        try { el.tomselect.sync(); } catch(e) {}
                    }
                });
                if (typeof window.portalInitTomSelect === 'function') { window.portalInitTomSelect(m); }
            }
        };

        window.closeModal = function(id) {
            var m = document.getElementById(id);
            if (!m) return;
            m.classList.add('hidden');
            m.classList.remove('open');
            m.style.display = 'none';
        };

        // Close on backdrop click
        document.addEventListener('click', function(e) {
            if (e.target.classList.contains('modal-overlay') || 
                (e.target.id && (e.target.id.endsWith('Modal') || e.target.id.endsWith('-modal')) && e.target.classList.contains('fixed'))) {
                e.target.classList.add('hidden');
                e.target.classList.remove('open');
                e.target.style.display = 'none';
            }
        });

        // Close on Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('.modal-overlay, div[id$="Modal"], div[id$="-modal"]').forEach(function(m) {
                    m.classList.add('hidden');
                    m.classList.remove('open');
                    m.style.display = 'none';
                });
            }
        });

        // Auto-init for table with id="dataTable"
        const dt = document.getElementById('dataTable');
        if (dt) updatePagination('dataTable');

        // Tom Select on all selects inside .card and modals.
        // `onDropdownOpen` flips the list above the control when the page has
        // too little room below it (short laptop screens / zoomed browsers),
        // which is what made "Academic Placement" feel like it could not scroll.
        if (typeof TomSelect !== 'undefined') {
            function tsAutoPlace(wrapper) {
                wrapper.classList.remove('dropdown-above');
                var ctl = wrapper.querySelector('.ts-control');
                if (!ctl) return;
                var r = ctl.getBoundingClientRect();
                var below = window.innerHeight - r.bottom;
                var above = r.top;
                // Flip up only when there is genuinely more room above.
                var flip = below < 160 && above > below;
                if (flip) wrapper.classList.add('dropdown-above');
                // Always keep the list inside the page: it scrolls inside itself,
                // so every option stays reachable whatever the viewport height.
                var space = (flip ? above : below) - 16;
                space = Math.max(96, Math.min(300, space));
                wrapper.style.setProperty('--ts-dropdown-height', Math.round(space) + 'px');
            }
            window.portalTsPlace = tsAutoPlace;
            window.portalInitTomSelect = function(scope) {
                (scope || document).querySelectorAll('.card select:not(.no-ts), .modal-box select:not(.no-ts)').forEach(function(el) {
                    if (el.closest('.ts-wrapper') || el.tomselect || el.disabled) return;
                    try {
                        new TomSelect(el, {
                            create: false,
                            maxOptions: 200,
                            onDropdownOpen: function() { tsAutoPlace(this.wrapper); }
                        });
                    } catch(e) {}
                });
            };
            window.portalInitTomSelect();
        }
    });

    // Submit button spinner
    document.addEventListener('submit', function(e) {
        if (!e.target || e.target.tagName !== 'FORM') { return; }

        // Use the ACTUAL button that submitted the form (a form can have several
        // submit buttons — e.g. the ₦1,000 / ₦2,000 / ₦5,000 wallet chips).
        var form = e.target;
        var btn  = e.submitter || form.querySelector('button[type="submit"], input[type="submit"]');
        if (!btn || btn.disabled || btn.hasAttribute('data-no-spinner')) { return; }
        if (btn.dataset.processing) { return; }

        btn.dataset.processing = 'true';

        // Preserve the button's name/value so disabling it does not drop the
        // value from the POST (some browsers omit disabled controls).
        if (btn.name) {
            var exists = form.querySelector('input[type="hidden"][name="' + CSS.escape(btn.name) + '"]');
            if (!exists) {
                var hidden = document.createElement('input');
                hidden.type  = 'hidden';
                hidden.name  = btn.name;
                hidden.value = btn.value || '';
                form.appendChild(hidden);
            }
        }

        var originalHtml  = btn.innerHTML;
        var originalValue = btn.value;

        setTimeout(function() {
            btn.disabled = true;
            btn.classList.add('opacity-70', 'cursor-not-allowed');
            var spinner = '<svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-current inline-block" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>';
            if (btn.tagName === 'BUTTON') { btn.innerHTML = spinner + 'Processing...'; }
            else { btn.value = 'Processing...'; }
        }, 10);

        /*
         * SAFETY NET: if the page is still here after 45s the request hung (a
         * slow/failed Paystack call, or a proxy that swallowed the redirect).
         * Put the button back so the user can retry instead of staring at an
         * endless "Processing...".
         */
        var safetyTimer = setTimeout(function() {
            if (document.visibilityState === 'hidden') { return; }
            btn.disabled = false;
            btn.classList.remove('opacity-70', 'cursor-not-allowed');
            if (btn.tagName === 'BUTTON') { btn.innerHTML = originalHtml; }
            else { btn.value = originalValue; }
            delete btn.dataset.processing;
        }, 45000);

        // Cancel the safety reset once we actually navigate away.
        window.addEventListener('pagehide', function () { clearTimeout(safetyTimer); }, { once: true });
        window.addEventListener('beforeunload', function () { clearTimeout(safetyTimer); }, { once: true });
    });
</script>
<script src="/assets/js/actions.js"></script>
<script src="/assets/js/upload-validate.js"></script>
<?php if (function_exists('portal_render_password_toggle_script')) { portal_render_password_toggle_script(); } ?>
</body>
</html>
        <?php
    }
}

if (!function_exists('portal_render_nav_items')) {
    function portal_render_nav_items(array $navGroups, string $prefix = 'desk'): void
    {
        ?>
        <nav class="flex-1 px-3.5 space-y-1 pb-4">
            <?php foreach ($navGroups as $grp): ?>
                <?php if (!empty($grp['section'])): ?>
                    <div class="text-[10px] tracking-[0.12em] uppercase portal-nav-section px-3.5 pt-3 pb-1 font-semibold">
                        <?php echo htmlspecialchars((string) $grp['section'], ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <?php foreach ($grp['items'] as $item): ?>
                    <?php if (($item['type'] ?? 'link') === 'link'): ?>
                        <a href="<?php echo htmlspecialchars((string) $item['href'], ENT_QUOTES, 'UTF-8'); ?>"
                           class="portal-nav-link flex items-center gap-3 px-3.5 py-2.5 rounded-lg text-sm font-medium no-underline <?php echo !empty($item['active']) ? 'is-active' : ''; ?>">
                            <i data-lucide="<?php echo htmlspecialchars((string) $item['icon'], ENT_QUOTES, 'UTF-8'); ?>" class="w-[18px] h-[18px] shrink-0 portal-nav-accent" stroke-width="1.75"></i>
                            <span class="truncate"><?php echo htmlspecialchars((string) $item['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                        </a>
                    <?php else: ?>
                        <?php $groupDomId = $prefix . '-nav-' . $item['id']; ?>
                        <div>
                            <button type="button"
                                    onclick="toggleNavGroup('<?php echo htmlspecialchars($groupDomId, ENT_QUOTES, 'UTF-8'); ?>')"
                                    class="portal-nav-link w-full flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-lg text-sm font-medium text-left cursor-pointer <?php echo !empty($item['active']) ? 'is-active' : ''; ?>">
                                <span class="flex items-center gap-3 min-w-0">
                                    <i data-lucide="<?php echo htmlspecialchars((string) $item['icon'], ENT_QUOTES, 'UTF-8'); ?>" class="w-[18px] h-[18px] shrink-0 portal-nav-accent" stroke-width="1.75"></i>
                                    <span class="truncate"><?php echo htmlspecialchars((string) $item['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </span>
                                <i id="<?php echo htmlspecialchars($groupDomId, ENT_QUOTES, 'UTF-8'); ?>-chev" data-lucide="chevron-down"
                                   class="w-3.5 h-3.5 shrink-0 opacity-70 transition-transform duration-200 <?php echo !empty($item['active']) ? 'rotate-180' : ''; ?>"></i>
                            </button>
                            <div id="<?php echo htmlspecialchars($groupDomId, ENT_QUOTES, 'UTF-8'); ?>"
                                 class="mt-0.5 pl-9 pr-2 space-y-0.5 <?php echo !empty($item['active']) ? '' : 'hidden'; ?>">
                                <?php foreach ($item['links'] as $sub): ?>
                                    <a href="<?php echo htmlspecialchars((string) $sub['href'], ENT_QUOTES, 'UTF-8'); ?>"
                                       class="portal-nav-sub block py-1.5 px-2.5 rounded-md text-[12.5px] no-underline transition-colors <?php echo !empty($sub['active']) ? 'is-active' : ''; ?>">
                                        <?php echo htmlspecialchars((string) $sub['label'], ENT_QUOTES, 'UTF-8'); ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </nav>
        <?php
    }
}

if (!function_exists('portal_render_app_shell_start')) {
    function portal_render_app_shell_start(array $cfg): void
    {
        $theme = $cfg['theme'] ?? portal_shell_theme();
        $showNav = array_key_exists('show_nav', $cfg) ? (bool) $cfg['show_nav'] : true;
        $title = (string) ($cfg['title'] ?? 'Dashboard');
        $portalLabel = (string) ($cfg['portal_label'] ?? 'Portal');
        $homeUrl = (string) ($cfg['home_url'] ?? '/');
        $userName = trim((string) ($cfg['user_name'] ?? 'User'));
        $userSub = trim((string) ($cfg['user_sub'] ?? 'Member'));
        $userInitials = portal_name_initials($userName, 'U');
        $sessionLabel = (string) ($cfg['session_label'] ?? 'Active Session');
        $sessionValue = (string) ($cfg['session_value'] ?? ($theme['current_session'] . ' · ' . $theme['current_term']));
        $logoutUrl = (string) ($cfg['logout_url'] ?? '/logout');
        $navGroups = is_array($cfg['nav_groups'] ?? null) ? $cfg['nav_groups'] : [];
        $bellTitle = (string) ($cfg['bell_title'] ?? 'Quick Links');
        $bellHref = (string) ($cfg['bell_href'] ?? $homeUrl);
        $bellLinks = is_array($cfg['bell_links'] ?? null) ? $cfg['bell_links'] : [];
        $profileLinks = is_array($cfg['profile_links'] ?? null) ? $cfg['profile_links'] : [];

        $siteName = $theme['site_name'];
        $logoSrc = $theme['logo_src'];
        $schoolInitials = $theme['initials'];
        $currentSession = $theme['current_session'];
        $currentTerm = $theme['current_term'];
        $headerAccent = $theme['is_light'] ? '#0f172a' : $theme['primary'];
        $btnFg = $theme['btn_fg'];
        $esc = static function ($v): string {
            return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        };

        portal_render_head($theme, $title);
        ?>
<body class="font-sans text-[#3a4250] bg-brand-bg antialiased m-0 <?php echo $showNav ? 'overflow-hidden' : ''; ?>">
<?php
// Admin "view as" banner — shown inside every portal while impersonating.
// The library is loaded by the portal layouts; the function_exists guard keeps
// public pages that share this shell from breaking.
if (function_exists('impersonation_render_banner')) {
    impersonation_render_banner();
}
?>
<?php if ($showNav): ?>
<div class="app-shell flex h-[100dvh] w-full overflow-hidden">

    <!-- Desktop Sidebar -->
    <aside class="sidebar hidden md:flex w-[264px] shrink-0 portal-sidebar-surface flex-col h-full overflow-y-auto no-scrollbar border-r">
        <a href="<?php echo $esc($homeUrl); ?>" class="flex items-center gap-3 px-5 py-5 hover:opacity-90 transition-opacity no-underline shrink-0">
            <div class="w-10 h-10 rounded-full border-[1.5px] border-brand-gold flex items-center justify-center shrink-0 overflow-hidden bg-white">
                <?php if ($logoSrc !== ''): ?>
                    <img src="<?php echo $esc($logoSrc); ?>" alt="<?php echo $esc($siteName); ?>" class="w-[85%] h-[85%] object-contain">
                <?php else: ?>
                    <span class="font-serif text-sm font-bold" style="color: <?php echo $esc($headerAccent); ?>;"><?php echo $esc($schoolInitials); ?></span>
                <?php endif; ?>
            </div>
            <div class="leading-tight min-w-0">
                <div class="font-serif text-[15px] truncate" style="color: var(--sb-text);"><?php echo $esc($siteName); ?></div>
                <div class="text-[10.5px] tracking-wide uppercase mt-0.5 truncate" style="color: var(--sb-sub-text);"><?php echo $esc($portalLabel); ?></div>
            </div>
        </a>

        <?php portal_render_nav_items($navGroups, 'desk'); ?>

        <div class="p-4 mx-1.5 border-t mt-auto" style="border-color: var(--sb-border);">
            <div class="flex items-center gap-3 mb-3">
                <div class="w-9 h-9 rounded-full bg-brand-gold flex items-center justify-center shrink-0">
                    <span class="font-serif text-sm" style="color: <?php echo $esc($btnFg); ?>;"><?php echo $esc($userInitials); ?></span>
                </div>
                <div class="leading-tight min-w-0">
                    <div class="text-[13px] font-medium truncate" style="color: var(--sb-text);"><?php echo $esc($userName); ?></div>
                    <div class="text-[11px] truncate mt-0.5" style="color: var(--sb-sub-text);"><?php echo $esc($userSub); ?></div>
                </div>
            </div>
            <a href="<?php echo $esc($logoutUrl); ?>"
               class="block w-full text-center py-2 border rounded-lg text-[13px] font-medium hover:bg-white/10 transition-colors no-underline"
               style="border-color: var(--sb-border); color: var(--sb-signout-text);">
                Sign out
            </a>
        </div>
    </aside>

    <!-- Mobile Backdrop & Drawer -->
    <div id="mobileBackdrop" class="sidebar-backdrop md:hidden"></div>
    <aside id="mobileSidebar" class="sidebar-mobile md:hidden portal-sidebar-surface">
        <div class="flex items-center justify-between px-5 py-5 shrink-0">
            <a href="<?php echo $esc($homeUrl); ?>" class="flex items-center gap-3 no-underline min-w-0">
                <div class="w-10 h-10 rounded-full border-[1.5px] border-brand-gold flex items-center justify-center shrink-0 overflow-hidden bg-white">
                    <?php if ($logoSrc !== ''): ?>
                        <img src="<?php echo $esc($logoSrc); ?>" alt="<?php echo $esc($siteName); ?>" class="w-[85%] h-[85%] object-contain">
                    <?php else: ?>
                        <span class="font-serif text-sm font-bold" style="color: <?php echo $esc($headerAccent); ?>;"><?php echo $esc($schoolInitials); ?></span>
                    <?php endif; ?>
                </div>
                <div class="leading-tight min-w-0">
                    <div class="font-serif text-[15px] truncate" style="color: var(--sb-text);"><?php echo $esc($portalLabel); ?></div>
                </div>
            </a>
            <button type="button" id="mobileMenuClose"
                    class="flex items-center justify-center w-8 h-8 rounded-lg hover:bg-white/10 transition-colors -mr-1"
                    style="color: var(--sb-nav-text);" aria-label="Close sidebar">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <?php portal_render_nav_items($navGroups, 'mob'); ?>

        <div class="p-4 border-t mt-auto" style="border-color: var(--sb-border);">
            <a href="<?php echo $esc($logoutUrl); ?>"
               class="block w-full text-center py-2 border rounded-lg text-[13px] font-medium hover:bg-white/10 transition-colors no-underline"
               style="border-color: var(--sb-border); color: var(--sb-signout-text);">
                Sign out
            </a>
        </div>
    </aside>

    <!-- Main Scrollable Viewport -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto no-scrollbar">
        <header class="sticky top-0 z-20 flex flex-wrap items-center justify-between gap-4 px-4 sm:px-6 py-3.5 bg-white border-b border-brand-border shrink-0">
            <div class="flex items-center gap-3 min-w-0">
                <button type="button" onclick="toggleMobileSidebar()"
                        class="md:hidden flex items-center justify-center w-10 h-10 rounded-lg hover:bg-gray-100 transition-colors shrink-0 -ml-1"
                        style="color: <?php echo $esc($headerAccent); ?>;"
                        aria-label="Toggle sidebar menu">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                </button>
                <div class="min-w-0">
                    <h2 class="font-serif text-lg sm:text-xl leading-tight truncate m-0" style="color: <?php echo $esc($headerAccent); ?>;">
                        <?php echo $esc($title); ?>
                    </h2>
                </div>
            </div>

            <div class="flex items-center gap-3.5 shrink-0">

                <div class="relative support-bell-wrap">
                    <a href="<?php echo $esc($bellHref); ?>" aria-label="Notifications"
                       class="support-bell flex items-center justify-center w-10 h-10 rounded-full hover:bg-gray-100 transition-colors relative no-underline"
                       style="color: <?php echo $esc($headerAccent); ?>;">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                        </svg>
                    </a>
                    <div class="support-bell-drop hidden absolute right-0 mt-2 w-72 bg-white rounded-2xl border border-[#eef0f3] shadow-xl z-50 overflow-hidden">
                        <div class="px-4 py-3 border-b border-[#eef0f3] flex items-center justify-between">
                            <span class="text-sm font-semibold" style="color: <?php echo $esc($headerAccent); ?>;"><?php echo $esc($bellTitle); ?></span>
                        </div>
                        <div class="py-1.5 text-[13px]">
                            <?php if (empty($bellLinks)): ?>
                                <div class="px-4 py-6 text-center text-[13px] text-[#9aa3b0]">No notifications yet.</div>
                            <?php else: ?>
                                <?php foreach ($bellLinks as $bl): ?>
                                    <a href="<?php echo $esc($bl['href']); ?>" class="flex items-center justify-between px-4 py-2.5 text-[#3a4250] hover:bg-gray-50 no-underline">
                                        <span><i class="fas <?php echo $esc($bl['icon'] ?? 'fa-link'); ?> w-4 text-center text-[#9aa3b0] mr-2"></i><?php echo $esc($bl['label']); ?></span>
                                        <span class="text-xs text-[#9aa3b0]">&rarr;</span>
                                    </a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="relative">
                    <button type="button" onclick="toggleHeaderDropdown()"
                            class="w-10 h-10 rounded-full bg-brand-blue flex items-center justify-center shrink-0 shadow-sm hover:opacity-90 transition-opacity cursor-pointer"
                            aria-label="User menu">
                        <span class="font-serif text-sm text-brand-gold" style="color: <?php echo $theme['is_light'] ? '#0f172a' : $theme['secondary']; ?>;">
                            <?php echo $esc($userInitials); ?>
                        </span>
                    </button>
                    <div id="headerDropdown" class="absolute right-0 top-full mt-2 w-56 bg-white rounded-xl shadow-xl border border-brand-border py-2 z-50 hidden">
                        <div class="px-4 py-2 border-b border-brand-border">
                            <div class="text-[13px] font-semibold truncate" style="color: <?php echo $esc($headerAccent); ?>;"><?php echo $esc($userName); ?></div>
                            <div class="text-[11px] text-[#9aa3b0] truncate"><?php echo $esc($userSub); ?></div>
                        </div>
                        <?php foreach ($profileLinks as $pl): ?>
                            <a href="<?php echo $esc($pl['href']); ?>" class="flex items-center gap-3 px-4 py-2.5 text-[13px] text-[#3a4250] hover:bg-gray-50 transition-colors no-underline">
                                <i class="fas <?php echo $esc($pl['icon'] ?? 'fa-circle'); ?> w-4 text-center text-[#9aa3b0]"></i> <?php echo $esc($pl['label']); ?>
                            </a>
                        <?php endforeach; ?>
                        <div class="border-t border-brand-border mt-1 pt-1">
                            <a href="<?php echo $esc($logoutUrl); ?>" class="flex items-center gap-3 px-4 py-2.5 text-[13px] text-red-600 hover:bg-red-50 transition-colors no-underline">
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
}

if (!function_exists('portal_render_app_shell_end')) {
    function portal_render_app_shell_end(bool $showNav = true): void
    {
        if ($showNav):
            ?>
        </div>
    </main>
</div>
<?php else: ?>
    </div>
<?php endif; ?>
<?php
        portal_render_scripts();
    }
}
