<?php
/**
 * core/Impersonation.php
 * -------------------------------------------------------------------------
 * Admin "view as" (impersonation) support.
 *
 * An authenticated administrator can open the Student, Parent or Staff portal
 * as a specific user to monitor what that person actually sees.
 *
 * Design notes
 *  - Only an admin session can START an impersonation (see the /manage route).
 *  - The REAL admin identity is kept in $_SESSION['admin_id'] the whole time,
 *    so the admin can stop viewing at any moment.
 *  - The impersonated actor is stored separately under
 *    $_SESSION['impersonation'], which every portal guard merges into the
 *    session keys that portal already reads (student_id / parent_id / staff_id).
 *  - Ending an impersonation clears ONLY the impersonated keys.
 *  - Impersonation is read-only by policy: write handlers refuse to run while
 *    an impersonation is active (see impersonation_block_writes()).
 *  - Every start/stop is written to security_logs for the audit trail.
 */

require_once __DIR__ . '/Database.php';

if (!defined('IMPERSONATION_SESSION_KEY')) {
    define('IMPERSONATION_SESSION_KEY', 'impersonation');
}

if (!function_exists('impersonation_active')) {
    /**
     * True when the current request is running as an impersonated user.
     */
    function impersonation_active(): bool
    {
        return !empty($_SESSION[IMPERSONATION_SESSION_KEY]['active']);
    }
}

if (!function_exists('impersonation_started_by_admin')) {
    /**
     * True when the session holds a REAL admin identity (the impersonator).
     */
    function impersonation_started_by_admin(): bool
    {
        return !empty($_SESSION['admin_id']);
    }
}

if (!function_exists('impersonation_portal_label')) {
    /**
     * Human label for an impersonated portal key.
     */
    function impersonation_portal_label(string $portal): string
    {
        $map = ['student' => 'Student Portal', 'parent' => 'Parent Portal', 'staff' => 'Staff Portal'];
        return $map[$portal] ?? ucfirst($portal) . ' Portal';
    }
}

if (!function_exists('impersonation_state')) {
    /**
     * Current impersonation payload, or null when inactive.
     *
     * @return array{portal:string,user_id:int,name:string,code:string,started_at:int,admin_id:int}|null
     */
    function impersonation_state(): ?array
    {
        if (!impersonation_active()) {
            return null;
        }
        $s = $_SESSION[IMPERSONATION_SESSION_KEY];
        return is_array($s) ? $s : null;
    }
}

