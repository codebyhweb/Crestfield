<?php 
/**
 * OGWNPS Institutional Router
 * Purpose: Emulate .htaccess for PHP Built-in Server (php -S)
 */

$uri = urldecode(
    parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)
);

// SECURITY: boot the hardened session/headers layer before anything else so
// state-changing requests are validated against the session's CSRF token.
require_once __DIR__ . '/core/Security.php';
security_session_start();
security_register_csrf_buffer();
security_register_csrf_js();
security_enforce_idle_timeout();
security_apply_policy();
security_global_csrf_enforce();

/**
 * Include a PHP entry point the way Apache would: with the script's own directory
 * as the working directory. Legacy files rely on require_once '../../core/...'.
 */
function routerInclude(string $file): void
{
    $previous = getcwd();
    chdir(dirname($file));
    require_once $file;
    if ($previous !== false) { chdir($previous); }
    exit;
}

// 0. SECURITY: never serve secrets, logs, dumps or internal data files.
//    Mirrors the FilesMatch/RewriteRule blocks in .htaccess.
$blockedPatterns = [
    '~^/\.~',                          // any dotfile or dot-directory
    '~\.(env|log|sql|bak|old|orig|save|sample|tar\.gz|zip)$~i',
    '~^/error_log\.txt$~i',
    '~^/core/.*\.(json|sql|txt|log|md|sample|bak|old)$~i',
    '~^/(composer\.(json|lock)|package(-lock)?\.json)$~i',
    '~^/core/~',                       // internal library code is never a web endpoint
    '~^/includes/~',                   // templates / partials are never web endpoints
    '~^/uploads/.*\.(php|phtml|php3|php4|php5|php7|phps|pht|phar|cgi|pl|py|sh|asp|aspx|jsp)$~i',
];
foreach ($blockedPatterns as $pattern) {
    if (preg_match($pattern, $uri)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "403 Forbidden\n";
        exit;
    }
}

// 0b. Crawler endpoints (served from PHP so the rules live in one place)
$crawlRoutes = [
    '/robots.txt'  => __DIR__ . '/robots.php',
    '/sitemap.xml' => __DIR__ . '/sitemap.php',
];
if (isset($crawlRoutes[rtrim($uri, '/')]) || isset($crawlRoutes[$uri])) {
    routerInclude($crawlRoutes[$uri] ?? $crawlRoutes[rtrim($uri, '/')]);
}

/*
 * 0c-1. LEGACY QUERY-STRING URLS -> canonical id-in-path URLs (301).
 *
 * These are the old links (?class_name=SS+1, ?subject_id=3&class_id=7 …)
 * that may exist in bookmarks, sent emails or cached pages. They redirect
 * once so old links keep working; the application itself only ever emits
 * the clean form.
 */
