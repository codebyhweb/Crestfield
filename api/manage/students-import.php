<?php
/**
 * api/manage/students-import.php
 *
 * Streaming bulk import endpoint used by /manage/students/import.
 * Accepts one CSV row at a time as JSON so the browser can render live progress
 * and the server never has to hold the whole file in memory.
 *
 * Actions (POST JSON body):
 *   init    { filename, total }                    -> create/clear a staging session
 *   row     { index, data: {col: val, ...} }       -> validate + import a single row
 *   finish  {}                                     -> summary
 *   cancel  {}                                     -> discard staging
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';

header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ---- Auth: admin session only -------------------------------------------------
if (empty($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Not authenticated.']);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'POST required.']);
    exit;
}

$raw  = file_get_contents('php://input');
$body = json_decode($raw ?: '{}', true);
if (!is_array($body)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON payload.']);
    exit;
}

$action = (string) ($body['action'] ?? '');
$db     = new Database();

// ---------------------------------------------------------------- helpers ----

if (!function_exists('impNormaliseHeader')) {
    function impNormaliseHeader(string $h): string
    {
        $h = strtolower(trim($h));
        $h = preg_replace('/[^a-z0-9]+/', '_', $h);
        return trim((string) $h, '_');
    }
}

if (!function_exists('impParseDate')) {
    function impParseDate(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        if (preg_match('/^\d{5}$/', $raw)) {
            $ts = ((int) $raw - 25569) * 86400;
            return gmdate('Y-m-d', (int) $ts);
        }
        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'd.m.Y', 'd M Y', 'j/n/Y'] as $fmt) {
            $d = DateTime::createFromFormat($fmt, $raw);
            if ($d && $d->format($fmt) === $raw) {
                return $d->format('Y-m-d');
            }
        }
        $ts = strtotime($raw);
        return $ts ? date('Y-m-d', $ts) : '';
    }
}

if (!function_exists('impSplitName')) {
    function impSplitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $parts = array_values(array_filter($parts, static fn($p) => $p !== ''));
        if (count($parts) === 0) {
            return ['', '', ''];
        }
        if (count($parts) === 1) {
            return [$parts[0], '', ''];
        }
        $last   = array_shift($parts);
        $first  = array_shift($parts);
        $middle = implode(' ', $parts);
        return [$last, $first, $middle];
    }
}

if (!function_exists('impGender')) {
    function impGender(string $raw): string
    {
        $g = strtolower(trim($raw));
        if ($g === '') {
            return 'Male';
        }
        return in_array($g[0], ['f', 'g'], true) ? 'Female' : 'Male';
    }
}

/**
 * Build the class lookup (classes table is authoritative) and admission settings.
 */
if (!function_exists('impContext')) {
    function impContext(Database $db): array
    {
        static $ctx = null;
        if ($ctx !== null) {
            return $ctx;
        }

        $validClasses = [];
        try {
            $db->query("SELECT class_name FROM classes ORDER BY class_name");
            $validClasses = array_map(static fn($r) => trim((string) $r->class_name), $db->resultSet());
        } catch (Throwable $e) {
            $validClasses = [];
        }
        if (empty($validClasses)) {
            try {
                $db->query("SELECT setting_value FROM student_settings WHERE setting_key = 'class' AND setting_group = 'dropdown' AND is_active = 1");
                $validClasses = array_map(static fn($r) => trim((string) $r->setting_value), $db->resultSet());
            } catch (Throwable $e) {
                $validClasses = [];
            }
        }

        $lookup = [];
        foreach ($validClasses as $c) {
            if ($c !== '') {
                $lookup[strtolower(preg_replace('/\s+/', ' ', $c))] = $c;
            }
        }

        $session = activeSession();
        $parts   = explode('/', $session);

        $ctx = [
            'classes'  => $lookup,
            'prefix'   => (string) getSetting('adm_prefix', 'OGW'),
            'digits'   => (int) getSetting('adm_digits', 4),
            'session'  => $session,
            'start'    => (count($parts) === 2 && is_numeric($parts[0])) ? (int) $parts[0] : (int) date('Y'),
            'used'     => [],
            'seq'      => [],
            'imported' => 0,
            'skipped'  => 0,
            'errors'   => [],
        ];

        $db->query("SELECT admission_no FROM students");
        foreach ($db->resultSet() as $r) {
            $no = strtoupper(trim((string) $r->admission_no));
            if ($no !== '') {
                $ctx['used'][$no] = true;
            }
        }

        return $ctx;
    }
}

// ----------------------------------------------------------------- actions ---

