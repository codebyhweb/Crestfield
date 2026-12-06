<?php
/**
 * includes/seo_head.php — SEO / AEO / AI-overview head fragment for the public site.
 *
 * Only the marketing pages include this file. The portals (/manage, /staff,
 * /student, /parent, /api, /ajax) never render it and are additionally marked
 * `X-Robots-Tag: noindex` at the HTTP layer (see core/Security.php) plus a
 * Disallow block in /robots.txt and the Apache rules in .htaccess.
 *
 * Expected variables (all optional):
 *   $seoTitle        <title> text
 *   $seoDescription  meta description + AI summary
 *   $seoPath         canonical path, e.g. '/about'
 *   $seoImage        absolute-or-root-relative share image
 *   $seoType         'website' | 'article' (default 'website')
 *   $seoIndex        false to force noindex on this page
 *   $seoKeywords     array of topics (AEO coverage)
 *   $seoFaq          array of ['q' => ..., 'a' => ...] to publish FAQPage markup
 *   $seoExtraLd      callable returning extra JSON-LD nodes, or an array of nodes
 */

if (!function_exists('seo_base_url')) {
    /**
     * Resolves the public origin used for canonical, Open Graph and sitemap URLs.
     *
     * Priority: a non-local request host (production) → APP_URL → SITE_URL.
     * A localhost request must never leak into an indexable canonical.
     */
    function seo_base_url(): string
    {
        static $resolved = null;
        if ($resolved !== null) {
            return $resolved;
        }

        $isLocalHost = static function (string $host): bool {
            $host = strtolower($host);
            return $host === ''
                || str_contains($host, 'localhost')
                || str_starts_with($host, '127.')
                || str_starts_with($host, '0.0.0.0')
                || str_ends_with($host, '.local')
                || str_ends_with($host, '.test');
        };

        $requestHost = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $scheme = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) ? 'https' : 'http';

        if (!$isLocalHost($requestHost)) {
            return $resolved = $scheme . '://' . $requestHost;
        }

        $candidates = [
            defined('APP_URL') ? (string) APP_URL : '',
            function_exists('env') ? (string) (env('APP_URL', '') ?? '') : '',
            defined('SITE_URL') ? (string) SITE_URL : '',
            function_exists('env') ? (string) (env('SITE_URL', '') ?? '') : '',
        ];
        foreach ($candidates as $candidate) {
            $candidate = rtrim(trim($candidate), '/');
            if ($candidate === '') {
                continue;
            }
            if (!preg_match('~^https?://~i', $candidate)) {
                $candidate = 'https://' . $candidate;
            }
            if (!$isLocalHost((string) parse_url($candidate, PHP_URL_HOST))) {
                return $resolved = $candidate;
            }
        }

        // Last resort: still emit an absolute URL rather than a broken canonical.
        return $resolved = $scheme . '://' . ($requestHost !== '' ? $requestHost : 'localhost');
    }
}

if (!function_exists('seo_absolute_url')) {
    function seo_absolute_url(string $path = '/'): string
    {
        if (preg_match('~^https?://~i', $path)) {
            return $path;
        }
        return seo_base_url() . '/' . ltrim($path, '/');
    }
}

// Keep the identity helper available even when the caller has not booted the app.
if (!function_exists('site_identity')) {
    require_once __DIR__ . '/site_identity.php';
}

if (!function_exists('seo_truncate')) {
    function seo_truncate(string $text, int $length = 158): string
    {
        $text = trim(preg_replace('/\s+/', ' ', strip_tags($text)));
        if (function_exists('mb_strlen') ? mb_strlen($text) <= $length : strlen($text) <= $length) {
            return $text;
        }
        $cut = function_exists('mb_substr') ? mb_substr($text, 0, $length) : substr($text, 0, $length);
        $space = strrpos($cut, ' ');
        if ($space !== false) {
            $cut = substr($cut, 0, $space);
        }
        return rtrim($cut, " ,.;:-") . '…';
    }
}