$legacyQueryRoutes = [
    // [path, required query keys, new path template with %s placeholders]
    ['/staff/academics/class-view',    ['class_name'],                    '/staff/academics/class/view/%s'],
    ['/staff/academics/subject-view',  ['id'],                            '/staff/academics/subject/view/%s'],
    ['/staff/academics/performance',   ['subject_id', 'class_id'],        '/staff/academics/performance/view/%s/%s'],
    ['/staff/academics/assessment-entry', ['class_id', 'subject_id'],     '/staff/academics/assessment/entry/%s/%s'],
    ['/staff/academics/lesson-log',    ['class_id', 'subject_id'],        '/staff/academics/lesson/log/%s/%s'],
    ['/staff/results/entry',           ['class_name', 'subject_id'],      '/staff/results/entry/%s/%s'],
    ['/staff/results/report-card',     ['id'],                            '/staff/results/report-card/%s'],
    ['/staff/attendance',              ['class_name'],                    '/staff/attendance/class/%s'],
    ['/staff/announcements/view',      ['id'],                            '/staff/announcements/view/%s'],
    ['/staff/materials/submissions',   ['id'],                            '/staff/materials/submissions/%s'],
    ['/staff/materials/grade',         ['submission_id'],                 '/staff/materials/grade/%s'],
    ['/staff/students/view',           ['id'],                            '/staff/students/view/%s'],
    ['/staff/students/edit',           ['id'],                            '/staff/students/edit/%s'],
    ['/student/academics/assignment_detail', ['id'],                      '/student/academics/assignment/%s'],
    ['/student/academics/assignment_submit', ['id'],                      '/student/academics/assignment/submit/%s'],
    ['/student/academics/result_detail', ['id'],                          '/student/academics/result/%s'],
    ['/student/academics/session_detail', ['id'],                         '/student/academics/session/%s'],
    ['/student/communication/announcement_view', ['id'],                  '/student/communication/announcement/%s'],
    ['/parent/view_child',             ['id'],                            '/parent/child/%s'],
    ['/parent/academics/results',      ['sid'],                           '/parent/child/%s/results'],
    ['/parent/academics/result_detail', ['sid', 'id'],                    '/parent/child/%s/result/%s'],
    ['/parent/academics/report_card',  ['sid'],                           '/parent/child/%s/report-card'],
    ['/parent/academics/attendance',   ['sid'],                           '/parent/child/%s/attendance'],
    ['/parent/academics/timetable',    ['sid'],                           '/parent/child/%s/timetable'],
    ['/parent/academics/session_detail', ['sid', 'id'],                   '/parent/child/%s/session/%s'],
    ['/parent/academics/assignments',  ['sid'],                           '/parent/child/%s/assignments'],
    ['/parent/academics/assignment_view', ['sid', 'id'],                  '/parent/child/%s/assignment/%s'],
    ['/parent/academics/materials',    ['sid'],                           '/parent/child/%s/materials'],
    ['/parent/academics/analytics',    ['sid'],                           '/parent/child/%s/analytics'],
    ['/parent/finance/registry',       ['sid'],                           '/parent/child/%s/fees'],
    ['/parent/finance/view_structure', ['id'],                            '/parent/child/%s/fee/%s'],
    ['/parent/finance/payment',        ['sid', 'id'],                     '/parent/child/%s/pay/%s'],
    ['/parent/finance/receipt_view',   ['uuid'],                          '/parent/receipt/%s'],
];
if ($_GET && $uri !== '/') {
    $cleanForQuery = rtrim($uri, '/');

    // The legacy redirect needs the DB layer + helpers; router.php runs before
    // any portal page, so load them here (require_once is idempotent).
    require_once __DIR__ . '/core/functions.php';
    require_once __DIR__ . '/core/Database.php';

    /*
     * A few legacy links carry a NUMERIC id (or a class name) where the
     * canonical URL wants the row's uuid. `$uuidForLegacy` maps that to a uuid.
     * It is a plain function (not a closure state holder) and is called at most
     * once per segment. The page resolvers accept either form, so a lookup
     * failure only means the redirect keeps the raw value — never a broken URL.
     */
    $uuidForLegacy = static function (string $table, string $value): string {
        if ($value === '' || !preg_match('/^[A-Za-z0-9_]+$/', $table)) {
            return $value;
        }
        if (!function_exists('rowUuid') || !class_exists('Database')) {
            return $value;
        }
        try {
            $ldb = new Database();
            if ($table === 'classes' && !ctype_digit($value)) {
                $id = resolveClassId($ldb, $value);
                return $id > 0 ? (rowUuid($ldb, 'classes', $id) ?: $value) : $value;
            }
            if ($table === 'subjects' && !ctype_digit($value)) {
                $id = resolveSubjectId($ldb, $value);
                return $id > 0 ? (rowUuid($ldb, 'subjects', $id) ?: $value) : $value;
            }
            if (ctype_digit($value)) {
                return rowUuid($ldb, $table, (int) $value) ?: $value;
            }
        } catch (Throwable $e) {
            error_log('[legacy] uuid lookup failed for ' . $table . ': ' . $e->getMessage());
        }
        return $value;
    };

    foreach ($legacyQueryRoutes as [$legacyPath, $keys, $newTemplate]) {
        if ($cleanForQuery !== $legacyPath) {
            continue;
        }
        $values = [];
        $complete = true;
        foreach ($keys as $k) {
            if (empty($_GET[$k])) { $complete = false; break; }
            $values[] = (string) $_GET[$k];
        }
        if (!$complete) {
            break;
        }

        /*
         * Map each key to the table that actually owns the identifier FOR THIS
         * ROUTE. `id` means a result on the result routes but an assignment on
         * the assignment routes, so it cannot be a single global mapping.
         */
        $idTableByRoute = [
            '/staff/academics/subject-view'          => 'subjects',
            '/staff/results/report-card'             => 'students',
            '/staff/announcements/view'              => 'announcements',
            '/staff/materials/submissions'           => 'academic_materials',
            '/student/academics/assignment_detail'   => 'assignments',
            '/student/academics/assignment_submit'   => 'assignments',
            '/student/academics/result_detail'       => 'results',
            '/student/academics/session_detail'      => 'timetable_entries',
            '/student/communication/announcement_view' => 'announcements',
            '/parent/view_child'                     => 'students',
            '/parent/academics/result_detail'        => 'results',
            '/parent/academics/session_detail'       => 'timetable_entries',
            '/parent/academics/assignment_view'      => 'assignments',
            '/parent/finance/view_structure'         => 'student_fees_ledger',
        ];

        $tableFor = [
            'class_name'    => 'classes',
            'class_id'      => 'classes',
            'subject_id'    => 'subjects',
            'submission_id' => 'material_submissions',
            'uuid'          => 'fee_payments',
            'id'            => $idTableByRoute[$legacyPath] ?? 'results',
        ];
        foreach ($keys as $i => $k) {
            if (isset($tableFor[$k])) {
                $values[$i] = $uuidForLegacy($tableFor[$k], $values[$i]);
            }
        }

        // The child selector in parent URLs is a student uuid.
        if (str_starts_with($newTemplate, '/parent/child/%s')) {
            $values[0] = $uuidForLegacy('students', $values[0]);
        }

        $escaped = array_map('rawurlencode', $values);
        $target  = vsprintf($newTemplate, $escaped);

        // Preserve non-identifying extras only where they are display options.
        $keep = [];
        foreach (['term', 'month', 'date'] as $k) {
            if (!empty($_GET[$k])) { $keep[$k] = $_GET[$k]; }
        }
        if ($keep) {
            $target .= '?' . http_build_query($keep);
        }
        header('Location: ' . $target, true, 301);
        exit;
    }
}

