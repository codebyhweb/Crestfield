<?php
/**
 * manage/students/print.php
 *
 * Printable learner registration / dossier form.
 * Standalone page (no admin chrome) so it maps cleanly onto A4.
 * Route: /manage/students/print/{uuid}
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Students.php';

confirmAdminLogin();

// --- Resolve the learner (coercion-safe: never compare a hex UUID to INT id) ---
$targetUuid = $_GET['uuid'] ?? $_GET['id'] ?? '';
$uriPath    = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$parts      = explode('/', trim((string) $uriPath, '/'));
$last       = end($parts);
if ($last !== false && $last !== 'print' && $last !== 'print.php') {
    $targetUuid = urldecode($last);
}

if ($targetUuid === '') {
    redirect('/manage/students', 'Institutional identifier missing.', 'error');
}

$db = new Database();

$selectParts = [
    's.id AS student_pk',
    's.uuid AS student_uuid',
];
$selectParts = array_merge($selectParts, dbSelectColumns('students', 's', [
    'student_id'       => 'student_id',
    'admission_no'     => 'admission_no',
    'admission_number' => 'admission_number',
    'admission_year'   => 'admission_year',
    'first_name'       => 'first_name',
    'middle_name'      => 'middle_name',
    'last_name'        => 'last_name',
    'gender'           => 'gender',
    'date_of_birth'    => 'date_of_birth',
    'passport'         => 'passport',
    'username'         => 'username',
    'status'           => 'status',
    'created_at'       => 'created_at',
]));
$selectParts = array_merge($selectParts, dbSelectColumns('student_academic', 'sa', [
    'current_class'   => 'current_class',
    'arm'             => 'arm',
    'current_session' => 'current_session',
    'entry_class'     => 'entry_class',
    'admission_date'  => 'admission_date',
    'boarding_type'   => 'boarding_type',
]));
$selectParts = array_merge($selectParts, dbSelectColumns('student_parents', 'sp', [
    'parent_name'         => 'parent_name',
    'parent_phone'        => 'parent_phone',
    'parent_relationship' => 'parent_relationship',
    'father_name'         => 'father_name',
    'father_phone'        => 'father_phone',
    'father_occupation'   => 'father_occupation',
]));
$selectParts = array_merge($selectParts, dbSelectColumns('student_contact', 'sc', [
    'residential_address' => 'residential_address',
    'state_of_origin'     => 'state_of_origin',
    'lga'                 => 'lga',
    'religion'            => 'religion',
]));
$selectParts = array_merge($selectParts, dbSelectColumns('student_medical', 'sm', [
    'blood_group' => 'blood_group',
    'genotype'    => 'genotype',
    'allergies'   => 'allergies',
]));

$sql = "SELECT " . implode(",\n                     ", $selectParts) . "
        FROM students s
        LEFT JOIN student_academic sa ON s.id = sa.student_id
        LEFT JOIN student_parents sp ON s.id = sp.student_id
        LEFT JOIN student_contact sc ON s.id = sc.student_id
        LEFT JOIN student_medical sm ON s.id = sm.student_id
        WHERE s.uuid = :val
           OR s.admission_no = :val
           OR s.admission_number = :val
           OR s.student_id = :val";
if (ctype_digit($targetUuid)) {
    $sql .= "\n           OR s.id = :numid";
}
$sql .= "\n        LIMIT 1";

$db->query($sql);
$db->bind(':val', $targetUuid);
if (ctype_digit($targetUuid)) {
    $db->bind(':numid', (int) $targetUuid);
}
$s = $db->single();

if (!$s) {
    redirect('/manage/students', 'Student record not localized in registry.', 'error');
}

$s->id   = $s->student_pk;
$s->uuid = $s->student_uuid;

$exact = ($targetUuid === (string) $s->uuid)
    || ($targetUuid === (string) ($s->admission_no ?? ''))
    || ($targetUuid === (string) ($s->student_id ?? ''))
    || (ctype_digit($targetUuid) && (int) $targetUuid === (int) $s->id);
if (!$exact) {
    redirect('/manage/students', 'Student record not localized in registry.', 'error');
}

// --- Presenter helpers ---
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$pick = static function (object $o, array $keys) {
    foreach ($keys as $k) {
        if (isset($o->$k) && trim((string) $o->$k) !== '') {
            return trim((string) $o->$k);
        }
    }
    return '';
};

$fullName = trim(
    $pick($s, ['last_name']) .
    ($pick($s, ['last_name']) !== '' ? ', ' : '') .
    $pick($s, ['first_name']) . ' ' . $pick($s, ['middle_name'])
);
$fullName = trim(preg_replace('/\s+/', ' ', $fullName));

$fullNameNatural = trim(
    $pick($s, ['first_name']) . ' ' .
    $pick($s, ['middle_name']) . ' ' .
    $pick($s, ['last_name'])
);

$dob = $pick($s, ['date_of_birth']);
$dobLabel = $dob !== '' ? date('d M, Y', strtotime($dob)) : '—';

$admissionNo = $pick($s, ['admission_no', 'admission_number', 'student_id', 'username']);
$className   = trim($pick($s, ['current_class']) . ' ' . $pick($s, ['arm']));
$className   = $className !== '' ? $className : '—';

$guardianName  = $pick($s, ['parent_name', 'father_name']);
$guardianPhone = $pick($s, ['parent_phone', 'father_phone']);
$guardianRel   = $pick($s, ['parent_relationship']);

// --- School identity from settings ---
$schoolName    = getSetting('school_name', 'School Name');
$schoolMotto   = getSetting('school_motto', '');
$schoolAddress = getSetting('school_address', '');
$schoolLogo    = getSetting('school_logo', '');
$primary   = getSetting('portal_primary_color', '#006808');
$secondary = getSetting('portal_secondary_color', '#FDC801');

$logoSrc = $schoolLogo !== ''
    ? '/uploads/settings/' . rawurlencode($schoolLogo)
    : '/assets/img/favicon.png';

$passportSrc = '';
if (!empty($s->passport)) {
    $passportSrc = passport_url((string) $s->passport);
}

$generatedAt = date('d F Y');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=1024">
    <title>Student Registration Form - <?php echo $esc($fullNameNatural); ?></title>
    <link rel="icon" href="<?php echo $esc($logoSrc); ?>" type="image/png">
    <link href="https://fonts.googleapis.com/css2?family=Jost:wght@400;500;600;700&family=Marcellus&display=swap" rel="stylesheet">
    <style>
        @page { size: 210mm 297mm; margin: 0; }
        @media print {
            body { -webkit-print-color-adjust: exact; print-color-adjust: exact; background: #fff; padding: 0; }
            .no-print { display: none !important; }
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #5b626c;
            font-family: 'Jost', sans-serif;
            font-size: 12px;
            padding: 60px 32px;
            min-width: 1024px;
        }
        .sheet {
            width: 210mm;
            margin: 0 auto;
            background: #fff;
            box-shadow: 0 2px 14px rgba(20,20,19,0.12);
            padding: 0.7in 0.6in;
        }
        .hdr {
            display: flex;
            align-items: center;
            gap: 20px;
            border-bottom: 3px double var(--brand-blue);
            padding-bottom: 18px;
            margin-bottom: 6px;
        }
        .hdr .logo {
            width: 64px; height: 64px;
            border-radius: 50%;
            border: 2.5px solid var(--brand-blue);
            display: flex; align-items: center; justify-content: center;
            flex: 0 0 auto; overflow: hidden;
        }
        .hdr .logo img { width: 85%; height: 85%; object-fit: contain; }
        .hdr .mid { flex: 1; text-align: center; }
        .hdr .mid .uni {
            font-family: 'Marcellus', serif;
            font-size: 23px;
            color: var(--brand-blue);
            letter-spacing: 0.02em;
        }
        .hdr .mid .sub { font-size: 12px; color: #3a4250; letter-spacing: 0.03em; margin-top: 2px; }
        .hdr .mid .badge {
            margin-top: 10px;
            display: inline-block;
            background: var(--brand-blue);
            color: #fff;
            font-size: 12.5px;
            font-weight: 600;
            letter-spacing: 0.08em;
            padding: 5px 18px;
            border-radius: 3px;
        }
        .photo {
            width: 110px; height: 84px;
            border: 1px solid #c4cdd8;
            display: flex; flex-direction: column;
            align-items: center; justify-content: center;
            text-align: center; color: #aab1bd;
            flex: 0 0 auto; overflow: hidden;
        }
        .photo img { width: 100%; height: 100%; object-fit: cover; }
        .photo .ph-icon { font-size: 26px; line-height: 1; }
        .photo .ph-label { font-size: 8.5px; margin-top: 5px; line-height: 1.3; }
        .info-tbl { width: 100%; border-collapse: collapse; margin-top: 18px; font-size: 12px; }
        .info-tbl td { border: 1px solid #c4cdd8; padding: 10px 14px; }
        .info-tbl .lbl { background: #f4f5f8; width: 140px; color: #5a6678; font-size: 11.5px; }
        .info-tbl .val { color: var(--brand-blue); font-weight: 600; }
        .section-title {
            margin-top: 22px;
            background: var(--brand-blue);
            color: #fff;
            font-size: 11.5px;
            font-weight: 600;
            letter-spacing: 0.06em;
            padding: 8px 14px;
            border-radius: 3px;
        }
        .nok-box {
            margin-top: 12px;
            padding: 16px 18px;
            border: 1px solid #c4cdd8;
            border-radius: 4px;
            background: #fafbfc;
            font-size: 12px;
        }
        .nok-box .nok-row { display: flex; padding: 6px 0; }
        .nok-box .nok-lbl { width: 120px; color: #5a6678; font-size: 11.5px; }
        .nok-box .nok-val { flex: 1; color: var(--brand-blue); font-weight: 600; }
        .sig { display: flex; gap: 30px; margin-top: 44px; }
        .sig div { flex: 1; text-align: center; }
        .sig hr { border: none; border-top: 1px solid var(--brand-blue); margin: 0 0 8px; }
        .sig .lbl { font-size: 11px; color: #5a6678; }
        .ftr {
            margin-top: 32px;
            border-top: 1px solid #dbe0e7;
            padding-top: 10px;
            font-size: 10px;
            color: #9aa3b0;
            text-align: center;
            line-height: 1.6;
        }
    </style>
</head>
<body>
<div class="no-print" style="text-align:center;margin-bottom:16px">
    <button onclick="window.print()" style="background:var(--brand-blue);color:#fff;border:none;cursor:pointer;padding:10px 24px;border-radius:8px;font-size:14px;font-weight:600;margin-right:8px;">
        Print / Save PDF
    </button>
    <a href="/manage/students/view/<?php echo urlencode((string) $s->uuid); ?>"
       style="padding:10px 24px;border-radius:8px;border:1px solid #d7dbe2;text-decoration:none;color:#5a6678;font-size:14px;font-weight:600;">
        Back to Dossier
    </a>
</div>

<div class="sheet">
    <!-- Header -->
    <div class="hdr">
        <div class="logo">
            <img src="<?php echo $esc($logoSrc); ?>" alt="School logo">
        </div>
        <div class="mid">
            <div class="uni"><?php echo $esc(strtoupper($schoolName)); ?></div>
            <div class="sub">
                <?php echo $esc($schoolAddress); ?><?php echo $schoolMotto !== '' ? ' &middot; ' . $esc($schoolMotto) : ''; ?>
            </div>
            <div class="badge">LEARNER REGISTRATION FORM</div>
        </div>
        <div class="photo">
            <?php if ($passportSrc !== ''): ?>
                <img src="<?php echo $esc($passportSrc); ?>" alt="Student passport">
            <?php else: ?>
                <div class="ph-icon">&#128100;</div>
                <div class="ph-label">No<br>Photograph</div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Identity -->
    <table class="info-tbl">
        <tr>
            <td class="lbl">Name</td>
            <td class="val"><?php echo $esc(strtoupper($fullName)); ?></td>
            <td class="lbl" style="width:130px">Admission No.</td>
            <td class="val"><?php echo $esc($admissionNo); ?></td>
        </tr>
        <tr>
            <td class="lbl">Class</td>
            <td class="val"><?php echo $esc($className); ?></td>
            <td class="lbl">Session</td>
            <td class="val"><?php echo $esc($pick($s, ['current_session']) ?: activeSession()); ?></td>
        </tr>
        <tr>
            <td class="lbl">Enrollment Status</td>
            <td class="val"><?php echo $esc($pick($s, ['status']) ?: 'Active'); ?></td>
            <td class="lbl">Boarding Type</td>
            <td class="val"><?php echo $esc($pick($s, ['boarding_type']) ?: 'Day'); ?></td>
        </tr>
        <tr>
            <td class="lbl">Entry Level</td>
            <td class="val"><?php echo $esc($pick($s, ['entry_class']) ?: '—'); ?></td>
            <td class="lbl">Admission Date</td>
            <td class="val">
                <?php
                $admDate = $pick($s, ['admission_date']);
                echo $esc($admDate !== '' ? date('d M, Y', strtotime($admDate)) : '—');
                ?>
            </td>
        </tr>
    </table>

    <!-- Contact & personal -->
    <div class="section-title">CONTACT &amp; PERSONAL DETAILS</div>
    <table class="info-tbl">
        <tr>
            <td class="lbl">Date of Birth</td>
            <td class="val"><?php echo $esc($dobLabel); ?></td>
            <td class="lbl" style="width:130px">Sex</td>
            <td class="val"><?php echo $esc($pick($s, ['gender']) ?: '—'); ?></td>
        </tr>
        <tr>
            <td class="lbl">State of Origin</td>
            <td class="val"><?php echo $esc($pick($s, ['state_of_origin']) ?: '—'); ?></td>
            <td class="lbl">LGA</td>
            <td class="val"><?php echo $esc($pick($s, ['lga']) ?: '—'); ?></td>
        </tr>
        <tr>
            <td class="lbl">Religion</td>
            <td class="val"><?php echo $esc($pick($s, ['religion']) ?: '—'); ?></td>
            <td class="lbl">Blood Group</td>
            <td class="val"><?php echo $esc($pick($s, ['blood_group']) ?: '—'); ?></td>
        </tr>
        <tr>
            <td class="lbl">Genotype</td>
            <td class="val"><?php echo $esc($pick($s, ['genotype']) ?: '—'); ?></td>
            <td class="lbl">Portal Username</td>
            <td class="val"><?php echo $esc($pick($s, ['username']) ?: '—'); ?></td>
        </tr>
        <tr>
            <td class="lbl">Residential Address</td>
            <td class="val" colspan="3"><?php echo $esc($pick($s, ['residential_address']) ?: '—'); ?></td>
        </tr>
        <tr>
            <td class="lbl">Medical Alerts</td>
            <td class="val" colspan="3"><?php echo $esc($pick($s, ['allergies']) ?: 'None recorded'); ?></td>
        </tr>
    </table>

    <!-- Next of kin / guardian -->
    <div class="section-title">PARENT / GUARDIAN</div>
    <div class="nok-box">
        <div class="nok-row">
            <span class="nok-lbl">Name</span>
            <span class="nok-val"><?php echo $esc($guardianName !== '' ? $guardianName : '—'); ?></span>
        </div>
        <div class="nok-row">
            <span class="nok-lbl">Relationship</span>
            <span class="nok-val"><?php echo $esc($guardianRel !== '' ? $guardianRel : 'Parent / Guardian'); ?></span>
        </div>
        <div class="nok-row">
            <span class="nok-lbl">Contact</span>
            <span class="nok-val"><?php echo $esc($guardianPhone !== '' ? $guardianPhone : '—'); ?></span>
        </div>
        <?php if ($pick($s, ['father_occupation']) !== ''): ?>
        <div class="nok-row">
            <span class="nok-lbl">Occupation</span>
            <span class="nok-val"><?php echo $esc($pick($s, ['father_occupation'])); ?></span>
        </div>
        <?php endif; ?>
    </div>

    <!-- Signatures -->
    <div class="sig">
        <div><hr><div class="lbl">Student's Signature</div></div>
        <div><hr><div class="lbl">Parent / Guardian Signature</div></div>
        <div><hr><div class="lbl">Date</div></div>
    </div>

    <div class="ftr">
        <?php echo $esc($schoolName); ?> &middot; Student Management System &middot; Generated <?php echo $esc($generatedAt); ?><br>
        This document is generated from the school records. Photocopies are not valid without the school stamp.
    </div>
</div>
</body>
</html>