$identity   = site_identity();
$seoPath    = $seoPath ?? (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$seoTitle   = trim((string) ($seoTitle ?? ''));
$seoIndex   = $seoIndex ?? true;
$seoType    = $seoType ?? 'website';
if ($seoTitle === '') {
    $seoTitle = $identity['name'];
}
$siteName = $identity['name'];

$seoDescription = isset($seoDescription) ? seo_truncate((string) $seoDescription) : seo_truncate(
    $identity['name'] . ' — a nursery, primary and secondary school in '
    . ($identity['address'] !== '' ? $identity['address'] : 'Abuja, Nigeria')
    . '. ' . $identity['motto'] . '.'
);

$seoCanonical = seo_absolute_url($seoPath);
$seoImageSrc = $seoImage ?? '';
if ($seoImageSrc === '' && $identity['logo_src'] !== '') {
    $seoImageSrc = $identity['logo_src'];
}
$seoImageAbs = $seoImageSrc !== '' ? seo_absolute_url($seoImageSrc) : '';
$seoKeywords = $seoKeywords ?? [
    'nursery school Abuja',
    'primary school Harmony Avenue',
    'secondary school Abuja',
    'JSS SSS WAEC NECO JAMB',
    'school admission Abuja',
];
if (is_array($seoKeywords)) {
    $seoKeywords = array_values(array_unique(array_filter(array_map('trim', $seoKeywords))));
}

$localityParts = $identity['address_lines'];
$city    = 'Abuja';
$region  = 'FCT';
$country = 'NG';
foreach ($localityParts as $part) {
    if (stripos($part, 'abuja') !== false) {
        $city = 'Abuja';
    }
}

$orgNode = [
    '@type'        => ['School', 'EducationalOrganization', 'LocalBusiness'],
    '@id'          => seo_absolute_url('/#organization'),
    'name'         => $identity['name'],
    'alternateName'=> $identity['short_name'],
    'url'          => seo_absolute_url('/'),
    'slogan'       => $identity['motto'],
    'description'  => $seoDescription,
    'address'      => [
        '@type'           => 'PostalAddress',
        'streetAddress'   => $identity['address_lines'][0] ?? $identity['address'],
        'addressLocality' => $city,
        'addressRegion'   => $region,
        'addressCountry'  => $country,
    ],
];
if ($seoImageAbs !== '') {
    $orgNode['logo'] = $seoImageAbs;
    $orgNode['image'] = $seoImageAbs;
}
$phones = site_phone_links();
if ($phones) {
    $orgNode['telephone'] = count($phones) === 1 ? $phones[0]['tel'] : array_map(static fn ($p) => $p['tel'], $phones);
}
$emails = site_email_links();
if ($emails) {
    $orgNode['email'] = $emails[0];
}
if ($identity['founded_year'] !== '') {
    $orgNode['foundingDate'] = $identity['founded_year'];
}
if ($identity['founded_year'] !== '') {
    $orgNode['foundingLocation'] = [
        '@type'   => 'Place',
        'name'    => $identity['address'] !== '' ? $identity['address'] : 'Abuja, Nigeria',
    ];
}

$schemaNodes = [
    $orgNode,
    [
        '@type'     => 'WebSite',
        '@id'       => seo_absolute_url('/#website'),
        'url'       => seo_absolute_url('/'),
        'name'      => $siteName,
        'publisher' => ['@id' => seo_absolute_url('/#organization')],
        'inLanguage'=> 'en-NG',
    ],
    [
        '@type'          => 'WebPage',
        '@id'            => $seoCanonical . '#webpage',
        'url'            => $seoCanonical,
        'name'           => $seoTitle,
        'description'    => $seoDescription,
        'isPartOf'       => ['@id' => seo_absolute_url('/#website')],
        'about'          => ['@id' => seo_absolute_url('/#organization')],
        'primaryImageOfPage' => $seoImageAbs !== '' ? ['@type' => 'ImageObject', 'url' => $seoImageAbs] : null,
        'inLanguage'     => 'en-NG',
    ],
];

if (!empty($seoFaq) && is_array($seoFaq)) {
    $faqItems = [];
    foreach ($seoFaq as $pair) {
        if (empty($pair['q']) || empty($pair['a'])) {
            continue;
        }
        $faqItems[] = [
            '@type'          => 'Question',
            'name'           => trim((string) $pair['q']),
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => trim((string) $pair['a'])],
        ];
    }
    if ($faqItems) {
        $schemaNodes[] = [
            '@type'         => 'FAQPage',
            '@id'           => $seoCanonical . '#faq',
            'mainEntity'    => $faqItems,
            'isPartOf'      => ['@id' => $seoCanonical . '#webpage'],
        ];
    }
}

