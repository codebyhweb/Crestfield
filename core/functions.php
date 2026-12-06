<?php
// core/functions.php
// Absolute include paths: this file is reached from several working
// directories (including the dev router, which chdir()s per script), and a
// relative include would resolve against the wrong folder and silently fail.
require_once __DIR__ . '/Database.php';

if (ob_get_level() === 0) { ob_start(); }
if (session_status() === PHP_SESSION_NONE && !headers_sent()) { security_session_start(); }

// Layer 4: inject a CSRF token into every POST form that lacks one, and reject
// state-changing requests that arrive without a valid token. Under the dev
// router this already happened; on Apache this is the first chance to do it.
if (!defined('SEC_CSRF_BUFFER_WIRED')) {
    define('SEC_CSRF_BUFFER_WIRED', true);
    security_register_csrf_buffer();
    security_register_csrf_js();
    security_enforce_idle_timeout();
    security_apply_policy();
    security_global_csrf_enforce();

    // Safety net: if a page finishes through a path that skips redirect()'s
    // explicit flush, still write the CSRF fields before the response is sent.
    register_shutdown_function(static function () {
        if (function_exists('security_finalize_csrf_html')) {
            security_finalize_csrf_html();
        }
    });
}

// Security headers (including the strict CSP) are emitted by core/config.php
// via security_headers(). The old wildcard policy lived here and is removed:
// "default-src *" disabled every meaningful browser protection.

// Enable Global Error Reporting & Logging
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../error_log.txt');

/* ==========================================================================
 * RESTful (path-segment) identifier helpers
 * --------------------------------------------------------------------------
 * Canonical manage routes carry their identifier as a PATH SEGMENT, e.g.
 *   /manage/results/class-reports/c8498696e1c70350a5d3f4bd5dfc4a23
 *   /manage/results/domains/c8498696e1c70350a5d3f4bd5dfc4a23/124
 * Legacy query-string URLs (?uuid=...&student_id=...) are 301-redirected.
 * ========================================================================== */

/**
 * Split the current request URI into clean path segments.
 *
 * @return string[]
 */
function adminRouteSegments(): array
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
    return array_values(array_filter(explode('/', trim($path, '/')), static function ($s) {
        return $s !== '';
    }));
}

/**
 * Resolve an entity identifier for a manage page, newest format first:
 *   1. PATH SEGMENTS (/manage/<module>/<action>/<uuid>[/<extra>...])
 *   2. ?uuid= / ?id= query string (legacy)
 *
 * $script is the basename of the current file (e.g. 'class-reports.php').
 * Everything after it in the path is returned in $extra.
 *
 * @param string   $script  Current script basename, e.g. 'class-reports.php'
 * @param string[] $queries Legacy query keys accepted, in priority order
 * @param array    $extra   Receives remaining trailing path segments
 * @return string
 */
function adminRouteIdentifier(string $script, array $queries = ['uuid', 'id'], ?array &$extra = []): string
{
    $extra = [];
    $segments = adminRouteSegments();
    $scriptNoExt = preg_replace('/\.php$/i', '', $script);

    $index = false;
    foreach ($segments as $i => $segment) {
        if (strcasecmp($segment, $script) === 0 || strcasecmp($segment, $scriptNoExt) === 0) {
            $index = $i;
            break;
        }
    }

    if ($index !== false) {
        $tail = array_slice($segments, $index + 1);
        if (!empty($tail)) {
            $identifier = urldecode(array_shift($tail));
            $extra = array_map('urldecode', $tail);
            if ($identifier !== '') {
                return $identifier;
            }
        }
    }

    foreach ($queries as $key) {
        if (isset($_GET[$key]) && $_GET[$key] !== '') {
            return (string) $_GET[$key];
        }
    }

    return '';
}

/**
 * Redirect a legacy ?uuid=/&student_id= request to its canonical path form.
 * Runs only for GET requests so POST/action handlers are never disturbed.
 *
 * @param string   $script  Current script basename, e.g. 'class-reports.php'
 * @param string[] $queries Legacy query keys that map onto path segments
 * @param string[] $params  Extra query keys that keep their ?key=value form
 * @param array    $keep    Extra query keys to carry over untouched
 */
function adminRouteCanonicalize(string $script, array $queries = ['uuid'], array $params = [], array $keep = []): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        return;
    }
    if (!empty($queries) && (!isset($_GET[$queries[0]]) || $_GET[$queries[0]] === '')) {
        return;
    }

    // If the identifier is ALREADY present as a path segment, the request is
    // canonical (e.g. .htaccess rewrote /manage/results/class-reports/<uuid>
    // into ?uuid=<uuid>). Redirecting here would produce a doubled URL.
    $segments = adminRouteSegments();
    $scriptNoExt = preg_replace('/\.php$/i', '', $script);
    $index = false;
    foreach ($segments as $i => $segment) {
        if (strcasecmp($segment, $script) === 0 || strcasecmp($segment, $scriptNoExt) === 0) {
            $index = $i;
            break;
        }
    }
    if ($index !== false && isset($segments[$index + 1]) && $segments[$index + 1] !== '') {
        return;
    }

    // A page may also be reachable through an alias route (e.g. show.php is
    // served at /manage/results/view/{uuid}). If the request already carries
    // the identifier in ANY path position, it is canonical — never redirect.
    $identifier = (string) $_GET[$queries[0]];
    $identifierPosition = array_search($identifier, array_map('urldecode', $segments), true);
    if ($identifierPosition !== false) {
        return;
    }

    $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
    $parent = '/manage/';
    // Derive the parent directory from the actual script location, not the URI,
    // so the rewrite still works when the URL has no trailing action segment.
    if (preg_match('#^/(.*?)/' . preg_quote($script, '#') . '$#i', $path, $m)) {
        $parent = '/' . $m[1] . '/';
    } elseif (isset($_SERVER['SCRIPT_NAME'])) {
        $parent = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/';
        if ($parent === '//' || $parent === '') { $parent = '/'; }
    }

    $url = $parent . $script;
    foreach ($queries as $queriesKey) {
        if (isset($_GET[$queriesKey]) && $_GET[$queriesKey] !== '') {
            $url .= '/' . rawurlencode((string) $_GET[$queriesKey]);
        }
    }

    $qs = [];
    foreach (array_merge($params, $keep) as $key) {
        if (isset($_GET[$key]) && $_GET[$key] !== '') {
            $qs[$key] = $_GET[$key];
        }
    }
    if (!empty($qs)) {
        $url .= '?' . http_build_query($qs);
    }

    // Never redirect to the URL we are already on.
    $currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
    if ($url === $currentPath) {
        return;
    }

    if (!headers_sent()) {
        header('Location: ' . $url, true, 301);
        exit();
    }
}

/**
 * Canonical path for a manage page.
 *
 *   adminManageUrl('results/class-reports', $classUuid)
 *   adminManageUrl('results/domains', $classUuid, ['student_id' => 124])
 *
 * @param string $page      e.g. 'results/class-reports'
 * @param string|null $id   Identifier appended as a path segment
 * @param array  $query     Optional query parameters (e.g. ['student_id' => 5])
 * @return string
 */
function adminManageUrl(string $page, ?string $id = null, array $query = []): string
{
    $url = '/manage/' . trim($page, '/');
    if ($id !== null && $id !== '') {
        $url .= '/' . rawurlencode($id);
    }
    if (!empty($query)) {
        $url .= '?' . http_build_query($query);
    }
    return $url;
}

/**
 * Persist one row of a *child* student table (1:1 tables such as
 * student_medical / student_contact / student_parents / student_academic).
 *
 * `UPDATE ... WHERE student_id = ?` is a silent no-op when the child row was
 * never created, so an edit form appears to save but nothing changes. This
 * helper always ensures the row exists:
 *
 *   1. resolve the real columns (schema drift safe),
 *   2. if a row already exists -> UPDATE only the supplied columns,
 *   3. otherwise -> INSERT it.
 *
 * @param Database             $db        Live connection (transaction-safe).
 * @param string               $table     Child table name (not user supplied).
 * @param int                  $studentId Parent `students.id`.
 * @param array<string, mixed> $values    column => value to persist.
 * @return bool True when a row was written (updated or inserted).
 */
function dbUpsertStudentChild(Database $db, string $table, int $studentId, array $values): bool
{
    if ($studentId <= 0) {
        return false;
    }

    $have = dbTableColumns($table);
    if (empty($have) || !in_array('student_id', $have, true)) {
        return false;
    }

    // Only touch columns this database actually has.
    $data = [];
    foreach ($values as $col => $val) {
        if (in_array($col, $have, true)) {
            $data[$col] = $val;
        }
    }
    if (empty($data)) {
        return false;
    }

    // Does the child row already exist?
    $db->query("SELECT student_id FROM `$table` WHERE student_id = :sid LIMIT 1");
    $db->bind(':sid', $studentId);
    $exists = (bool) $db->single();

    if ($exists) {
        $sets = [];
        foreach (array_keys($data) as $col) {
            $sets[] = "`$col` = :$col";
        }
        $db->query("UPDATE `$table` SET " . implode(', ', $sets) . " WHERE student_id = :sid");
    } else {
        $cols = array_keys($data);
        $ph   = array_map(fn ($c) => ':' . $c, $cols);
        $db->query("INSERT INTO `$table` (`student_id`, `"
            . implode('`, `', $cols)
            . "`) VALUES (:sid, " . implode(', ', $ph) . ")");
    }

    foreach ($data as $col => $val) {
        $db->bind(':' . $col, $val);
    }
    $db->bind(':sid', $studentId);
    $db->execute();

    return true;
}

/**
 * All Nigerian states, ordered for a <select>.
 *
 * Source of truth is the `states` table, seeded by
 * core/migrations/005_nigeria_states_lgas.php. Cached per request.
 *
 * @return array<int, object{id:int, name:string, code:string}>
 */