// 0c. Legacy / Merged Page 301 Redirect Map
$legacyRedirects = [
    '/vision-mission'      => '/about#mission',
    '/history'             => '/about#history',
    '/leadership'          => '/about#leadership',
    '/anthem'              => '/about#anthem',
    '/benefits'            => '/about',
    '/testimonials'        => '/about',
    '/facilities'          => '/about',
    '/faculty'             => '/about',
    '/academic-experience' => '/academics',
    '/programmes'          => '/academics',
    '/eligibility'         => '/admission#eligibility',
    '/fees'                => '/admission#fees',
    '/fees'                => '/admission#fees',
    '/news'                => '/about',
    '/blog'                => '/about',
    '/events'              => '/about',
    '/calendar'            => '/academics',
    '/downloads'           => '/admission',
    '/faq'                 => '/admission#faq',
    '/portals'             => '/',
];
$cleanPath = rtrim($uri, '/');
if (isset($legacyRedirects[$cleanPath])) {
    header("Location: " . $legacyRedirects[$cleanPath], true, 301);
    exit;
}
if (str_starts_with($cleanPath, '/programmes')) {
    header("Location: /academics", true, 301);
    exit;
}

// 1. Static Asset Bypass & .php Redirect
if ($uri !== '/' && file_exists(__DIR__ . $uri)) {
    // If user explicitly visited a .php file, redirect to clean URL.
    //
    // API endpoints are exempt: a 301 turns a JSON POST into a GET, so the body
    // is dropped and the endpoint answers "Missing staff_id" (or similar) even
    // though the caller sent everything. AJAX callers post to the .php path.
    $isApi = str_starts_with($uri, '/api/') || str_contains($uri, '/ajax/');
    if (substr($uri, -4) === '.php' && !$isApi && !str_contains($uri, 'vendor/')) {
        $cleanUri = substr($uri, 0, -4);
        // Handle index.php specifically
        if (substr($cleanUri, -6) === '/index') {
            $cleanUri = substr($cleanUri, 0, -6) ?: '/';
        }
        $queryString = $_SERVER['QUERY_STRING'] ?? '';
        $query = $queryString !== '' ? '?' . $queryString : '';
        header("Location: " . $cleanUri . $query, true, 301);
        exit;
    }
    return false; // Serve other resources (css, js, images) as-is.
}

