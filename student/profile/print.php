<?php
/**
 * student/profile/print.php — printable Learner Biodata Form.
 *
 * Standalone A4 sheet (no portal chrome), matching the look of the admission
 * application form and manage/students/print.php. A learner prints their own
 * record from "My Profile" → "Print Record".
 *
 * Route: /student/profile/print
 *
 * Only ever renders the SIGNED-IN learner's own record — there is no
 * ?uuid / ?sid parameter, so a student cannot print someone else's biodata.
 */

require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Students.php';
require_once __DIR__ . '/../../includes/signatories.php';

// Auth guard must come before any output.
if (empty($_SESSION['student_id'])) {
    header('Location: /student/auth/login');
    exit;
}

$sid = (int) $_SESSION['student_id'];

/**
 * Build a column list from the live schema: a column that a deployment does not
 * have becomes NULL AS `col` instead of an uncaught PDOException (blank 500).
 * Same defensive pattern as student/profile/index.php.
 */
$biodataColumns = static function (Database $db, string $table, string $alias, array $cols): array {
    $have = $db->columns($table);
    if (empty($have)) {
        return [];
    }
    $out = [];
    foreach ($cols as $col) {
        $out[] = in_array($col, $have, true)
            ? "`{$alias}`.`{$col}` AS `{$col}`"
            : "NULL AS `{$col}`";
    }
    return $out;
};

