<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../../core/Assessment.php';
require_once '../../core/Wallet.php';

// Auth Guard
if (session_status() === PHP_SESSION_NONE) { session_start(); }

/*
 * ADMIN REUSE.
 *
 * Manage → Results → Print Cards must print the SAME report card the parent
 * and student see. Rather than maintain a second, divergent template (the old
 * manage/results/print-cards.php used a completely different layout), it loads
 * this file with $GLOBALS['REPORT_CARD_ADMIN'] = true, $ADMIN_STUDENT_ID and
 * $ADMIN_TERM/$ADMIN_SESSION already set. In that mode:
 *   - the parent session guard and the result-card paywall are skipped
 *     (an administrator has already authenticated against `admins`), and
 *   - the learner is resolved from the explicit id instead of parent_student.
 * Every markup, calculation and print rule is therefore identical.
 */
$__adminMode = !empty($GLOBALS['REPORT_CARD_ADMIN']);

$db = new Database();

if ($__adminMode) {
    $sid  = (int) ($GLOBALS['ADMIN_STUDENT_ID'] ?? 0);
    $term = (string) ($GLOBALS['ADMIN_TERM'] ?? currentTermName());
    $sess = (string) ($GLOBALS['ADMIN_SESSION'] ?? currentSessionName());
    if ($sid <= 0) { echo '<p>No learner selected.</p>'; return; }
} else {
    if(!isset($_SESSION['parent_id'])) { header("Location: ../auth/login"); exit(); }
    $pid = $_SESSION['parent_id'];
    $sid = parentChildId($db);
    $term = $_GET['term'] ?? currentTermName();
    $sess = $_GET['sess'] ?? currentSessionName();

    if(!$sid) { header("Location: ../dashboard"); exit(); }

    /*
     * RESULT-CHECK GATE.
     *
     * The report card prints every mark a term produced, so it is gated exactly like
     * the result sheet — otherwise the paywall is bypassed with a different URL.
     * A printable card is the most valuable artefact in the portal, so this is
     * enforced BEFORE any student data is loaded.
     */
    $wallet = new WalletService($db);
    // Read-only check — opening the card must not spend a result card.
    $gate = $wallet->accessState((int) $sid, (string) $term, (string) $sess);
    if (empty($gate['granted'])) {
        setFlashAndReload(
            'A result-check card is required to view the report card for ' . $term . '.',
            'error',
            parentChildUrl($db, $sid, 'results') . '?term=' . urlencode((string) $term)
        );
    }
}

