<?php
/**
 * robot-routes.php — public crawler policy for the marketing site.
 *
 * The portals are private application surfaces: they are never rendered for
 * search engines and are explicitly disallowed here and in .htaccess.
 *
 * Kept as a plain PHP array so /robots.txt, /sitemap.xml and the X-Robots-Tag
 * middleware all agree on exactly the same list.
 */

if (!function_exists('cms_private_route_prefixes')) {
    /**
     * URL prefixes that must never be indexed, crawled or cached.
     *
     * @return string[]
     */
    function cms_private_route_prefixes(): array
    {
        return [
            '/manage',      // administration back-office
            '/staff',       // staff portal
            '/student',     // student portal + claim
            '/parent',      // parent portal
            '/api',         // JSON endpoints
            '/ajax',        // XHR handlers
            '/core',        // internal library
            '/includes',    // templates / partials
            '/uploads',     // user-uploaded private documents
            '/_db_backups', // database dumps
        ];
    }
}

if (!function_exists('cms_public_routes')) {
    /**
     * Crawlable marketing pages.
     *
     * @return array<int, array{path:string, changefreq:string, priority:string}>
     */
    function cms_public_routes(): array
    {
        return [
            ['path' => '/',                 'changefreq' => 'weekly',  'priority' => '1.0'],
            ['path' => '/about',            'changefreq' => 'monthly', 'priority' => '0.8'],
            ['path' => '/academics',        'changefreq' => 'monthly', 'priority' => '0.8'],
            ['path' => '/admission',        'changefreq' => 'weekly',  'priority' => '0.9'],
            ['path' => '/admission/apply',  'changefreq' => 'weekly',  'priority' => '0.7'],
            ['path' => '/admission/status', 'changefreq' => 'monthly', 'priority' => '0.4'],
            ['path' => '/gallery',          'changefreq' => 'monthly', 'priority' => '0.6'],
            ['path' => '/contact',          'changefreq' => 'monthly', 'priority' => '0.6'],
            ['path' => '/privacy',          'changefreq' => 'yearly',  'priority' => '0.2'],
            ['path' => '/terms',            'changefreq' => 'yearly',  'priority' => '0.2'],
        ];
    }
}

if (!function_exists('cms_path_is_private')) {
    /**
     * True when the given request path belongs to a private application surface.
     */
    function cms_path_is_private(?string $path = null): bool
    {
        $path = $path ?? (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
        $path = '/' . ltrim(rawurldecode($path), '/');
        $normalized = rtrim($path, '/');
        if ($normalized === '') {
            $normalized = '/';
        }
        if ($path === '/' || $normalized === '/') {
            return false;
        }
        foreach (cms_private_route_prefixes() as $prefix) {
            if ($normalized === $prefix || str_starts_with($normalized, $prefix . '/')) {
                return true;
            }
        }
        // Bare PHP entry points of private areas are private too.
        foreach (['/login.php', '/maintenance.php', '/migrate.php'] as $script) {
            if ($normalized === substr($script, 0, -4)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('robot_base_url')) {
    /**
     * Absolute site origin for robots.txt / sitemap.xml. Never emits localhost
     * on a production request.
     */
    function robot_base_url(): string
    {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $scheme = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) ? 'https' : 'http';

        $isLocal = $host === '' || str_contains($host, 'localhost') || str_starts_with($host, '127.');
        if (!$isLocal) {
            return $scheme . '://' . $host;
        }

        foreach ([
            defined('APP_URL') ? (string) APP_URL : '',
            function_exists('env') ? (string) (env('APP_URL', '') ?? '') : '',
            defined('SITE_URL') ? (string) SITE_URL : '',
        ] as $candidate) {
            $candidate = rtrim(trim($candidate), '/');
            if ($candidate === '') {
                continue;
            }
            if (!preg_match('~^https?://~i', $candidate)) {
                $candidate = 'https://' . $candidate;
            }
            $candidateHost = (string) parse_url($candidate, PHP_URL_HOST);
            if ($candidateHost !== '' && !str_contains($candidateHost, 'localhost') && !str_starts_with($candidateHost, '127.')) {
                return $candidate;
            }
        }

        return $scheme . '://' . ($host !== '' ? $host : 'localhost');
    }
}

if (!function_exists('cms_emit_robots_txt')) {
    function cms_emit_robots_txt(): void
    {
        $base = robot_base_url();
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: public, max-age=3600');

        $lines = [
            '# Public marketing pages are crawlable.',
            '# Every application surface (portals, APIs, admin, uploads) is excluded',
            '# below and additionally returns X-Robots-Tag: noindex.',
            '',
            'User-agent: *',
            'Allow: /',
        ];
        foreach (cms_private_route_prefixes() as $prefix) {
            $lines[] = 'Disallow: ' . $prefix . '/';
            $lines[] = 'Disallow: ' . $prefix;
        }
        foreach (['/deploy.php', '/migrate.php', '/*.sql$', '/*.log$', '/*.env$', '/error_log.txt'] as $blocked) {
            $lines[] = 'Disallow: ' . $blocked;
        }
        $lines[] = '';
        $lines[] = 'User-agent: GPTBot';
        $lines[] = 'Allow: /';
        foreach (cms_private_route_prefixes() as $prefix) {
            $lines[] = 'Disallow: ' . $prefix;
        }
        $lines[] = '';
        $lines[] = 'User-agent: OAI-SearchBot';
        $lines[] = 'Allow: /';
        foreach (cms_private_route_prefixes() as $prefix) {
            $lines[] = 'Disallow: ' . $prefix;
        }
        $lines[] = '';
        $lines[] = 'User-agent: PerplexityBot';
        $lines[] = 'Allow: /';
        foreach (cms_private_route_prefixes() as $prefix) {
            $lines[] = 'Disallow: ' . $prefix;
        }
        $lines[] = '';
        $lines[] = 'User-agent: Google-Extended';
        $lines[] = 'Allow: /';
        $lines[] = '';
        $lines[] = 'Sitemap: ' . $base . '/sitemap.xml';
        $lines[] = '';

        echo implode("\n", $lines);
    }
}

if (!function_exists('cms_emit_sitemap_xml')) {
    function cms_emit_sitemap_xml(): void
    {
        $base = robot_base_url();
        $url = static function (string $path) use ($base): string {
            return $base . '/' . ltrim($path, '/');
        };

        $lastmod = date('Y-m-d');

        header('Content-Type: application/xml; charset=utf-8');
        header('Cache-Control: public, max-age=3600');

        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach (cms_public_routes() as $route) {
            echo '  <url>' . "\n";
            echo '    <loc>' . htmlspecialchars($url($route['path']), ENT_QUOTES | ENT_XML1, 'UTF-8') . '</loc>' . "\n";
            echo '    <lastmod>' . $lastmod . '</lastmod>' . "\n";
            echo '    <changefreq>' . $route['changefreq'] . '</changefreq>' . "\n";
            echo '    <priority>' . $route['priority'] . '</priority>' . "\n";
            echo '  </url>' . "\n";
        }
        echo '</urlset>' . "\n";
    }
}
