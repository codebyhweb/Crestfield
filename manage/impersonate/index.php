<?php
/**
 * Manage → Impersonation controller
 * Canonical paths:
 *   GET /manage/impersonate/{portal}/{identifier}   — start viewing as that user
 *   GET /manage/impersonate/stop                   — end viewing, back to admin
 *
 * Admin-only. The real admin session is never replaced.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Impersonation.php';

confirmAdminLogin();

$db = new Database();

/** Resolve path segments: [manage, impersonate, action, ...] */
function impersonate_path(): array
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
    return array_values(array_filter(explode('/', trim($path, '/'))));
}

$segments = impersonate_path();

// $_GET is authoritative: router.php and .htaccess both map the clean URL onto
// ?action= / ?portal= / ?id=. Path segments are only a fallback.
$action = trim((string) ($_GET['action'] ?? ($segments[2] ?? '')));

/* -------------------------------------------------------------------------
 * STOP — leave the impersonated portal
 * ---------------------------------------------------------------------- */
if ($action === 'stop') {
    impersonation_end();
    redirect('/manage/dashboard', 'Returned to the administration console.', 'success');
}

/* -------------------------------------------------------------------------
 * START — /manage/impersonate/{portal}/{identifier}
 * ---------------------------------------------------------------------- */
$portal     = strtolower(trim((string) ($_GET['portal'] ?? ($segments[3] ?? ''))));
$identifier = trim((string) ($_GET['id'] ?? ($segments[4] ?? '')));

if (!in_array($portal, ['student', 'parent', 'staff'], true)) {
    redirect('/manage/dashboard', 'Unsupported portal for monitoring.', 'error');
}
if ($identifier === '') {
    redirect('/manage/dashboard', 'No person was selected for monitoring.', 'error');
}

$resolved = impersonation_resolve_target($db, $portal, urldecode($identifier));
if (empty($resolved['ok'])) {
    redirect('/manage/dashboard', (string) ($resolved['error'] ?? 'Unable to open that account.'), 'error');
}

impersonation_begin($db, $resolved['user']);

$label = impersonation_portal_label($portal);
$name  = (string) ($resolved['user']['name'] ?? '');
redirect(
    impersonation_portal_home($portal),
    "Now viewing the {$label} as {$name}. Changes are disabled.",
    'info'
);