if (!function_exists('impersonation_write_log')) {
    /**
     * Record an impersonation event without throwing.
     */
    function impersonation_write_log(string $event, array $meta): void
    {
        try {
            if (function_exists('sec_log')) {
                sec_log($event, 'high', $meta['admin'] ?? null, $meta);
                return;
            }
        } catch (Throwable $e) {
            // fall through to the local table
        }
        try {
            $db = new Database();
            $db->query("INSERT INTO security_logs (event, severity, identity, ip, user_agent, uri, meta)
                        VALUES (:e, 'high', :i, :ip, :ua, :uri, :meta)");
            $db->bind(':e', $event);
            $db->bind(':i', $meta['admin'] ?? 'admin');
            $db->bind(':ip', $_SERVER['REMOTE_ADDR'] ?? null);
            $db->bind(':ua', substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255));
            $db->bind(':uri', substr((string) ($_SERVER['REQUEST_URI'] ?? ''), 0, 255));
            $db->bind(':meta', json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            $db->execute();
        } catch (Throwable $e) {
            // Auditing must never break impersonation itself.
        }
    }
}

if (!function_exists('impersonation_resolve_target')) {
    /**
     * Look up the person to impersonate and validate they exist / are active.
     *
     * @return array{ok:bool,error?:string,user?:array}
     */
    function impersonation_resolve_target(Database $db, string $portal, string $identifier): array
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return ['ok' => false, 'error' => 'No person was selected.'];
        }

        if ($portal === 'student') {
            $db->query("SELECT s.id, s.uuid, s.first_name, s.last_name, s.admission_no, s.student_id,
                               s.status, sa.class_id, sa.current_class
                        FROM students s
                        LEFT JOIN student_academic sa ON sa.student_id = s.id
                        WHERE s.uuid = :v1 OR s.admission_no = :v2 OR s.student_id = :v3
                        LIMIT 1");
            $db->bind(':v1', $identifier);
            $db->bind(':v2', $identifier);
            $db->bind(':v3', $identifier);
            if (ctype_digit($identifier)) {
                $db->query("SELECT s.id, s.uuid, s.first_name, s.last_name, s.admission_no, s.student_id,
                                   s.status, sa.class_id, sa.current_class
                            FROM students s
                            LEFT JOIN student_academic sa ON sa.student_id = s.id
                            WHERE s.id = :id LIMIT 1");
                $db->bind(':id', (int) $identifier);
            }
            $row = $db->single();
            if (!$row) {
                return ['ok' => false, 'error' => 'That learner does not exist.'];
            }
            if (strcasecmp((string) ($row->status ?? 'Active'), 'Active') !== 0) {
                return ['ok' => false, 'error' => 'That learner account is not active.'];
            }
            return ['ok' => true, 'user' => [
                'portal'   => 'student',
                'user_id'  => (int) $row->id,
                'name'     => trim(($row->first_name ?? '') . ' ' . ($row->last_name ?? '')),
                'code'     => (string) ($row->admission_no ?? $row->student_id ?? ''),
                'class_id' => $row->class_id ?? null,
                'class'    => $row->current_class ?? null,
            ]];
        }

        if ($portal === 'parent') {
            $db->query("SELECT id, parent_id, full_name, email, status FROM parents
                        WHERE parent_id = :v1 OR email = :v2 LIMIT 1");
            $db->bind(':v1', $identifier);
            $db->bind(':v2', $identifier);
            if (ctype_digit($identifier)) {
                $db->query("SELECT id, parent_id, full_name, email, status FROM parents WHERE id = :id LIMIT 1");
                $db->bind(':id', (int) $identifier);
            }
            $row = $db->single();
            if (!$row) {
                return ['ok' => false, 'error' => 'That parent record does not exist.'];
            }
            if (strcasecmp((string) ($row->status ?? 'Active'), 'Active') !== 0) {
                return ['ok' => false, 'error' => 'That parent account is not active.'];
            }
            return ['ok' => true, 'user' => [
                'portal'  => 'parent',
                'user_id' => (int) $row->id,
                'name'    => (string) ($row->full_name ?? 'Parent'),
                'code'    => (string) ($row->parent_id ?? ''),
            ]];
        }

        if ($portal === 'staff') {
            $db->query("SELECT id, uuid, staff_id, first_name, last_name, status FROM staff
                        WHERE uuid = :v1 OR staff_id = :v2 OR username = :v3 LIMIT 1");
            $db->bind(':v1', $identifier);
            $db->bind(':v2', $identifier);
            $db->bind(':v3', $identifier);
            if (ctype_digit($identifier)) {
                $db->query("SELECT id, uuid, staff_id, first_name, last_name, status FROM staff WHERE id = :id LIMIT 1");
                $db->bind(':id', (int) $identifier);
            }
            $row = $db->single();
            if (!$row) {
                return ['ok' => false, 'error' => 'That staff record does not exist.'];
            }
            if (strcasecmp((string) ($row->status ?? 'Active'), 'Active') !== 0) {
                return ['ok' => false, 'error' => 'That staff account is not active.'];
            }
            return ['ok' => true, 'user' => [
                'portal'  => 'staff',
                'user_id' => (int) $row->id,
                'name'    => trim(($row->first_name ?? '') . ' ' . ($row->last_name ?? '')),
                'code'    => (string) ($row->staff_id ?? ''),
            ]];
        }

        return ['ok' => false, 'error' => 'Unknown portal.'];
    }
}

if (!function_exists('impersonation_begin')) {
    /**
     * Attach an impersonated identity to the CURRENT session.
     *
     * The admin keys are left untouched so the operator can always return.
     */
    function impersonation_begin(Database $db, array $target): void
    {
        $adminId   = (int) ($_SESSION['admin_id'] ?? 0);
        $adminName = (string) ($_SESSION['admin_name'] ?? 'Administrator');

        $_SESSION[IMPERSONATION_SESSION_KEY] = [
            'active'     => true,
            'portal'     => $target['portal'],
            'user_id'    => (int) $target['user_id'],
            'name'       => (string) $target['name'],
            'code'       => (string) ($target['code'] ?? ''),
            'admin_id'   => $adminId,
            'admin_name' => $adminName,
            'started_at' => time(),
        ];

        // Mirror into the exact session keys each portal already trusts, so no
        // portal page needs to change.
        if ($target['portal'] === 'student') {
            $_SESSION['student_id']        = (int) $target['user_id'];
            $_SESSION['student_name']      = (string) $target['name'];
            $_SESSION['student_adm']       = (string) ($target['code'] ?? '');
            $_SESSION['student_code']      = (string) ($target['code'] ?? '');
            $_SESSION['class_id']          = $target['class_id'] ?? null;
            $_SESSION['current_class']     = $target['class'] ?? null;
            // Impersonation must adopt the LIVE cycle, not whatever the admin's
            // own session happened to carry.
            $_SESSION['academic_term']     = function_exists('currentTermName')
                ? currentTermName()
                : (function_exists('activeTerm') ? activeTerm() : 'First Term');
            $_SESSION['academic_session']  = function_exists('currentSessionName')
                ? currentSessionName()
                : (function_exists('activeSession') ? activeSession() : '');
            $_SESSION['_role']             = 'student';
        } elseif ($target['portal'] === 'parent') {
            $_SESSION['parent_id']   = (int) $target['user_id'];
            $_SESSION['parent_name'] = (string) $target['name'];
            $_SESSION['parent_role'] = 'Parent';
            $_SESSION['_role']       = 'parent';
        } elseif ($target['portal'] === 'staff') {
            $_SESSION['staff_id']   = (int) $target['user_id'];
            $_SESSION['staff_name'] = (string) $target['name'];
            $_SESSION['_role']      = 'staff';
        }

        impersonation_write_log('impersonation.start', [
            'admin'      => $adminName,
            'admin_id'   => $adminId,
            'portal'     => $target['portal'],
            'target_id'  => (int) $target['user_id'],
            'target_name'=> $target['name'],
            'target_code'=> $target['code'] ?? '',
        ]);
    }
}

if (!function_exists('impersonation_end')) {
    /**
     * Remove the impersonated identity, leaving the admin signed in.
     */
    function impersonation_end(): void
    {
        $state = impersonation_state();
        if ($state === null) {
            return;
        }

        foreach ([
            'student_id', 'student_name', 'student_adm', 'student_code',
            'class_id', 'current_class',
            'parent_id', 'parent_name', 'parent_role',
            'staff_id', 'staff_name',
        ] as $key) {
            unset($_SESSION[$key]);
        }
        unset($_SESSION[IMPERSONATION_SESSION_KEY]);

        $_SESSION['_role'] = 'admin';

        impersonation_write_log('impersonation.stop', [
            'admin'      => $state['admin_name'] ?? 'Administrator',
            'admin_id'   => $state['admin_id'] ?? null,
            'portal'     => $state['portal'] ?? '',
            'target_id'  => $state['user_id'] ?? null,
            'target_name'=> $state['name'] ?? '',
        ]);
    }
}

if (!function_exists('impersonation_can_write')) {
    /**
     * False while impersonating — impersonation is a read-only monitoring tool.
     */
    function impersonation_can_write(): bool
    {
        return !impersonation_active();
    }
}

if (!function_exists('impersonation_guard_write')) {
    /**
     * Call at the top of a write handler. Returns normally when the request may
     * proceed; otherwise it flashes a notice and redirects back.
     */
    function impersonation_guard_write(?string $backUrl = null): void
    {
        if (impersonation_can_write()) {
            return;
        }
        $target = $backUrl ?: ($_SERVER['REQUEST_URI'] ?? '/');
        if (function_exists('setFlashAndReload')) {
            setFlashAndReload(
                'Read-only monitoring mode — changes are disabled while viewing as another user.',
                'warning',
                $target
            );
        }
        if (function_exists('redirect')) {
            redirect($target, 'Read-only monitoring mode.', 'warning');
        }
        exit;
    }
}

if (!function_exists('impersonation_stop_url')) {
    /**
     * URL that ends the impersonation and returns to the admin console.
     */
    function impersonation_stop_url(): string
    {
        return '/manage/impersonate/stop';
    }
}

if (!function_exists('impersonation_portal_home')) {
    /**
     * Landing URL for an impersonated portal.
     */
    function impersonation_portal_home(string $portal): string
    {
        return match ($portal) {
            'student' => '/student/dashboard',
            'parent'  => '/parent/dashboard',
            'staff'   => '/staff/dashboard',
            default   => '/manage/dashboard',
        };
    }
}

if (!function_exists('impersonation_render_banner')) {
    /**
     * Floating banner shown inside the impersonated portal so the admin can
     * always see the mode and leave it.
     */
    function impersonation_render_banner(): void
    {
        $state = impersonation_state();
        if ($state === null) {
            return;
        }
        $portalLabel = impersonation_portal_label((string) $state['portal']);
        $name        = (string) ($state['name'] ?? '');
        $code        = (string) ($state['code'] ?? '');
        $adminName   = (string) ($state['admin_name'] ?? 'Administrator');
        $started     = (int) ($state['started_at'] ?? time());
        $elapsed     = max(0, time() - $started);
        $mins        = intdiv($elapsed, 60);
        $secs        = $elapsed % 60;
        ?>
        <style>
            #impersonation-bar {
                position: fixed; left: 0; right: 0; top: 0; z-index: 100000;
                background: #111827; color: #fff;
                font-family: 'Jost', system-ui, -apple-system, sans-serif;
                font-size: 13px; line-height: 1.35;
                padding: 9px 14px;
                display: flex; align-items: center; gap: 12px; flex-wrap: wrap;
                box-shadow: 0 4px 18px rgba(2, 6, 23, 0.28);
                border-bottom: 2px solid #FDC801;
            }
            #impersonation-bar .imp-dot {
                width: 8px; height: 8px; border-radius: 50%; background: #FDC801;
                box-shadow: 0 0 0 3px rgba(253,200,1,.22); flex-shrink: 0;
                animation: impPulse 1.8s ease-in-out infinite;
            }
            @keyframes impPulse { 0%,100%{opacity:1} 50%{opacity:.35} }
            #impersonation-bar .imp-label { font-weight: 700; letter-spacing: .04em; text-transform: uppercase; font-size: 10.5px; color: #FDC801; }
            #impersonation-bar .imp-who { font-weight: 600; }
            #impersonation-bar .imp-meta { color: rgba(255,255,255,.55); font-size: 11.5px; }
            #impersonation-bar .imp-spacer { flex: 1 1 auto; }
            #impersonation-bar .imp-stop {
                background: #FDC801; color: #111827; font-weight: 700;
                border: 0; border-radius: 8px; padding: 7px 14px;
                font-size: 12px; cursor: pointer; text-decoration: none;
                display: inline-flex; align-items: center; gap: 6px; white-space: nowrap;
            }
            #impersonation-bar .imp-stop:hover { background: #e6b400; }
            body.impersonating { padding-top: 46px !important; }
            @media print { #impersonation-bar { display: none !important; } body.impersonating { padding-top: 0 !important; } }
        </style>
        <div id="impersonation-bar" role="status">
            <span class="imp-dot"></span>
            <span class="imp-label">Viewing as</span>
            <span class="imp-who"><?php echo htmlspecialchars($name !== '' ? $name : 'User', ENT_QUOTES, 'UTF-8'); ?></span>
            <?php if ($code !== ''): ?>
                <span class="imp-meta"><?php echo htmlspecialchars($code, ENT_QUOTES, 'UTF-8'); ?></span>
            <?php endif; ?>
            <span class="imp-meta">&middot; <?php echo htmlspecialchars($portalLabel, ENT_QUOTES, 'UTF-8'); ?></span>
            <span class="imp-meta">&middot; read-only &middot; <?php echo $mins; ?>m <?php echo str_pad((string) $secs, 2, '0', STR_PAD_LEFT); ?>s</span>
            <span class="imp-spacer"></span>
            <span class="imp-meta">Signed in as <?php echo htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8'); ?></span>
            <a class="imp-stop" href="<?php echo htmlspecialchars(impersonation_stop_url(), ENT_QUOTES, 'UTF-8'); ?>">
                <i class="fas fa-right-from-bracket" aria-hidden="true"></i> Exit &amp; return to admin
            </a>
        </div>
        <script>document.body.classList.add('impersonating');</script>
        <?php
    }
}