// 1. Fetch Official Bio (parentship is verified above; admin mode fetches directly)
if ($__adminMode) {
    $db->query("SELECT s.*, TRIM(CONCAT_WS(' ', s.first_name, s.last_name)) AS full_name, sa.*, c.class_name
                FROM students s
                LEFT JOIN student_academic sa ON s.id = sa.student_id
                LEFT JOIN classes c ON sa.class_id = c.id
                WHERE s.id = :sid LIMIT 1");
    $db->bind(':sid', $sid);
    $student = $db->single();
    if (!$student) { echo '<p>Learner record not found.</p>'; return; }
} else {
    $db->query("SELECT s.*, TRIM(CONCAT_WS(' ', s.first_name, s.last_name)) AS full_name, sa.*, c.class_name 
                FROM parent_student ps
                JOIN students s ON ps.student_id = s.id
                JOIN student_academic sa ON s.id = sa.student_id
                JOIN classes c ON sa.class_id = c.id
                WHERE ps.parent_id = :pid AND s.id = :sid");
    $db->bind(':pid', $pid);
    $db->bind(':sid', $sid);
    $student = $db->single();

    if(!$student) { header("Location: ../dashboard"); exit(); }
}

/*
 * Column count comes from the student's CLASS structure, not a hard-coded
 * 2-CA layout. `results` stores every test in ca1..ca10 and every exam in
 * `exam`, exam2..exam10 (migration 021); the card prints ONE combined "Test"
 * column and ONE combined "Exam" column, so both are summed across the
 * configured counts.
 */
$scheme = AssessmentScheme::fallback('primary');
try {
    if (!empty($student->class_id)) {
        $cc = $db->pdo()->prepare("SELECT * FROM classes WHERE id = ? LIMIT 1");
        $cc->execute([(int) $student->class_id]);
        $classRow = $cc->fetch(PDO::FETCH_OBJ);
        if ($classRow) { $scheme = AssessmentScheme::forClass($classRow, $db); }
    }
} catch (Throwable $e) { /* keep the fallback */ }
$visibleTests = (int) $scheme['test_count'];

// 2. Fetch Terminal Results — EVERY subject the learner sat, not just some.
$db->query("SELECT r.*, sub.subject_name, sub.subject_code
            FROM results r
            JOIN subjects sub ON r.subject_id = sub.id
            WHERE r.student_id = :sid AND r.term = :term AND r.session = :sess AND r.status = 'Approved'
            ORDER BY sub.subject_name ASC");
$db->bind(':sid', $sid);
$db->bind(':term', $term);
$db->bind(':sess', $sess);
$results = $db->resultSet() ?: [];

/*
 * The card shows ONE "Test" column, not Test 1 / Test 2 / Test 3.
 * Every configured test is summed so the sheet reads like a normal Nigerian
 * report card: Test | Exam | Total. Same for the exams.
 */
$sumCa = static function ($row): float {
    return AssessmentScheme::sumTests($row);
};
$caSum = 0.0;
foreach ($results as $r) { $caSum += $sumCa($r); }

// 3. Performance Aggregation
/*
 * NIGERIAN SECONDARY SCHOOL AVERAGE.
 * Subject total = sum of every test + every exam (class ceiling, normally 100).
 * Average       = the MEAN of those subject totals — NOT (sum / (subjects*100)).
 * The old formula divided the summed totals a second time, so a learner with
 * 6 subjects totalling 452 printed 75.3% as 45.2%.
 */
$subjectMax     = AssessmentScheme::subjectMax($scheme);
$total_possible = AssessmentScheme::obtainable(count($results), $subjectMax);
$total_obtained = 0;
foreach($results as $r) $total_obtained += (float) ($r->total_score ?? 0);
$average = AssessmentScheme::average($results, $subjectMax);

/*
 * 3b. Cumulative term history.
 *
 * A Nigerian report card carries the running average across the session:
 *   First  term → Test | Exam | Total
 *   Second term → Test | Exam | Term Total | First Term | Cumulative
 *   Third  term → Test | Exam | Term Total | First | Second | Cumulative
 *
 * `$history[subject_id][term] = total_score` for terms before the current one,
 * scoped to the SAME session. Every score column is already /100, so the
 * Cumulative column is the MEAN of those terms (stays on the /100 scale) —
 * summing them would print 136.0 / 70.0 and read like a mark out of 200.
 */
$termOrder = ['First Term', 'Second Term', 'Third Term'];
$termIndex = array_search($term, $termOrder, true);
if ($termIndex === false) { $termIndex = 0; }
$priorTerms = array_slice($termOrder, 0, $termIndex);   // [] for First Term

$history = [];
if ($priorTerms) {
    try {
        $ph = implode(',', array_fill(0, count($priorTerms), '?'));
        $stmt = $db->pdo()->prepare(
            "SELECT subject_id, term, total_score FROM results
             WHERE student_id = ? AND session = ? AND status = 'Approved' AND term IN ($ph)"
        );
        $stmt->execute(array_merge([(int) $sid, $sess], $priorTerms));
        foreach ($stmt->fetchAll(PDO::FETCH_OBJ) as $row) {
            $history[(int) $row->subject_id][(string) $row->term] = (float) $row->total_score;
        }
    } catch (Throwable $e) { $history = []; }
}

/** Sum of the earlier terms for one subject. */
$priorTotal = static function (int $subjectId) use ($history, $priorTerms): float {
    $sum = 0.0;
    foreach ($priorTerms as $t) {
        $sum += (float) ($history[$subjectId][$t] ?? 0);
    }
    return $sum;
};

/**
 * Cumulative score for one subject: this term + every earlier term, averaged
 * back onto the /100 scale (i.e. how many tests the learner has now sat, each
 * term being /100).
 */
$cumulative = static function (int $subjectId, float $termTotal) use ($priorTotal, $priorTerms): float {
    $parts = count($priorTerms) + 1;
    if ($parts <= 0) { return $termTotal; }
    return ($termTotal + $priorTotal($subjectId)) / $parts;
};

// 4. Institutional summary (traits, comments, attendance)
$db->query("SELECT * FROM student_reports
            WHERE student_id = :sid AND class_id = :cid AND term = :term AND session = :sess
            LIMIT 1");
$db->bind(':sid', $sid);
$db->bind(':cid', $student->class_id);
$db->bind(':term', $term);
$db->bind(':sess', $sess);
$report = $db->single();

/*
 * 4b. Class standing.
 *
 * `student_reports` is only populated once an admin opens Domains; on a fresh
 * term it is empty, which is why the position used to print "—". Fall back to
 * ranking the learners by their OWN approved totals for this class/term so the
 * position is meaningful even before the report rows exist.
 */
$position  = null;
$classSize = 0;

$storedPos = $report ? trim((string) ($report->class_position ?? '')) : '';
if ($storedPos !== '' && ctype_digit($storedPos)) {
    $position = (int) $storedPos;
    try {
        $q = $db->pdo()->prepare("SELECT COUNT(DISTINCT student_id) FROM student_reports
                                  WHERE class_id = ? AND term = ? AND session = ?");
        $q->execute([(int) $student->class_id, $term, $sess]);
        $classSize = (int) $q->fetchColumn();
    } catch (Throwable $e) { $classSize = 0; }
} else {
    try {
        $q = $db->pdo()->prepare(
            "SELECT r.student_id, SUM(r.total_score) AS tot
             FROM results r
             WHERE r.class_id = ? AND r.term = ? AND r.session = ? AND r.status = 'Approved'
             GROUP BY r.student_id
             ORDER BY tot DESC"
        );
        $q->execute([(int) $student->class_id, $term, $sess]);
        $ranked = $q->fetchAll(PDO::FETCH_OBJ);
        $classSize = count($ranked);
        $rank = 1;
        foreach ($ranked as $row) {
            if ((int) $row->student_id === (int) $sid) { $position = $rank; break; }
            $rank++;
        }
    } catch (Throwable $e) { $position = null; $classSize = 0; }
}

// 4c. Attendance — prefer the teacher's summary, else count the register.
$daysSchool  = (int) ($report->total_days_school ?? 0);
$daysPresent = (int) ($report->days_present ?? 0);
$daysAbsent  = (int) ($report->days_absent ?? 0);
$attPercent  = (float) ($report->attendance_percentage ?? 0);

if ($daysSchool === 0) {
    try {
        $q = $db->pdo()->prepare(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN status IN ('Present','Late') THEN 1 ELSE 0 END) AS present
             FROM attendance
             WHERE student_id = ? AND term = ? AND session = ?"
        );
        $q->execute([(int) $sid, $term, $sess]);
        $att = $q->fetch(PDO::FETCH_OBJ);
        $daysSchool  = (int) ($att->total ?? 0);
        $daysPresent = (int) ($att->present ?? 0);
        $daysAbsent  = max(0, $daysSchool - $daysPresent);
        $attPercent  = $daysSchool > 0 ? round(($daysPresent / $daysSchool) * 100, 2) : 0;
    } catch (Throwable $e) { /* attendance is optional */ }
}

// 4d. Affective + psychomotor traits (1..5 → descriptive key).
$affectiveTraits = [
    'punctuality'       => 'Punctuality',
    'attendance_rating' => 'Attendance',
    'behaviour'         => 'Behaviour',
    'leadership'        => 'Leadership',
    'neatness'          => 'Neatness',
    'discipline'        => 'Discipline',
    'social_behaviour'  => 'Relationship with others',
];
$psychomotorTraits = [
    'participation' => 'Participation in class',
    'sports'        => 'Sports & games',
    'handwriting'   => 'Handwriting',
    'creativity'    => 'Creativity & initiative',
];
$traitWord = static function (int $v): string {
    if ($v >= 5) { return 'Excellent'; }
    if ($v === 4) { return 'Very Good'; }
    if ($v === 3) { return 'Good'; }
    if ($v === 2) { return 'Fair'; }
    if ($v === 1) { return 'Poor'; }
    return '—';
};
$hasTraits = false;
if ($report) {
    foreach (array_merge(array_keys($affectiveTraits), array_keys($psychomotorTraits)) as $k) {
        if ((int) ($report->$k ?? 0) > 0) { $hasTraits = true; break; }
    }
}

// Stable verification stamp: prefer the stored hash, else derive one from the record.
if ($report && !empty($report->report_hash)) {
    $stampId = strtoupper(substr($report->report_hash, 0, 16));
} else {
    $stampId = strtoupper(substr(hash('sha256', $sid . '|' . $term . '|' . $sess), 0, 16));
}

/*
 * Promotion block.
 *
 * "Promoted To" is a RECORDED FACT, not a forecast: it only fills in once the
 * Promotion Wizard has moved the learner on (student_academic.current_session
 * is ahead of the session this card belongs to). Printing "Second Term" on a
 * First Term card that has not been closed yet reads like a promise the school
 * has already made, so the tile stays "To be announced" until it is true.
 */
$nextTerm = '';
$promotionLabel = '';
$isPromotionDone = false;
try {
    // NOTE: student_academic has NO `id` column (PK is student_id) — ordering by
    // `id` throws, so this must not rely on it.
    $ps = $db->pdo()->prepare(
        "SELECT current_class, current_session FROM student_academic WHERE student_id = ? LIMIT 1"
    );
    $ps->execute([(int) $sid]);
    $promo = $ps->fetch(PDO::FETCH_OBJ);
    if ($promo && !empty($promo->current_session) && $promo->current_session !== $sess) {
        $isPromotionDone = true;
        $promotionLabel = trim((string) $promo->current_class);
        if ($promotionLabel !== '') {
            $promotionLabel .= ' — ' . $promo->current_session;
        } else {
            $promotionLabel = (string) $promo->current_session;
        }
    }
} catch (Throwable $e) { /* leave the tile blank */ }

// Times opened / times in school (class attendance summary from the register).
$openedSchool = $daysSchool;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Official Report Card | <?php echo $student->full_name; ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: { fontFamily: { sans: ['Jost', 'sans-serif'], serif: ['Marcellus', 'serif'] } } } };
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Jost:wght@400;500;600;700&family=Marcellus&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        body { font-family: Jost, sans-serif; background: #fff; color: #000; }
        .report-container { max-width: 1000px; margin: 0 auto; padding: 40px; border: 1px solid #eee; }
        @media print {
            @page { size: A4 portrait; margin: 12mm; }

            html, body {
                background: white !important;
                padding: 0 !important;
                margin: 0 !important;
                font-size: 10pt;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .no-print { display: none !important; }

            .report-container {
                border: none !important;
                padding: 0 !important;
                margin: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
                box-shadow: none !important;
            }

            /* Keep the sheet on a single page where possible */
            table { page-break-inside: auto; }
            tr { page-break-inside: avoid; }
            thead { display: table-header-group; }

            /* Remove the oversized watermark so it doesn't wash out the print */
            .print-watermark { display: none !important; }

            /* Flatten decorative shadows/gradients for toner-friendly output */
            .shadow-xl, .shadow-sm, .shadow-lg { box-shadow: none !important; }
            .rounded-3xl, .rounded-\[3rem\] { border-radius: 10px !important; }
        }
        .cert-header { border-bottom: 4px double #000; padding-bottom: 20px; }
        .grid-header { background: #f8fafc; font-weight: 700; font-size: 10px; }

        /* Serif accents use the school's display font (Marcellus). */
        .serif { font-family: 'Marcellus', serif; }

        /*
         * A4 print sheet.
         * The global @media print block in includes/portal_theme.php is not
         * loaded here (this is a standalone page), so the sheet keeps its own
         * geometry: 210mm wide, 14mm padding, no browser margins.
         */
        @page { size: A4 portrait; margin: 0; }
        @media print {
            html, body {
                background: #fff !important;
                margin: 0 !important;
                padding: 0 !important;
                height: auto !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            body { padding: 0 !important; }
            .no-print { display: none !important; }
            .report-sheet {
                width: 210mm !important;
                max-width: 210mm !important;
                min-height: 297mm !important;
                margin: 0 !important;
                box-shadow: none !important;
                border-radius: 0 !important;
                /*
                 * FULL-SCALE A4 SHEET.
                 *
                 * The card used to be shrunk with `transform: scale(0.92)`, so
                 * the printed content occupied ~92% of the width and left a
                 * visible empty band at the bottom of the page — the "scale is
                 * not fit (100%)" report. The sheet now prints at 1:1 with an
                 * explicit 210×297mm box, and the content is spread down the
                 * page with flexbox instead of being scaled.
                 */
                padding: 10mm 12mm !important;
                display: flex !important;
                flex-direction: column !important;
                transform: none !important;
            }
            /* Push the signature block to the bottom of the physical page. */
            .report-sheet .sheet-spacer { flex: 1 1 auto !important; }
            .report-sheet table { font-size: 10px !important; }
            .report-sheet td, .report-sheet th { padding: 3px 6px !important; }
            table { page-break-inside: auto; }
            tr { page-break-inside: avoid; }
            thead { display: table-header-group; }
        }
    </style>
                    <style>
        /* Global 15px border radius enforcement */
        [class*="rounded-"]:not(.rounded-full), .rounded {
            border-radius: 15px !important;
        }
        
                /* Global Input Styling to match the Gender Select */
        input:not([type="checkbox"]):not([type="radio"]):not([type="submit"]):not([type="file"]):not([type="hidden"]), select, textarea {
            background-color: #f8fafc !important;
            color: #1e293b !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 15px !important;
            height: 45px !important;
            padding-top: 0 !important;
            padding-bottom: 0 !important;
            outline: none !important;
            transition: all 0.2s ease-in-out !important;
            box-shadow: none !important;
        }

        /* Default horizontal padding only when not explicitly overridden by utility classes */
        input:not([type="checkbox"]):not([type="radio"]):not([type="submit"]):not([type="file"]):not([type="hidden"]):not([class*="pl-"]), 
        select:not([class*="pl-"]), 
        textarea:not([class*="pl-"]) {
            padding-left: 1rem;
        }
        input:not([type="checkbox"]):not([type="radio"]):not([type="submit"]):not([type="file"]):not([type="hidden"]):not([class*="pr-"]), 
        select:not([class*="pr-"]), 
        textarea:not([class*="pr-"]) {
            padding-right: 1rem;
        }

        /* Ensure left padding utility classes are strictly respected */
        input[class*="pl-6"], select[class*="pl-6"] { padding-left: 1.5rem !important; }
        input[class*="pl-7"], select[class*="pl-7"] { padding-left: 1.75rem !important; }
        input[class*="pl-8"], select[class*="pl-8"] { padding-left: 2rem !important; }
        input[class*="pl-9"], select[class*="pl-9"] { padding-left: 2.25rem !important; }
        input[class*="pl-10"], select[class*="pl-10"] { padding-left: 2.5rem !important; }
        input[class*="pl-11"], select[class*="pl-11"] { padding-left: 2.75rem !important; }
        input[class*="pl-12"], select[class*="pl-12"] { padding-left: 3rem !important; }
        input[class*="pl-14"], select[class*="pl-14"] { padding-left: 3.5rem !important; }
        input[class*="pl-16"], select[class*="pl-16"] { padding-left: 4rem !important; }
        input[class*="pl-20"], select[class*="pl-20"] { padding-left: 5rem !important; }
        input[class*="pl-24"], select[class*="pl-24"] { padding-left: 6rem !important; }

        @media (min-width: 1024px) {
            input[class*="lg:pl-12"], select[class*="lg:pl-12"] { padding-left: 3rem !important; }
            input[class*="lg:pl-14"], select[class*="lg:pl-14"] { padding-left: 3.5rem !important; }
        }

        /* Ensure right padding utility classes are strictly respected */
        input[class*="pr-4"], select[class*="pr-4"] { padding-right: 1rem !important; }
        input[class*="pr-6"], select[class*="pr-6"] { padding-right: 1.5rem !important; }
        input[class*="pr-8"], select[class*="pr-8"] { padding-right: 2rem !important; }
        input[class*="pr-10"], select[class*="pr-10"] { padding-right: 2.5rem !important; }
        input[class*="pr-12"], select[class*="pr-12"] { padding-right: 3rem !important; }
        input[class*="pr-14"], select[class*="pr-14"] { padding-right: 3.5rem !important; }
        input[class*="pr-16"], select[class*="pr-16"] { padding-right: 4rem !important; }
        input[class*="pr-20"], select[class*="pr-20"] { padding-right: 5rem !important; }
        input[class*="pr-24"], select[class*="pr-24"] { padding-right: 6rem !important; }

                /* Automatic protection: any input paired with an absolute left icon gets generous breathing room (52px+) */
        .relative:has(> svg.left-3) > input,
        .relative:has(> svg.left-4) > input,
        .relative:has(> i.left-3) > input,
        .relative:has(> i.left-4) > input,
        .relative:has(> .absolute.left-3) > input,
        .relative:has(> .absolute.left-4) > input,
        .relative:has(> .absolute.left-0) > input,
        .relative:has(> .absolute.inset-y-0.left-0) > input,
        .relative > svg.left-3 ~ input,
        .relative > svg.left-4 ~ input,
        .relative > i.left-3 ~ input,
        .relative > i.left-4 ~ input,
        .relative > .absolute.left-3 ~ input,
        .relative > .absolute.left-4 ~ input,
        .relative > .absolute.left-0 ~ input,
        .relative > .absolute.inset-y-0.left-0 ~ input,
        .relative > input:has(~ svg.left-3),
        .relative > input:has(~ svg.left-4),
        .relative > input:has(~ i.left-3),
        .relative > input:has(~ i.left-4) {
            padding-left: 3.25rem !important; /* 52px */
        }
        .relative:has(> svg.left-5) > input,
        .relative:has(> i.left-5) > input,
        .relative:has(> .absolute.left-5) > input,
        .relative > svg.left-5 ~ input,
        .relative > i.left-5 ~ input,
        .relative > .absolute.left-5 ~ input,
        .relative > input:has(~ svg.left-5),
        .relative > input:has(~ i.left-5) {
            padding-left: 3.75rem !important; /* 60px */
        }

        /* Automatic protection for right-side icons */
        .relative:has(> svg.right-3) > input,
        .relative:has(> svg.right-4) > input,
        .relative:has(> i.right-3) > input,
        .relative:has(> i.right-4) > input,
        .relative:has(> .absolute.right-3) > input,
        .relative:has(> .absolute.right-4) > input,
        .relative > svg.right-3 ~ input,
        .relative > svg.right-4 ~ input,
        .relative > i.right-3 ~ input,
        .relative > i.right-4 ~ input,
        .relative > input:has(~ svg.right-3),
        .relative > input:has(~ svg.right-4),
        .relative > input:has(~ i.right-3),
        .relative > input:has(~ i.right-4) {
            padding-right: 3rem !important; /* 48px */
        }

        /* Ensure icons positioned inside inputs stay visible and allow clicking through to input */
        .relative > svg.lucide.absolute,
        .relative > i.absolute,
        .relative > .absolute > svg.lucide,
        .relative > .absolute > i {
            z-index: 10 !important;
            pointer-events: none !important;
        }

        textarea {
            height: auto !important;
            min-height: 80px !important;
            padding-top: 0.75rem !important;
            padding-bottom: 0.75rem !important;
        }
        input:focus, select:focus, textarea:focus {
            border-color: rgba(22, 101, 52, 0.4) !important;
            background-color: #ffffff !important;
        }

        /* Action Buttons Loading & Disabled States */
        .btn-loading,
        button.is-loading,
        button[aria-busy="true"],
        a.is-loading {
            position: relative !important;
            pointer-events: none !important;
            cursor: not-allowed !important;
            opacity: 0.75 !important;
            user-select: none !important;
            -webkit-user-select: none !important;
            transition: opacity 0.2s ease, transform 0.2s ease !important;
        }

        .btn-spinner {
            display: inline-block !important;
            width: 1.15em !important;
            height: 1.15em !important;
            border: 2px solid currentColor !important;
            border-right-color: transparent !important;
            border-radius: 50% !important;
            animation: btn-spin 0.65s linear infinite !important;
            vertical-align: -0.15em !important;
            flex-shrink: 0 !important;
        }

        @keyframes btn-spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        button:disabled,
        button[disabled],
        .btn:disabled,
        .btn[disabled],
        [aria-disabled="true"] {
            opacity: 0.6 !important;
            cursor: not-allowed !important;
            pointer-events: none !important;
            box-shadow: none !important;
            transform: none !important;
        }
    </style>
</head>

<?php
/* Signatories (Manage → Settings → Signatories). Missing ones render blank lines. */
require_once __DIR__ . '/../../includes/signatories.php';
$sigPrincipal = signatory('principal');
$sigRegistrar = signatory('registrar');

$classLabel = trim((string) ($student->class_name ?? '') . ' ' . (string) ($student->arm ?? ''));
$admissionNo = $student->admission_number ?: $student->admission_no ?: $student->student_id ?: '—';

$studentName = trim((string) ($student->first_name ?? '') . ' ' . (string) ($student->last_name ?? ''));
$studentAge = '';
if (!empty($student->date_of_birth)) {
    try {
        $studentAge = (new DateTime($student->date_of_birth))->diff(new DateTime())->y . ' Yrs';
    } catch (Throwable $e) { $studentAge = ''; }
}

/* Performance band for the "Class of Result" tile. */
$band = 'Pass';
if ($average >= 75)      { $band = 'Distinction'; }
elseif ($average >= 60)  { $band = 'Credit'; }
elseif ($average >= 50)  { $band = 'Merit'; }
elseif ($average < 40)   { $band = 'Needs Support'; }

$remarkText = trim((string) ($report->teacher_comment ?? ''));
if ($remarkText === '') {
    $remarkText = $average >= 50 ? 'Satisfactory progress this term.' : 'Extra attention is required.';
}

/* Grade → points, for the optional GPA-style footer. */
$gradePoints = ['A' => 5, 'B' => 4, 'C' => 3, 'D' => 2, 'E' => 1, 'F' => 0];

$schoolName   = getSetting('school_name', defined('SITE_NAME') ? SITE_NAME : 'OGWNPS');
$schoolAbbr   = getSetting('school_short_name', 'OGWNPS');
$schoolMotto  = getSetting('school_motto', 'Excellence through learning');
$schoolPhone  = getSetting('school_phone', '');
$schoolEmail  = getSetting('school_email', '');
$schoolAddr   = getSetting('school_address', '');
?>
</head>
<body bgcolor="#5b626c" class="bg-slate-500 py-8">

    <!-- TOP ACTIONS -->
    <div class="max-w-[210mm] mx-auto mb-5 flex justify-between items-center no-print px-3">
        <a href="<?php echo $__adminMode
                ? '/manage/results/class-reports/' . rawurlencode((string) ($GLOBALS['ADMIN_CLASS_UUID'] ?? ''))
                : parentChildUrl($db, $sid, 'results'); ?>"
           class="inline-flex items-center gap-2 px-4 py-2.5 rounded-[9px] bg-white border border-[#d7dbe2] text-[13px] font-semibold text-[#012047] hover:bg-slate-50 transition-colors no-underline">
            <i class="fas fa-arrow-left text-[11px]"></i> <?php echo $__adminMode ? 'Back to Class Reports' : 'Back to Results'; ?>
        </a>
        <button onclick="window.print()"
                class="px-5 py-2.5 rounded-[9px] bg-[#012047] text-white text-[13px] font-semibold cursor-pointer border-0">
            Print / Save PDF
        </button>
    </div>

    <!-- ============================ SHEET ============================ -->
    <div class="report-sheet max-w-[210mm] mx-auto bg-white shadow-[0_2px_14px_rgba(20,20,19,0.12)] rounded-[2px] box-border"
         style="padding:12mm;display:flex;flex-direction:column;min-height:297mm;">

        <!-- ===================== LETTERHEAD ===================== -->
        <div class="flex items-center gap-4 pb-3.5" style="border-bottom:3px double #012047;">
            <div class="w-16 h-16 rounded-full shrink-0 flex items-center justify-center overflow-hidden"
                 style="border:2.5px solid #012047;">
                <?php $logo = getSetting('school_logo', ''); ?>
                <?php if ($logo !== ''): ?>
                    <img src="<?php echo htmlspecialchars(str_starts_with($logo, 'uploads/') ? '/' . $logo : '/uploads/settings/' . $logo); ?>"
                         alt="" class="max-w-[85%] max-h-[85%] object-contain">
                <?php else: ?>
                    <span class="serif text-[17px]" style="color:#012047;"><?php echo htmlspecialchars(substr($schoolAbbr, 0, 4)); ?></span>
                <?php endif; ?>
            </div>

            <div class="flex-1 text-center min-w-0">
                <div class="serif text-[23px] leading-tight" style="color:#012047; letter-spacing:0.02em;">
                    <?php echo htmlspecialchars(strtoupper($schoolName)); ?>
                </div>
                <div class="text-[12px] mt-0.5" style="color:#3a4250; letter-spacing:0.03em;">
                    <?php
                        $subLine = array_filter([
                            trim((string) $schoolAddr),
                            $schoolPhone !== '' ? 'Tel: ' . $schoolPhone : '',
                            $schoolEmail,
                        ]);
                        echo htmlspecialchars(implode(' · ', $subLine));
                    ?>
                </div>
                <div class="inline-block mt-2 px-4 py-1 rounded-[3px] text-[12.5px] font-semibold tracking-[0.08em]"
                     style="background:#012047; color:#fff;">TERMINAL REPORT CARD</div>
            </div>

            <div class="w-16 shrink-0"></div>
        </div>

        <div class="text-center text-[10.5px] italic mt-2" style="color:#9aa3b0;">
            Motto: <?php echo htmlspecialchars($schoolMotto); ?>
        </div>

        <!-- ===================== IDENTITY PANELS ===================== -->
        <div class="flex flex-col sm:flex-row gap-4 mt-3.5">
            <div class="flex-1" style="border:1px solid #c4cdd8;">
                <div class="flex" style="border-bottom:1px solid #dbe0e7;">
                    <div class="w-[140px] shrink-0 px-3 py-[7px] text-[11px]" style="background:#f4f5f8; color:#5a6678; border-right:1px solid #dbe0e7;">Name</div>
                    <div class="px-3 py-[7px] text-[12px] font-semibold" style="color:#012047;"><?php echo htmlspecialchars($studentName !== '' ? $studentName : '—'); ?></div>
                </div>
                <div class="flex" style="border-bottom:1px solid #dbe0e7;">
                    <div class="w-[140px] shrink-0 px-3 py-[7px] text-[11px]" style="background:#f4f5f8; color:#5a6678; border-right:1px solid #dbe0e7;">Admission No.</div>
                    <div class="px-3 py-[7px] text-[12px] font-semibold" style="color:#012047;"><?php echo htmlspecialchars((string) $admissionNo); ?></div>
                </div>
                <div class="flex">
                    <div class="w-[140px] shrink-0 px-3 py-[7px] text-[11px]" style="background:#f4f5f8; color:#5a6678; border-right:1px solid #dbe0e7;">Class</div>
                    <div class="px-3 py-[7px] text-[12px] font-semibold" style="color:#012047;"><?php echo htmlspecialchars($classLabel !== '' ? $classLabel : '—'); ?></div>
                </div>
            </div>

            <div class="flex-1" style="border:1px solid #c4cdd8;">
                <div class="flex" style="border-bottom:1px solid #dbe0e7;">
                    <div class="w-[120px] shrink-0 px-3 py-[7px] text-[11px]" style="background:#f4f5f8; color:#5a6678; border-right:1px solid #dbe0e7;">Term</div>
                    <div class="px-3 py-[7px] text-[12px] font-semibold" style="color:#012047;"><?php echo htmlspecialchars((string) $term); ?></div>
                </div>
                <div class="flex" style="border-bottom:1px solid #dbe0e7;">
                    <div class="w-[120px] shrink-0 px-3 py-[7px] text-[11px]" style="background:#f4f5f8; color:#5a6678; border-right:1px solid #dbe0e7;">Session</div>
                    <div class="px-3 py-[7px] text-[12px] font-semibold" style="color:#012047;"><?php echo htmlspecialchars((string) $sess); ?></div>
                </div>
                <div class="flex">
                    <div class="w-[120px] shrink-0 px-3 py-[7px] text-[11px]" style="background:#f4f5f8; color:#5a6678; border-right:1px solid #dbe0e7;">Age / Gender</div>
                    <div class="px-3 py-[7px] text-[12px] font-semibold" style="color:#012047;">
                        <?php echo $studentAge !== '' ? htmlspecialchars($studentAge) . ' · ' : ''; ?><?php echo htmlspecialchars((string) ($student->gender ?? '') !== '' ? (string) $student->gender : '—'); ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- ===================== RESULTS TABLE ===================== -->
        <div class="mt-4 px-3 py-1.5 text-[12px] font-semibold"
             style="color:#012047; background:#f4f5f8; border-left:3px solid #FDC801;">
            <?php echo htmlspecialchars($term); ?> — Subject Performance
        </div>

        <table class="w-full mt-1.5" style="border-collapse:collapse; font-size:11.5px;">
            <thead>
                <tr style="background:#012047; color:#fff;">
                    <th style="border:1px solid #012047; padding:6px 8px; text-align:left; font-weight:600;">Subject</th>
                    <th style="border:1px solid #012047; padding:6px; width:48px; font-weight:600;">Test</th>
                    <th style="border:1px solid #012047; padding:6px; width:48px; font-weight:600;">Exam</th>
                    <?php if ($priorTerms): ?>
                        <th style="border:1px solid #012047; padding:6px; width:64px; font-weight:600; white-space:nowrap;">Term</th>
                        <?php foreach ($priorTerms as $pt): ?>
                            <th style="border:1px solid #012047; padding:6px; width:56px; font-weight:600;">
                                <?php echo htmlspecialchars(explode(' ', $pt)[0]); ?>
                            </th>
                        <?php endforeach; ?>
                        <th style="border:1px solid #012047; padding:6px; width:76px; font-weight:600;">Cumul.</th>
                    <?php else: ?>
                        <th style="border:1px solid #012047; padding:6px; width:56px; font-weight:600;">Total</th>
                    <?php endif; ?>
                    <th style="border:1px solid #012047; padding:6px; width:48px; font-weight:600;">Grade</th>
                    <th style="border:1px solid #012047; padding:6px 8px; text-align:left; font-weight:600;">Remarks</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($results)): ?>
                    <tr>
                        <td colspan="<?php echo 4 + count($priorTerms) + ($priorTerms ? 3 : 1); ?>"
                            style="border:1px solid #c4cdd8; padding:18px 8px; text-align:center; color:#9aa3b0;">
                            No approved results recorded for <?php echo htmlspecialchars($term); ?>.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php
                        $fmtNum = static fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.') ?: '0';
                        $cumTotal     = 0.0;
                        $cumTerm      = 0.0;
                        $cumPriorCol  = array_fill_keys($priorTerms, 0.0);
                    ?>
                    <?php foreach ($results as $r):
                        $subjId = (int) $r->subject_id;
                        $testSum = $sumCa($r);
                        $examVal = AssessmentScheme::sumExams($r);
                        $termTot = (float) ($r->total_score ?? 0);
                        $prev    = $priorTotal($subjId);
                        $cumu    = $cumulative($subjId, $termTot);

                        $cumTerm  += $termTot;
                        $cumTotal += $cumu;
                        foreach ($priorTerms as $pt) {
                            $cumPriorCol[$pt] += (float) ($history[$subjId][$pt] ?? 0);
                        }
                    ?>
                    <tr>
                        <td style="border:1px solid #c4cdd8; padding:6px 8px; font-weight:600; color:#012047;">
                            <?php echo htmlspecialchars($r->subject_name); ?>
                        </td>
                        <td style="border:1px solid #c4cdd8; padding:6px; text-align:center;"><?php echo htmlspecialchars($fmtNum($testSum)); ?></td>
                        <td style="border:1px solid #c4cdd8; padding:6px; text-align:center;"><?php echo htmlspecialchars($fmtNum($examVal)); ?></td>
                        <?php if ($priorTerms): ?>
                            <td style="border:1px solid #c4cdd8; padding:6px; text-align:center; font-weight:700; color:#012047;">
                                <?php echo number_format($termTot, 1); ?>
                            </td>
                            <?php foreach ($priorTerms as $pt): ?>
                                <td style="border:1px solid #c4cdd8; padding:6px; text-align:center; color:#5a6678;">
                                    <?php echo number_format((float) ($history[$subjId][$pt] ?? 0), 1); ?>
                                </td>
                            <?php endforeach; ?>
                            <td style="border:1px solid #c4cdd8; padding:6px; text-align:center; font-weight:700; color:#006808;">
                                <?php echo number_format($cumu, 1); ?>
                            </td>
                        <?php else: ?>
                            <td style="border:1px solid #c4cdd8; padding:6px; text-align:center; font-weight:700; color:#012047;">
                                <?php echo number_format($termTot, 1); ?>
                            </td>
                        <?php endif; ?>
                        <td style="border:1px solid #c4cdd8; padding:6px; text-align:center; font-weight:700; color:#012047;">
                            <?php echo htmlspecialchars($r->grade ?? '—'); ?>
                        </td>
                        <td style="border:1px solid #c4cdd8; padding:6px 8px;">
                            <?php echo htmlspecialchars($r->remarks ?? $r->remark ?? '—'); ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <tr style="background:#f4f5f8;">
                        <td style="border:1px solid #c4cdd8; padding:6px 8px; text-align:right; font-weight:600; color:#012047;">
                            <?php echo count($results); ?> subject<?php echo count($results) === 1 ? '' : 's'; ?>
                        </td>
                        <td colspan="<?php echo $priorTerms ? 2 : 1; ?>" style="border:1px solid #c4cdd8; padding:6px 8px; text-align:right; font-weight:600; color:#012047;"></td>
                        <?php if ($priorTerms): ?>
                            <td style="border:1px solid #c4cdd8; padding:6px; text-align:center; font-weight:700; color:#012047;">
                                <?php echo number_format($cumTerm, 1); ?>
                            </td>
                            <?php foreach ($priorTerms as $pt): ?>
                                <td style="border:1px solid #c4cdd8; padding:6px; text-align:center; font-weight:700; color:#5a6678;">
                                    <?php
                                        /* Prior-term column total: the mean of the same column across subjects. */
                                        $colVals = [];
                                        foreach ($results as $rr) {
                                            $colVals[] = (float) ($history[(int) $rr->subject_id][$pt] ?? 0);
                                        }
                                        echo number_format($colVals ? array_sum($colVals) / count($colVals) : 0, 1);
                                    ?>
                                </td>
                            <?php endforeach; ?>
                            <td style="border:1px solid #c4cdd8; padding:6px; text-align:center; font-weight:700; color:#006808;">
                                <?php echo number_format(count($results) > 0 ? $cumTotal / count($results) : 0, 1); ?>
                            </td>
                        <?php else: ?>
                            <td style="border:1px solid #c4cdd8; padding:6px; text-align:center; font-weight:700; color:#012047;">
                                <?php echo number_format($cumTerm, 1); ?>
                            </td>
                        <?php endif; ?>
                        <td colspan="2" style="border:1px solid #c4cdd8; padding:6px; text-align:center; font-weight:700; color:#012047;">
                            Average <?php echo number_format($average, 1); ?>%
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- ===================== ATTENDANCE ===================== -->
        <div class="mt-4 px-3 py-1.5 text-[12px] font-semibold"
             style="color:#012047; background:#f4f5f8; border-left:3px solid #FDC801;">
            Attendance Record
        </div>
        <table class="w-full mt-1.5" style="border-collapse:collapse; font-size:11.5px;">
            <tr>
                <td style="border:1px solid #c4cdd8; padding:6px 8px; background:#f4f5f8; color:#5a6678;">Times school opened</td>
                <td style="border:1px solid #c4cdd8; padding:6px 8px; text-align:center; font-weight:600; color:#012047;"><?php echo $openedSchool; ?></td>
                <td style="border:1px solid #c4cdd8; padding:6px 8px; background:#f4f5f8; color:#5a6678;">Times present</td>
                <td style="border:1px solid #c4cdd8; padding:6px 8px; text-align:center; font-weight:600; color:#006808;"><?php echo $daysPresent; ?></td>
                <td style="border:1px solid #c4cdd8; padding:6px 8px; background:#f4f5f8; color:#5a6678;">Times absent</td>
                <td style="border:1px solid #c4cdd8; padding:6px 8px; text-align:center; font-weight:600; color:<?php echo $daysAbsent > 0 ? '#dc2626' : '#012047'; ?>;"><?php echo $daysAbsent; ?></td>
            </tr>
        </table>

        <!-- ===================== AFFECTIVE + PSYCHOMOTOR ===================== -->
        <?php if ($hasTraits): ?>
        <div class="flex flex-col sm:flex-row gap-4 mt-3">
            <div class="flex-1">
                <div class="px-3 py-1.5 text-[11.5px] font-semibold"
                     style="color:#012047; background:#f4f5f8; border-left:3px solid #FDC801;">Affective Domain</div>
                <table class="w-full" style="border-collapse:collapse; font-size:11px;">
                    <?php foreach ($affectiveTraits as $key => $label): ?>
                        <tr>
                            <td style="border:1px solid #c4cdd8; padding:4px 8px;"><?php echo htmlspecialchars($label); ?></td>
                            <td style="border:1px solid #c4cdd8; padding:4px 8px; text-align:center; width:90px; font-weight:600; color:#012047;">
                                <?php echo htmlspecialchars($traitWord((int) ($report->$key ?? 0))); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
            <div class="flex-1">
                <div class="px-3 py-1.5 text-[11.5px] font-semibold"
                     style="color:#012047; background:#f4f5f8; border-left:3px solid #FDC801;">Psychomotor Domain</div>
                <table class="w-full" style="border-collapse:collapse; font-size:11px;">
                    <?php foreach ($psychomotorTraits as $key => $label): ?>
                        <tr>
                            <td style="border:1px solid #c4cdd8; padding:4px 8px;"><?php echo htmlspecialchars($label); ?></td>
                            <td style="border:1px solid #c4cdd8; padding:4px 8px; text-align:center; width:90px; font-weight:600; color:#012047;">
                                <?php echo htmlspecialchars($traitWord((int) ($report->$key ?? 0))); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- ===================== SUMMARY TILES ===================== -->
        <div class="mt-4 flex flex-wrap gap-3.5">
            <div class="flex-1 min-w-[120px] text-center rounded-[6px] px-3.5 py-3" style="border:1px solid #c4cdd8;">
                <div class="text-[10.5px] uppercase tracking-[0.05em] mb-1.5" style="color:#9aa3b0;">Subjects</div>
                <div class="serif text-[20px]" style="color:#012047;"><?php echo count($results); ?></div>
            </div>
            <div class="flex-1 min-w-[120px] text-center rounded-[6px] px-3.5 py-3" style="border:1px solid #c4cdd8;">
                <div class="text-[10.5px] uppercase tracking-[0.05em] mb-1.5" style="color:#9aa3b0;">Average</div>
                <div class="serif text-[20px]" style="color:#012047;"><?php echo number_format($average, 1); ?>%</div>
            </div>
            <div class="flex-1 min-w-[120px] text-center rounded-[6px] px-3.5 py-3" style="border:1px solid #012047; background:#012047;">
                <div class="text-[10.5px] uppercase tracking-[0.05em] mb-1.5" style="color:rgba(255,255,255,0.6);">Class of Result</div>
                <div class="serif text-[18px]" style="color:#FDC801;"><?php echo htmlspecialchars($band); ?></div>
            </div>
            <div class="flex-1 min-w-[120px] text-center rounded-[6px] px-3.5 py-3" style="border:1px solid #c4cdd8;">
                <div class="text-[10.5px] uppercase tracking-[0.05em] mb-1.5" style="color:#9aa3b0;">Position</div>
                <div class="serif text-[18px]" style="color:#006808;">
                    <?php echo $position !== null ? $position . ($classSize ? ' / ' . $classSize : '') : '—'; ?>
                </div>
            </div>
        </div>

        <!-- ===================== REMARKS ===================== -->
        <div class="mt-3 rounded-[6px] px-3.5 py-3" style="border:1px solid #c4cdd8;">
            <div class="text-[10.5px] uppercase tracking-[0.05em] mb-1" style="color:#9aa3b0;">Class Teacher's Remark</div>
            <div class="text-[12px]" style="color:#3a4250;"><?php echo htmlspecialchars($remarkText); ?></div>
            <?php if (!empty($report->principal_comment)): ?>
                <div class="text-[10.5px] uppercase tracking-[0.05em] mt-2.5 mb-1" style="color:#9aa3b0;">Principal's Remark</div>
                <div class="text-[12px]" style="color:#3a4250;"><?php echo htmlspecialchars((string) $report->principal_comment); ?></div>
            <?php endif; ?>
        </div>

        <!-- ===================== PROMOTION ===================== -->
        <div class="mt-3 flex flex-wrap gap-3.5">
            <div class="flex-1 min-w-[160px] rounded-[6px] px-3.5 py-2.5" style="border:1px solid #c4cdd8;">
                <div class="text-[10.5px] uppercase tracking-[0.05em] mb-0.5" style="color:#9aa3b0;">Promoted To</div>
                <div class="text-[12.5px] font-semibold" style="color:<?php echo $isPromotionDone ? '#006808' : '#9aa3b0'; ?>;">
                    <?php echo htmlspecialchars($isPromotionDone && $promotionLabel !== '' ? $promotionLabel : 'To be announced'); ?>
                </div>
            </div>
            <div class="flex-1 min-w-[160px] rounded-[6px] px-3.5 py-2.5" style="border:1px solid #c4cdd8;">
                <div class="text-[10.5px] uppercase tracking-[0.05em] mb-0.5" style="color:#9aa3b0;">Next Term Begins</div>
                <div class="text-[12.5px] font-semibold" style="color:#012047;">
                    <?php
                        $ntb = trim((string) getSetting('next_term_begins', ''));
                        echo htmlspecialchars($ntb !== '' ? $ntb : 'To be announced');
                    ?>
                </div>
            </div>
            <div class="flex-1 min-w-[160px] rounded-[6px] px-3.5 py-2.5" style="border:1px solid #c4cdd8;">
                <div class="text-[10.5px] uppercase tracking-[0.05em] mb-0.5" style="color:#9aa3b0;">Attendance</div>
                <div class="text-[12.5px] font-semibold" style="color:#012047;">
                    <?php echo $daysPresent; ?> / <?php echo $daysSchool; ?>
                    <span style="color:#9aa3b0; font-weight:400;">(<?php echo number_format($attPercent, 1); ?>%)</span>
                </div>
            </div>
        </div>

        <!-- ===================== GRADING KEY ===================== -->
        <div class="mt-2.5 text-[10.5px] leading-relaxed" style="color:#8a93a3;">
            Grading:
            <?php
                $scaleRows = $db->pdo()->query("SELECT grade, min_score, max_score FROM grading_system ORDER BY min_score DESC")->fetchAll(PDO::FETCH_OBJ);
                if ($scaleRows) {
                    $parts = [];
                    foreach ($scaleRows as $g) {
                        $parts[] = $g->grade . ' = ' . rtrim(rtrim(number_format((float) $g->min_score, 2, '.', ''), '0'), '.')
                                 . '–' . rtrim(rtrim(number_format((float) $g->max_score, 2, '.', ''), '0'), '.');
                    }
                    echo htmlspecialchars(implode(' · ', $parts));
                } else {
                    echo 'A = 70–100 · B = 60–69 · C = 50–59 · D = 45–49 · E = 40–44 · F = 0–39';
                }
            ?>
            · Total = Tests + Exam · Average = mean of subject totals<?php if ($priorTerms): ?>
            · Cumulative = running mean of the terms sat so far (still out of 100)<?php endif; ?>.
        </div>

        <!-- Fills the remaining page height so the signatures sit at the foot of the A4 sheet -->
        <div class="sheet-spacer" style="flex:1 1 auto;min-height:8mm;"></div>

        <!-- ===================== SIGNATURES ===================== -->
        <div class="flex flex-wrap items-end justify-between gap-6 mt-8">
            <div class="text-center">
                <div class="w-[120px] h-[56px] rounded-[6px] flex items-center justify-center text-[10px]"
                     style="border:1.5px dashed #c4cdd8; color:#c4cdd8;">OFFICIAL SEAL</div>
            </div>

            <div class="text-center">
                <?php if ($sigPrincipal['sig_url'] !== ''): ?>
                    <img src="<?php echo htmlspecialchars($sigPrincipal['sig_url']); ?>" alt="" style="height:40px;object-fit:contain;margin:0 auto 2px;">
                <?php else: ?>
                    <div style="height:40px;"></div>
                <?php endif; ?>
                <div class="pt-1.5 text-[11px]" style="border-top:1px solid #012047; color:#5a6678; min-width:190px;">
                    <?php echo htmlspecialchars($sigPrincipal['name'] !== '' ? $sigPrincipal['name'] : 'Principal'); ?> / Date
                </div>
            </div>

            <div class="text-center">
                <?php if ($sigRegistrar['sig_url'] !== ''): ?>
                    <img src="<?php echo htmlspecialchars($sigRegistrar['sig_url']); ?>" alt="" style="height:40px;object-fit:contain;margin:0 auto 2px;">
                <?php else: ?>
                    <div style="height:40px;"></div>
                <?php endif; ?>
                <div class="pt-1.5 text-[11px]" style="border-top:1px solid #012047; color:#5a6678; min-width:190px;">
                    <?php echo htmlspecialchars($sigRegistrar['name'] !== '' ? $sigRegistrar['name'] : 'Registrar'); ?> / Date
                </div>
            </div>
        </div>

        <!-- ===================== FOOTER ===================== -->
        <div class="mt-5.5 pt-2 text-[10px] text-center" style="border-top:1px solid #dbe0e7; color:#9aa3b0;">
            Computer-generated report · Not valid without the official seal of the school ·
            <?php echo htmlspecialchars($schoolName); ?> ·
            Verification: <strong><?php echo htmlspecialchars($stampId); ?></strong>
        </div>

    </div>

    <script src="/assets/js/actions.js"></script>
</body>
</html>