// 2. Clean URL Routing (.php extension removal)
$targetFile = __DIR__ . $uri . '.php';
if (file_exists($targetFile)) {
    routerInclude($targetFile);
}

// 2b. Path-segment entity routes (mirrors the RewriteRules in .htaccess)
//     Each entry: regex, target script (with $1..$9 placeholders), list of GET keys.
$segmentRoutes = [
    ['~^/manage/students/(view|edit|delete|print)/([^/]+)/?$~', 'manage/students/$1.php', ['uuid']],
    ['~^/manage/students/roster-pdf/?$~', 'manage/students/roster-pdf.php', []],
    ['~^/manage/staff/(view|edit)/([^/]+)/?$~', 'manage/staff/$1.php', ['uuid']],
    ['~^/manage/staff-view/([^/]+)/?$~', 'manage/staff-view.php', ['uuid']],
    ['~^/manage/attendance/student-history/([^/]+)/?$~', 'manage/attendance/student-history.php', ['uuid']],
    ['~^/manage/attendance/(take|view)/([^/]+)/?$~', 'manage/attendance/$1.php', ['uuid']],
    ['~^/manage/academics/material-edit/([^/]+)/?$~', 'manage/academics/material-edit.php', ['uuid']],
    ['~^/manage/academics/class-subjects/([^/]+)/?$~', 'manage/academics/class-subjects.php', ['uuid']],
    ['~^/manage/academics/submissions/([^/]+)/?$~', 'manage/academics/submissions.php', ['uuid']],
    ['~^/manage/finance/receipt/([^/]+)/?$~', 'manage/finance/receipt.php', ['no']],
    ['~^/manage/finance/view-ledger/([^/]+)/?$~', 'manage/finance/view-ledger.php', ['id']],
    ['~^/manage/results/view/([^/]+)/?$~', 'manage/results/show.php', ['uuid']],
    ['~^/manage/results/(class-reports|print-cards|view-class|class-settings|show)/([^/]+)/?$~', 'manage/results/$1.php', ['uuid']],
    ['~^/manage/results/domains/([^/]+)/([^/]+)/?$~', 'manage/results/domains.php', ['uuid', 'student_id']],
    ['~^/manage/results/domains/([^/]+)/?$~', 'manage/results/domains.php', ['uuid']],
    ['~^/manage/results/view-report/([^/]+)/([^/]+)/?$~', 'manage/results/view-report.php', ['uuid', 'student_id']],
    ['~^/manage/results/view-report/([^/]+)/?$~', 'manage/results/view-report.php', ['uuid']],
    // Admin impersonation (view-as). One controller serves start + stop.
    ['~^/manage/impersonate/(stop)/?$~',           'manage/impersonate/index.php', ['action']],
    ['~^/manage/impersonate/(student|parent|staff)/?$~',      'manage/impersonate/index.php', ['portal']],
    ['~^/manage/impersonate/(student|parent|staff)/([^/]+)/?$~', 'manage/impersonate/index.php', ['portal', 'id']],
    ['~^/manage/timetable/(edit|view)/([^/]+)/?$~', 'manage/timetable/$1.php', ['uuid']],
    ['~^/manage/timetable/teacher-view/([^/]+)/?$~', 'manage/timetable/teacher-view.php', ['id']],
    ['~^/manage/announcements/(edit|delete)/([^/]+)/?$~', 'manage/announcements/$1.php', ['id']],
    ['~^/student/academics/(assignment_detail|assignment_submit|result_detail)/([^/]+)/?$~', 'student/academics/$1.php', ['id']],
    ['~^/student/academics/session_detail/([^/]+)/?$~', 'student/academics/session_detail.php', ['id']],
    ['~^/student/communication/announcement_view/([^/]+)/?$~', 'student/communication/announcement_view.php', ['id']],
    ['~^/student/communication/composer/([^/]+)/?$~', 'student/communication/composer.php', ['to']],
    ['~^/student/finance/receipt_view/([^/]+)/?$~', 'student/finance/receipt_view.php', ['uuid']],
    ['~^/parent/academics/assignments/([^/]+)/?$~', 'parent/academics/assignment_view.php', ['id']],
    ['~^/parent/communication/messages/([^/]+)/?$~', 'parent/communication/conversation.php', ['id']],

    /*
     * ------------------------------------------------------------------
     * STAFF PORTAL — canonical, id-in-path URLs.
     * ------------------------------------------------------------------
     * Every one of these used to be a query string (?class_name=SS+1,
     * ?subject_id=3&class_id=7 …). Query strings are now ignored: the id is
     * part of the path and unknown query forms fall through to a 404.
     *
     * The path captures are placed in $_GET under the SAME key names the pages
     * already read ($className/$subjectId/$classId), so no page needed its
     * parameter handling rewritten.
     */
    // Class roster: /staff/academics/class/view/<uuid or id>
    ['~^/staff/academics/class/view/([^/]+)/?$~',   'staff/academics/class-view.php',          ['class_name']],
    // A subject: /staff/academics/subject/view/<id>
    ['~^/staff/academics/subject/view/([^/]+)/?$~', 'staff/academics/subject-view.php',        ['id']],
    // Performance: /staff/academics/performance/view/<subject>/<class>
    ['~^/staff/academics/performance/view/([^/]+)/([^/]+)/?$~', 'staff/academics/performance.php', ['subject_id', 'class_id']],
    // Score entry: /staff/academics/assessment/entry/<class>/<subject>
    ['~^/staff/academics/assessment/entry/([^/]+)/([^/]+)/?$~', 'staff/academics/assessment-entry.php', ['class_id', 'subject_id']],
    // Lesson log: /staff/academics/lesson/log/<class>/<subject>
    ['~^/staff/academics/lesson/log/([^/]+)/([^/]+)/?$~', 'staff/academics/lesson-log.php', ['class_id', 'subject_id']],
    // Results entry: /staff/results/entry/<class>/<subject>
    ['~^/staff/results/entry/([^/]+)/([^/]+)/?$~', 'staff/results/entry.php', ['class_name', 'subject_id']],
    // Class teacher's report card for a learner in their own class:
    // /staff/results/report-card/<student uuid|id|admission no>
    ['~^/staff/results/report-card/([^/]+)/?$~', 'staff/results/report-card.php', ['student']],
    // Attendance: /staff/attendance/class/<uuid or class name>
    ['~^/staff/attendance/class/([^/]+)/?$~', 'staff/attendance/index.php', ['class_name']],
    // Announcement: /staff/announcements/view/<id>
    ['~^/staff/announcements/view/([^/]+)/?$~', 'staff/announcements/view.php', ['id']],
    // Material submissions: /staff/materials/submissions/<material id>
    ['~^/staff/materials/submissions/([^/]+)/?$~', 'staff/materials/submissions.php', ['id']],
    // Grade a submission: /staff/materials/grade/<submission id>
    ['~^/staff/materials/grade/([^/]+)/?$~', 'staff/materials/grade.php', ['submission_id']],
    // A learner: /staff/students/view/<id>
    ['~^/staff/students/view/([^/]+)/?$~', 'staff/students/view.php', ['id']],
    // Class teacher edits a learner in their own class: /staff/students/edit/<id>
    ['~^/staff/students/edit/([^/]+)/?$~', 'staff/students/edit.php', ['student']],
    // My Students — every learner in the class(es) where this teacher is the class teacher.
    ['~^/staff/students/my-students/?$~', 'staff/students/my-students.php', []],
    // Vault document delete: /staff/profile/vault/delete/<id>
    ['~^/staff/profile/vault/delete/([^/]+)/?$~', 'staff/profile/vault.php', ['delete']],

    /*
     * ------------------------------------------------------------------
     * STUDENT PORTAL — id in the path.
     * ------------------------------------------------------------------
     */
    ['~^/student/academics/assignment/([^/]+)/?$~',       'student/academics/assignment_detail.php', ['id']],
    ['~^/student/academics/assignment/submit/([^/]+)/?$~', 'student/academics/assignment_submit.php', ['id']],
    ['~^/student/academics/result/([^/]+)/?$~',           'student/academics/result_detail.php',     ['id']],
    ['~^/student/academics/session/([^/]+)/?$~',          'student/academics/session_detail.php',    ['id']],
    ['~^/student/communication/announcement/([^/]+)/?$~', 'student/communication/announcement_view.php', ['id']],

    /*
     * STUDENT WALLET + PAYSTACK
     * The action and callback endpoints have NO path identity — they read the
     * POST body / ?reference and must not be captured by the generic
     * /student/<module>/<page> fallback.
     */
    ['~^/student/finance/wallet/action/?$~',    'student/finance/wallet-action.php', []],
    ['~^/student/finance/deposit/callback/?$~', 'student/finance/deposit-callback.php', []],
    ['~^/student/finance/pay/action/?$~',       'student/finance/pay-action.php', []],
    ['~^/student/finance/pay/callback/?$~',     'student/finance/pay-callback.php', []],
    ['~^/paystack/webhook/?$~',                 'paystack/webhook.php', []],

    /*
     * ------------------------------------------------------------------
     * PARENT PORTAL — child (sid) and record ids in the path.
     * /parent/child/<sid>/results, /parent/child/<sid>/result/<id> …
     * ------------------------------------------------------------------
     */
    ['~^/parent/child/([^/]+)/?$~',                 'parent/view_child.php', ['sid']],
    ['~^/parent/child/([^/]+)/results/?$~',         'parent/academics/results.php', ['sid']],
    ['~^/parent/child/([^/]+)/result/([^/]+)/?$~',  'parent/academics/result_detail.php', ['sid', 'id']],
    ['~^/parent/child/([^/]+)/report-card/?$~',     'parent/academics/report_card.php', ['sid']],
    ['~^/parent/child/([^/]+)/attendance/?$~',      'parent/academics/attendance.php', ['sid']],
    ['~^/parent/child/([^/]+)/timetable/?$~',       'parent/academics/timetable.php', ['sid']],
    ['~^/parent/child/([^/]+)/session/([^/]+)/?$~', 'parent/academics/session_detail.php', ['sid', 'id']],
    ['~^/parent/child/([^/]+)/assignments/?$~',     'parent/academics/assignments.php', ['sid']],
    ['~^/parent/child/([^/]+)/assignment/([^/]+)/?$~', 'parent/academics/assignment_view.php', ['sid', 'id']],
    ['~^/parent/child/([^/]+)/materials/?$~',       'parent/academics/materials.php', ['sid']],
    ['~^/parent/child/([^/]+)/analytics/?$~',       'parent/academics/analytics.php', ['sid']],
    ['~^/parent/child/([^/]+)/fees/?$~',            'parent/finance/registry.php', ['sid']],
    ['~^/parent/child/([^/]+)/fee/([^/]+)/?$~',     'parent/finance/view_structure.php', ['sid', 'id']],
    ['~^/parent/child/([^/]+)/pay/([^/]+)/?$~',     'parent/finance/payment.php', ['sid', 'id']],
    ['~^/parent/finance/pay/action/?$~',            'parent/finance/pay-action.php', []],
    ['~^/parent/finance/pay/callback/?$~',          'parent/finance/pay-callback.php', []],
    ['~^/parent/results/card-buy/?$~',              'parent/results/card-buy.php', []],
    ['~^/parent/receipt/([^/]+)/?$~',               'parent/finance/receipt_view.php', ['uuid']],
    ['~^/parent/communication/messages/([^/]+)/?$~', 'parent/communication/conversation.php', ['id']],
];