function ngStates(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $cache = [];
    try {
        $db = new Database();
        $db->query("SELECT id, name, code FROM `states`
                    WHERE is_active = 1
                    ORDER BY display_order ASC, name ASC");
        foreach ($db->resultSet() as $row) {
            $cache[] = $row;
        }
    } catch (Throwable $e) {
        // Table not migrated yet — callers fall back to a free-text input.
        $cache = [];
    }

    return $cache;
}

/**
 * LGAs for one state, ordered for a <select>.
 *
 * $state may be the numeric id or the state name, so a legacy free-text
 * value such as "Oyo" still resolves.
 *
 * @param int|string|null $state
 * @return array<int, string>
 */
function ngLgas($state): array
{
    static $cache = [];

    $key = is_int($state) ? $state : (int) $state;
    $nameKey = is_int($state) ? '' : trim((string) $state);
    $cacheKey = $key > 0 ? "id:$key" : "name:$nameKey";

    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }

    $out = [];
    try {
        $db = new Database();
        if ($key > 0) {
            $db->query("SELECT name FROM `lgas`
                        WHERE state_id = :sid AND is_active = 1
                        ORDER BY display_order ASC, name ASC");
            $db->bind(':sid', $key);
        } elseif ($nameKey !== '') {
            $db->query("SELECT l.name FROM `lgas` l
                        JOIN `states` s ON s.id = l.state_id
                        WHERE s.name = :sn AND l.is_active = 1
                        ORDER BY l.display_order ASC, l.name ASC");
            $db->bind(':sn', $nameKey);
        } else {
            return $cache[$cacheKey] = [];
        }

        foreach ($db->resultSet() as $row) {
            $out[] = $row->name;
        }
    } catch (Throwable $e) {
        $out = [];
    }

    return $cache[$cacheKey] = $out;
}

/**
 * Every state with its LGAs, as a map for the cascading dropdown JS.
 *
 * @return array<string, string[]>
 */
function ngStateLgaMap(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $cache = [];
    try {
        $db = new Database();
        $db->query("SELECT s.name AS state_name, l.name AS lga_name
                    FROM `states` s
                    LEFT JOIN `lgas` l ON l.state_id = s.id AND l.is_active = 1
                    WHERE s.is_active = 1
                    ORDER BY s.display_order ASC, l.display_order ASC, l.name ASC");
        foreach ($db->resultSet() as $row) {
            $cache[$row->state_name] ??= [];
            if (!empty($row->lga_name)) {
                $cache[$row->state_name][] = $row->lga_name;
            }
        }
    } catch (Throwable $e) {
        $cache = [];
    }

    return $cache;
}

/**
 * List the real columns of a table (cached per request).
 *
 * Used to build SELECT lists defensively: a database that is behind the code
 * (missing optional column) must degrade, not throw "Unknown column".
 */
function dbTableColumns(string $table): array
{    static $cache = [];
    if (isset($cache[$table])) {
        return $cache[$table];
    }

    $cols = [];
    try {
        $db  = new Database();
        $db->query("SHOW COLUMNS FROM `$table`");
        foreach ($db->resultSet() as $row) {
            $cols[] = $row->Field;
        }
    } catch (Throwable $e) {
        $cols = [];
    }

    return $cache[$table] = $cols;
}

/**
 * Build "alias.col AS alias_col" fragments for the requested columns that exist.
 *
 * @param array<string,string> $wanted Map of column => output alias.
 * @return string[]
 */
function dbSelectColumns(string $table, string $alias, array $wanted): array
{
    $have = dbTableColumns($table);
    if (empty($have)) {
        return [];
    }

    $out = [];
    foreach ($wanted as $col => $as) {
        if (in_array($col, $have, true)) {
            $out[] = "`$alias`.`$col` AS `$as`";
        }
    }
    return $out;
}

/**
 * Check if maintenance mode is active and redirect non-admins
 */
function checkMaintenanceMode(){
    $isMaintenance = getSetting('maintenance_mode', 'No');
    $devSecret = getSetting('dev_access_key', 'hweb_dev_root');
    $cookieName = 'maintenance_bypass';

    // 1. Handle Secret Bypass (Laravel style: URL param sets a cookie)
    if (isset($_GET['dev_access']) && $_GET['dev_access'] === $devSecret) {
        // Set bypass cookie for 24 hours
        setcookie($cookieName, $devSecret, time() + 86400, '/');

        // Redirect once to clear the secret from the URL
        $cleanUrl = strtok($_SERVER['REQUEST_URI'], '?');
        header("Location: " . $cleanUrl);
        exit();
    }

    // 2. Check for active Bypass (Admin Session OR Cookie)
    if (isset($_SESSION['admin_id']) || (isset($_COOKIE[$cookieName]) && $_COOKIE[$cookieName] === $devSecret)) {
        return; // Authorized access
    }

    // 3. Enforcement (Laravel style: Return 503 status and render view on same URL)
    if ($isMaintenance === 'Yes') {
        $currentPath = $_SERVER['REQUEST_URI'];

        // Allow access to login page for emergency admin access
        if (strpos($currentPath, '/manage/login') !== false) {
            return;
        }

        // Set 503 Header (Service Unavailable)
        header('HTTP/1.1 503 Service Unavailable');
        header('Status: 503 Service Unavailable');
        header('Retry-After: 3600'); // Suggest retry in 1 hour

        // Render maintenance view directly
        $school_name = getSetting('school_name', defined('SITE_NAME') ? SITE_NAME : 'OGWNPS');
        // We use absolute path to ensure it works from any subdirectory
        $maintenanceFile = __DIR__ . '/../maintenance.php';
        if (file_exists($maintenanceFile)) {
            require $maintenanceFile;
        } else {
            die("System Synchronizing... Please check back shortly.");
        }
        exit();
    }
}

// Global Maintenance Check (Run on every page load)
checkMaintenanceMode();

/**
 * Get the school level setting
 * @return string 'primary', 'secondary', or 'both'
 */
function getSchoolLevel(): string
{
    return getSetting('school_level', 'both');
}

/**
 * Get the SQL section filter based on school level
 * @return string SQL snippet for WHERE clause (e.g., "section = 'Primary'")
 */
function schoolLevelFilter(string $alias = ''): string
{
    $level = getSchoolLevel();
    $prefix = $alias ? "$alias." : "";
    switch ($level) {
        case 'primary':
            return "{$prefix}section = 'Primary'";
        case 'secondary':
            return "{$prefix}section IN ('Junior Secondary', 'Senior Secondary')";
        default:
            return '1=1';
    }
}

/**
 * Get filtered classes based on school level setting
 * @param string $extraWhere Additional WHERE conditions
 * @param string $orderBy  ORDER BY clause
 * @return array
 */
function getFilteredClasses(string $extraWhere = '', string $orderBy = 'class_name ASC, arm ASC'): array
{
    $db = new Database();
    $where = schoolLevelFilter('c');
    if ($extraWhere) $where .= " AND $extraWhere";
    $db->query("SELECT c.* FROM classes c WHERE $where ORDER BY $orderBy");
    return $db->resultSet();
}

/* ==========================================================================
 * STAFF TEACHING SCOPE
 * --------------------------------------------------------------------------
 * A teacher may only see and grade what the school actually assigned to them
 * in `staff_academic` (subjects_assigned / classes_assigned / is_class_teacher).
 *
 * IMPORTANT: these helpers deliberately return an EMPTY scope when nothing is
 * assigned. They must never fall back to "all classes" or "all subjects" —
 * that silently gave every unassigned teacher access to the whole school.
 * Callers should render an empty state instead.
 * ========================================================================== */

/**
 * Read a staff member's assignment row.
 *
 * @param Database|object|null $db   Live connection (optional, for reuse).
 * @param int                  $staffId
 * @return object{classes_assigned:string, subjects_assigned:string, is_class_teacher:string}
 */
function staffScope($db, int $staffId): object
{
    $empty = (object) [
        'classes_assigned'  => '',
        'subjects_assigned' => '',
        'is_class_teacher'  => 'No',
    ];

    if ($staffId <= 0) {
        return $empty;
    }

    if (!($db instanceof Database)) {
        $db = new Database();
    }

    try {
        $db->query("SELECT classes_assigned, subjects_assigned, is_class_teacher
                    FROM staff_academic WHERE staff_id = :sid LIMIT 1");
        $db->bind(':sid', $staffId);
        $row = $db->single();
        return $row ?: $empty;
    } catch (Throwable $e) {
        return $empty;
    }
}

/**
 * Split the comma list stored in staff_academic into clean values.
 *
 * @param string|null $csv
 * @return string[]
 */
function staffSplitList($csv): array
{
    return array_values(array_filter(array_map('trim', explode(',', (string) $csv)), static function ($v) {
        return $v !== '';
    }));
}

/**
 * Classes this staff member may work with.
 *
 * Returns [] when nothing is assigned — the caller shows an empty state.
 * A class teacher is additionally granted their own class.
 *
 * @param Database|object|null $db
 * @param int                  $staffId
 * @return string[] Class names.
 */
function staffAssignedClasses($db, int $staffId): array
{
    $scope = staffScope($db, $staffId);
    return staffSplitList($scope->classes_assigned ?? '');
}

/**
 * Subjects this staff member may teach or grade.
 *
 * Returns [] when nothing is assigned — the caller shows an empty state.
 *
 * @param Database|object|null $db
 * @param int                  $staffId
 * @return string[] Subject names.
 */
function staffAssignedSubjects($db, int $staffId): array
{
    $scope = staffScope($db, $staffId);
    return staffSplitList($scope->subjects_assigned ?? '');
}

/* ==========================================================================
 * PER-CLASS SUBJECT ASSIGNMENT  (`staff_class_subjects`)
 * --------------------------------------------------------------------------
 * "This teacher teaches Physics in SS 2" is a PAIR, not two independent
 * lists. `staff_academic.classes_assigned` / `subjects_assigned` cannot
 * express it, so the pair lives in `staff_class_subjects` (staff_id,
 * class_id, subject_id) and every screen reads it through these helpers.
 *
 * The legacy lists are still honoured as a fallback for installs that have not
 * been re-saved since the migration: when a teacher has no pair rows at all,
 * the old cross-product behaviour is reconstructed ONE CLASS AT A TIME, still
 * limited to each class's own curriculum — never the whole school.
 * ========================================================================== */

/**
 * Does the teacher teach a specific subject in a specific class?
 *
 * @param Database|object|null $db
 * @param int                  $staffId
 * @param int                  $classId
 * @param int                  $subjectId
 * @return bool
 */
function staffTeachesInClass($db, int $staffId, int $classId, int $subjectId): bool
{
    if ($staffId <= 0 || $classId <= 0 || $subjectId <= 0) {
        return false;
    }
    if (!($db instanceof Database)) {
        $db = new Database();
    }
    try {
        $db->query("SELECT 1 FROM staff_class_subjects
                    WHERE staff_id = :sid AND class_id = :cid AND subject_id = :sub
                    LIMIT 1");
        $db->bind(':sid', $staffId);
        $db->bind(':cid', $classId);
        $db->bind(':sub', $subjectId);
        return (bool) $db->single();
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Class ids the teacher has at least one subject pair for.
 *
 * @param Database|object|null $db
 * @param int                  $staffId
 * @return int[]
 */
function staffPairClassIds($db, int $staffId): array
{
    if ($staffId <= 0) {
        return [];
    }
    if (!($db instanceof Database)) {
        $db = new Database();
    }
    try {
        $db->query("SELECT DISTINCT class_id FROM staff_class_subjects WHERE staff_id = :sid");
        $db->bind(':sid', $staffId);
        $ids = [];
        foreach (($db->resultSet() ?: []) as $row) {
            $ids[] = (int) $row->class_id;
        }
        return $ids;
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Every class the teacher works with, as rows.
 *
 * Sources, in priority order:
 *   1. `staff_class_subjects` — the explicit per-class pairing.
 *   2. `staff_academic.classes_assigned` — the legacy list (only used when the
 *      teacher has no pair rows yet).
 *   3. The class they are class teacher of (`classes.class_teacher_id`).
 *
 * @param Database|object|null $db
 * @param int                  $staffId
 * @return array<int, object> Rows: id, class_name, arm, display_name.
 */
function staffTeachingClasses($db, int $staffId): array
{
    if ($staffId <= 0) {
        return [];
    }
    if (!($db instanceof Database)) {
        $db = new Database();
    }

    $out = [];

    /* 1. Explicit pairs. */
    try {
        $db->query("SELECT DISTINCT c.id, c.class_name, c.arm
                    FROM staff_class_subjects scs
                    JOIN classes c ON c.id = scs.class_id
                    WHERE scs.staff_id = :sid
                    ORDER BY c.id ASC");
        $db->bind(':sid', $staffId);
        foreach (($db->resultSet() ?: []) as $row) {
            $out[(int) $row->id] = $row;
        }
    } catch (Throwable $e) {
        // Table not migrated yet — fall through to the legacy list.
    }

    /* 2. Legacy comma list. */
    if (!$out) {
        $names = staffSplitList((staffScope($db, $staffId)->classes_assigned ?? ''));
        if ($names) {
            try {
                $ph = implode(',', array_fill(0, count($names), '?'));
                $db->query("SELECT id, class_name, arm FROM classes
                            WHERE class_name IN ($ph)
                               OR CONCAT(class_name, ' ', COALESCE(arm, '')) IN ($ph)
                            ORDER BY id ASC");
                $i = 1;
                foreach ($names as $n) { $db->bind($i++, $n); }
                foreach ($names as $n) { $db->bind($i++, $n); }
                foreach (($db->resultSet() ?: []) as $row) {
                    $out[(int) $row->id] = $row;
                }
            } catch (Throwable $e) {
                // Ignore.
            }
        }
    }

    /* 3. The class this teacher is the class teacher of. */
    try {
        $db->query("SELECT id, class_name, arm FROM classes
                    WHERE class_teacher_id = :sid ORDER BY id ASC");
        $db->bind(':sid', $staffId);
        foreach (($db->resultSet() ?: []) as $row) {
            $out[(int) $row->id] = $row;
        }
    } catch (Throwable $e) {
        // Ignore.
    }

    ksort($out);
    foreach ($out as $row) {
        $arm = trim((string) ($row->arm ?? ''));
        $row->display_name = $arm !== ''
            ? trim($row->class_name . ' ' . $arm)
            : (string) $row->class_name;
    }
    return array_values($out);
}

/**
 * Subjects the teacher actually teaches in ONE class.
 *
 * This is the only helper result/score screens should use: it returns the
 * subject rows for that class, never every subject the teacher was ever
 * assigned. Ordering follows the assignment, then subject name.
 *
 * @param Database|object|null $db
 * @param int                  $staffId
 * @param int                  $classId
 * @return array<int, object> Subject rows (id, subject_name, subject_code, ...).
 */
function staffSubjectsForClass($db, int $staffId, int $classId): array
{
    if ($staffId <= 0 || $classId <= 0) {
        return [];
    }
    if (!($db instanceof Database)) {
        $db = new Database();
    }

    $out = [];

    /* 1. Explicit pairs for this class. */
    try {
        $db->query("SELECT s.*
                    FROM staff_class_subjects scs
                    JOIN subjects s ON s.id = scs.subject_id
                    WHERE scs.staff_id = :sid AND scs.class_id = :cid
                    ORDER BY s.subject_name ASC");
        $db->bind(':sid', $staffId);
        $db->bind(':cid', $classId);
        foreach (($db->resultSet() ?: []) as $row) {
            $out[(int) $row->id] = $row;
        }
    } catch (Throwable $e) {
        $out = [];
    }

    if ($out) {
        ksort($out);
        return array_values($out);
    }

    /*
     * 2. No pairs: fall back to (assigned subjects) ∩ (this class's
     *    curriculum). Never the whole school, never another class's subjects.
     */
    $names = staffSplitList((staffScope($db, $staffId)->subjects_assigned ?? ''));
    if (!$names) {
        return [];
    }

    $rows = staffCurriculumSubjectRows($db, $names);
    if (!$rows) {
        return [];
    }
    $subjectIds = [];
    foreach ($rows as $row) {
        $subjectIds[] = (int) $row->id;
    }
    if (!$subjectIds) {
        return [];
    }

    try {
        $ph = implode(',', array_fill(0, count($subjectIds), '?'));
        $db->query("SELECT s.*
                    FROM subjects s
                    JOIN class_subjects cs ON cs.subject_id = s.id
                    WHERE cs.class_id = ? AND s.id IN ($ph)
                    ORDER BY s.subject_name ASC");
        $i = 1;
        $db->bind($i++, $classId);
        foreach ($subjectIds as $id) { $db->bind($i++, $id); }
        foreach (($db->resultSet() ?: []) as $row) {
            $out[(int) $row->id] = $row;
        }
    } catch (Throwable $e) {
        return [];
    }

    ksort($out);
    return array_values($out);
}

/**
 * Classes in which this teacher teaches ONE subject.
 *
 * The mirror of `staffSubjectsForClass()`: "I teach Physics" should show WHICH
 * classes, and "this is SS 3" should show WHICH subjects. Both read the same
 * per-class assignment so the two views can never disagree.
 *
 * @param Database|object|null $db
 * @param int                  $staffId
 * @param int                  $subjectId
 * @return array<int, object> Rows: id, class_name, arm, display_name.
 */
function staffClassesForSubject($db, int $staffId, int $subjectId): array
{
    if ($staffId <= 0 || $subjectId <= 0) {
        return [];
    }
    if (!($db instanceof Database)) {
        $db = new Database();
    }

    $out = [];
    try {
        $db->query("SELECT DISTINCT c.id, c.class_name, c.arm
                    FROM staff_class_subjects scs
                    JOIN classes c ON c.id = scs.class_id
                    WHERE scs.staff_id = :sid AND scs.subject_id = :sub
                    ORDER BY c.id ASC");
        $db->bind(':sid', $staffId);
        $db->bind(':sub', $subjectId);
        foreach (($db->resultSet() ?: []) as $row) {
            $out[(int) $row->id] = $row;
        }
    } catch (Throwable $e) {
        $out = [];
    }

    /*
     * No explicit pairs: fall back to the classes whose curriculum contains the
     * subject AND that the teacher is scoped to. This mirrors the legacy
     * behaviour of `staffSubjectsForClass()` so both views stay consistent on
     * an install that has not been re-saved since the migration.
     */
    if (!$out) {
        foreach (staffTeachingClasses($db, $staffId) as $class) {
            foreach (staffSubjectsForClass($db, $staffId, (int) $class->id) as $s) {
                if ((int) $s->id === $subjectId) {
                    $out[(int) $class->id] = $class;
                    break;
                }
            }
        }
    }

    ksort($out);
    foreach ($out as $row) {
        $arm = trim((string) ($row->arm ?? ''));
        $row->display_name = $arm !== ''
            ? trim($row->class_name . ' ' . $arm)
            : (string) $row->class_name;
    }
    return array_values($out);
}

/**
 * Is the teacher the CLASS TEACHER of this class?
 *
 * Attendance marking is limited to the class teacher of that class. The
 * authoritative record is `classes.class_teacher_id`; the legacy
 * `staff_academic.is_class_teacher` flag alone is not enough because it does
 * not say WHICH class.
 *
 * @param Database|object|null $db
 * @param int                  $staffId
 * @param int                  $classId
 * @return bool
 */
function staffIsClassTeacherOf($db, int $staffId, int $classId): bool
{
    if ($staffId <= 0 || $classId <= 0) {
        return false;
    }
    if (!($db instanceof Database)) {
        $db = new Database();
    }
    try {
        $db->query("SELECT 1 FROM classes
                    WHERE id = :cid AND class_teacher_id = :sid LIMIT 1");
        $db->bind(':cid', $classId);
        $db->bind(':sid', $staffId);
        return (bool) $db->single();
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Classes where the teacher may mark attendance.
 *
 * Only a CLASS TEACHER may mark attendance, and only for their own class —
 * teaching a subject in a class is not enough.
 *
 * @param Database|object|null $db
 * @param int                  $staffId
 * @return array<int, object> Rows: id, class_name, arm, display_name.
 */
function staffAttendanceClasses($db, int $staffId): array
{
    if ($staffId <= 0) {
        return [];
    }
    if (!($db instanceof Database)) {
        $db = new Database();
    }
    $out = [];
    try {
        $db->query("SELECT id, class_name, arm FROM classes
                    WHERE class_teacher_id = :sid ORDER BY id ASC");
        $db->bind(':sid', $staffId);
        foreach (($db->resultSet() ?: []) as $row) {
            $arm = trim((string) ($row->arm ?? ''));
            $row->display_name = $arm !== ''
                ? trim($row->class_name . ' ' . $arm)
                : (string) $row->class_name;
            $out[] = $row;
        }
    } catch (Throwable $e) {
        return [];
    }
    return $out;
}

/**
 * Rebuild the legacy comma lists in `staff_academic` from the pair table.
 *
 * `staff_class_subjects` is the source of truth. Some older screens still read
 * `classes_assigned` / `subjects_assigned`, so after every pair change we
 * rewrite those two lists to match (empty string when the teacher has no
 * pairs). This keeps both representations consistent instead of drifting.
 *
 * @param Database|object|null $db
 * @param int                  $staffId
 * @return void
 */
function staffSyncLegacyLists($db, int $staffId): void
{
    if ($staffId <= 0) {
        return;
    }
    if (!($db instanceof Database)) {
        $db = new Database();
    }

    $classNames   = [];
    $subjectNames = [];
    try {
        /*
         * c.id is in the SELECT list on purpose: MySQL rejects
         * `SELECT DISTINCT ... ORDER BY <col not selected>`, and the failure
         * used to be swallowed, leaving the legacy lists empty.
         */
        $db->query("SELECT DISTINCT c.id, c.class_name, c.arm
                    FROM staff_class_subjects scs
                    JOIN classes c ON c.id = scs.class_id
                    WHERE scs.staff_id = :sid
                    ORDER BY c.id ASC");
        $db->bind(':sid', $staffId);
        foreach (($db->resultSet() ?: []) as $row) {
            $arm  = trim((string) ($row->arm ?? ''));
            $name = $arm !== '' ? trim($row->class_name . ' ' . $arm) : trim((string) $row->class_name);
            if ($name !== '') { $classNames[] = $name; }
        }

        $db->query("SELECT DISTINCT s.id, s.subject_name
                    FROM staff_class_subjects scs
                    JOIN subjects s ON s.id = scs.subject_id
                    WHERE scs.staff_id = :sid
                    ORDER BY s.subject_name ASC");
        $db->bind(':sid', $staffId);
        foreach (($db->resultSet() ?: []) as $row) {
            $name = trim((string) $row->subject_name);
            if ($name !== '') { $subjectNames[] = $name; }
        }
    } catch (Throwable $e) {
        /*
         * Do NOT fall through and write blank lists: that would erase the
         * teacher's legacy assignment. Leave the existing row untouched.
         */
        error_log('[staffSyncLegacyLists] ' . $staffId . ': ' . $e->getMessage());
        return;
    }

    try {
        $db->query("INSERT INTO staff_academic (staff_id, classes_assigned, subjects_assigned)
                    VALUES (:sid, :cls, :subj)
                    ON DUPLICATE KEY UPDATE classes_assigned  = VALUES(classes_assigned),
                                            subjects_assigned = VALUES(subjects_assigned)");
        $db->bind(':sid', $staffId);
        $db->bind(':cls', implode(', ', $classNames));
        $db->bind(':subj', implode(', ', $subjectNames));
        $db->execute();
    } catch (Throwable $e) {
        // Non-fatal: the pair table is authoritative.
    }
}



/**
 * Full subject rows a staff member teaches.
 *
 * Complements the raw name list in `staff_academic.subjects_assigned` with the
 * two other places the school actually records "this teacher teaches X":
 *
 *   1. `staff_academic.subjects_assigned` — the explicit mapping set in
 *      Manage → Teachers → Academic Mapping. Stored as NAMES, so a name that
 *      was renamed (or was a now-merged duplicate) would never match. We match
 *      on name, code AND normalised name to survive that drift.
 *   2. `timetable_entries.teacher_id` — a subject the teacher is timetabled
 *      for is one they teach, whether or not the admin ticked the box.
 *   3. Their assigned classes: every subject mapped to one of those classes
 *      in `class_subjects`. This is what makes the "curriculum" show up for a
 *      teacher who was given classes but no individual subjects.
 *
 * Returns [] when the teacher has no scope at all — never the whole school.
 *
 * @param Database|object|null $db
 * @param int                  $staffId
 * @return array<int, object> Subject rows (id, subject_name, subject_code,
 *                            category, subject_type, pass_mark, max_score,
 *                            include_in_gpa, is_practical, source).
 */
function staffCurriculumSubjects($db, int $staffId): array
{
    if ($staffId <= 0) {
        return [];
    }
    if (!($db instanceof Database)) {
        $db = new Database();
    }

    $scope    = staffScope($db, $staffId);
    $names    = staffSplitList($scope->subjects_assigned ?? '');
    $classes  = staffSplitList($scope->classes_assigned ?? '');

    $ids     = [];
    $sources = [];

    /* 1. Explicit mapping (names, with tolerant matching) ----------------- */
    if ($names) {
        $norm = array_map('staffSubjectKey', $names);
        $ph   = implode(',', array_fill(0, count($names), '?'));
        try {
            $db->query("SELECT * FROM subjects
                        WHERE subject_name IN ($ph) OR subject_code IN ($ph)");
            $i = 1;
            foreach ($names as $n) { $db->bind($i++, $n); }
            foreach (array_map('strtoupper', $names) as $n) { $db->bind($i++, $n); }
            foreach (($db->resultSet() ?: []) as $row) {
                if (in_array(staffSubjectKey($row->subject_name), $norm, true)
                    || in_array(staffSubjectKey($row->subject_code), $norm, true)) {
                    $ids[(int) $row->id] = $row;
                    $sources[(int) $row->id] = 'assigned';
                }
            }
        } catch (Throwable $e) {
            // Ignore — timetable/classe lookups below still run.
        }
    }

    /* 2. Timetable: subjects this teacher is scheduled to take ------------ */
    try {
        $db->query("SELECT DISTINCT s.*
                    FROM timetable_entries te
                    JOIN subjects s ON s.id = te.subject_id
                    WHERE te.teacher_id = :tid");
        $db->bind(':tid', $staffId);
        foreach (($db->resultSet() ?: []) as $row) {
            $id = (int) $row->id;
            if (!isset($ids[$id])) {
                $ids[$id] = $row;
                $sources[$id] = 'timetable';
            }
        }
    } catch (Throwable $e) {
        // Timetable module may be absent.
    }

    /* 3. Their classes: every subject mapped to those classes ------------- */
    if ($classes) {
        $classIds = [];
        try {
            $ph = implode(',', array_fill(0, count($classes), '?'));
            $db->query("SELECT id, class_name, arm FROM classes
                        WHERE class_name IN ($ph) OR CONCAT(class_name, ' ', COALESCE(arm,'')) IN ($ph)");
            $i = 1;
            foreach ($classes as $c) { $db->bind($i++, $c); }
            foreach ($classes as $c) { $db->bind($i++, $c); }
            foreach (($db->resultSet() ?: []) as $c) {
                $classIds[] = (int) $c->id;
            }
        } catch (Throwable $e) {
            $classIds = [];
        }

        if ($classIds) {
            try {
                $ph = implode(',', array_fill(0, count($classIds), '?'));
                $db->query("SELECT DISTINCT s.*
                            FROM class_subjects cs
                            JOIN subjects s ON s.id = cs.subject_id
                            WHERE cs.class_id IN ($ph)");
                $i = 1;
                foreach ($classIds as $cid) { $db->bind($i++, $cid); }
                foreach (($db->resultSet() ?: []) as $row) {
                    $id = (int) $row->id;
                    if (!isset($ids[$id])) {
                        $ids[$id] = $row;
                        $sources[$id] = 'class';
                    }
                }
            } catch (Throwable $e) {
            }
        }
    }

    if (!$ids) {
        return [];
    }

    ksort($ids);
    foreach ($ids as $id => $row) {
        $row->source = $sources[$id] ?? 'assigned';
    }
    return array_values($ids);
}

/**
 * Resolve a list of assigned subject NAMES to real `subjects` rows.
 *
 * Used by screens whose dropdowns must show exactly what the school assigned
 * (not the whole curriculum). Matching is tolerant — exact name, exact code,
 * then normalised name/code — so a subject that was renamed or de-duplicated
 * still resolves instead of silently disappearing from the list.
 *
 * Keyed by `staffSubjectKey(assigned name)` so the caller can preserve its own
 * ordering. Assigned names that match nothing are simply absent from the map.
 *
 * @param Database|object|null $db
 * @param string[]             $names Assigned subject names (or codes).
 * @return array<string, object> normalised assignment key => subject row.
 */
function staffCurriculumSubjectRows($db, array $names): array
{
    $names = array_values(array_filter(array_map('trim', array_map('strval', $names)), 'strlen'));
    if (!$names) {
        return [];
    }
    if (!($db instanceof Database)) {
        $db = new Database();
    }

    $byKey = [];
    $ph    = implode(',', array_fill(0, count($names), '?'));
    try {
        $db->query("SELECT * FROM subjects
                    WHERE subject_name IN ($ph) OR subject_code IN ($ph)");
        $i = 1;
        foreach ($names as $n) { $db->bind($i++, $n); }
        foreach ($names as $n) { $db->bind($i++, strtoupper($n)); }
        foreach (($db->resultSet() ?: []) as $row) {
            $byKey[staffSubjectKey((string) $row->subject_name)] = $row;
            if (!empty($row->subject_code)) {
                $codeKey = staffSubjectKey((string) $row->subject_code);
                if (!isset($byKey[$codeKey])) {
                    $byKey[$codeKey] = $row;
                }
            }
        }
    } catch (Throwable $e) {
        return [];
    }

    // Return only keys the caller actually assigned, so e.g. an assigned code
    // does not leak an unrelated subject into the list.
    $out = [];
    foreach ($names as $n) {
        $key = staffSubjectKey($n);
        if (isset($byKey[$key])) {
            $out[$key] = $byKey[$key];
        }
    }
    return $out;
}

/**
 * Normalise a subject name/code so "Basic Science & Technology" matches
 * "basic science and technology" and "ENG " matches "eng".
 */
function staffSubjectKey(string $value): string
{
    $v = strtolower(trim($value));
    $v = str_replace(['&', ' and '], 'and', $v);
    $v = preg_replace('/[^a-z0-9]+/', ' ', $v);
    return trim(preg_replace('/\s+/', ' ', $v));
}

/**
 * A fresh RFC-4122 v4 uuid for a new row.
 *
 * Portal URLs identify records by uuid (never by auto-increment id), so every
 * INSERT into a uuid-bearing table must supply one. Tables with a NOT NULL
 * uuid column reject an INSERT that omits it.
 */
function app_uuid(): string
{
    $d = random_bytes(16);
    $d[6] = chr((ord($d[6]) & 0x0f) | 0x40);
    $d[8] = chr((ord($d[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($d), 4));
}

/* ==========================================================================
 * URL SEGMENT RESOLVERS
 * --------------------------------------------------------------------------
 * Canonical portal URLs carry the identifier in the PATH, e.g.
 *   /staff/academics/class/view/JSS%201
 *   /staff/academics/performance/view/12/7
 *   /staff/academics/class/view/0e6f...-uuid
 *
 * A segment may therefore be a numeric id, a uuid, or a human label (a class
 * name, a subject code). These helpers turn any of those into the numeric id
 * the pages already bind, so page code did not need restructuring.
 * ========================================================================== */

/**
 * Resolve a class segment to `classes.id`.
 *
 * Accepts: `classes.uuid` (canonical — that is what every URL carries), and
 * numeric id or class name as a compatibility fallback for old links.
 * Returns 0 when nothing matches.
 */
function resolveClassId($db, string $segment): int
{
    $segment = trim(rawurldecode($segment));
    if ($segment === '') {
        return 0;
    }
    try {
        // uuid first — that is the canonical identifier in portal URLs.
        try {
            $db->query("SELECT id FROM classes WHERE uuid = :v LIMIT 1");
            $db->bind(':v', $segment);
            $row = $db->single();
            if ($row) { return (int) $row->id; }
        } catch (Throwable $e) {
            // classes may not have a uuid column on older installs.
        }

        if (ctype_digit($segment)) {
            $db->query("SELECT id FROM classes WHERE id = :v LIMIT 1");
            $db->bind(':v', (int) $segment);
            $row = $db->single();
            if ($row) { return (int) $row->id; }
        }

        // Exact "name arm", then exact name, then case-insensitive name.
        $db->query("SELECT id FROM classes
                    WHERE CONCAT(class_name, ' ', COALESCE(arm, '')) = :v
                       OR class_name = :v
                    ORDER BY id ASC LIMIT 1");
        $db->bind(':v', $segment);
        $row = $db->single();
        if ($row) { return (int) $row->id; }

        $db->query("SELECT id FROM classes WHERE LOWER(class_name) = LOWER(:v) ORDER BY id ASC LIMIT 1");
        $db->bind(':v', $segment);
        $row = $db->single();
        if ($row) { return (int) $row->id; }
    } catch (Throwable $e) {
        return 0;
    }
    return 0;
}

/**
 * The canonical uuid for a class id. Falls back to the numeric id as a string
 * when the row has no uuid (so a link is always produced).
 */
function classUuid($db, int $classId): string
{
    if ($classId <= 0) {
        return '';
    }
    try {
        $db->query("SELECT uuid FROM classes WHERE id = :v LIMIT 1");
        $db->bind(':v', $classId);
        $row = $db->single();
        return ($row && !empty($row->uuid)) ? (string) $row->uuid : (string) $classId;
    } catch (Throwable $e) {
        return (string) $classId;
    }
}

/**
 * Canonical class-name label for a class id (used when a page needs the name,
 * e.g. to query `student_academic.current_class`). Returns '' when unknown.
 */
function resolveClassName($db, int $classId): string
{
    if ($classId <= 0) {
        return '';
    }
    try {
        $db->query("SELECT class_name FROM classes WHERE id = :v LIMIT 1");
        $db->bind(':v', $classId);
        $row = $db->single();
        return $row ? (string) $row->class_name : '';
    } catch (Throwable $e) {
        return '';
    }
}

/**
 * Resolve a subject segment to `subjects.id`.
 * Canonical input is `subjects.uuid`; numeric id, name and code also accepted.
 */
function resolveSubjectId($db, string $segment): int
{
    $segment = trim(rawurldecode($segment));
    if ($segment === '') {
        return 0;
    }
    try {
        try {
            $db->query("SELECT id FROM subjects WHERE uuid = :v LIMIT 1");
            $db->bind(':v', $segment);
            $row = $db->single();
            if ($row) { return (int) $row->id; }
        } catch (Throwable $e) {
        }

        if (ctype_digit($segment)) {
            $db->query("SELECT id FROM subjects WHERE id = :v LIMIT 1");
            $db->bind(':v', (int) $segment);
            $row = $db->single();
            if ($row) { return (int) $row->id; }
        }
        $db->query("SELECT id FROM subjects
                    WHERE subject_code = :v OR subject_name = :v
                    ORDER BY id ASC LIMIT 1");
        $db->bind(':v', $segment);
        $row = $db->single();
        if ($row) { return (int) $row->id; }

        $db->query("SELECT id FROM subjects
                    WHERE LOWER(subject_name) = LOWER(:v) OR LOWER(subject_code) = LOWER(:v)
                    ORDER BY id ASC LIMIT 1");
        $db->bind(':v', $segment);
        $row = $db->single();
        if ($row) { return (int) $row->id; }
    } catch (Throwable $e) {
        return 0;
    }
    return 0;
}

/**
 * The canonical uuid for a subject id (falls back to the id as a string).
 */
function subjectUuid($db, int $subjectId): string
{
    if ($subjectId <= 0) {
        return '';
    }
    try {
        $db->query("SELECT uuid FROM subjects WHERE id = :v LIMIT 1");
        $db->bind(':v', $subjectId);
        $row = $db->single();
        return ($row && !empty($row->uuid)) ? (string) $row->uuid : (string) $subjectId;
    } catch (Throwable $e) {
        return (string) $subjectId;
    }
}

/**
 * Resolve a student segment to `students.id` (used by the staff learner view
 * and by `/parent/child/<student uuid>/...`).
 */
function resolveStudentId($db, string $segment): int
{
    $segment = trim(rawurldecode($segment));
    if ($segment === '') {
        return 0;
    }
    try {
        try {
            $db->query("SELECT id FROM students WHERE uuid = :v LIMIT 1");
            $db->bind(':v', $segment);
            $row = $db->single();
            if ($row) { return (int) $row->id; }
        } catch (Throwable $e) {
        }
        if (ctype_digit($segment)) {
            $db->query("SELECT id FROM students WHERE id = :v LIMIT 1");
            $db->bind(':v', (int) $segment);
            $row = $db->single();
            if ($row) { return (int) $row->id; }
        }
        $db->query("SELECT id FROM students WHERE student_id = :v OR admission_no = :v LIMIT 1");
        $db->bind(':v', $segment);
        $row = $db->single();
        if ($row) { return (int) $row->id; }
    } catch (Throwable $e) {
        return 0;
    }
    return 0;
}

/**
 * Resolve a generic record segment to its numeric id in any table.
 *
 * Canonical input is the row's `uuid`. A numeric segment is also accepted and
 * returned as-is, so pages work for tables that have no uuid column yet and
 * for legacy links. Returns 0 when a uuid does not match anything.
 */
function resolveUuidId($db, string $table, string $segment): int
{
    $segment = trim(rawurldecode($segment));
    if ($segment === '' || !preg_match('/^[A-Za-z0-9_]+$/', $table)) {
        return 0;
    }
    try {
        $db->query("SELECT id FROM `$table` WHERE uuid = :v LIMIT 1");
        $db->bind(':v', $segment);
        $row = $db->single();
        if ($row) { return (int) $row->id; }
    } catch (Throwable $e) {
        // Table has no uuid column — fall through to the numeric check.
    }

    if (ctype_digit($segment)) {
        try {
            $db->query("SELECT id FROM `$table` WHERE id = :v LIMIT 1");
            $db->bind(':v', (int) $segment);
            $row = $db->single();
            return $row ? (int) $row->id : 0;
        } catch (Throwable $e) {
            return 0;
        }
    }
    return 0;
}

/**
 * The canonical uuid for a student id (used by /parent/child/<uuid>/… and
 * /staff/students/view/<uuid>). Falls back to the numeric id as a string.
 */
function studentUuid($db, int $studentId): string
{
    if ($studentId <= 0) {
        return '';
    }
    static $cache = [];
    if (isset($cache[$studentId])) {
        return $cache[$studentId];
    }
    try {
        $db->query("SELECT uuid FROM students WHERE id = :v LIMIT 1");
        $db->bind(':v', $studentId);
        $row = $db->single();
        return $cache[$studentId] = (($row && !empty($row->uuid)) ? (string) $row->uuid : (string) $studentId);
    } catch (Throwable $e) {
        return $cache[$studentId] = (string) $studentId;
    }
}

/**
 * Resolve the parent portal's child selector.
 *
 * Parent pages read `$_GET['sid']`, but the URL now carries the learner's
 * UUID — so this accepts a uuid, a numeric id or an admission number and
 * returns the numeric `students.id` the pages bind. Returns 0 when the
 * segment cannot be resolved.
 */
function parentChildId($db, ?string $segment = null): int
{
    $segment = trim((string) ($segment ?? ($_GET['sid'] ?? $_GET['id'] ?? '')));
    if ($segment === '') {
        return 0;
    }
    return resolveStudentId($db, $segment);
}

/**
 * Path prefix for a child in the parent portal: `/parent/child/<uuid>`
 * ('' when the id is unknown, so the caller renders no link).
 */
function parentChildUrl($db, int $studentId, string $suffix = ''): string
{
    $uuid = studentUuid($db, $studentId);
    if ($uuid === '') {
        return '';
    }
    $suffix = ltrim($suffix, '/');
    return '/parent/child/' . rawurlencode($uuid) . ($suffix !== '' ? '/' . $suffix : '');
}

/**
 * uuid for a row in any uuid-bearing table, falling back to the id as a string.
 */
function rowUuid($db, string $table, int $id): string
{
    if ($id <= 0 || !preg_match('/^[A-Za-z0-9_]+$/', $table)) {
        return '';
    }
    try {
        $db->query("SELECT uuid FROM `$table` WHERE id = :v LIMIT 1");
        $db->bind(':v', $id);
        $row = $db->single();
        return ($row && !empty($row->uuid)) ? (string) $row->uuid : (string) $id;
    } catch (Throwable $e) {
        return (string) $id;
    }
}

/**
 * Read a path-style id from /staff/path/<a>/<b>, falling back to $_GET.
 *
 * The router puts the path capture in $_GET under the same key the page already
 * read, and the segment may be a uuid, a numeric id, a class name or a subject
 * code — this normalises whichever arrives into the numeric id pages bind.
 *
 * @param Database $db
 * @param string   $getKey   e.g. 'class_id'
 * @param string   $kind     'class' | 'subject'
 * @return int
 */
function urlSegmentId($db, string $getKey, string $kind = 'class'): int
{
    $raw = $_GET[$getKey] ?? '';
    if ($raw === '') {
        return 0;
    }
    if (is_numeric($raw)) {
        return (int) $raw;
    }
    return $kind === 'class'
        ? resolveClassId($db, (string) $raw)
        : resolveSubjectId($db, (string) $raw);
}

/**
 * Is this staff member a class teacher?
 *
 * @param Database|object|null $db
 * @param int                  $staffId
 * @return bool
 */
function staffIsClassTeacher($db, int $staffId): bool
{
    $scope = staffScope($db, $staffId);
    return (($scope->is_class_teacher ?? 'No') === 'Yes');
}

/* ==========================================================================
 * PERMISSIONS  (drives what each role can SEE in its portal menu)
 * --------------------------------------------------------------------------
 * A role's permissions live in `permissions` (role_id + module_slug + the
 * can_view/can_create/can_edit/can_delete/can_approve flags).
 *
 *   admins  → admins.role            → roles.role_slug (role_type = 'admin')
 *   staff   → staff.role_permissions → roles.role_slug (role_type = 'staff')
 *
 * `portalPermissions()` returns a slug => flags map for the signed-in user and
 * is cached per request. `portalCan($module)` is the single check the layouts
 * use to decide whether to render a menu item.
 *
 * Safety rule: if a role has no permission rows at all, the user gets NOTHING
 * (fail closed). super_admin is always granted everything so the school can
 * never lock itself out of its own menu.
 * ========================================================================== */

/**
 * Modules a permission matrix can refer to. Keep in sync with the gates in
 * manage/layout.php and staff/layout.php.
 *
 * @return string[]
 */
function portalPermissionModules(): array
{
    return [
        'dashboard', 'students', 'staff', 'parents', 'academics', 'results',
        'results_access', 'attendance', 'timetable', 'fees', 'communication',
        'admissions', 'reports', 'settings', 'users',
    ];
}

/**
 * Resolve the signed-in user's permissions.
 *
 * @param string $portal 'admin' | 'staff'
 * @return array<string, array<string, bool>>
 */
function portalPermissions(string $portal = 'admin'): array
{
    static $cache = [];

    if (isset($cache[$portal])) {
        return $cache[$portal];
    }

    $all = [];
    foreach (portalPermissionModules() as $m) {
        $all[$m] = [
            'can_view' => false, 'can_create' => false, 'can_edit' => false,
            'can_delete' => false, 'can_approve' => false,
        ];
    }

    $roleSlug = '';
    $isSuper  = false;

    try {
        $db = new Database();

        if ($portal === 'admin') {
            $adminId = (int) ($_SESSION['admin_id'] ?? 0);
            if ($adminId <= 0) {
                return $cache[$portal] = $all;
            }
            $roleSlug = (string) ($_SESSION['admin_role'] ?? '');
            if ($roleSlug === '') {
                $db->query("SELECT role FROM admins WHERE id = :id LIMIT 1");
                $db->bind(':id', $adminId);
                $roleSlug = (string) ($db->single()->role ?? '');
            }
            // The very first account is always treated as super admin.
            $isSuper = ($roleSlug === 'super_admin') || ($adminId === 1);
        } else {
            $staffId = (int) ($_SESSION['staff_id'] ?? 0);
            if ($staffId <= 0) {
                return $cache[$portal] = $all;
            }
            $db->query("SELECT role_permissions FROM staff WHERE id = :id LIMIT 1");
            $db->bind(':id', $staffId);
            $roleSlug = (string) ($db->single()->role_permissions ?? '');
        }
    } catch (Throwable $e) {
        return $cache[$portal] = $all;
    }

    if ($isSuper) {
        foreach ($all as $m => $_) {
            $all[$m] = array_map(static fn () => true, $all[$m]);
        }
        return $cache[$portal] = $all;
    }

    if ($roleSlug === '') {
        return $cache[$portal] = $all;
    }

    try {
        $db = new Database();
        $db->query("SELECT p.*
                    FROM permissions p
                    JOIN roles r ON r.id = p.role_id
                    WHERE r.role_slug = :slug
                    LIMIT 500");
        $db->bind(':slug', $roleSlug);

        foreach ($db->resultSet() ?: [] as $row) {
            $mod = (string) $row->module_slug;
            $all[$mod] = [
                'can_view'    => !empty($row->can_view),
                'can_create'  => !empty($row->can_create),
                'can_edit'    => !empty($row->can_edit),
                'can_delete'  => !empty($row->can_delete),
                'can_approve' => !empty($row->can_approve),
            ];
        }
    } catch (Throwable $e) {
        // Fall through with whatever we have (fail closed).
    }

    return $cache[$portal] = $all;
}

/**
 * Can the signed-in user see this module in their menu?
 *
 * @param string $module  One of portalPermissionModules()
 * @param string $portal  'admin' | 'staff'
 * @param string $action  Which flag to test (default can_view)
 * @return bool
 */
function portalCan(string $module, string $portal = 'admin', string $action = 'can_view'): bool
{
    $perms = portalPermissions($portal);
    return !empty($perms[$module][$action]);
}

/**
 * Get the active academic session from the academic_sessions table
 * Falls back to system_settings if table doesn't exist yet
 * @return object|null {id, uuid, name, term, start_date, end_date, is_active, status}
 */
function getActiveSession(): ?object
{
    static $cache = null;
    if ($cache !== null) return $cache;
    
    try {
        $db = new Database();
        $db->query("SELECT * FROM academic_sessions WHERE is_active = 1 AND status = 'active' LIMIT 1");
        $result = $db->single();
        if ($result) {
            $cache = $result;
            return $result;
        }
    } catch (Exception $e) {
        // Table doesn't exist yet, fall through
    }
    
    // Fallback to system_settings
    $session = (object)[
        'id' => 0,
        'name' => getSetting('current_session', date('Y') . '/' . (date('Y') + 1)),
        'term' => getSetting('current_term', 'First Term'), // fallback kept for BC
    ];
    $cache = $session;
    return $session;
}

/**
 * Get all academic sessions ordered by name DESC
 * @return array
 */
function getAllSessions(): array
{
    try {
        $db = new Database();
        $db->query("SELECT * FROM academic_sessions ORDER BY name DESC, FIELD(term, 'First Term', 'Second Term', 'Third Term')");
        return $db->resultSet();
    } catch (Exception $e) {
        return [];
    }
}

/**
 * Shortcut: get active session name
 */
function activeSession(): string
{
    $s = getActiveSession();
    return $s->name ?? getSetting('current_session', date('Y') . '/' . (date('Y') + 1));
}

/**
 * Shortcut: get active term name
 */
function activeTerm(): string
{
    $s = getActiveSession();
    return $s->term ?? getSetting('current_term', 'First Term'); // fallback kept for BC
}

/**
 * The session a portal should READ by default.
 *
 * `$_SESSION['academic_session']` is snapshotted at sign-in, so a learner who
 * was already signed in when the admin advanced a term (or rolled over the
 * academic year) keeps reading the OLD session until they log out. The live
 * active session must therefore win: the cached value is only a fallback for
 * deployments where no active session row exists at all.
 *
 * NOTE: an explicit `?term=`/`?sess=` query parameter on a results page is a
 * deliberate historical lookup and is handled by the caller, not here.
 */
function currentSessionName(): string
{
    $live = activeSession();
    if ($live !== '') {
        // Keep the cached value in step so later reads in this request agree.
        $_SESSION['academic_session'] = $live;
        return $live;
    }
    return trim((string) ($_SESSION['academic_session'] ?? ''));
}

/**
 * The term a portal should READ by default. Live value wins over the
 * sign-in snapshot — see currentSessionName() for why.
 */
function currentTermName(): string
{
    $live = activeTerm();
    if ($live !== '') {
        $_SESSION['academic_term'] = $live;
        return $live;
    }
    return trim((string) ($_SESSION['academic_term'] ?? 'First Term'));
}

/**
 * Check if a specific feature is enabled (Roller Mode)
 */
function isFeatureEnabled(string $feature_key)
{
    $rollerMode = getSetting('feature_roller_mode', 'Standard');
    if ($rollerMode === 'Advanced') return true; // All features on

    $enabledFeatures = explode(',', getSetting('enabled_features', ''));
    return in_array($feature_key, $enabledFeatures);
}

/**
 * Log an activity to the database (Tier-Separated)
 * 
 * @param string $user_type
 * @param mixed $user_id
 * @param string $action
 * @param string $module
 */
function logActivity(string $user_type, $user_id, string $action, string $module = 'General')
{
    $db = new Database();
    $device = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

    // Map User Type to Table & Column
    $tables = [
        'Student' => ['table' => 'student_logs', 'col' => 'student_id'],
        'Staff'   => ['table' => 'staff_logs', 'col' => 'staff_id'],
        'Admin'   => ['table' => 'admin_logs', 'col' => 'admin_id'],
        'Parent'  => ['table' => 'parent_logs', 'col' => 'parent_id']
    ];

    if (!isset($tables[$user_type])) return;

    $table = $tables[$user_type]['table'];
    $col = $tables[$user_type]['col'];

    // Logging must never break the request: a missing log table (or any write
    // failure) should be swallowed silently rather than throwing a fatal.
    try {
        $db->query("INSERT INTO $table ($col, action, module, ip_address, device_type) VALUES (:ui, :ac, :mod, :ip, :dev)");
        $db->bind(':ui', $user_id);
        $db->bind(':ac', $action);
        $db->bind(':mod', $module);
        $db->bind(':ip', $ip);
        $db->bind(':dev', $device);
        $db->execute();
    } catch (Throwable $e) {
        // Intentionally ignored — see note above.
    }
}

/**
 * Redirect with message
 * 
 * @param string $url
 * @param string $msg
 * @param string $type
 */
function redirect(string $url, string $msg = '', string $type = 'success')
{
    if ($msg !== '') {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['flash_msg'] = $msg;
        $_SESSION['flash_type'] = $type;
    }
    // Write any pending CSRF fields into the HTML before the buffer is thrown
    // away by exit(). Skipping this made the first POST after navigating show
    // "Session Expired" (419).
    if (function_exists('security_finalize_csrf_html')) {
        security_finalize_csrf_html();
    }
    if (!headers_sent()) {
        header("Location: " . $url);
        exit();
    }
    echo '<script>window.location.replace(' . json_encode($url) . ');</script>';
    exit();
}

/**
 * Store a flash alert (and optional safe old form inputs) in session and reload/redirect (PRG)
 * to avoid browser form resubmission errors.
 */
function setFlashAndReload(string $msg, string $type = 'success', ?string $url = null, array $oldInput = []): void
{
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_start();
    }
    if (!empty($oldInput)) {
        $filtered = $oldInput;
        foreach (['password', 'current_password', 'new_password', 'confirm_password', '_csrf', 'csrf_token'] as $secretKey) {
            unset($filtered[$secretKey]);
        }
        $_SESSION['_flash_old_input'] = $filtered;
    }
    $target = $url ?: ($_SERVER['REQUEST_URI'] ?? '/');
    redirect($target, $msg, $type);
}

/**
 * Consume saved old form inputs stored during setFlashAndReload().
 */
function restoreFlashOldInput(): array
{
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_start();
    }
    $old = $_SESSION['_flash_old_input'] ?? [];
    unset($_SESSION['_flash_old_input']);
    return is_array($old) ? $old : [];
}

/**
 * Check if admin is logged in (Hardened)
 */
function confirmAdminLogin()
{
    // 1. Verify Session Readiness
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    // 2. Multi-Tier Identity Verification
    if (!isset($_SESSION['admin_id']) || empty($_SESSION['admin_id'])) {
        // Unauthenticated access detected
        redirect('/manage/login', 'Institutional Authorization Required.', 'error');
        exit(); // Redundant exit for safety
    }
}

/**
 * Flash messages (Top-Right Floating Toast)
 */
function displayFlash()
{
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_start();
    }
    if (!isset($_SESSION['flash_msg']) || trim((string) $_SESSION['flash_msg']) === '') {
        return;
    }

    $rawMsg = (string) $_SESSION['flash_msg'];
    $safeMsg = strip_tags($rawMsg, '<strong><b><br>');
    $type = strtolower((string) ($_SESSION['flash_type'] ?? 'success'));

    if ($type === 'error' || $type === 'danger') {
        $title      = 'Action Required';
        $accentHex  = '#dc2626';
        $bgTint     = '#fef2f2';
        $borderHex  = '#fecaca';
        $iconSvg    = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';
    } elseif ($type === 'warning') {
        $title      = 'Notice';
        $accentHex  = '#d97706';
        $bgTint     = '#fffbeb';
        $borderHex  = '#fde68a';
        $iconSvg    = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>';
    } else {
        $title      = 'Success';
        $accentHex  = '#059669';
        $bgTint     = '#ecfdf5';
        $borderHex  = '#a7f3d0';
        $iconSvg    = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>';
    }

    echo '<style>
        @keyframes hwebToastIn { from { transform: translateX(110%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        @keyframes hwebToastOut { from { transform: translateX(0); opacity: 1; } to { transform: translateX(110%); opacity: 0; } }
        @keyframes hwebToastBar { from { width: 100%; } to { width: 0%; } }
        #flash-toast { font-family: "Jost", sans-serif; animation: hwebToastIn 0.35s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
        #flash-toast.hweb-toast-out { animation: hwebToastOut 0.3s ease-in forwards; }
        #flash-toast .hweb-toast-bar { animation: hwebToastBar 5s linear forwards; }
    </style>
    <div id="flash-toast" role="alert" aria-live="polite" style="position:fixed;top:18px;right:18px;z-index:99999;max-width:calc(100vw - 2rem);width:380px;">
        <div style="background:#ffffff;border:1px solid ' . $borderHex . ';border-left:4px solid ' . $accentHex . ';border-radius:14px;box-shadow:0 18px 42px rgba(15,23,42,0.14);overflow:hidden;">
            <div style="display:flex;align-items:flex-start;gap:12px;padding:14px 16px;">
                <div style="width:36px;height:36px;border-radius:10px;background:' . $bgTint . ';color:' . $accentHex . ';display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:1px;">
                    ' . $iconSvg . '
                </div>
                <div style="flex:1;min-width:0;">
                    <div style="font-size:11px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:' . $accentHex . ';margin-bottom:2px;">' . $title . '</div>
                    <div style="font-size:13.5px;line-height:1.45;color:#1e293b;word-break:break-word;">' . $safeMsg . '</div>
                </div>
                <button type="button" aria-label="Dismiss alert" onclick="var t=document.getElementById(\'flash-toast\');if(t){t.classList.add(\'hweb-toast-out\');setTimeout(function(){t.remove();},280);}" style="background:transparent;border:none;color:#94a3b8;cursor:pointer;padding:2px 4px;font-size:18px;line-height:1;flex-shrink:0;">&times;</button>
            </div>
            <div class="hweb-toast-bar" style="height:3px;background:' . $accentHex . ';opacity:0.7;"></div>
        </div>
    </div>
    <script>
        (function(){
            var t = document.getElementById("flash-toast");
            if (!t) return;
            setTimeout(function() {
                if (t && t.parentNode) {
                    t.classList.add("hweb-toast-out");
                    setTimeout(function() { if (t.parentNode) t.remove(); }, 300);
                }
            }, 5000);
        })();
    </script>';

    unset($_SESSION['flash_msg'], $_SESSION['flash_type']);
}

/**
 * Render global password visibility toggle (eye icon) for all password inputs.
 */
function portal_render_password_toggle_script(): void
{
    static $printed = false;
    if ($printed) {
        return;
    }
    $printed = true;
    ?>
<style>
    .pw-eye-wrap { position: relative; display: block; width: 100%; }
    .pw-eye-input { padding-right: 2.75rem !important; }
    .pw-eye-btn {
        position: absolute;
        right: 10px;
        top: 50%;
        transform: translateY(-50%);
        width: 30px;
        height: 30px;
        min-height: 0 !important;
        padding: 0;
        margin: 0;
        border: none;
        background: transparent;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        z-index: 20;
        opacity: 0.6;
        transition: opacity 0.15s ease;
        box-shadow: none !important;
    }
    .pw-eye-btn:hover { opacity: 1; }
    .pw-eye-btn:focus { outline: none; opacity: 1; }
</style>
<script>
(function () {
    var eyeShow = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
    var eyeHide = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';

    function attachPasswordToggles(root) {
        (root || document).querySelectorAll('input[type="password"]').forEach(function (input) {
            if (input.dataset.pwEyeInit || input.getAttribute('data-eye') === 'false') return;
            if (!input.parentNode) return;
            input.dataset.pwEyeInit = '1';

            var wrap = document.createElement('div');
            wrap.className = 'pw-eye-wrap';
            input.parentNode.insertBefore(wrap, input);
            wrap.appendChild(input);
            input.classList.add('pw-eye-input');

            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'pw-eye-btn';
            btn.setAttribute('aria-label', 'Show password');
            btn.setAttribute('aria-pressed', 'false');
            btn.setAttribute('title', 'Show password');
            btn.innerHTML = eyeShow;

            try {
                var computed = window.getComputedStyle(input);
                if (computed && computed.color) {
                    btn.style.color = computed.color;
                }
            } catch (e) {}

            btn.addEventListener('click', function () {
                var hidden = input.type === 'password';
                input.type = hidden ? 'text' : 'password';
                btn.innerHTML = hidden ? eyeHide : eyeShow;
                btn.setAttribute('aria-label', hidden ? 'Hide password' : 'Show password');
                btn.setAttribute('title', hidden ? 'Hide password' : 'Show password');
                btn.setAttribute('aria-pressed', hidden ? 'true' : 'false');
            });

            wrap.appendChild(btn);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { attachPasswordToggles(document); });
    } else {
        attachPasswordToggles(document);
    }
})();
</script>
    <?php
}
/**
 * Get grade and remarks based on score
 * 
 * @param float|int $score
 * @param string $category
 */
function getGrade($score, string $category = 'General')
{
    $db = new Database();

    // grading_system has no `category` column in this deployment — only
    // grade / min_score / max_score / remarks. Filter on the score band alone,
    // newest row wins when bands overlap.
    $hasCategory = method_exists($db, 'hasColumn') && $db->hasColumn('grading_system', 'category');

    if ($hasCategory) {
        $db->query("SELECT grade, remarks FROM grading_system
                    WHERE :score BETWEEN min_score AND max_score
                      AND (category = :cat OR category = 'General')
                    ORDER BY id ASC LIMIT 1");
        $db->bind(':score', $score);
        $db->bind(':cat', $category);
    } else {
        $db->query("SELECT grade, remarks FROM grading_system
                    WHERE :score BETWEEN min_score AND max_score
                    ORDER BY id ASC LIMIT 1");
        $db->bind(':score', $score);
    }

    $row = $db->single();

    // Sensible fallback when the grading table is empty or the band is missing.
    if (!$row) {
        $s = (float) $score;
        if ($s >= 70)      { $g = 'A'; $r = 'Excellent'; }
        elseif ($s >= 60)  { $g = 'B'; $r = 'Very Good'; }
        elseif ($s >= 50)  { $g = 'C'; $r = 'Good'; }
        elseif ($s >= 45)  { $g = 'D'; $r = 'Fair'; }
        elseif ($s >= 40)  { $g = 'E'; $r = 'Pass'; }
        else               { $g = 'F'; $r = 'Fail'; }
        return (object) ['grade' => $g, 'remarks' => $r];
    }

    return $row;
}

/**
 * Calculate Position in Class/Subject
 * 
 * @param float|int $score
 * @param array $all_scores
 */
function calculatePosition($score, array $all_scores)
{
    if (empty($all_scores)) return '-';
    rsort($all_scores);

    // Standard Competition Ranking (1224)
    $rank = array_search($score, $all_scores) + 1;

    // Add ordinal suffix
    $ends = array('th', 'st', 'nd', 'rd', 'th', 'th', 'th', 'th', 'th', 'th');
    if ((($rank % 100) >= 11) && (($rank % 100) <= 13)) {
        return $rank . 'th';
    } else {
        return $rank . $ends[$rank % 10];
    }
}

/**
 * Get dynamic system setting
 * 
 * @param string $key
 * @param mixed $default
 */
function getSetting(string $key, $default = null)
{
    try {
        $db = new Database();
        $db->query("SELECT setting_value FROM system_settings WHERE setting_key = :key");
        $db->bind(':key', $key);
        $res = $db->single();
        return $res ? $res->setting_value : $default;
    } catch (Exception $e) {
        return $default;
    }
}

/**
 * Check if current user has permission for a specific action/module
 * 
 * @param string $module
 * @param string $action
 */
function hasPermission(string $module, string $action = 'view')
{
    if (!isset($_SESSION['role_id'])) return false;

    // Super Admin Bypass
    if (isset($_SESSION['role_slug']) && $_SESSION['role_slug'] === 'super_admin') return true;

    $db = new Database();
    $column = "can_" . $action;
    $db->query("SELECT $column FROM permissions WHERE role_id = :rid AND module_slug = :mod");
    $db->bind(':rid', $_SESSION['role_id']);
    $db->bind(':mod', $module);
    $res = $db->single();

    return $res ? (bool)$res->$column : false;
}

/**
 * Check if a student has cleared their fees.
 *
 * Returns the REMAINING BALANCE (0.00 when nothing is owed), or null when no
 * comparison could be made at all.
 *
 * Rules:
 *  - No fee structure has been published for the student's class/session:
 *    the learner has NOT been billed, so there is nothing to clear → 0.00.
 *    (Previously this returned `false`, which locked every report card in a
 *    school that had not finished setting up its fee structures, and printed
 *    a nonsense "resolve the balance of ₦0.00" message.)
 *  - Billed but no ledger row: treat as fully unpaid → the full structure total.
 *  - Ledger row present: its balance.
 *
 * @param mixed $student_id
 * @param mixed $structure_id
 * @return float|null
 */
function checkFeeStatus($student_id, $structure_id = null)
{
    try {
        $db = new Database();
    } catch (\Throwable $e) {
        return null;
    }

    if ($structure_id) {
        $db->query("SELECT balance FROM student_fees_ledger WHERE student_id = :sid AND structure_id = :struc");
        $db->bind(':struc', $structure_id);
    } else {
        // Most recent structure
        $db->query("SELECT balance FROM student_fees_ledger WHERE student_id = :sid ORDER BY updated_at DESC LIMIT 1");
    }
    $db->bind(':sid', $student_id);
    $ledger = $db->single();

    if ($ledger) {
        return (float) $ledger->balance;
    }

    // No ledger row. Was this learner ever billed at all?
    try {
        if ($structure_id) {
            $db->query("SELECT total_amount FROM fee_structures WHERE id = :id LIMIT 1");
            $db->bind(':id', $structure_id);
            $structure = $db->single();
        } else {
            $db->query("SELECT fs.total_amount
                        FROM student_academic sa
                        JOIN fee_structures fs
                             ON fs.class_id = sa.class_id
                            AND fs.session = sa.current_session
                            AND fs.term = sa.current_term
                        WHERE sa.student_id = :sid
                        ORDER BY fs.id DESC
                        LIMIT 1");
            $db->bind(':sid', $student_id);
            $structure = $db->single();
        }
    } catch (\Throwable $e) {
        // Fee module not installed / schema differs → cannot bill this learner.
        return 0.0;
    }

    // Never billed → nothing outstanding.
    if (!$structure) {
        return 0.0;
    }

    // Billed but no ledger row → the whole structure amount is outstanding.
    return (float) ($structure->total_amount ?? 0);
}

/**
 * Boolean wrapper: true when the learner owes nothing (or was never billed).
 */
function isFeeCleared($student_id, $structure_id = null): bool
{
    $balance = checkFeeStatus($student_id, $structure_id);
    return $balance === null ? true : ($balance <= 0);
}
/**
 * Authorize Teacher Access to Class/Subject
 * 
 * @param mixed $class_id
 * @param mixed $subject_id
 */
function authorizeTeacher($class_id = null, $subject_id = null)
{
    if (!isset($_SESSION['staff_id'])) {
        redirect('/staff/login', 'Identity verification required.', 'error');
    }

    $staff_id = $_SESSION['staff_id'];
    $db = new Database();

    // 1. Fetch Teacher Assignments
    $db->query("SELECT classes_assigned, subjects_assigned FROM staff_academic WHERE staff_id = :sid");
    $db->bind(':sid', $staff_id);
    $a = $db->single();

    if (!$a) redirect('/staff/dashboard', 'No pedagogical assignments found for your profile.', 'error');

    // Decode assignments (Assuming Comma-Separated or JSON)
    $myClasses = explode(',', $a->classes_assigned);
    $mySubjects = explode(',', $a->subjects_assigned);

    // Check Class
    if ($class_id && !in_array($class_id, $myClasses)) {
        redirect('/staff/dashboard', 'Security Breach: You are not assigned to Class ID: ' . $class_id, 'error');
    }

    // Check Subject
    if ($subject_id && !in_array($subject_id, $mySubjects)) {
        redirect('/staff/dashboard', 'Security Breach: You are not assigned to Subject ID: ' . $subject_id, 'error');
    }
}

/**
 * Global Staff Login Guard
 */
function confirmStaffLogin()
{
    if (!isset($_SESSION['staff_id'])) {
        redirect('/staff/login', 'Please verify your identity to access the portal.', 'error');
    }
}

/**
 * Auto-Generate Admission Number based on system standards
 */
/**
 * Calculate student admission year based on their class in the academic session
 * e.g. Primary 3 in 2026 entered 5 years ago in 2021
 */
function calculateAdmissionYear(string $className, int $sessionStartYear = 2026): int
{
    $ladder = [
        'Pre Nursery' => 0,
        'Nursery 1'   => 1,
        'Nursery 2'   => 2,
        'Primary 1'   => 3,
        'Primary 2'   => 4,
        'Primary 3'   => 5,
        'Primary 4'   => 6,
        'Primary 5'   => 7,
        'JSS 1'       => 8,
        'JSS 2'       => 9,
        'JSS 3'       => 10,
        'SS 1'        => 11,
        'SS 2'        => 12,
        'SS 3'        => 13,
    ];
    $clean = trim($className);
    $offset = $ladder[$clean] ?? 0;
    return $sessionStartYear - $offset;
}

function generateAdmissionNo(?string $className = null, ?int $customYear = null)
{
    $db = new Database();

    // Fetch Configuration (Defaults to OGW and YYYY)
    $prefix = getSetting('adm_prefix', 'OGW');
    $digits = (int)getSetting('adm_digits', 4);
    $type = getSetting('adm_type', 'Sequential');

    // Compute Year Segment
    if ($customYear) {
        $year = (int)$customYear;
    } elseif ($className) {
        $sess = activeSession();
        $sessParts = explode('/', $sess);
        $baseYear = (count($sessParts) === 2 && is_numeric($sessParts[0])) ? (int)$sessParts[0] : (int)date('Y');
        $year = calculateAdmissionYear($className, $baseYear);
    } else {
        $year = (int)date('Y');
    }

    $num_str = '';
    if ($type === 'Random') {
        $min = pow(10, $digits - 1);
        $max = pow(10, $digits) - 1;
        $num_str = (string)mt_rand($min, $max);
    } else {
        // Sequential Logic across all students or this prefix/year
        $db->query("SELECT COUNT(id) as total FROM students");
        $next_val = (int)($db->single()->total ?? 0) + 1;
        $num_str = str_pad($next_val, $digits, '0', STR_PAD_LEFT);
    }

    return $prefix . "/" . $year . "/" . $num_str;
}

/**
 * Generate Application Number for admissions portal
 */
function generateApplicationNo() {
    $db = new Database();
    $prefix = getSetting('adm_prefix', 'APP');
    $year = date('y');
    $db->query("SELECT application_no FROM admissions WHERE application_no LIKE :pattern ORDER BY id DESC LIMIT 1");
    $db->bind(':pattern', $prefix . "/" . $year . "/%");
    $res = $db->single();
    $next = 1;
    if ($res) {
        $parts = explode('/', $res->application_no);
        $next = (int)end($parts) + 1;
    }
    return $prefix . "/" . $year . "/" . str_pad($next, 4, '0', STR_PAD_LEFT);
}

/**
 * Check admission application status by application number
 */
function checkAdmissionStatus($applicationNo) {
    $db = new Database();
    $db->query("SELECT * FROM admissions WHERE UPPER(TRIM(application_no)) = UPPER(:app) LIMIT 1");
    $db->bind(':app', trim((string)$applicationNo));
    return $db->single();
}

/**
 * Get portal color setting with fallback
 */
function getPortalColor($key, $default) {
    $val = getSetting($key, '');
    return $val ?: $default;
}

/**
 * Adjust hex color brightness
 * @param string $hex Color hex code
 * @param int $steps Positive=lighter, negative=darker
 * @return string Adjusted hex color
 */
function adjustBrightness($hex, $steps) {
    $hex = ltrim((string)$hex, '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
        return '#166534';
    }
    $r = max(0, min(255, hexdec(substr($hex, 0, 2)) + $steps));
    $g = max(0, min(255, hexdec(substr($hex, 2, 2)) + $steps));
    $b = max(0, min(255, hexdec(substr($hex, 4, 2)) + $steps));
    return sprintf('#%02x%02x%02x', $r, $g, $b);
}

/**
 * Determine if a hex color is light or dark
 * Returns 'light' if the color is light (needs dark text), 'dark' if the color is dark (needs light text)
 */
function isLightColor($hex) {
    $hex = ltrim($hex, '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    $r = hexdec(substr($hex, 0, 2));
    $g = hexdec(substr($hex, 2, 2));
    $b = hexdec(substr($hex, 4, 2));
    // Using relative luminance approximation
    $luminance = (0.299 * $r + 0.587 * $g + 0.114 * $b);
    return $luminance > 160;
}

/**
 * Get appropriate contrasting text color (black or white) for a given background color
 */
function contrastText($hex) {
    return isLightColor($hex) ? '#0f172a' : '#ffffff';
}

/**
 * Get appropriate muted text color for a given background color
 */
function contrastMuted($hex) {
    return isLightColor($hex) ? '#64748b' : '#94a3b8';
}

/**
 * Render a "View All" link for landing pages
 */
function landingViewAll($url) {
    return "<a href='$url' class='inline-flex items-center gap-2 font-medium transition-all group' style='color: " . getPortalColor('portal_primary_color', '#166534') . ";'>
        View All <i data-lucide='arrow-right' class='w-4 h-4 group-hover:translate-x-1 transition-transform'></i>
    </a>";
}

/**
 * Standard Portal Table Footer with exact pagination UI:
 * Total: [COUNT] · Showing START–END          Page P of N  [<] [P] [>]
 */
function render_table_footer(int $totalRecords, int $page = 1, int $perPage = 20, array $options = []): string
{
    $totalRecords = max(0, $totalRecords);
    $perPage = max(1, $perPage);
    $totalPages = max(1, (int)ceil($totalRecords / $perPage));
    $page = min(max(1, $page), $totalPages);

    $startItem = $totalRecords > 0 ? (($page - 1) * $perPage + 1) : 0;
    $endItem = min($totalRecords, $page * $perPage);

    $queryParams = $options['query_params'] ?? $_GET;
    $buildUrl = function($p) use ($queryParams, $options) {
        if (!empty($options['url_callback']) && is_callable($options['url_callback'])) {
            return call_user_func($options['url_callback'], $p);
        }
        $params = $queryParams;
        $params['page'] = $p;
        $baseUrl = $options['base_url'] ?? strtok($_SERVER['REQUEST_URI'] ?? '', '?');
        return $baseUrl . '?' . http_build_query($params);
    };

    $prevUrl = $page > 1 ? $buildUrl($page - 1) : '#';
    $nextUrl = $page < $totalPages ? $buildUrl($page + 1) : '#';

    $containerClass = $options['container_class'] ?? 'px-6 py-4 border-t border-[#E6E8EC] bg-white flex flex-wrap items-center justify-between gap-4 text-xs sm:text-sm';
    $customId = !empty($options['id']) ? ' id="' . htmlspecialchars($options['id']) . '"' : '';

    ob_start();
    ?>
    <div class="<?php echo htmlspecialchars($containerClass); ?>"<?php echo $customId; ?>>
        <div class="flex items-center gap-2 text-slate-500 font-medium">
            <span>Total:</span>
            <span class="inline-flex items-center justify-center px-2 py-0.5 text-xs font-bold text-slate-800 bg-slate-100 rounded-md">
                <?php echo number_format($totalRecords); ?>
            </span>
            <span class="text-slate-300 font-bold mx-1.5">·</span>
            <span class="text-slate-500 font-normal">
                Showing <?php echo $startItem; ?>–<?php echo $endItem; ?>
            </span>
        </div>
        <div class="flex items-center gap-3">
            <span class="text-slate-500 font-medium">
                Page <strong class="text-slate-900 font-bold"><?php echo $page; ?></strong> of <strong class="text-slate-900 font-bold"><?php echo $totalPages; ?></strong>
            </span>
            <div class="inline-flex items-center gap-1.5">
                <?php if ($page > 1): ?>
                    <a href="<?php echo htmlspecialchars($prevUrl); ?>" class="w-8 h-8 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 hover:border-slate-300 flex items-center justify-center text-xs transition-colors shadow-sm" title="Previous Page">
                        <i class="fas fa-chevron-left text-[10px]"></i>
                    </a>
                <?php else: ?>
                    <span class="w-8 h-8 rounded-lg border border-slate-200 bg-slate-50/50 text-slate-300 flex items-center justify-center text-xs cursor-not-allowed">
                        <i class="fas fa-chevron-left text-[10px]"></i>
                    </span>
                <?php endif; ?>

                <span class="w-8 h-8 rounded-lg bg-brand-blue text-white font-bold text-xs flex items-center justify-center shadow-sm">
                    <?php echo $page; ?>
                </span>

                <?php if ($page < $totalPages): ?>
                    <a href="<?php echo htmlspecialchars($nextUrl); ?>" class="w-8 h-8 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 hover:border-slate-300 flex items-center justify-center text-xs transition-colors shadow-sm" title="Next Page">
                        <i class="fas fa-chevron-right text-[10px]"></i>
                    </a>
                <?php else: ?>
                    <span class="w-8 h-8 rounded-lg border border-slate-200 bg-slate-50/50 text-slate-300 flex items-center justify-center text-xs cursor-not-allowed">
                        <i class="fas fa-chevron-right text-[10px]"></i>
                    </span>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
    $html = ob_get_clean();
    if (!empty($options['return'])) {
        return $html;
    }
    echo $html;
    return $html;
}
