<?php
/**
 * manage/students/roster-pdf.php
 *
 * Class-by-class learner roster, styled like the printed registration form and
 * ready to save as PDF (browser "Print â†’ Save as PDF", which is how the rest of
 * this project produces PDFs — there is no Composer/Dompdf on this host).
 *
 * Route: /manage/students/roster-pdf
 *        /manage/students/roster-pdf?class=JSS%201
 *        /manage/students/roster-pdf?class=JSS%201&status=Active
 *        /manage/students/roster-pdf?class=JSS%201&layout=detail
 *
 * FILTERS
 * -------
 *   class   exact `student_academic.current_class` (blank = every class)
 *   arm     optional arm narrowing, for schools that split classes by arm
 *   status  Active / Inactive / Suspended (blank = all)
 *   layout  `list` (default) = compact roster table, many learners per page
 *           `detail`         = one full profile block per learner
 *
 * A4 portrait, repeating table header, page numbers in the footer.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Students.php';

confirmAdminLogin();

$db = new Database();

/* ------------------------------------------------------------------ */
/* Filters                                                            */
/* ------------------------------------------------------------------ */
$classFilter  = trim((string) ($_GET['class'] ?? ''));
$armFilter    = trim((string) ($_GET['arm'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$layout       = strtolower(trim((string) ($_GET['layout'] ?? 'list')));
if (!in_array($layout, ['list', 'detail'], true)) { $layout = 'list'; }

/* ------------------------------------------------------------------ */
/* Query                                                              */
/* ------------------------------------------------------------------ */
$where  = "WHERE 1=1";
$params = [];

if ($classFilter !== '') {
    $where .= " AND sa.current_class = :cls";
    $params[':cls'] = $classFilter;
}
if ($armFilter !== '') {
    $where .= " AND COALESCE(sa.arm, '') = :arm";
    $params[':arm'] = $armFilter;
}
if ($statusFilter !== '') {
    $where .= " AND s.status = :st";
    $params[':st'] = $statusFilter;
}

$select = array_merge(
    ['s.id AS student_pk', 's.uuid AS student_uuid'],
    /*
     * Guardian contact. The `parents` table is the authoritative record (it is
     * what the parent portal signs in with); `student_parents.parent_name` is
     * often blank while `father_name` holds the legacy value. Take whichever
     * is present, preferring the linked parent account.
     */
    [
        "(SELECT p.full_name FROM parents p
            JOIN parent_student ps ON ps.parent_id = p.id
           WHERE ps.student_id = s.id LIMIT 1) AS guardian_name",
        "(SELECT p.phone FROM parents p
            JOIN parent_student ps ON ps.parent_id = p.id
           WHERE ps.student_id = s.id LIMIT 1) AS guardian_phone",
    ],
    dbSelectColumns('students', 's', [
        'admission_no'     => 'admission_no',
        'admission_number' => 'admission_number',
        'student_id'       => 'student_id',
        'first_name'       => 'first_name',
        'middle_name'      => 'middle_name',
        'last_name'        => 'last_name',
        'gender'           => 'gender',
        'date_of_birth'    => 'date_of_birth',
        'passport'         => 'passport',
        'status'           => 'status',
    ]),
    dbSelectColumns('student_academic', 'sa', [
        'current_class'   => 'current_class',
        'arm'             => 'arm',
        'current_session' => 'current_session',
        'boarding_type'   => 'boarding_type',
    ]),
    dbSelectColumns('student_parents', 'sp', [
        'parent_name'  => 'parent_name',
        'parent_phone' => 'parent_phone',
        'father_name'  => 'father_name',
        'father_phone' => 'father_phone',
        'mother_name'  => 'mother_name',
        'mother_phone' => 'mother_phone',
    ]),
    dbSelectColumns('student_contact', 'sc', [
        'residential_address' => 'residential_address',
        'state_of_origin'     => 'state_of_origin',
        'lga'                 => 'lga',
        'religion'            => 'religion',
    ]),
    dbSelectColumns('student_medical', 'sm', [
        'blood_group' => 'blood_group',
        'genotype'    => 'genotype',
        'allergies'   => 'allergies',
    ])
);

$sql = "SELECT " . implode(",\n               ", $select) . "
        FROM students s
        LEFT JOIN student_academic sa ON s.id = sa.student_id
        LEFT JOIN student_parents sp ON s.id = sp.student_id
        LEFT JOIN student_contact sc ON s.id = sc.student_id
        LEFT JOIN student_medical sm ON s.id = sm.student_id
        $where
        ORDER BY sa.current_class ASC, COALESCE(sa.arm,'') ASC, s.last_name ASC, s.first_name ASC";

$students = [];
try {
    $stmt = $db->pdo()->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll(PDO::FETCH_OBJ) ?: [];
} catch (Throwable $e) {
    error_log('[roster-pdf] ' . $e->getMessage());
    $students = [];
}

/* ------------------------------------------------------------------ */
/* Presenters                                                         */
/* ------------------------------------------------------------------ */
$esc  = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$pick = static function (object $o, array $keys) {
    foreach ($keys as $k) {
        if (isset($o->$k) && trim((string) $o->$k) !== '') { return trim((string) $o->$k); }
    }
    return '';
};

$schoolName    = getSetting('school_name', 'School Name');
$schoolMotto   = getSetting('school_motto', '');
$schoolAddress = getSetting('school_address', '');
$schoolLogo    = getSetting('school_logo', '');
$primary       = getSetting('portal_primary_color', '#006808');
$secondary     = getSetting('portal_secondary_color', '#FDC801');

$logoSrc = $schoolLogo !== ''
    ? '/uploads/settings/' . rawurlencode($schoolLogo)
    : '/assets/img/favicon.png';

$generatedAt = date('d F Y, g:ia');

/* Title reflects the filter so the printed sheet is self-describing. */
$scopeLabel = $classFilter !== '' ? $classFilter : 'All Classes';
if ($armFilter !== '') { $scopeLabel .= ' — ' . $armFilter; }
if ($statusFilter !== '') { $scopeLabel .= ' (' . $statusFilter . ')'; }

$sessionLabel = function_exists('activeSession') ? activeSession() : '';

/* Group by class for the section headings. */
$grouped = [];
foreach ($students as $s) {
    $g = $pick($s, ['current_class']);
    if ($g === '') { $g = 'Unassigned Class'; }
    $arm = $pick($s, ['arm']);
    if ($arm !== '') { $g .= ' ' . $arm; }
    $grouped[$g][] = $s;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Student Roster — <?php echo $esc($scopeLabel); ?></title>
    <link rel="icon" href="<?php echo $esc($logoSrc); ?>" type="image/png">
    <link href="https://fonts.googleapis.com/css2?family=Jost:wght@400;500;600;700&family=Marcellus&display=swap" rel="stylesheet">
    <style>
        :root { --brand-blue: <?php echo $esc($primary); ?>; --brand-gold: <?php echo $esc($secondary); ?>; }

        @page { size: A4 portrait; margin: 12mm 10mm 16mm; }

        @media print {
            html, body {
                -webkit-print-color-adjust: exact; print-color-adjust: exact;
                background: #fff !important; padding: 0 !important; margin: 0 !important;
                min-width: 0 !important;
            }
            .no-print { display: none !important; }

            /*
             * This sheet is NOT inside .portal-content, but portal_theme.php still
             * ships a global `@media print` block. Scope by id so these win.
             */
            #rosterSheet {
                box-shadow: none !important;
                width: 210mm !important;
                min-width: 210mm !important;
                max-width: 210mm !important;
                margin: 0 auto !important;
                padding: 0 !important;
            }

            .hdr .mid .uni { font-size: 19px !important; }
            thead { display: table-header-group; }
            tr, .person { page-break-inside: avoid; }
        }

        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #5b626c;
            font-family: 'Jost', sans-serif;
            font-size: 12px;
            padding: 28px 20px;
            color: #2c333c;
        }

        /* ---- on-screen strip (never printed) ---- */
        .strip {
            max-width: 210mm; margin: 0 auto 12px;
            display: flex; align-items: center; justify-content: space-between;
            gap: 12px; flex-wrap: wrap;
        }
        .strip-info { color: #eef1f5; font-size: 12px; display: flex; gap: 10px; align-items: baseline; }
        .strip-info strong { font-size: 13px; }
        .strip-info span { opacity: .75; font-size: 11.5px; }
        .strip-actions { display: flex; gap: 8px; }
        .btn {
            height: 36px; padding: 0 16px; border-radius: 8px; border: 0;
            font-family: inherit; font-size: 12.5px; font-weight: 700;
            cursor: pointer; display: inline-flex; align-items: center; gap: 7px;
        }
        .btn i { font-size: 11px; }
        .btn-primary { background: var(--brand-blue); color: #fff; }
        .btn-ghost { background: #f0f2f5; color: #5a6678; border: 1px solid #d7dbe2; text-decoration: none; }

        .sheet {
            width: 210mm; margin: 0 auto; background: #fff;
            box-shadow: 0 2px 14px rgba(20,20,19,.14);
            padding: 14mm 12mm;
        }

        /* ---- letterhead ---- */
        .hdr { display: flex; align-items: center; gap: 16px; border-bottom: 3px double var(--brand-blue); padding-bottom: 12px; }
        .hdr .logo { width: 56px; height: 56px; border-radius: 50%; border: 2.5px solid var(--brand-blue); display: flex; align-items: center; justify-content: center; flex: 0 0 auto; overflow: hidden; }
        .hdr .logo img { width: 85%; height: 85%; object-fit: contain; }
        .hdr .mid { flex: 1; text-align: center; }
        .hdr .mid .uni { font-family: 'Marcellus', serif; font-size: 20px; color: var(--brand-blue); letter-spacing: .02em; }
        .hdr .mid .sub { font-size: 11px; color: #3a4250; margin-top: 2px; }
        .hdr .mid .badge {
            margin-top: 8px; display: inline-block; background: var(--brand-blue); color: #fff;
            font-size: 11px; font-weight: 600; letter-spacing: .08em; padding: 4px 16px; border-radius: 3px;
        }
        .hdr .meta { flex: 0 0 auto; text-align: right; font-size: 10px; color: #7b8494; line-height: 1.6; }

        /* ---- summary strip ---- */
        .summary { display: flex; gap: 10px; margin: 14px 0 6px; }
        .summary .cell { flex: 1; border: 1px solid #dfe3e9; border-radius: 6px; padding: 8px 12px; background: #fafbfc; }
        .summary .k { font-size: 9.5px; text-transform: uppercase; letter-spacing: .06em; color: #8b94a3; }
        .summary .v { font-size: 14px; font-weight: 700; color: var(--brand-blue); margin-top: 1px; }

        /* ---- roster table ---- */
        .class-head {
            margin: 18px 0 8px; background: var(--brand-blue); color: #fff;
            font-size: 11.5px; font-weight: 600; letter-spacing: .05em;
            padding: 6px 12px; border-radius: 3px;
            display: flex; justify-content: space-between; align-items: center;
        }
        .class-head .n { font-weight: 400; font-size: 10.5px; opacity: .9; }

        table.roster { width: 100%; border-collapse: collapse; font-size: 10.5px; }
        table.roster th {
            background: #f2f4f7; color: #4a5461; text-align: left;
            font-size: 9px; text-transform: uppercase; letter-spacing: .06em;
            padding: 6px 7px; border: 1px solid #dfe3e9; font-weight: 700;
        }
        table.roster td { padding: 5px 7px; border: 1px solid #e6e9ee; vertical-align: top; }
        table.roster tbody tr:nth-child(even) td { background: #fbfcfd; }
        table.roster .num { text-align: center; width: 26px; color: #8b94a3; }
        table.roster .nm { font-weight: 600; color: var(--brand-blue); }
        table.roster .adm { font-family: 'Courier New', monospace; font-size: 9.5px; }
        table.roster .muted { color: #98a1ae; }

        /* ---- detail table: photo thumb + tighter padding ---- */
        table.detail-tbl td { padding: 3px 5px; font-size: 9.5px; }
        table.detail-tbl th { padding: 5px 5px; font-size: 8.5px; }
        table.detail-tbl .thumb {
            width: 24px; height: 24px; border: 1px solid #d5dbe3; border-radius: 3px;
            overflow: hidden; background: #f6f8fa; display: flex;
            align-items: center; justify-content: center; color: #c2cad4; font-size: 9px;
        }
        table.detail-tbl .thumb img { width: 100%; height: 100%; object-fit: cover; }
        table.detail-tbl .thumb i { font-style: normal; }
        table.detail-tbl .nm { font-weight: 600; color: var(--brand-blue); font-size: 9.5px; line-height: 1.25; }
        table.detail-tbl .adm { font-family: 'Courier New', monospace; font-size: 8px; color: #8b94a3; line-height: 1.25; }

        /* ---- detail layout ---- */
        .person { border: 1px solid #dfe3e9; border-radius: 6px; padding: 10px 12px; margin-top: 10px; page-break-inside: avoid; }
        .person .top { display: flex; gap: 12px; align-items: flex-start; }
        .person .pic {
            width: 62px; height: 62px; border: 1px solid #cfd6df; border-radius: 4px;
            overflow: hidden; flex: 0 0 auto; display: flex; align-items: center; justify-content: center;
            background: #f6f8fa; color: #b3bcc8; font-size: 9px; text-align: center;
        }
        .person .pic img { width: 100%; height: 100%; object-fit: cover; }
        .person .who { flex: 1; }
        .person .nm { font-size: 13px; font-weight: 700; color: var(--brand-blue); }
        .person .tag { font-size: 10px; color: #7b8494; margin-top: 1px; }
        .person .grid { display: flex; flex-wrap: wrap; margin-top: 8px; border-top: 1px dashed #e3e7ec; padding-top: 7px; }
        .person .grid .f { width: 33.33%; padding: 3px 8px 3px 0; }
        .person .grid .f .k { font-size: 8.5px; text-transform: uppercase; letter-spacing: .05em; color: #98a1ae; }
        .person .grid .f .v { font-size: 10.5px; color: #2c333c; font-weight: 500; }

        .empty { text-align: center; padding: 40px 0; color: #98a1ae; font-size: 12px; }

        .ftr { margin-top: 22px; border-top: 1px solid #dbe0e7; padding-top: 8px; font-size: 9px; color: #9aa3b0; display: flex; justify-content: space-between; }
        .sign { display: flex; gap: 40px; margin-top: 26px; }
        .sign div { flex: 1; text-align: center; }
        .sign hr { border: none; border-top: 1px solid var(--brand-blue); margin: 0 0 6px; }
        .sign .lbl { font-size: 9.5px; color: #5a6678; }
    </style>
</head>
<body>


<!-- Action strip (never printed). Filtering happens on the Students page. -->
<div class="no-print strip">
    <div class="strip-info">
        <strong><?php echo $esc($scopeLabel); ?></strong>
        <span><?php echo number_format(count($students)); ?> learner<?php echo count($students) === 1 ? '' : 's'; ?></span>
    </div>
    <div class="strip-actions">
        <button type="button" class="btn btn-primary" onclick="window.print()">
            <i class="fas fa-print"></i> Print / Save PDF
        </button>
        <button type="button" class="btn btn-ghost" onclick="window.close()">Close</button>
    </div>
</div>

<div class="sheet" id="rosterSheet">

    <!-- Letterhead -->
    <div class="hdr">
        <div class="logo"><img src="<?php echo $esc($logoSrc); ?>" alt="School logo"></div>
        <div class="mid">
            <div class="uni"><?php echo $esc(strtoupper($schoolName)); ?></div>
            <div class="sub">
                <?php echo $esc($schoolAddress); ?><?php echo $schoolMotto !== '' ? ' &middot; ' . $esc($schoolMotto) : ''; ?>
            </div>
            <div class="badge">STUDENT ROSTER</div>
        </div>
        <div class="meta">
            <div><strong><?php echo $esc($scopeLabel); ?></strong></div>
            <?php if ($sessionLabel !== ''): ?><div><?php echo $esc($sessionLabel); ?></div><?php endif; ?>
            <div><?php echo $esc($generatedAt); ?></div>
        </div>
    </div>

    <!-- Summary -->
    <div class="summary">
        <div class="cell"><div class="k">Learners</div><div class="v"><?php echo number_format(count($students)); ?></div></div>
        <div class="cell"><div class="k">Classes</div><div class="v"><?php echo number_format(count($grouped)); ?></div></div>
        <div class="cell">
            <div class="k">Male / Female</div>
            <div class="v">
                <?php
                    $m = 0; $f = 0;
                    foreach ($students as $st) {
                        $g = strtolower($pick($st, ['gender']));
                        if (str_starts_with($g, 'm')) { $m++; }
                        elseif (str_starts_with($g, 'f')) { $f++; }
                    }
                    echo $m . ' / ' . $f;
                ?>
            </div>
        </div>
        <div class="cell"><div class="k">Status</div><div class="v"><?php echo $statusFilter !== '' ? $esc($statusFilter) : 'All'; ?></div></div>
    </div>

    <?php if (empty($students)): ?>
        <div class="empty">No learners match this filter.</div>
    <?php else: ?>

        <?php if ($layout === 'list'): ?>
            <?php foreach ($grouped as $className => $rows): ?>
                <div class="class-head">
                    <span><?php echo $esc($className); ?></span>
                    <span class="n"><?php echo count($rows); ?> learner<?php echo count($rows) === 1 ? '' : 's'; ?></span>
                </div>
                <table class="roster">
                    <thead>
                        <tr>
                            <th class="num">#</th>
                            <th>Admission No.</th>
                            <th>Full Name</th>
                            <th style="width:34px;">Sex</th>
                            <th style="width:70px;">Date of Birth</th>
                            <th>Guardian</th>
                            <th style="width:92px;">Guardian Phone</th>
                            <th style="width:56px;">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $i => $s): ?>
                            <?php
                                $name = trim($pick($s, ['last_name']) . ', ' . $pick($s, ['first_name']) . ' ' . $pick($s, ['middle_name']));
                                $name = trim(preg_replace('/\s+/', ' ', $name)) ?: '—';
                                $adm  = $pick($s, ['admission_no', 'admission_number', 'student_id']) ?: '—';
                                $dob  = $pick($s, ['date_of_birth']);
                                $dobL = $dob !== '' ? date('d M Y', strtotime($dob)) : '—';
                                $gen  = $pick($s, ['gender']);
                                $genL = $gen !== '' ? strtoupper(substr($gen, 0, 1)) : '—';
                                $gdn  = $pick($s, ['guardian_name', 'parent_name', 'father_name', 'mother_name']) ?: '—';
                                $gph  = $pick($s, ['guardian_phone', 'parent_phone', 'father_phone', 'mother_phone']) ?: '—';
                                $stt  = $pick($s, ['status']) ?: 'Active';
                            ?>
                            <tr>
                                <td class="num"><?php echo $i + 1; ?></td>
                                <td class="adm"><?php echo $esc($adm); ?></td>
                                <td class="nm"><?php echo $esc($name); ?></td>
                                <td style="text-align:center;"><?php echo $esc($genL); ?></td>
                                <td><?php echo $esc($dobL); ?></td>
                                <td><?php echo $esc($gdn); ?></td>
                                <td><?php echo $esc($gph); ?></td>
                                <td><?php echo $esc($stt); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endforeach; ?>

        <?php else: ?>
            <?php foreach ($grouped as $className => $rows): ?>
                <div class="class-head">
                    <span><?php echo $esc($className); ?></span>
                    <span class="n"><?php echo count($rows); ?> learner<?php echo count($rows) === 1 ? '' : 's'; ?></span>
                </div>
                <table class="roster detail-tbl">
                    <thead>
                        <tr>
                            <th class="num">#</th>
                            <th style="width:29px;">Photo</th>
                            <th>Learner</th>
                            <th style="width:28px;">Sex</th>
                            <th style="width:64px;">Date of Birth</th>
                            <th style="width:54px;">Boarding</th>
                            <th style="width:56px;">Religion</th>
                            <th style="width:72px;">State / LGA</th>
                            <th style="width:42px;">Blood</th>
                            <th style="width:38px;">Gen.</th>
                            <th>Guardian</th>
                            <th style="width:84px;">Guardian Phone</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $i => $s): ?>
                            <?php
                                $name  = trim($pick($s, ['last_name']) . ', ' . $pick($s, ['first_name']) . ' ' . $pick($s, ['middle_name']));
                                $name  = trim(preg_replace('/\s+/', ' ', $name)) ?: '—';
                                $adm   = $pick($s, ['admission_no', 'admission_number', 'student_id']) ?: '—';
                                $dob   = $pick($s, ['date_of_birth']);
                                $dobL  = $dob !== '' ? date('d M Y', strtotime($dob)) : '—';
                                $gen   = $pick($s, ['gender']);
                                $genL  = $gen !== '' ? strtoupper(substr($gen, 0, 1)) : '—';
                                $pic   = !empty($s->passport) ? passport_url((string) $s->passport) : '';
                                $state = trim($pick($s, ['state_of_origin']) . ' / ' . $pick($s, ['lga']), ' /');
                            ?>
                            <tr>
                                <td class="num"><?php echo $i + 1; ?></td>
                                <td style="padding:2px;">
                                    <div class="thumb">
                                        <?php if ($pic !== ''): ?>
                                            <img src="<?php echo $esc($pic); ?>" alt="">
                                        <?php else: ?>
                                            <i>&mdash;</i>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="nm"><?php echo $esc($name); ?></div>
                                    <div class="adm"><?php echo $esc($adm); ?></div>
                                </td>
                                <td style="text-align:center;"><?php echo $esc($genL); ?></td>
                                <td><?php echo $esc($dobL); ?></td>
                                <td><?php echo $esc($pick($s, ['boarding_type']) ?: '—'); ?></td>
                                <td><?php echo $esc($pick($s, ['religion']) ?: '—'); ?></td>
                                <td><?php echo $esc($state !== '' ? $state : '—'); ?></td>
                                <td style="text-align:center;"><?php echo $esc($pick($s, ['blood_group']) ?: '—'); ?></td>
                                <td style="text-align:center;"><?php echo $esc($pick($s, ['genotype']) ?: '—'); ?></td>
                                <td><?php echo $esc($pick($s, ['guardian_name', 'parent_name', 'father_name', 'mother_name']) ?: '—'); ?></td>
                                <td><?php echo $esc($pick($s, ['guardian_phone', 'parent_phone', 'father_phone', 'mother_phone']) ?: '—'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endforeach; ?>
        <?php endif; ?>

        <div class="sign">
            <div><hr><div class="lbl">Prepared by</div></div>
            <div><hr><div class="lbl">Principal / Registrar</div></div>
        </div>

    <?php endif; ?>

    <div class="ftr">
        <span><?php echo $esc($schoolName); ?> &middot; Student Roster</span>
        <span><?php echo $esc($generatedAt); ?></span>
    </div>
</div>

<script>
// The print view is opened by the Students page with the filters already
// applied, so there is nothing to wire up here beyond the buttons.
</script>
</body>
</html>
