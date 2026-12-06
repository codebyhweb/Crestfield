<?php
/**
 * includes/site_identity.php — single source of truth for the public-facing
 * school identity shown in the header, footer and social previews.
 *
 * Every value is read from `system_settings` (the same table the Manage
 * Settings screen writes to). A blank setting never blanks the site: the
 * `.env` / constant value is used as the fallback instead.
 */

if (!function_exists('site_identity')) {
    /**
     * @return array{
     *   name:string, short_name:string, motto:string, address:string,
     *   address_lines:string[], phone:string, phone_2:string, email:string,
     *   admissions_email:string, founded_year:string, logo_src:string,
     *   initials:string, primary:string, secondary:string, accent:string,
     *   background:string
     * }
     */
    function site_identity(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        // This helper is included by pages that may not have booted the app yet
        // (public_sections.php pulls in no dependencies), so guarantee the core
        // is loaded. Without this the settings lookups fail silently and every
        // field falls back to .env, which is what made the footer drift.
        if (!defined('DB_HOST') || !function_exists('getSetting')) {
            require_once __DIR__ . '/../core/functions.php';
        }

        $env = static function (string $key, string $default = ''): string {
            $value = function_exists('env') ? env($key, null) : null;
            return is_string($value) && trim($value) !== '' ? trim($value) : $default;
        };

        // Read a setting and fall back when the row is missing *or* blank.
        $setting = static function (string $key, string $fallback = '') {
            $value = function_exists('getSetting') ? getSetting($key, null) : null;
            if (is_string($value)) {
                $value = trim($value);
            }
            if ($value === null || $value === '') {
                return $fallback;
            }
            return $value;
        };

        $name = $setting('school_name', $env('SCHOOL_NAME', defined('SITE_NAME') ? SITE_NAME : "Oviajul God's Wisdom School"));

        $shortName = $setting('school_short_name', $env('SCHOOL_SHORT_NAME', 'OGWNPS'));
        if ($shortName === '' || strlen($shortName) > 20) {
            $shortName = 'OGWNPS';
        }

        $motto = $setting('school_motto', $env('SCHOOL_MOTTO', 'God gives wisdom we impact lives together'));

        $addressRaw = $setting('school_address', $env('SCHOOL_ADDRESS', 'Dutse Baupma, Abuja, Nigeria'));
        $addressLines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n|,/', $addressRaw)), static function ($line) {
            return $line !== '';
        }));
        $street = $addressLines[0] ?? $addressRaw;
        $locality = count($addressLines) > 1 ? implode(', ', array_slice($addressLines, 1)) : '';
        $address = trim($street . ($locality !== '' ? ', ' . $locality : ''));

        $phone = $setting('school_phone', $env('SCHOOL_PHONE', ''));

        // Deliberately no invented fallbacks: a wrong number is worse than none.
        $phone2 = $setting('school_phone_2', $env('SCHOOL_PHONE_2', ''));
        $email = $setting('school_email', $env('SCHOOL_EMAIL', ''));
        $admissionsEmail = $setting('school_admissions_email', $email);

        $founded = (string) $setting('school_founded_year', $env('SCHOOL_FOUNDED_YEAR', ''));
        if (!preg_match('/^\d{4}$/', $founded)) {
            $founded = '';
        }

        $primary   = $setting('portal_primary_color', '#006808');
        $secondary = $setting('portal_secondary_color', '#FDC801');
        $accent    = $setting('portal_accent_color', '#D60000');
        $background = $setting('portal_bg_color', '#F4F5F8');

        // Logo: upload first, then an absolute URL, then a bundled asset.
        $logoSrc = '';
        $schoolLogo = (string) $setting('school_logo', '');
        if ($schoolLogo !== '' && is_file(__DIR__ . '/../uploads/settings/' . $schoolLogo)) {
            $logoSrc = '/uploads/settings/' . rawurlencode($schoolLogo);
        }
        if ($logoSrc === '') {
            $portalLogo = (string) $setting('portal_logo_url', '');
            if ($portalLogo !== '') {
                $logoSrc = $portalLogo;
            }
        }
        foreach (['logo.png', 'logo.jpg', 'logo.webp'] as $asset) {
            if ($logoSrc !== '') {
                break;
            }
            if (is_file(__DIR__ . '/../assets/img/' . $asset)) {
                $logoSrc = '/assets/img/' . $asset;
            }
        }

        $words = preg_split('/\s+/', $name);
        $initials = '';
        foreach ($words as $word) {
            if ($word !== '' && preg_match('/[A-Za-z0-9]/', $word)) {
                $initials .= strtoupper($word[0]);
            }
            if (strlen($initials) >= 2) {
                break;
            }
        }
        if ($initials === '') {
            $initials = 'HS';
        }

        $cache = [
            'name'             => $name,
            'short_name'       => $shortName,
            'motto'            => $motto,
            'address'          => $address,
            'address_lines'    => $addressLines,
            'phone'            => $phone,
            'phone_2'          => $phone2,
            'email'            => $email,
            'admissions_email' => $admissionsEmail,
            'founded_year'     => $founded,
            'logo_src'         => $logoSrc,
            'initials'         => $initials,
            'primary'          => $primary,
            'secondary'        => $secondary,
            'accent'           => $accent,
            'background'       => $background,
        ];

        return $cache;
    }
}

if (!function_exists('site_phone_links')) {
    /**
     * Every distinct phone number stored for the school, ready for display.
     *
     * Numbers are split on , ; / | so a single field can hold several lines.
     * A value that is not dialable (e.g. a leftover "+234 800 OGWNPS"
     * placeholder) is still shown as plain text — hiding it would make the
     * footer look broken if that is the only number the school has saved.
     *
     * @return array<int, array{display:string, tel:string}>
     */
    function site_phone_links(): array
    {
        $identity = site_identity();
        $raw = $identity['phone'];
        if ($identity['phone_2'] !== '') {
            $raw .= ', ' . $identity['phone_2'];
        }
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }

        $out = [];
        foreach (preg_split('/[,;\/|]+/', $raw) as $candidate) {
            $display = trim($candidate);
            if ($display === '') {
                continue;
            }
            $digits = preg_replace('/[^\d+]/', '', $display);
            $digitCount = strlen(preg_replace('/\D/', '', $digits));
            // tel: holds only the dialable form; unusable values get ''.
            $tel = $digitCount >= 7 ? $digits : '';
            $key = $tel !== '' ? $tel : 'raw:' . strtolower($display);
            if (isset($out[$key])) {
                continue;
            }
            $out[$key] = ['display' => $display, 'tel' => $tel];
        }
        return array_values($out);
    }
}

if (!function_exists('site_email_links')) {
    /**
     * @return string[] Distinct, valid school e-mail addresses.
     */
    function site_email_links(): array
    {
        $identity = site_identity();
        $out = [];
        foreach ([$identity['email'], $identity['admissions_email']] as $email) {
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && !in_array($email, $out, true)) {
                $out[] = $email;
            }
        }
        return $out;
    }
}