try {
    switch ($action) {

        // ---------------------------------------------------------- init ----
        case 'init':
            $_SESSION['bulk_import'] = [
                'started'  => time(),
                'filename' => (string) ($body['filename'] ?? ''),
                'total'    => (int) ($body['total'] ?? 0),
                'imported' => 0,
                'skipped'  => 0,
                'errors'   => [],
            ];
            echo json_encode(['ok' => true, 'total' => (int) ($body['total'] ?? 0)]);
            break;

        // ----------------------------------------------------------- row ----
        case 'row':
            $ctx = impContext($db);
            $idx = (int) ($body['index'] ?? 0);
            $data = is_array($body['data'] ?? null) ? $body['data'] : [];

            // Normalise keys so "Blood Group" and "blood_group" both work.
            $row = [];
            foreach ($data as $k => $v) {
                $row[impNormaliseHeader((string) $k)] = trim((string) $v);
            }

            $line = $idx + 2; // header is line 1
            $name  = $row['name'] ?? '';
            $class = $row['class'] ?? '';

            $fail = static function (string $msg) use ($line): array {
                return ['ok' => true, 'status' => 'skipped', 'line' => $line, 'message' => "Line {$line}: {$msg}"];
            };

            if ($name === '') {
                $res = $fail('missing learner name.');
                $_SESSION['bulk_import']['skipped'] = ($_SESSION['bulk_import']['skipped'] ?? 0) + 1;
                $_SESSION['bulk_import']['errors'][] = $res['message'];
                echo json_encode($res);
                break;
            }

            if ($class === '') {
                $res = $fail("missing class for \"{$name}\".");
                $_SESSION['bulk_import']['skipped'] = ($_SESSION['bulk_import']['skipped'] ?? 0) + 1;
                $_SESSION['bulk_import']['errors'][] = $res['message'];
                echo json_encode($res);
                break;
            }

            $classKey = strtolower(preg_replace('/\s+/', ' ', $class));
            if (!isset($ctx['classes'][$classKey])) {
                $res = $fail("unknown class \"{$class}\" for \"{$name}\".");
                $_SESSION['bulk_import']['skipped'] = ($_SESSION['bulk_import']['skipped'] ?? 0) + 1;
                $_SESSION['bulk_import']['errors'][] = $res['message'];
                echo json_encode($res);
                break;
            }
            $className = $ctx['classes'][$classKey];

            // Admission number
            $admissionNo = $row['admission_no'] ?? '';
            $admYearRaw  = $row['admission_year'] ?? '';
            $admYear     = ctype_digit($admYearRaw)
                ? (int) $admYearRaw
                : calculateAdmissionYear($className, $ctx['start']);

            if ($admissionNo === '') {
                if (!isset($ctx['seq'][$admYear])) {
                    $max = 0;
                    foreach (array_keys($ctx['used']) as $u) {
                        $p = explode('/', $u);
                        if (count($p) === 3 && (int) $p[1] === $admYear) {
                            $max = max($max, (int) $p[2]);
                        }
                    }
                    $ctx['seq'][$admYear] = $max;
                }
                $ctx['seq'][$admYear]++;
                $admissionNo = $ctx['prefix'] . '/' . $admYear . '/' . str_pad((string) $ctx['seq'][$admYear], $ctx['digits'], '0', STR_PAD_LEFT);
            }

            if (isset($ctx['used'][strtoupper($admissionNo)])) {
                $res = $fail("admission no \"{$admissionNo}\" already exists.");
                $_SESSION['bulk_import']['skipped'] = ($_SESSION['bulk_import']['skipped'] ?? 0) + 1;
                $_SESSION['bulk_import']['errors'][] = $res['message'];
                echo json_encode($res);
                break;
            }

            [$last, $first, $middle] = impSplitName($name);
            $gender = impGender($row['gender'] ?? '');
            $dob    = impParseDate($row['dob'] ?? '');
            if ($dob === '') {
                $dob = '2000-01-01';
            }

            $uuid = bin2hex(random_bytes(18));
            $session = ($row['session'] ?? '') !== '' ? $row['session'] : $ctx['session'];
            $adDate  = sprintf('%04d-09-01', $admYear);

            $db->beginTransaction();

            $db->query("INSERT INTO students (uuid, student_id, admission_no, admission_number, admission_year,
                                              first_name, middle_name, last_name, gender, date_of_birth,
                                              passport, username, password, status)
                        VALUES (:uuid, :sid, :adno, :adnum, :admyear,
                                :fname, :mname, :lname, :gender, :dob,
                                '', :user, '', 'Active')");
            $db->bind(':uuid', $uuid);
            $db->bind(':sid', $admissionNo);
            $db->bind(':adno', $admissionNo);
            $db->bind(':adnum', $admissionNo);
            $db->bind(':admyear', $admYear);
            $db->bind(':fname', $first);
            $db->bind(':mname', $middle);
            $db->bind(':lname', $last);
            $db->bind(':gender', $gender);
            $db->bind(':dob', $dob);
            $db->bind(':user', $admissionNo);
            $db->execute();
            $internalId = (int) $db->lastInsertId();

            $db->query("INSERT INTO student_academic (student_id, current_class, arm, current_session, entry_class, admission_date, boarding_type)
                        VALUES (:sid, :class, :arm, :session, :entry, :ad_date, 'Day')");
            $db->bind(':sid', $internalId);
            $db->bind(':class', $className);
            $db->bind(':arm', $row['arm'] ?? '');
            $db->bind(':session', $session);
            $db->bind(':entry', $className);
            $db->bind(':ad_date', $adDate);
            $db->execute();

            $pName  = $row['parent'] ?? '';
            $pPhone = $row['phone'] ?? '';
            $db->query("INSERT INTO student_parents (student_id, parent_name, parent_phone, parent_relationship, father_name, father_phone)
                        VALUES (:sid, :pn, :pp, 'Parent / Guardian', :fn, :fp)");
            $db->bind(':sid', $internalId);
            $db->bind(':pn', $pName !== '' ? $pName : null);
            $db->bind(':pp', $pPhone !== '' ? $pPhone : null);
            $db->bind(':fn', $pName !== '' ? $pName : null);
            $db->bind(':fp', $pPhone !== '' ? $pPhone : null);
            $db->execute();

            $db->query("INSERT INTO student_contact (student_id, residential_address, state_of_origin, lga, religion)
                        VALUES (:sid, :addr, :st, :lg, :rel)");
            $db->bind(':sid', $internalId);
            $db->bind(':addr', ($row['address'] ?? '') !== '' ? $row['address'] : null);
            $db->bind(':st', ($row['state'] ?? '') !== '' ? $row['state'] : null);
            $db->bind(':lg', ($row['lga'] ?? '') !== '' ? $row['lga'] : null);
            $db->bind(':rel', ($row['religion'] ?? '') !== '' ? $row['religion'] : null);
            $db->execute();

            // ENUM columns: normalise/reject values outside the enum so MySQL
            // cannot silently store an empty string.
            $bg = strtoupper(trim((string) ($row['blood_group'] ?? '')));
            $gt = strtoupper(trim((string) ($row['genotype'] ?? '')));
            if (!in_array($bg, ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], true)) { $bg = null; }
            if (!in_array($gt, ['AA', 'AS', 'SS', 'AC', 'SC'], true))                       { $gt = null; }

            $db->query("INSERT INTO student_medical (student_id, blood_group, genotype, allergies)
                        VALUES (:sid, :bg, :gt, :alg)");
            $db->bind(':sid', $internalId);
            $db->bind(':bg', $bg);
            $db->bind(':gt', $gt);
            $db->bind(':alg', ($row['allergies'] ?? '') !== '' ? $row['allergies'] : null);
            $db->execute();

            $db->commit();

            $ctx['used'][strtoupper($admissionNo)] = true;
            $_SESSION['bulk_import']['imported'] = ($_SESSION['bulk_import']['imported'] ?? 0) + 1;

            echo json_encode([
                'ok'           => true,
                'status'       => 'imported',
                'line'         => $line,
                'name'         => $name,
                'class'        => $className,
                'admission_no' => $admissionNo,
                'gender'       => $gender,
                'dob'          => $dob,
                'message'      => "Imported {$name} ({$admissionNo}).",
            ]);
            break;

        // -------------------------------------------------------- finish ----
        case 'finish':
            $s = $_SESSION['bulk_import'] ?? ['imported' => 0, 'skipped' => 0, 'errors' => []];
            if (($s['imported'] ?? 0) > 0) {
                logActivity('admin', $_SESSION['admin_id'] ?? 0, "Bulk imported {$s['imported']} student record(s) via AJAX");
            }
            echo json_encode([
                'ok'       => true,
                'imported' => (int) ($s['imported'] ?? 0),
                'skipped'  => (int) ($s['skipped'] ?? 0),
                'errors'   => array_slice($s['errors'] ?? [], 0, 200),
            ]);
            unset($_SESSION['bulk_import']);
            break;

        // -------------------------------------------------------- cancel ----
        case 'cancel':
            unset($_SESSION['bulk_import']);
            echo json_encode(['ok' => true]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Unknown action.']);
    }
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