foreach ($segmentRoutes as [$pattern, $scriptTemplate, $getKeys]) {
    if (!preg_match($pattern, $uri, $m)) {
        continue;
    }
    // Build the real script path; only a leading action group ($1) is substituted.
    $script = $scriptTemplate;
    if (str_contains($scriptTemplate, '$1')) {
        $script = str_replace('$1', $m[1], $scriptTemplate);
        $captures = array_slice($m, 2);   // entity ids begin at group 2
    } else {
        $captures = array_slice($m, 1);   // entity ids begin at group 1
    }

    $file = __DIR__ . '/' . $script;
    if (!is_file($file)) {
        continue;
    }
    foreach ($getKeys as $index => $key) {
        if (isset($captures[$index]) && $captures[$index] !== '') {
            $_GET[$key] = urldecode($captures[$index]);
        }
    }
    routerInclude($file);
}

// 2c. Generic manage fallback: /manage/<module>/<action>
//     e.g. /manage/settings/sessions, /manage/finance/debtors
if (preg_match('~^/manage/([^/]+)/([^/]+)/?$~', $uri, $m)) {
    $file = __DIR__ . '/manage/' . $m[1] . '/' . $m[2] . '.php';
    if (is_file($file)) {
        routerInclude($file);
    }
}

// 2d. Generic manage fallback: /manage/<module>/<action>/<uuid>
if (preg_match('~^/manage/([^/]+)/([^/]+)/([^/]+)/?$~', $uri, $m)) {
    $file = __DIR__ . '/manage/' . $m[1] . '/' . $m[2] . '.php';
    if (is_file($file)) {
        $_GET['uuid'] = urldecode($m[3]);
        routerInclude($file);
    }
}