try {
    $db = new Database();

    $select = ['`s`.`id` AS `id`', '`s`.`uuid` AS `uuid`'];
    $select = array_merge($select, $biodataColumns($db, 'students', 's', [
        'student_id', 'admission_no', 'admission_number', 'admission_year',
        'first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth',
        'passport', 'username', 'status', 'created_at',
    ]));
    $select[] = "TRIM(CONCAT_WS(' ', `s`.`first_name`, `s`.`last_name`)) AS `full_name`";
    $select = array_merge($select, $biodataColumns($db, 'student_academic', 'sa', [
        'class_id', 'current_class', 'arm', 'current_session',
        'entry_class', 'admission_date', 'boarding_type',
    ]));
    $select = array_merge($select, $biodataColumns($db, 'student_parents', 'sp', [
        'parent_name', 'parent_phone', 'parent_relationship',
        'father_name', 'father_phone', 'father_occupation',
        'mother_name', 'mother_phone', 'mother_occupation',
        'emergency_contact_name', 'emergency_contact_phone', 'emergency_relationship',
    ]));
    $select = array_merge($select, $biodataColumns($db, 'student_contact', 'sc', [
        'residential_address', 'state_of_origin', 'lga',
    ]));
    $select = array_merge($select, $biodataColumns($db, 'student_medical', 'sm', [
        'blood_group', 'genotype', 'allergies', 'medical_conditions',
    ]));
    $select = array_merge($select, $biodataColumns($db, 'classes', 'c', ['class_name']));

    $db->query("SELECT " . implode(",\n                   ", $select) . "
                FROM students s
                LEFT JOIN student_academic sa ON s.id = sa.student_id
                LEFT JOIN student_parents sp ON s.id = sp.student_id
                LEFT JOIN student_contact sc ON s.id = sc.student_id
                LEFT JOIN student_medical sm ON s.id = sm.student_id
                LEFT JOIN classes c ON sa.class_id = c.id
                WHERE s.id = :sid
                LIMIT 1");
    $db->bind(':sid', $sid);
    $s = $db->single();
} catch (Throwable $e) {
    error_log('[student/profile/print] ' . get_class($e) . ': ' . $e->getMessage()
        . ' @ ' . $e->getFile() . ':' . $e->getLine());
    $s = false;
}

if (!$s) {
    // Nothing printable: send the learner back to their profile.
    header('Location: /student/profile');
    exit;
}

/* -------------------------------------------------------------------------
 * Presenter
 * ---------------------------------------------------------------------- */

$esc = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

/** First non-empty value from a list of properties. */
$pick = static function (object $o, array $keys): string {
    foreach ($keys as $k) {
        if (isset($o->$k) && trim((string) $o->$k) !== '') {
            return trim((string) $o->$k);
        }
    }
    return '';
};

$fmtDate = static function (string $value, string $fmt = 'd M, Y'): string {
    if ($value === '') {
        return '—';
    }
    $ts = strtotime($value);
    return $ts ? date($fmt, $ts) : '—';
};

$orDash = static fn (string $v): string => $v !== '' ? $v : '—';

$fullName = trim(
    $pick($s, ['last_name']) . ($pick($s, ['last_name']) !== '' ? ', ' : '')
    . $pick($s, ['first_name']) . ' ' . $pick($s, ['middle_name'])
);
$fullName        = trim(preg_replace('/\s+/', ' ', $fullName));
$fullNameNatural = trim(preg_replace('/\s+/', ' ',
    $pick($s, ['first_name']) . ' ' . $pick($s, ['middle_name']) . ' ' . $pick($s, ['last_name'])
));

$admissionNo = $pick($s, ['admission_no', 'admission_number', 'student_id', 'username']);

$className = trim($pick($s, ['current_class']) . ' ' . $pick($s, ['arm']));
$className = $className !== '' ? $className : $pick($s, ['class_name']);

$guardianName  = $pick($s, ['parent_name', 'father_name']);
$guardianPhone = $pick($s, ['parent_phone', 'father_phone']);
$guardianRel   = $pick($s, ['parent_relationship']) ?: 'Parent / Guardian';

$emergencyName  = $pick($s, ['emergency_contact_name']);
$emergencyPhone = $pick($s, ['emergency_contact_phone']);
$emergencyRel   = $pick($s, ['emergency_relationship']);

$medicalNotes = $pick($s, ['allergies', 'medical_conditions']);

/* School identity + branding */
$schoolName    = getSetting('school_name', SITE_NAME);
$schoolMotto   = getSetting('school_motto', '');
$schoolAddress = getSetting('school_address', '');
$schoolEmail   = getSetting('school_email', '');
$schoolPhone   = getSetting('school_phone', '');
$schoolLogo    = getSetting('school_logo', '');

$primary   = getSetting('portal_primary_color', '#006808');
$secondary = getSetting('portal_secondary_color', '#FDC801');

$logoSrc = $schoolLogo !== ''
    ? '/uploads/settings/' . rawurlencode($schoolLogo)
    : '/assets/img/favicon.png';

$passportSrc = passport_url($s->passport ?? '');

// Signatories (may be blank — the design falls back to a signature line).
$principal = function_exists('signatory') ? signatory('principal') : [];
$registrar = function_exists('signatory') ? signatory('registrar') : [];

$generatedAt = date('d F Y');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=1024">
    <meta name="robots" content="noindex, nofollow, noarchive, nosnippet">
    <title>Student Biodata - <?php echo $esc($fullNameNatural !== '' ? $fullNameNatural : 'Student'); ?></title>
    <link rel="icon" href="<?php echo $esc($logoSrc); ?>" type="image/png">
    <link href="https://fonts.googleapis.com/css2?family=Jost:wght@400;500;600;700&family=Marcellus&display=swap" rel="stylesheet">
    <style>
        :root { --brand-blue: <?php echo $esc($primary); ?>; --brand-gold: <?php echo $esc($secondary); ?>; }

        @page { size: A4; margin: 0; }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            background: #5b626c;
            font-family: 'Jost', sans-serif;
            font-size: 12px;
            padding: 60px 32px;
            min-width: 1024px;
            color: #3a4250;
        }

        .sheet {
            width: 210mm;
            margin: 0 auto;
            background: #fff;
            box-shadow: 0 2px 14px rgba(20,20,19,0.12);
            padding: 0.6in 0.55in;
        }

        /* ---- Header ---- */
        .hdr {
            display: flex;
            align-items: center;
            gap: 18px;
            border-bottom: 3px double var(--brand-blue);
            padding-bottom: 14px;
        }
        .hdr .logo {
            width: 62px; height: 62px;
            border-radius: 50%;
            border: 2.5px solid var(--brand-blue);
            display: flex; align-items: center; justify-content: center;
            flex: 0 0 auto; overflow: hidden;
        }
        .hdr .logo img { width: 85%; height: 85%; object-fit: contain; }
        .hdr .mid { flex: 1; text-align: center; }
        .hdr .mid .uni {
            font-family: 'Marcellus', serif;
            font-size: 22px;
            color: var(--brand-blue);
            letter-spacing: 0.02em;
            line-height: 1.15;
        }
        .hdr .mid .sub { font-size: 11px; color: #5a6678; margin-top: 3px; letter-spacing: 0.02em; }
        .hdr .mid .badge {
            margin-top: 9px;
            display: inline-block;
            background: var(--brand-blue);
            color: #fff;
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 0.10em;
            padding: 4px 16px;
            border-radius: 3px;
        }
        .photo {
            width: 96px; height: 108px;
            border: 1px solid #c4cdd8;
            display: flex; flex-direction: column;
            align-items: center; justify-content: center;
            text-align: center; color: #aab1bd;
            flex: 0 0 auto; overflow: hidden;
            background: #f7f8fa;
        }
        .photo img { width: 100%; height: 100%; object-fit: cover; }
        .photo .ph-label { font-size: 9px; margin-top: 6px; line-height: 1.35; }

        /* ---- Tables ---- */
        table.info { width: 100%; border-collapse: collapse; margin-top: 14px; font-size: 11.5px; }
        table.info td { border: 1px solid #c4cdd8; padding: 7px 10px; vertical-align: top; }
        table.info td.lbl { background: #f4f5f8; width: 118px; color: #5a6678; font-size: 11px; }
        table.info td.val { color: var(--brand-blue); font-weight: 600; }

        .section-title {
            margin-top: 16px;
            background: var(--brand-blue);
            color: #fff;
            font-size: 10.5px;
            font-weight: 600;
            letter-spacing: 0.08em;
            padding: 6px 12px;
            border-radius: 3px;
        }

        .note {
            margin-top: 10px;
            border: 1px solid #c4cdd8;
            border-radius: 4px;
            background: #fafbfc;
            padding: 12px 14px;
            font-size: 11.5px;
            min-height: 52px;
        }

        /* ---- Signatures ---- */
        .sig { display: flex; gap: 26px; margin-top: 34px; }
        .sig .cell { flex: 1; text-align: center; }
        .sig .sigimg { height: 34px; margin-bottom: 2px; display: flex; align-items: flex-end; justify-content: center; }
        .sig .sigimg img { max-height: 34px; max-width: 150px; object-fit: contain; }
        .sig hr { border: none; border-top: 1px solid var(--brand-blue); margin: 0 0 6px; }
        .sig .lbl { font-size: 10.5px; color: #5a6678; line-height: 1.35; }
        .sig .nm { font-size: 10.5px; font-weight: 600; color: var(--brand-blue); }

        .ftr {
            margin-top: 22px;
            border-top: 1px solid #dbe0e7;
            padding-top: 9px;
            font-size: 9.5px;
            color: #9aa3b0;
            text-align: center;
            line-height: 1.6;
        }

        /* ---- Screen-only toolbar ---- */
        .toolbar { text-align: center; margin-bottom: 16px; }
        .toolbar button, .toolbar a {
            display: inline-flex; align-items: center; gap: 7px;
            padding: 9px 20px; border-radius: 8px;
            font-size: 13px; font-weight: 600;
            font-family: 'Jost', sans-serif;
            cursor: pointer; text-decoration: none;
        }
        .toolbar button {
            background: var(--brand-blue); color: #fff; border: none; margin-right: 8px;
        }
        .toolbar a { border: 1px solid #d7dbe2; color: #5a6678; background: #fff; }

        @media print {
            body {
                background: #fff;
                padding: 0;
                margin: 0;
                min-width: 0;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            /* Fill the A4 page: @page has margin 0, so the sheet supplies its own
               padding. Without an explicit width the sheet collapses to the
               viewport and the document prints in a narrow column. */
            .sheet {
                width: 210mm;
                min-width: 210mm;
                max-width: 210mm;
                margin: 0;
                box-shadow: none;
            }
            .no-print { display: none !important; }
            table.info { page-break-inside: avoid; }
            .sig { page-break-inside: avoid; }
            .section-title { page-break-after: avoid; }
        }
    </style>
</head>
<body>

<!-- Screen-only actions -->
<div class="toolbar no-print">
    <button type="button" onclick="window.print()">&#128424; Print / Save PDF</button>
    <a href="/student/profile">&larr; Back to My Profile</a>
</div>

<div class="sheet">

    <!-- ============ HEADER ============ -->
    <div class="hdr">
        <div class="logo">
            <img src="<?php echo $esc($logoSrc); ?>" alt="School logo">
        </div>
        <div class="mid">
            <div class="uni"><?php echo $esc(strtoupper($schoolName)); ?></div>
            <div class="sub">
                <?php echo $esc($schoolAddress); ?>
                <?php if ($schoolMotto !== ''): ?><br><?php echo $esc($schoolMotto); ?><?php endif; ?>
            </div>
            <div class="badge">LEARNER BIODATA FORM</div>
        </div>
        <div class="photo">
            <?php if ($passportSrc !== ''): ?>
                <img src="<?php echo $esc($passportSrc); ?>" alt="Student photograph">
            <?php else: ?>
                <div class="ph-label">AFFIX<br>PASSPORT<br>PHOTOGRAPH</div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ============ IDENTITY & ENROLMENT ============ -->
    <div class="section-title">A. IDENTITY &amp; ENROLMENT</div>
    <table class="info">
        <tr>
            <td class="lbl">Full Name</td>
            <td class="val"><?php echo $esc(strtoupper($fullName !== '' ? $fullName : '—')); ?></td>
            <td class="lbl">Admission No.</td>
            <td class="val"><?php echo $esc($orDash($admissionNo)); ?></td>
        </tr>
        <tr>
            <td class="lbl">Class</td>
            <td class="val"><?php echo $esc($orDash($className)); ?></td>
            <td class="lbl">Session</td>
            <td class="val"><?php echo $esc($orDash($pick($s, ['current_session']) ?: activeSession())); ?></td>
        </tr>
        <tr>
            <td class="lbl">Entry Class</td>
            <td class="val"><?php echo $esc($orDash($pick($s, ['entry_class']))); ?></td>
            <td class="lbl">Admission Date</td>
            <td class="val"><?php echo $esc($fmtDate($pick($s, ['admission_date']))); ?></td>
        </tr>
        <tr>
            <td class="lbl">Boarding Type</td>
            <td class="val"><?php echo $esc($orDash($pick($s, ['boarding_type']) ?: 'Day')); ?></td>
            <td class="lbl">Status</td>
            <td class="val"><?php echo $esc($orDash($pick($s, ['status']) ?: 'Active')); ?></td>
        </tr>
    </table>

    <!-- ============ PERSONAL DETAILS ============ -->
    <div class="section-title">B. PERSONAL DETAILS</div>
    <table class="info">
        <tr>
            <td class="lbl">Date of Birth</td>
            <td class="val"><?php echo $esc($fmtDate($pick($s, ['date_of_birth']))); ?></td>
            <td class="lbl">Gender</td>
            <td class="val"><?php echo $esc($orDash($pick($s, ['gender']))); ?></td>
        </tr>
        <tr>
            <td class="lbl">State of Origin</td>
            <td class="val"><?php echo $esc($orDash($pick($s, ['state_of_origin']))); ?></td>
            <td class="lbl">Local Govt. Area</td>
            <td class="val"><?php echo $esc($orDash($pick($s, ['lga']))); ?></td>
        </tr>
        <tr>
            <td class="lbl">Residential Address</td>
            <td class="val" colspan="3"><?php echo $esc($orDash($pick($s, ['residential_address']))); ?></td>
        </tr>
    </table>

    <!-- ============ PARENT / GUARDIAN ============ -->
    <div class="section-title">C. PARENT / GUARDIAN</div>
    <table class="info">
        <tr>
            <td class="lbl">Name</td>
            <td class="val"><?php echo $esc($orDash($guardianName)); ?></td>
            <td class="lbl">Relationship</td>
            <td class="val"><?php echo $esc($guardianRel); ?></td>
        </tr>
        <tr>
            <td class="lbl">Phone</td>
            <td class="val"><?php echo $esc($orDash($guardianPhone)); ?></td>
            <td class="lbl">Occupation</td>
            <td class="val"><?php echo $esc($orDash($pick($s, ['father_occupation']))); ?></td>
        </tr>
        <tr>
            <td class="lbl">Emergency Contact</td>
            <td class="val"><?php echo $esc($orDash($emergencyName)); ?></td>
            <td class="lbl">Emergency Phone</td>
            <td class="val"><?php echo $esc($orDash($emergencyPhone)); ?></td>
        </tr>
        <?php if ($emergencyRel !== ''): ?>
        <tr>
            <td class="lbl">Emergency Relationship</td>
            <td class="val" colspan="3"><?php echo $esc($emergencyRel); ?></td>
        </tr>
        <?php endif; ?>
    </table>

    <!-- ============ MEDICAL ============ -->
    <div class="section-title">D. MEDICAL INFORMATION</div>
    <table class="info">
        <tr>
            <td class="lbl">Blood Group</td>
            <td class="val"><?php echo $esc($orDash($pick($s, ['blood_group']))); ?></td>
            <td class="lbl">Genotype</td>
            <td class="val"><?php echo $esc($orDash($pick($s, ['genotype']))); ?></td>
        </tr>
        <tr>
            <td class="lbl">Allergies / Notes</td>
            <td class="val" colspan="3"><?php echo $esc($medicalNotes !== '' ? $medicalNotes : 'None recorded'); ?></td>
        </tr>
    </table>

    <!-- ============ DECLARATION ============ -->
    <div class="section-title">E. DECLARATION</div>
    <div class="note">
        I confirm that the information provided above is true and complete to the best of my knowledge.
        Any change in the details recorded here must be reported to the school registry promptly.
    </div>

    <!-- ============ SIGNATURES ============ -->
    <div class="sig">
        <div class="cell">
            <div class="sigimg"></div>
            <hr>
            <div class="lbl">Student's Signature</div>
        </div>
        <div class="cell">
            <div class="sigimg"></div>
            <hr>
            <div class="lbl">Parent / Guardian Signature</div>
        </div>
        <div class="cell">
            <?php if (!empty($principal['sig_url'])): ?>
                <div class="sigimg"><img src="<?php echo $esc($principal['sig_url']); ?>" alt="Principal signature"></div>
            <?php else: ?>
                <div class="sigimg"></div>
            <?php endif; ?>
            <hr>
            <div class="lbl">
                Principal / Registrar
                <?php $signName = trim((string) ($principal['name'] ?? '')) ?: trim((string) ($registrar['name'] ?? '')); ?>
                <?php if ($signName !== ''): ?>
                    <div class="nm"><?php echo $esc($signName); ?></div>
                <?php endif; ?>
            </div>
        </div>
        <div class="cell">
            <div class="sigimg"></div>
            <hr>
            <div class="lbl">Date</div>
        </div>
    </div>

    <div class="ftr">
        <?php echo $esc($schoolName); ?><?php echo $schoolAddress !== '' ? ' &middot; ' . $esc($schoolAddress) : ''; ?>
        <?php if ($schoolPhone !== '' || $schoolEmail !== ''): ?>
            <br><?php echo $schoolPhone !== '' ? $esc($schoolPhone) : ''; ?><?php echo ($schoolPhone !== '' && $schoolEmail !== '') ? ' &middot; ' : ''; ?><?php echo $schoolEmail !== '' ? $esc($schoolEmail) : ''; ?>
        <?php endif; ?>
        <br>Generated from the school records on <?php echo $esc($generatedAt); ?>.
        This document is not valid without the school stamp.
    </div>

</div>
</body>
</html>
