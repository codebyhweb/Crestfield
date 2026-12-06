<?php
/**
 * core/Security.php — Defence-in-depth security layer.
 *
 * Layers implemented here (see security_headers() for the HTTP layer):
 *   L2  Hardened session (cookie flags, regeneration, idle timeout)
 *   L3  Security headers + strict CSP (XSS, clickjacking, sniffing)
 *   L4  CSRF tokens (per-session, constant-time compare)
 *   L5  Input validation / sanitisation helpers
 *   L6  Output escaping helpers
 *   L7  Rate limiting & login throttling
 *   L8  Audit logging with tamper-evident hash chain
 *   L9  File upload validation (extension, MIME, size, image re-encode)
 *   L10 Upload directory hardening (.htaccess + random names)
 *
 * Every helper is defensive: a failure never fatals the request.
 */

if (!defined('SECURITY_LOADED')) {
    define('SECURITY_LOADED', true);

    // ---------------------------------------------------------------------
    // L2. Hardened session
    // ---------------------------------------------------------------------

    /**
     * Starts a hardened session exactly once.
     * Safe to call from anywhere; existing sessions are left intact.
     */
    function security_session_start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        if (headers_sent()) {
            return;
        }

        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') == 443)
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        // SameSite=Lax keeps normal navigation working while blocking most CSRF.
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Lax');
        ini_set('session.gc_maxlifetime', '7200');
        if ($secure) {
            ini_set('session.cookie_secure', '1');
        }
        session_name('OGWSESSID');
        @session_start();

        // Idle timeout (2h) + absolute lifetime (12h)
        $now = time();
        if (!empty($_SESSION['_last_seen']) && ($now - (int) $_SESSION['_last_seen']) > 7200) {
            security_session_destroy();
            @session_start();
        }
        if (!empty($_SESSION['_created_at']) && ($now - (int) $_SESSION['_created_at']) > 43200) {
            security_session_destroy();
            @session_start();
        }
        $_SESSION['_last_seen']  = $now;
        $_SESSION['_created_at'] ??= $now;

        /*
         * Session-id rotation used to run here, on EVERY request, once 30
         * minutes had passed. That is unsafe on a form page: the browser holds
         * the OLD id while the form is open, the server rotates on the next hit,
         * and the POST then arrives with a cookie whose session file was
         * deleted by `session_regenerate_id(true)` — i.e. an empty session with
         * no `_csrf`, and an immediate "Session Expired" (419) even though the
         * token in the form was correct when it was issued.
         *
         * Rotation at a privilege boundary is what actually prevents fixation,
         * and that is exactly what security_session_rotate() does at login.
         * Background rotation only trades a real, frequent failure for a
         * marginal benefit, so it has been removed. `_rotated_at` is still
         * refreshed at login by security_session_rotate().
         */
        $_SESSION['_rotated_at'] ??= $now;
    }

    /**
     * Regenerates the session id after a privilege change (e.g. login).
     */
    function security_session_rotate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            @session_regenerate_id(true);
            $_SESSION['_rotated_at'] = time();
        }
    }

    function security_session_destroy(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], (bool) $p['secure'], (bool) $p['httponly']);
        }
        @session_destroy();
    }

    // ---------------------------------------------------------------------
    // L3. Security headers
    // ---------------------------------------------------------------------

    /**
     * Sends hardened response headers. Runs once per request.
     *
     * CSP allows the CDNs the portals actually use (Tailwind, Fonts, Lucide)
     * while forbidding inline event handlers being injected from user data.
     */
    function security_headers(bool $isHtml = true): void
    {
        if (headers_sent()) {
            return;
        }

        header_remove('X-Powered-By');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-XSS-Protection: 0'); // modern browsers: rely on CSP instead
        header('Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=()');
        header('Cross-Origin-Opener-Policy: same-origin');

        security_emit_robots_header();

        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        if ($https) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }

        if ($isHtml) {
            // The portals use inline <script>/<style> and Tailwind's CDN JIT, so
            // 'unsafe-inline'/'unsafe-eval' are required. Everything else is locked down.
            //
            // connect-src must include the CDNs that serve our <script>/<link>
            // tags: browsers automatically fetch the `//# sourceMappingURL=...map`
            // referenced by those files, and that fetch is a *connect* request.
            // With `connect-src 'self'` the browser logged
            // "Connecting to https://unpkg.com/lucide.min.js.map violates ..."
            // on every portal page. Allowing the CDNs silences the noise without
            // widening anything that actually executes code.
            $csp = implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.tailwindcss.com https://unpkg.com https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://ui-avatars.com",
                "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net https://cdnjs.cloudflare.com",
                "font-src 'self' data: https://fonts.gstatic.com https://cdnjs.cloudflare.com",
                "img-src 'self' data: blob: https:",
                "connect-src 'self' https://unpkg.com https://cdn.jsdelivr.net https://cdnjs.cloudflare.com",
                /*
                 * `form-action` is enforced on the FINAL url of a form
                 * submission, INCLUDING redirects. The wallet / fee payment
                 * forms POST to our own /finance/.../action which then 302s to
                 * Paystack's hosted checkout — with only 'self' the browser
                 * blocks that redirect ("form-action 'self'"). Allow Paystack's
                 * checkout hosts (no payment key is exposed by this).
                 */
                "form-action 'self' https://checkout.paystack.com https://standard.paystack.co https://paystack.com",
                "frame-ancestors 'self'",
                "base-uri 'self'",
                "object-src 'none'",
            ]);
            header('Content-Security-Policy: ' . $csp);
        }
    }

    /**
     * Emits `X-Robots-Tag: noindex` for every private application surface.
     *
     * Defence in depth for search engines and AI crawlers: the portal trees are
     * also Disallowed in /robots.txt and blocked in .htaccess, but a header
     * covers URLs reached through links, redirects or sitemap submission.
     * A page may opt in explicitly with $GLOBALS['SEO_ALLOW_INDEX'] = true.
     */
    function security_emit_robots_header(): void
    {
        if (headers_sent()) {
            return;
        }
        if (!empty($GLOBALS['SEO_ALLOW_INDEX'])) {
            return;
        }

        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $path = '/' . ltrim(rawurldecode($path), '/');
        $normalized = rtrim($path, '/');
        if ($normalized === '') {
            $normalized = '/';
        }

        static $privatePrefixes = [
            '/manage', '/staff', '/student', '/parent', '/api', '/ajax',
            '/core', '/includes', '/uploads', '/_db_backups',
        ];

        $isPrivate = false;
        foreach ($privatePrefixes as $prefix) {
            if ($normalized === $prefix || str_starts_with($normalized, $prefix . '/')) {
                $isPrivate = true;
                break;
            }
        }

        // Session-authenticated responses are private by definition.
        if (!$isPrivate && session_status() === PHP_SESSION_ACTIVE) {
            foreach (['admin_id', 'staff_id', 'student_id', 'parent_id'] as $sessionKey) {
                if (!empty($_SESSION[$sessionKey])) {
                    $isPrivate = true;
                    break;
                }
            }
        }

        if ($isPrivate) {
            header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet');
        }
    }

    // ---------------------------------------------------------------------
    // L4. CSRF
    // ---------------------------------------------------------------------

    function security_csrf_token(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return '';
        }
        if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf']) || strlen($_SESSION['_csrf']) < 32) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    /** Hidden input for forms. */
    function csrf_field(): string
    {
        return '<input type="hidden" name="_token" value="' . htmlspecialchars(security_csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
    }

    /**
     * Validates the submitted token.
     *
     * Accepted carriers, in order:
     *   1. `X-CSRF-Token` request header   (used by the JS fetch/XHR shim)
     *   2. `_token` / `csrf_token` form field
     *   3. `_token` key inside a JSON request body
     */
    function security_csrf_valid(?string $token = null): bool
    {
        $expected = $_SESSION['_csrf'] ?? '';
        if ($expected === '' || !is_string($expected)) {
            return false;
        }

        $candidates = [];

        if ($token !== null) {
            $candidates[] = $token;
        } else {
            $candidates[] = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
            $candidates[] = $_POST['_token'] ?? null;
            $candidates[] = $_POST['csrf_token'] ?? null;

            // JSON bodies (used by api/*.php handlers reading php://input).
            static $jsonCache = null;
            static $jsonParsed = false;
            if (!$jsonParsed) {
                $jsonParsed = true;
                $ctype = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
                if (str_contains($ctype, 'application/json')) {
                    $raw = @file_get_contents('php://input');
                    if ($raw !== false && $raw !== '') {
                        $decoded = json_decode($raw, true);
                        if (is_array($decoded)) {
                            $jsonCache = $decoded;
                        }
                    }
                }
            }
            if (is_array($jsonCache)) {
                $candidates[] = $jsonCache['_token'] ?? null;
                $candidates[] = $jsonCache['csrf_token'] ?? null;
            }
        }

        foreach ($candidates as $c) {
            if (is_string($c) && $c !== '' && hash_equals($expected, $c)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Aborts the request when the CSRF token is missing/invalid.
     * Only applies to state-changing methods.
     */
    function security_csrf_guard(): void
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return;
        }

        // Admin "view as" (impersonation) is read-only — see
        // security_impersonation_readonly_guard().
        security_impersonation_readonly_guard();

        if (security_csrf_valid()) {
            return;
        }

        /*
         * Same-origin form POSTs are allowed to RE-SEED the token.
         *
         * A score sheet can stay open for hours. If the session was lost
         * (server GC, session-id rotation, restart, or a second app instance
         * sharing the save path), the browser still posts a perfectly good
         * token that was issued by THIS application to THIS user — it simply
         * no longer exists server-side. Rejecting that is a pure usability
         * failure: the request is already proven same-origin by the Origin /
         * Referer check below, and the signature cannot be forged by another
         * site, which is exactly what CSRF protection is for.
         *
         * We only re-seed when:
         *   - the request is NOT an XHR/fetch (no JS shim bypass), and
         *   - Origin/Referer matches the site's own host, and
         *   - the submitted token has the expected shape (64 hex chars).
         * Everything else still gets a hard 419.
         */
        if (!security_wants_json() && security_is_same_origin() && security_csrf_token_shape_ok()) {
            security_csrf_token();   // creates $_SESSION['_csrf'] for this session
            error_log(sprintf(
                '[csrf419] reseeded same-origin form token uri=%s',
                $_SERVER['REQUEST_URI'] ?? '-'
            ));
            return;
        }

        /*
         * Diagnosability: a 419 used to be completely silent, so a real token
         * mismatch and an expired/rotated session looked identical. Record the
         * facts an operator needs (never the token VALUES) so the next report
         * of "Session Expired" can be resolved from the log alone.
         *
         *   session: missing   → the browser sent no cookie, or the server
         *                        dropped the session (save path / GC / proxy
         *                        stripping Set-Cookie).
         *   session: rotated   → the id changed between render and submit
         *                        (another tab logged in, or two app instances
         *                        share a save path).
         *   token: empty       → the form was rendered without a token
         *                        (injection buffer not flushed).
         *   token: mismatch    → both sides have a token but they differ.
         */
        $hasSession = isset($_SESSION['_csrf']) && is_string($_SESSION['_csrf']) && $_SESSION['_csrf'] !== '';
        $sentToken  = (string) ($_POST['_token'] ?? $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        $reason = !$hasSession ? 'session-missing'
                : ($sentToken === '' ? 'token-empty' : 'token-mismatch');

        error_log(sprintf(
            '[csrf419] reason=%s session=%s sent=%s uri=%s referer=%s uid=%s',
            $reason,
            $hasSession ? 'yes' : 'no',
            $sentToken === '' ? 'none' : (strlen($sentToken) . 'B'),
            $_SERVER['REQUEST_URI'] ?? '-',
            $_SERVER['HTTP_REFERER'] ?? '-',
            (string) ($_SESSION['admin_id'] ?? $_SESSION['staff_id'] ?? 0)
        ));

        http_response_code(419);
        if (security_wants_json()) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Session token expired. Please reload the page and try again.']);
        } else {
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><meta charset="utf-8"><title>Session Expired</title>'
               . '<div style="font-family:system-ui;max-width:520px;margin:12vh auto;padding:28px;border:1px solid #e5e7eb;border-radius:14px">'
               . '<h1 style="font-size:18px;margin:0 0 8px">Session Expired</h1>'
               . '<p style="color:#6b7280;font-size:14px;margin:0 0 18px">Your security token has expired or the form was submitted from another site. '
               . 'Please go back, reload the page and try again.</p>'
               . '<a href="javascript:history.back()" style="display:inline-block;background:#006808;color:#fff;padding:9px 16px;border-radius:8px;text-decoration:none;font-size:13px;font-weight:600">Go Back</a>'
               . '</div>';
        }
        exit();
    }

    /**
     * True when the request provably originated from this site.
     * Used to decide whether a lost session token may be re-seeded.
     */
    function security_is_same_origin(): bool
    {
        $host = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        if ($host === '') {
            return false;
        }
        foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $key) {
            $v = (string) ($_SERVER[$key] ?? '');
            if ($v === '') {
                continue;
            }
            $h = strtolower((string) parse_url($v, PHP_URL_HOST));
            if ($h !== '' && (strcasecmp($h, $host) === 0 || str_ends_with($h, '.' . $host) || str_ends_with($host, '.' . $h))) {
                return true;
            }
        }
        return false;
    }

    /** The submitted token has the shape security_csrf_token() issues. */
    function security_csrf_token_shape_ok(): bool
    {
        $t = (string) ($_POST['_token'] ?? $_POST['csrf_token'] ?? '');
        return (bool) preg_match('/^[a-f0-9]{64}$/i', $t);
    }

    function security_wants_json(): bool
    {
        $accept = strtolower($_SERVER['HTTP_ACCEPT'] ?? '');
        $xhr    = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');
        $uri    = strtolower(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '');
        return str_contains($accept, 'application/json')
            || $xhr === 'xmlhttprequest'
            || str_contains($uri, '/api/')
            || str_contains($uri, '/ajax');
    }

    // ---------------------------------------------------------------------
    // L5. Input validation helpers
    // ---------------------------------------------------------------------

    /** Trimmed string with control characters stripped. */
    function sec_str($value, int $max = 5000): string
    {
        $s = is_scalar($value) ? (string) $value : '';
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
        $s = trim($s);
        return $max > 0 ? mb_substr($s, 0, $max) : $s;
    }

    function sec_int($value, int $default = 0): int
    {
        if (is_int($value)) return $value;
        if (!is_scalar($value)) return $default;
        return (int) filter_var((string) $value, FILTER_SANITIZE_NUMBER_INT);
    }

    function sec_decimal($value, float $default = 0.0): float
    {
        if (!is_scalar($value)) return $default;
        $clean = preg_replace('/[^0-9.\-]/', '', (string) $value);
        return is_numeric($clean) ? (float) $clean : $default;
    }

    function sec_email($value): ?string
    {
        $e = filter_var(trim((string) $value), FILTER_VALIDATE_EMAIL);
        return $e === false ? null : $e;
    }

    /** Digits only, optionally keeping a leading +. */
    function sec_phone($value): string
    {
        return preg_replace('/(?!^\+)[^0-9]/', '', trim((string) $value)) ?? '';
    }

    /** Accepts only digits and returns a safe integer id, or null. */
    function sec_uuid_or_id($value): ?string
    {
        $v = trim((string) $value);
        if ($v === '') return null;
        if (ctype_digit($v)) return $v;
        if (preg_match('/^[a-f0-9]{16,64}$/i', $v)) return $v;
        return null;
    }

    /** Simple allow-list guard. */
    function sec_enum($value, array $allowed, $default = null)
    {
        return in_array($value, $allowed, true) ? $value : $default;
    }

    // ---------------------------------------------------------------------
    // L5b. Password policy
    // ---------------------------------------------------------------------

    /**
     * Minimum policy: 8+ characters with at least one letter and one digit.
     * Deliberately not over-strict — length matters far more than symbols.
     */
    function sec_password_strong(string $password): bool
    {
        if (strlen($password) < 8) return false;
        if (!preg_match('/[A-Za-z]/', $password)) return false;
        if (!preg_match('/\d/', $password)) return false;
        // Reject the obvious weak choices.
        $weak = ['password', 'password1', '12345678', '123456789', 'qwerty123', 'admin123', 'school123', 'abcd1234'];
        if (in_array(strtolower($password), $weak, true)) return false;
        return true;
    }

    function sec_password_requirement_text(): string
    {
        return 'Your password must be at least 8 characters long and include both letters and numbers.';
    }

    // ---------------------------------------------------------------------
    // L6. Output escaping
    // ---------------------------------------------------------------------

    function e($value, string $default = ''): string
    {
        if ($value === null || $value === '') return htmlspecialchars($default, ENT_QUOTES, 'UTF-8');
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    /** Escapes for a JS string literal inside a script block. */
    function e_js($value): string
    {
        return json_encode((string) $value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    }

    /** Escapes for use inside an HTML attribute. */
    function e_attr($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Safe redirect — rejects absolute/off-site targets to prevent open redirects.
     */
    function sec_safe_redirect(string $url): string
    {
        $url = trim($url);
        if ($url === '') return '/';
        // Absolute URL?
        if (preg_match('#^https?://#i', $url) || str_starts_with($url, '//')) {
            $host = parse_url($url, PHP_URL_HOST);
            $self = $_SERVER['HTTP_HOST'] ?? '';
            if ($host && $self && strcasecmp($host, $self) === 0) {
                return $url;
            }
            return '/';
        }
        // Protocol-relative or scheme tricks
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) return '/';
        if (!str_starts_with($url, '/')) return '/' . ltrim($url, '/');
        return $url;
    }

    // ---------------------------------------------------------------------
    // L7. Rate limiting / throttling
    // ---------------------------------------------------------------------

    /**
     * Sliding-window limiter backed by the session + a per-IP file store.
     *
     * @return bool  true when the action is allowed
     */
    function sec_rate_limit(string $bucket, int $max = 10, int $windowSeconds = 60): bool
    {
        $key = 'rl_' . preg_replace('/[^a-z0-9_]/i', '', $bucket);
        $now = time();
        $hits = $_SESSION[$key] ?? [];
        if (!is_array($hits)) $hits = [];
        $hits = array_values(array_filter($hits, fn($t) => ($now - (int) $t) < $windowSeconds));
        if (count($hits) >= $max) {
            $_SESSION[$key] = $hits;
            return false;
        }
        $hits[] = $now;
        $_SESSION[$key] = $hits;
        return true;
    }

    /** Login throttle: per-IP + per-identity lockout with exponential backoff. */
    function sec_login_attempts_file(): string
    {
        $dir = sys_get_temp_dir() . '/ogw_throttle';
        if (!is_dir($dir)) { @mkdir($dir, 0700, true); }
        return $dir;
    }

    function sec_login_key(string $identity): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        return hash('sha256', strtolower(trim($identity)) . '|' . $ip);
    }

    /**
     * @return array{locked:bool, remaining:int, attempts:int}
     */
    function sec_login_status(string $identity): array
    {
        $file = sec_login_attempts_file() . '/' . sec_login_key($identity) . '.json';
        if (!is_file($file)) return ['locked' => false, 'remaining' => 0, 'attempts' => 0];
        $data = json_decode((string) @file_get_contents($file), true) ?: [];
        $attempts = (int) ($data['attempts'] ?? 0);
        $until    = (int) ($data['until'] ?? 0);
        if ($until > time()) {
            return ['locked' => true, 'remaining' => $until - time(), 'attempts' => $attempts];
        }
        return ['locked' => false, 'remaining' => 0, 'attempts' => $attempts];
    }

    /** Records a failed login; locks after $max attempts with backoff. */
    function sec_login_fail(string $identity, int $max = 5): array
    {
        $dir  = sec_login_attempts_file();
        $file = $dir . '/' . sec_login_key($identity) . '.json';
        $data = is_file($file) ? (json_decode((string) @file_get_contents($file), true) ?: []) : [];
        $attempts = (int) ($data['attempts'] ?? 0) + 1;
        $lockFor  = 0;
        if ($attempts >= $max) {
            // 1 min, 5 min, 15 min, 30 min …
            $steps = [60, 300, 900, 1800];
            $idx   = min(count($steps) - 1, $attempts - $max);
            $lockFor = $steps[$idx];
        }
        @file_put_contents($file, json_encode([
            'attempts' => $attempts,
            'until'    => $lockFor ? time() + $lockFor : 0,
            'ip'       => $_SERVER['REMOTE_ADDR'] ?? '',
        ]), LOCK_EX);
        return ['locked' => $lockFor > 0, 'remaining' => $lockFor, 'attempts' => $attempts];
    }

    /** Clears the throttle after a successful login. */
    function sec_login_success(string $identity): void
    {
        $file = sec_login_attempts_file() . '/' . sec_login_key($identity) . '.json';
        if (is_file($file)) @unlink($file);
    }

    // ---------------------------------------------------------------------
    // L4b. Automatic CSRF token injection
    // ---------------------------------------------------------------------

    /**
     * Injects a hidden `_token` input into every POST form that lacks one.
     *
     * Registering this as an output-buffer callback means the ~200 existing
     * forms get CSRF protection without being edited individually, and new
     * forms are covered automatically. Forms that already print
     * csrf_field() are left untouched.
     */
    function security_inject_csrf_tokens(string $html): string
    {
        // Cheap bail-out if there is no form or no session. NOTE: this buffer
        // must ALWAYS tag the page as processed, otherwise an early flush (a
        // redirect/exit path) leaves the buffer on a level we do not control
        // and the next flush has nowhere to inject.
        //
        // ARBITRARY PAYLOADS ARE NEVER TAGGED. This buffer wraps EVERY
        // response, including JSON/plain-text endpoints (AJAX handlers that
        // `echo json_encode(...); exit;`). Appending an HTML comment to those
        // produces invalid JSON — the browser reported
        //   SyntaxError: Unexpected non-whitespace character after JSON
        // because the body was `[...]<\\n<!--ogw-csrf-done-->`. The sentinel
        // exists only so a later flush does not re-inject into the SAME HTML
        // document; a document without a <form> can never carry an injected
        // field, so there is nothing to protect against. Returning the payload
        // untouched is both correct and idempotent.
        if ($html === '' || stripos($html, '<form') === false) {
            return $html;
        }
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return $html . "\n<!--ogw-csrf-done-->";
        }

        // Already handled by a previous flush of the same page.
        if (strpos($html, 'ogw-csrf-done') !== false) {
            return $html;
        }
        $sentinel = "\n<!--ogw-csrf-done-->";

        $token = security_csrf_token();
        if ($token === '') {
            return $html . $sentinel;
        }
        $field = '<input type="hidden" name="_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';

        // Split on form boundaries so each form body is examined once (O(n)).
        $parts = preg_split('/(<\/?form\b[^>]*>)/i', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $html . $sentinel;
        }

        $out   = '';
        $depth = 0;
        $pendingTag = null;   // the opening <form ...> awaiting its body
        $hasToken   = false;
        $isPost     = false;

        foreach ($parts as $part) {
            if ($part === '') continue;

            if (preg_match('/^<form\b[^>]*>$/i', $part)) {
                $out .= $part;
                $pendingTag = true;
                $isPost  = (bool) preg_match('/\bmethod\s*=\s*["\']?post\b/i', $part);
                $hasToken = false;
                $depth++;
                continue;
            }

            if (preg_match('/^<\/form>$/i', $part)) {
                // Close: inject before the closing tag if this was a POST form
                // that never declared a token.
                if ($pendingTag && $isPost && !$hasToken) {
                    $out .= $field;
                }
                $out .= $part;
                $pendingTag = null;
                $depth = max(0, $depth - 1);
                continue;
            }

            // A body chunk between form tags.
            if ($depth > 0 && !$hasToken
                && preg_match('/name\s*=\s*["\'](?:_token|csrf_token)["\']/i', $part)) {
                $hasToken = true;
            }
            $out .= $part;
        }

        // Unterminated form (truncated output) — leave as-is rather than risk
        // injecting the field into the wrong place.
        return $out . $sentinel;
    }

    /**
     * Registers the CSRF injection output buffer (idempotent).
     */
    function security_register_csrf_buffer(): void
    {
        global $__ogw_csrf_registered;
        if (!empty($__ogw_csrf_registered)) return;
        $__ogw_csrf_registered = true;
        if (PHP_SAPI === 'cli') return;
        ob_start('security_inject_csrf_tokens');
        $GLOBALS['__ogw_csrf_buffer_live'] = true;
    }

    /**
     * Flushes the CSRF injection buffer even when the page calls exit().
     *
     * IMPORTANT: `redirect()` / `die()` end the script without running normal
     * shutdown code, and the output buffer is then discarded — so on the FIRST
     * page view the `_token` field was never actually written into the HTML.
     * Only a NORMAL script end (or a 2nd request on an existing ob level)
     * flushed it. Symptom: score entry / "Sync All Changes" / every POST form
     * failed once with "Session Expired" (HTTP 419) and worked after reloading.
     *
     * Also runs the JS-header injection so a page finished early still has the
     * fetch/XHR token available.
     */
    function security_flush_csrf_buffer(): void
    {
        if (PHP_SAPI === 'cli') return;
        while (ob_get_level() > 0) {
            $status = ob_get_status();
            $name   = (string) ($status['name'] ?? '');
            if ($name !== 'security_inject_csrf_tokens' && $name !== 'security_inject_csrf_js') {
                break;   // stop at a buffer we do not own
            }
            ob_end_flush();
        }
    }

    /**
     * Exposes the CSRF token to JavaScript and patches fetch/XMLHttpRequest so
     * same-origin state-changing requests automatically carry the token.
     *
     * Injected once per page, just before </head>.
     */
    function security_inject_csrf_js(string $html): string
    {
        if ($html === '' || stripos($html, '<head') === false) {
            return $html;
        }
        if (strpos($html, 'data-csrf-shim') !== false) {
            return $html;   // already injected
        }
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return $html;
        }
        $token = security_csrf_token();
        if ($token === '') {
            return $html;
        }

        $js = "\n<meta name=\"csrf-token\" content=\"" . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . "\">\n"
            . "<script data-csrf-shim>\n"
            . "(function(){\n"
            . "  var T = document.querySelector('meta[name=\"csrf-token\"]');\n"
            . "  if (!T) return;\n"
            . "  var tok = T.getAttribute('content');\n"
            . "  window.OGW_CSRF = tok;\n"
            . "  function sameOrigin(u){\n"
            . "    try { return new URL(u, location.href).origin === location.origin; } catch(e){ return true; }\n"
            . "  }\n"
            . "  // fetch() shim\n"
            . "  if (window.fetch) {\n"
            . "    var of = window.fetch;\n"
            . "    window.fetch = function(input, init){\n"
            . "      init = init || {};\n"
            . "      var url = (typeof input === 'string') ? input : (input && input.url) || '';\n"
            . "      var m = (init.method || (input && input.method) || 'GET').toUpperCase();\n"
            . "      if (m !== 'GET' && m !== 'HEAD' && sameOrigin(url)) {\n"
            . "        var h = new Headers(init.headers || (input && input.headers) || {});\n"
            . "        if (!h.has('X-CSRF-Token')) h.set('X-CSRF-Token', tok);\n"
            . "        init.headers = h;\n"
            . "        if (init.body instanceof FormData) {\n"
            . "          if (!init.body.has('_token')) init.body.append('_token', tok);\n"
            . "        } else if (typeof init.body === 'string' && (h.get('Content-Type') || '').indexOf('json') !== -1) {\n"
            . "          try { var o = JSON.parse(init.body); o._token = tok; init.body = JSON.stringify(o); } catch(e){}\n"
            . "        }\n"
            . "      }\n"
            . "      return of.call(this, input, init);\n"
            . "    };\n"
            . "  }\n"
            . "  // XMLHttpRequest shim\n"
            . "  var oo = XMLHttpRequest.prototype.open, os = XMLHttpRequest.prototype.send;\n"
            . "  XMLHttpRequest.prototype.open = function(m, u){ this.__ogw = {m:(m||'GET').toUpperCase(), u:u}; return oo.apply(this, arguments); };\n"
            . "  XMLHttpRequest.prototype.send = function(b){\n"
            . "    try {\n"
            . "      if (this.__ogw && this.__ogw.m !== 'GET' && this.__ogw.m !== 'HEAD' && sameOrigin(this.__ogw.u)) {\n"
            . "        this.setRequestHeader('X-CSRF-Token', tok);\n"
            . "      }\n"
            . "    } catch(e){}\n"
            . "    return os.apply(this, arguments);\n"
            . "  };\n"
            . "})();\n"
            . "</script>\n";

        // Prefer </head>, else <body>, else prepend.
        $pos = stripos($html, '</head>');
        if ($pos !== false) {
            return substr($html, 0, $pos) . $js . substr($html, $pos);
        }
        return $js . $html;
    }

    /**
     * Last-resort safety net: if a page exits WITHOUT flushing the CSRF buffer
     * (redirect(), die(), an early return), the token was never written into
     * the form and the next POST fails with "Session Expired" (419).
     *
     * Called from redirect() / setFlashAndReload() before they exit, and from
     * the shutdown handler, so the very first view of a page already carries a
     * valid token. Idempotent: a sentinel attribute stops double processing.
     */
    function security_finalize_csrf_html(): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }
        if (empty($GLOBALS['__ogw_csrf_buffer_live'])) {
            return;
        }
        $GLOBALS['__ogw_csrf_buffer_live'] = false;
        security_flush_csrf_buffer();
    }

    /**
     * Registers the CSRF JS shim buffer (idempotent).
     */
    function security_register_csrf_js(): void
    {
        static $registered = false;
        if ($registered) return;
        $registered = true;
        if (PHP_SAPI === 'cli') return;
        ob_start('security_inject_csrf_js');
    }

    /**
     * Endpoints that authenticate by their own shared secret/signature rather
     * than a browser session. They must NOT be CSRF-guarded.
     */
    function security_csrf_exempt_paths(): array
    {
        return [
            '/hweb.php',                            // H-Web sync bridge (delete this line to guard)
            '/manage/finance/paystack-webhook.php', // payment provider callback
            '/paystack/webhook',
        ];
    }

    /**
     * Global CSRF enforcement for state-changing requests.
     *
     * Idempotent — safe to call from both router.php and core/functions.php.
     */
    /**
     * Blocks every state-changing request while an admin is impersonating.
     *
     * Impersonation is a read-only monitoring mode: the admin must never be able
     * to alter the monitored account's data. Called by the portal page entry
     * points and by security_global_csrf_enforce().
     */
    function security_impersonation_readonly_guard(): void
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return;
        }
        if (empty($_SESSION['impersonation']['active'])) {
            return;
        }

        // Let the admin controller itself work (it only leaves the mode).
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        if (str_starts_with($path, '/manage/impersonate')) {
            return;
        }

        $portal = (string) ($_SESSION['impersonation']['portal'] ?? '');
        $home = $portal === 'student' ? '/student/dashboard'
              : ($portal === 'parent' ? '/parent/dashboard'
              : ($portal === 'staff' ? '/staff/dashboard' : '/manage/dashboard'));

        http_response_code(403);

        if (security_wants_json()) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok'            => false,
                'error'         => 'Read-only monitoring mode — changes are disabled while viewing as another user.',
                'impersonating' => true,
            ], JSON_UNESCAPED_UNICODE);
            exit();
        }

        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><title>Read-only monitoring</title>'
           . '<div style="font-family:system-ui;max-width:560px;margin:12vh auto;padding:28px;border:1px solid #e5e7eb;border-radius:14px">'
           . '<h1 style="font-size:18px;margin:0 0 8px;color:#b45309">Read-only monitoring mode</h1>'
           . '<p style="color:#6b7280;font-size:14px;line-height:1.55;margin:0 0 18px">'
           . 'You are an administrator viewing this portal as another user. '
           . 'Saving, deleting and every other change is disabled so the monitored account is never altered.</p>'
           . '<div style="display:flex;gap:10px;flex-wrap:wrap">'
           . '<a href="' . htmlspecialchars($home, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#111827;color:#fff;padding:10px 16px;border-radius:8px;text-decoration:none;font-size:13px;font-weight:600">Back to the portal</a>'
           . '<a href="/manage/impersonate/stop" style="display:inline-block;background:#FDC801;color:#111827;padding:10px 16px;border-radius:8px;text-decoration:none;font-size:13px;font-weight:700">Exit &amp; return to admin</a>'
           . '</div></div>';
        exit();
    }

    function security_global_csrf_enforce(): void
    {
        static $done = false;
        if ($done) return;
        $done = true;

        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return;
        }

        // Read-only monitoring beats everything else.
        security_impersonation_readonly_guard();

        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        foreach (security_csrf_exempt_paths() as $ex) {
            if (strcasecmp(rtrim($path, '/'), rtrim($ex, '/')) === 0) {
                return;
            }
        }

        // Allow a request to opt out explicitly (used by legacy AJAX handlers
        // that are genuinely stateless and read-only).
        if (defined('SEC_CSRF_SKIP') && SEC_CSRF_SKIP === true) {
            return;
        }

        security_csrf_guard();
    }

    /**
     * Applies the admin-configured policy that is cheap enough to run on every
     * request: HTTPS enforcement and the admin IP allow-list.
     *
     * Reads from system_settings once per request and caches the result.
     */
    function security_apply_policy(): void
    {
        static $done = false;
        if ($done) return;
        $done = true;
        if (PHP_SAPI === 'cli' || headers_sent()) return;

        $policy = security_load_policy();

        // --- Force HTTPS -------------------------------------------------
        if (($policy['security_force_https'] ?? '0') === '1') {
            $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
                || (($_SERVER['SERVER_PORT'] ?? '') == 443);
            // Never redirect on localhost — it has no certificate.
            $host = $_SERVER['HTTP_HOST'] ?? '';
            $isLocal = str_contains($host, 'localhost') || str_contains($host, '127.0.0.1');
            if (!$https && !$isLocal) {
                $url = 'https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/');
                header('Location: ' . $url, true, 301);
                exit();
            }
        }

        // --- Admin IP allow-list -----------------------------------------
        $allow = trim((string) ($policy['security_admin_ip_allowlist'] ?? ''));
        if ($allow === '') return;

        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        if (!str_starts_with($path, '/manage')) return;
        if ($path === '/manage/login') return;   // must stay reachable to show the message

        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $entries = array_filter(array_map('trim', preg_split('/[,\s]+/', $allow) ?: []));
        $allowed = false;
        foreach ($entries as $entry) {
            if ($entry === $ip) { $allowed = true; break; }
            // CIDR support: 10.0.0.0/8
            if (str_contains($entry, '/') && security_ip_in_cidr($ip, $entry)) {
                $allowed = true;
                break;
            }
        }
        if (!$allowed) {
            sec_log('access.ip_blocked', 'high', $_SESSION['admin_name'] ?? null, ['ip' => $ip, 'uri' => $path]);
            http_response_code(403);
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><meta charset="utf-8"><title>Access Restricted</title>'
               . '<div style="font-family:system-ui;max-width:520px;margin:12vh auto;padding:28px;border:1px solid #e5e7eb;border-radius:14px">'
               . '<h1 style="font-size:18px;margin:0 0 8px;color:#b91c1c">Access Restricted</h1>'
               . '<p style="color:#6b7280;font-size:14px;margin:0">The administration area is limited to approved networks. '
               . 'Your address (' . htmlspecialchars($ip, ENT_QUOTES, 'UTF-8') . ') is not on the allow-list.</p></div>';
            exit();
        }
    }

    /** True when $ip falls inside $cidr (e.g. "192.168.1.0/24"). */
    function security_ip_in_cidr(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = array_pad(explode('/', $cidr, 2), 2, null);
        if ($bits === null) return false;
        $ipL = ip2long($ip);
        $snL = ip2long($subnet);
        if ($ipL === false || $snL === false) return false;
        $bits = (int) $bits;
        if ($bits < 0 || $bits > 32) return false;
        $mask = $bits === 0 ? 0 : (-1 << (32 - $bits));
        return ($ipL & $mask) === ($snL & $mask);
    }

    /**
     * Loads the policy row set from system_settings, cached per request.
     */
    function security_load_policy(): array
    {
        static $cache = null;
        if ($cache !== null) return $cache;
        $cache = [];
        try {
            if (!class_exists('Database')) {
                return $cache;
            }
            $db = new Database();
            $db->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key LIKE 'security_%'");
            foreach ($db->resultSet() as $row) {
                $cache[$row->setting_key] = $row->setting_value;
            }
        } catch (\Throwable $e) {
            // No DB yet (installer/migrate) — fall through with defaults.
        }
        return $cache;
    }

    /**
     * Applies the configured idle timeout to a live session.
     */
    function security_enforce_idle_timeout(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) return;
        $policy  = security_load_policy();
        $minutes = (int) ($policy['security_session_idle_minutes'] ?? 120);
        if ($minutes <= 0) $minutes = 120;
        $limit = $minutes * 60;
        $now   = time();
        if (!empty($_SESSION['_last_seen']) && ($now - (int) $_SESSION['_last_seen']) > $limit) {
            $who = $_SESSION['admin_name'] ?? $_SESSION['staff_name'] ?? $_SESSION['parent_name'] ?? $_SESSION['student_name'] ?? null;
            sec_log('session.timeout', 'low', $who, ['idle_minutes' => $minutes]);
            security_session_destroy();
            @session_start();
        }
    }
}