// 2e. Generic portal fallback for staff / student / parent.
//     /staff/academics/classes -> staff/academics/classes.php
//     Multi-word files are also tried with underscores and dashes swapped so
//     /parent/finance/view_structure and /parent/academics/report-card both work.
foreach (['staff', 'student', 'parent'] as $portal) {
    if (!preg_match('~^/' . $portal . '/([^/]+)/([^/]+)/?$~', $uri, $m)) {
        continue;
    }
    $module = $m[1];
    $page   = rtrim($m[2], '/');
    $candidates = [
        $page,
        str_replace('-', '_', $page),
        str_replace('_', '-', $page),
    ];
    foreach (array_unique($candidates) as $candidate) {
        $file = __DIR__ . '/' . $portal . '/' . $module . '/' . $candidate . '.php';
        if (is_file($file)) {
            routerInclude($file);
        }
    }
}

// 2f. Three-level portal fallback (e.g. /student/academics/results/term).
foreach (['staff', 'student', 'parent'] as $portal) {
    if (!preg_match('~^/' . $portal . '/([^/]+)/([^/]+)/([^/]+)/?$~', $uri, $m)) {
        continue;
    }
    $file = __DIR__ . '/' . $portal . '/' . $m[1] . '/' . $m[2] . '.php';
    if (is_file($file)) {
        $_GET['id'] = urldecode($m[3]);
        routerInclude($file);
    }
}

// 3. Directory Index Fallback
$indexFile = __DIR__ . $uri . (substr($uri, -1) == '/' ? '' : '/') . 'index.php';
if (file_exists($indexFile)) {
    routerInclude($indexFile);
}

// 4. Default 404 Institutional Fallback
if (file_exists(__DIR__ . '/404.php')) {
    chdir(__DIR__);
    require_once __DIR__ . '/404.php';
} else {
    http_response_code(404);
    echo "<h1>404 Institutional Error</h1><p>Pedagogical resource not found in registry.</p>";
}
exit;
?>