if (isset($seoExtraLd)) {
    $extra = is_callable($seoExtraLd) ? $seoExtraLd($identity) : $seoExtraLd;
    if (is_array($extra)) {
        foreach ($extra as $node) {
            if (is_array($node)) {
                $schemaNodes[] = $node;
            }
        }
    }
}

// Drop null placeholders so the JSON-LD stays tidy.
$clean = static function (array $node) use (&$clean) {
    foreach ($node as $key => $value) {
        if ($value === null || $value === '') {
            unset($node[$key]);
        } elseif (is_array($value) && !array_is_list($value)) {
            $node[$key] = $clean($value);
        }
    }
    return $node;
};
$graph = array_map($clean, $schemaNodes);

$jsonLd = json_encode(
    ['@context' => 'https://schema.org', '@graph' => $graph],
    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
);
?>
<?php if (!$seoIndex): ?>
    <meta name="robots" content="noindex, nofollow, noarchive, nosnippet">
    <link rel="canonical" href="<?php echo htmlspecialchars($seoCanonical, ENT_QUOTES, 'UTF-8'); ?>">
<?php else: ?>
    <meta name="robots" content="index, follow, max-snippet:-1, max-image-preview:large, max-video-preview:-1">
    <link rel="canonical" href="<?php echo htmlspecialchars($seoCanonical, ENT_QUOTES, 'UTF-8'); ?>">
    <meta name="description" content="<?php echo htmlspecialchars($seoDescription, ENT_QUOTES, 'UTF-8'); ?>">
<?php if (!empty($seoKeywords)): ?>
    <meta name="keywords" content="<?php echo htmlspecialchars(implode(', ', $seoKeywords), ENT_QUOTES, 'UTF-8'); ?>">
<?php endif; ?>
    <meta name="author" content="<?php echo htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8'); ?>">
    <meta name="geo.region" content="NG-FC">
    <meta name="geo.placename" content="<?php echo htmlspecialchars($city, ENT_QUOTES, 'UTF-8'); ?>">
    <meta name="theme-color" content="<?php echo htmlspecialchars($identity['primary'], ENT_QUOTES, 'UTF-8'); ?>">

    <!-- Open Graph -->
    <meta property="og:type" content="<?php echo htmlspecialchars($seoType, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:site_name" content="<?php echo htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:title" content="<?php echo htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:description" content="<?php echo htmlspecialchars($seoDescription, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:url" content="<?php echo htmlspecialchars($seoCanonical, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:locale" content="en_NG">
<?php if ($seoImageAbs !== ''): ?>
    <meta property="og:image" content="<?php echo htmlspecialchars($seoImageAbs, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:image:alt" content="<?php echo htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8'); ?>">
<?php endif; ?>

    <!-- Twitter / X -->
    <meta name="twitter:card" content="<?php echo $seoImageAbs !== '' ? 'summary_large_image' : 'summary'; ?>">
    <meta name="twitter:title" content="<?php echo htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8'); ?>">
    <meta name="twitter:description" content="<?php echo htmlspecialchars($seoDescription, ENT_QUOTES, 'UTF-8'); ?>">
<?php if ($seoImageAbs !== ''): ?>
    <meta name="twitter:image" content="<?php echo htmlspecialchars($seoImageAbs, ENT_QUOTES, 'UTF-8'); ?>">
<?php endif; ?>

    <!-- Structured data: Google rich results, Bing, and AI answer engines -->
    <script type="application/ld+json"><?php echo $jsonLd; ?></script>
<?php endif; ?>
