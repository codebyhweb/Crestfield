<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Assessment.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

// Canonical path: /manage/results/view/{class uuid}  (alias: /manage/results/show/{uuid})
adminRouteCanonicalize('show.php');
$classUuid = adminRouteIdentifier('show.php');
if ($classUuid === '') {
    // Fall back to the trailing segment when reached via the /results/view/ alias.
    $segments = adminRouteSegments();
    $last = end($segments);
    if ($last !== false && ctype_alnum((string) $last) && strlen((string) $last) >= 16) {
        $classUuid = urldecode((string) $last);
    }
}
if ($classUuid === '') {
    redirect('/manage/results', 'Select a class.', 'error');
}

$db = new Database();

// Fetch Class Info
$db->query("SELECT * FROM classes WHERE uuid = :uuid LIMIT 1");
$db->bind(':uuid', $classUuid);
$class = $db->single();

if (!$class) {
    redirect('/manage/results', 'Class record not found.', 'error');
}
$classId = (int) $class->id;

// Fetch Result Summary for this class
$db->query("SELECT 
            (SELECT COUNT(*) FROM results WHERE class_id = :cid) as total_entries,
            (SELECT is_published FROM results WHERE class_id = :cid LIMIT 1) as published_status,
            (SELECT is_locked FROM results WHERE class_id = :cid LIMIT 1) as locked_status,
            (SELECT COUNT(DISTINCT student_id) FROM results WHERE class_id = :cid) as students_graded,
            (SELECT COUNT(*) FROM student_academic sa WHERE sa.class_id = :cid OR (sa.current_class = :cname AND (sa.arm = :arm OR :arm = ''))) as total_enrolled");
$db->bind(':cid', $classId);
$db->bind(':cname', $class->class_name);
$db->bind(':arm', $class->arm ?? '');
$summary = $db->single();

$isPublished = (bool)($summary->published_status ?? 0);
$isLocked = (bool)($summary->locked_status ?? 0);
$totalEntries = (int)($summary->total_entries ?? 0);
$studentsGraded = (int)($summary->students_graded ?? 0);
$totalEnrolled = (int)($summary->total_enrolled ?? 0);

$className = trim($class->class_name . ' ' . ($class->arm ?? ''));

/* -------------------------------------------------------------------------
 * Administrative directives (compute / publish / unpublish / lock / unlock)
 * Handled here so the operator stays on the class hub instead of being
 * bounced back to the master list.
 * ---------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && isset($_GET['action'])) {
    $action      = $_GET['action'];
    $hubUrl      = adminManageUrl('results/view', $class->uuid);
    $term        = activeTerm();
    $session     = activeSession();

    try {
        if ($action === 'compute') {
            // Nigerian standard: the term average is the MEAN of the subject
            // totals on the class's own ceiling (normally 100), never
            // sum/(subjects*100). Only APPROVED marks count, matching every
            // portal page that displays the result.
            $scheme     = AssessmentScheme::forClass($class, $db);
            $subjectMax = AssessmentScheme::subjectMax($scheme);

            $db->query("SELECT s.id
                        FROM students s
                        JOIN student_academic sa ON s.id = sa.student_id
                        WHERE sa.class_id = :cid
                           OR (sa.current_class = :cname AND (sa.arm = :arm OR :arm = ''))");
            $db->bind(':cid', $classId);
            $db->bind(':cname', $class->class_name);
            $db->bind(':arm', $class->arm ?? '');
            $students = $db->resultSet() ?: [];

            foreach ($students as $st) {
                $db->query("SELECT total_score
                            FROM results
                            WHERE student_id = :sid AND class_id = :cid AND term = :term
                              AND session = :session AND status = 'Approved'");
                $db->bind(':sid', $st->id);
                $db->bind(':cid', $classId);
                $db->bind(':term', $term);
                $db->bind(':session', $session);
                $rows = $db->resultSet() ?: [];

                $total    = 0.0;
                foreach ($rows as $r) { $total += (float) $r->total_score; }
                $subjects = count($rows);
                $avg      = AssessmentScheme::average($rows, $subjectMax);

                // student_reports has no unique key on (student, class, term,
                // session), so ON DUPLICATE KEY is unreliable — do an explicit
                // upsert instead.
                $db->query("SELECT id FROM student_reports
                            WHERE student_id = :sid AND class_id = :cid AND term = :term AND session = :session
                            LIMIT 1");
                $db->bind(':sid', $st->id);
                $db->bind(':cid', $classId);
                $db->bind(':term', $term);
                $db->bind(':session', $session);
                $existing = $db->single();

                if ($existing) {
                    $db->query("UPDATE student_reports
                                   SET total_score = :total, average_score = :avg, total_subjects = :sub
                                 WHERE id = :id");
                    $db->bind(':id', $existing->id);
                } else {
                    // `student_reports` has NO `uuid` column in the live schema;
                    // naming one threw "Unknown column 'uuid'" and the compute
                    // silently wrote nothing. Build the list from the real table.
                    $haveCols = dbTableColumns('student_reports');
                    $cols = ['student_id', 'class_id', 'term', 'session'];
                    $vals = [':sid', ':cid', ':term', ':session'];
                    $opt  = ['total_score' => ':total', 'average_score' => ':avg', 'total_subjects' => ':sub'];
                    foreach ($opt as $col => $ph) {
                        if (in_array($col, $haveCols, true)) { $cols[] = $col; $vals[] = $ph; }
                    }
                    if (in_array('uuid', $haveCols, true)) {
                        array_unshift($cols, 'uuid');
                        array_unshift($vals, ':uuid');
                        $db->bind(':uuid', bin2hex(random_bytes(18)));
                    }
                    $db->query("INSERT INTO student_reports (" . implode(', ', $cols) . ")
                                VALUES (" . implode(', ', $vals) . ")");
                    $db->bind(':sid', $st->id);
                    $db->bind(':cid', $classId);
                    $db->bind(':term', $term);
                    $db->bind(':session', $session);
                }
                $db->bind(':total', $total);
                $db->bind(':avg', $avg);
                $db->bind(':sub', $subjects);
                $db->execute();
            }

            // 2. Rank the cohort.
            $db->query("SELECT student_id, average_score
                        FROM student_reports
                        WHERE class_id = :cid AND term = :term AND session = :session
                        ORDER BY average_score DESC");
            $db->bind(':cid', $classId);
            $db->bind(':term', $term);
            $db->bind(':session', $session);
            $ranked = $db->resultSet() ?: [];
            $averages = array_map(fn($r) => (float) $r->average_score, $ranked);

            foreach ($ranked as $row) {
                $pos = function_exists('calculatePosition')
                    ? calculatePosition($row->average_score, $averages)
                    : '1st';
                $db->query("UPDATE student_reports SET class_position = :pos
                            WHERE student_id = :sid AND class_id = :cid AND term = :term AND session = :session");
                $db->bind(':pos', $pos);
                $db->bind(':sid', $row->student_id);
                $db->bind(':cid', $classId);
                $db->bind(':term', $term);
                $db->bind(':session', $session);
                $db->execute();
            }

            logActivity('admin', $_SESSION['admin_id'] ?? 0, "Computed terminal rankings for {$className}");
            setFlashAndReload("Rankings and averages computed for {$className}.", 'success', $hubUrl);
        }

        if (in_array($action, ['publish', 'unpublish', 'lock', 'unlock'], true)) {
            /*
             * `publish`/`unpublish` move TWO flags.
             *
             * Student and parent pages read `status = 'Approved'`; teachers save
             * rows as 'Submitted'. Setting only `is_published` published nothing
             * that families could actually see.
             */
            if ($action === 'publish') {
                $db->query("UPDATE results
                               SET is_published = 1, status = 'Approved'
                             WHERE class_id = :cid AND COALESCE(total_score, 0) > 0");
            } elseif ($action === 'unpublish') {
                $db->query("UPDATE results
                               SET is_published = 0,
                                   status = CASE WHEN status = 'Approved' THEN 'Submitted' ELSE status END
                             WHERE class_id = :cid");
            } else {
                $db->query("UPDATE results SET is_locked = :val WHERE class_id = :cid");
                $db->bind(':val', $action === 'lock' ? 1 : 0);
            }
            $db->bind(':cid', $classId);
            $db->execute();

            $messages = [
                'publish'   => ["Results for {$className} published to student and parent portals.", 'success'],
                'unpublish' => ["Results for {$className} withdrawn from the portals.", 'info'],
                'lock'      => ["Mark sheet for {$className} locked against educator edits.", 'success'],
                'unlock'    => ["Mark sheet for {$className} unlocked for amendments.", 'info'],
            ];
            [$msg, $type] = $messages[$action];

            logActivity('admin', $_SESSION['admin_id'] ?? 0, $msg);
            setFlashAndReload($msg, $type, $hubUrl);
        }
    } catch (Throwable $e) {
        error_log('results hub action failed: ' . $e->getMessage());
        setFlashAndReload('That directive could not be completed. Please try again.', 'error', $hubUrl);
    }
}

render_header($className . " Results");
?>

<!-- Page Header with Gold Bar Accent -->
<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                <?php echo htmlspecialchars($className); ?> &mdash; Management Hub
            </h2>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">Centralized class scores, grades and reports.</p>
        </div>
    </div>
    <div class="flex items-center gap-2">
        <a href="<?php echo adminManageUrl('results/print-cards', $class->uuid); ?>" target="_blank" rel="noopener"
           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm no-underline">
            <i class="fas fa-print text-[#FDC801]"></i> Print All Cards
        </a>
        <a href="/manage/results" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm no-underline">
            <i class="fas fa-arrow-left text-xs"></i> All Classes
        </a>
    </div>
</div>

<!-- Stat Cards -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="stat-card">
        <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-file-signature"></i></div>
        <div>
            <div class="stat-number" style="color:var(--brand-blue);"><?php echo $totalEntries; ?></div>
            <div class="stat-label">Marks Recorded</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-green-50 text-green-700"><i class="fas fa-user-graduate"></i></div>
        <div>
            <div class="stat-number" style="color:#006808;"><?php echo $studentsGraded; ?> / <?php echo $totalEnrolled; ?></div>
            <div class="stat-label">Graded Students</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-purple-50 text-purple-700"><i class="fas fa-globe"></i></div>
        <div>
            <div class="stat-number" style="font-size:1.15rem;">
                <span class="pill <?php echo $isPublished ? 'pill-green' : 'pill-amber'; ?>">
                    <?php echo $isPublished ? 'Published' : 'Draft'; ?>
                </span>
            </div>
            <div class="stat-label">Portal Visibility</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-amber-50 text-amber-700"><i class="fas fa-lock"></i></div>
        <div>
            <div class="stat-number" style="font-size:1.15rem;">
                <span class="pill <?php echo $isLocked ? 'pill-danger' : 'pill-success'; ?>">
                    <?php echo $isLocked ? 'Locked' : 'Open for Edits'; ?>
                </span>
            </div>
            <div class="stat-label">Lock Status</div>
        </div>
    </div>
</div>

<!-- Main Modules & Actions -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
    <!-- Left Column: Workspaces (8 cols) -->
    <div class="lg:col-span-8 space-y-4">
        <!-- Master Scoresheet Card -->
        <div class="card p-5 bg-white border border-[#E6E8EC] rounded-2xl shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-4">
                <div class="w-12 h-12 rounded-xl bg-blue-50 text-brand-blue flex items-center justify-center shrink-0">
                    <i class="fas fa-table text-lg"></i>
                </div>
                <div>
                    <h3 class="font-bold text-base text-brand-blue m-0">Master Scoresheet</h3>
                    <p class="text-xs text-slate-500 m-0 mt-0.5">Audit marks across all registered subjects and execute mass corrections.</p>
                </div>
            </div>
            <a href="<?php echo adminManageUrl('results/view-class', $class->uuid); ?>" 
               class="inline-flex items-center gap-1.5 px-4 py-2 bg-brand-blue hover:bg-[#022c61] text-white rounded-xl text-xs font-bold transition-all shadow-sm shrink-0">
                <span>Open Scoresheet</span>
                <i class="fas fa-arrow-right text-[10px] text-[#FDC801]"></i>
            </a>
        </div>

        <!-- Report Cards -->
        <div class="card p-5 bg-white border border-[#E6E8EC] rounded-2xl shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-4">
                <div class="w-12 h-12 rounded-xl bg-amber-50 text-amber-700 flex items-center justify-center shrink-0">
                    <i class="fas fa-id-card text-lg"></i>
                </div>
                <div>
                    <h3 class="font-bold text-base text-brand-blue m-0">Report Cards</h3>
                    <p class="text-xs text-slate-500 m-0 mt-0.5">Generate, review, and print report cards for students.</p>
                </div>
            </div>
            <a href="<?php echo adminManageUrl('results/class-reports', $class->uuid); ?>" 
               class="inline-flex items-center gap-1.5 px-4 py-2 bg-white hover:bg-slate-50 border border-[#E6E8EC] text-slate-700 rounded-xl text-xs font-bold transition-all shadow-sm shrink-0">
                <span>View Reports</span>
                <i class="fas fa-chevron-right text-[10px] text-slate-400"></i>
            </a>
        </div>

        <!-- Behavioral Domains & Comments -->
        <div class="card p-5 bg-white border border-[#E6E8EC] rounded-2xl shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-4">
                <div class="w-12 h-12 rounded-xl bg-purple-50 text-purple-700 flex items-center justify-center shrink-0">
                    <i class="fas fa-award text-lg"></i>
                </div>
                <div>
                    <h3 class="font-bold text-base text-brand-blue m-0">Affective &amp; Psychomotor Domains</h3>
                    <p class="text-xs text-slate-500 m-0 mt-0.5">Rate student personal conduct, neatness, leadership, and enter teacher/principal remarks.</p>
                </div>
            </div>
            <a href="<?php echo adminManageUrl('results/domains', $class->uuid); ?>" 
               class="inline-flex items-center gap-1.5 px-4 py-2 bg-white hover:bg-slate-50 border border-[#E6E8EC] text-slate-700 rounded-xl text-xs font-bold transition-all shadow-sm shrink-0">
                <span>Manage Traits</span>
                <i class="fas fa-chevron-right text-[10px] text-slate-400"></i>
            </a>
        </div>

        <!-- Assessment Architecture Settings -->
        <div class="card p-5 bg-white border border-[#E6E8EC] rounded-2xl shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-4">
                <div class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center shrink-0">
                    <i class="fas fa-sliders-h text-lg"></i>
                </div>
                <div>
                    <h3 class="font-bold text-base text-brand-blue m-0">Assessment Structure</h3>
                    <?php
                    $shownScheme = AssessmentScheme::forClass($class, $db);
                    $shownTotal  = AssessmentScheme::total($shownScheme);
                    ?>
                    <p class="text-xs text-slate-500 m-0 mt-0.5">
                        <strong><?php echo (int) $shownScheme['test_count']; ?></strong> test<?php echo (int) $shownScheme['test_count'] === 1 ? '' : 's'; ?>
                        &middot; <strong><?php echo (int) $shownScheme['exam_count']; ?></strong> exam<?php echo (int) $shownScheme['exam_count'] === 1 ? '' : 's'; ?>
                        &middot; total <strong><?php echo rtrim(rtrim(number_format($shownTotal, 2, '.', ''), '0'), '.'); ?></strong>
                        &middot; pass <strong><?php echo rtrim(rtrim(number_format((float) $shownScheme['pass_mark'], 2, '.', ''), '0'), '.'); ?></strong>
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <a href="/manage/results/assessment-structure"
                   class="inline-flex items-center gap-1.5 px-4 py-2 text-white rounded-xl text-xs font-bold transition-all shadow-sm no-underline"
                   style="background:var(--brand-blue);">
                    <span>Edit Structure</span>
                    <i class="fas fa-chevron-right text-[10px]"></i>
                </a>
                <a href="<?php echo adminManageUrl('results/view-class', $class->uuid); ?>"
                   class="inline-flex items-center gap-1.5 px-4 py-2 bg-white hover:bg-slate-50 border border-[#E6E8EC] text-slate-700 rounded-xl text-xs font-bold transition-all shadow-sm no-underline">
                    <span>Scoresheet</span>
                </a>
            </div>
        </div>
    </div>

    <!-- Right Column: Administrative Directives (4 cols) -->
    <div class="lg:col-span-4 space-y-4">
        <div class="card p-5 bg-white border border-[#E6E8EC] rounded-2xl shadow-sm">
            <h4 class="font-serif text-sm font-bold text-brand-blue pb-3 mb-4 border-b border-[#E6E8EC] flex items-center gap-2">
                <i class="fas fa-bolt text-[#FDC801]"></i>
                <span>Administrative Directives</span>
            </h4>

            <div class="space-y-3">
                <a href="/manage/results/view/<?php echo urlencode($class->uuid); ?>?action=compute" 
                   onclick="return confirm('Compute averages, rankings, and positions for all enrolled students in <?php echo htmlspecialchars($className); ?>?');"
                   class="w-full inline-flex items-center justify-center gap-2 py-2.5 px-4 bg-emerald-700 hover:bg-emerald-800 text-white rounded-xl text-xs font-bold transition-all shadow-sm no-underline">
                    <i class="fas fa-calculator text-white"></i>
                    <span>Recalculate Positions</span>
                </a>

                <?php if (!$isPublished): ?>
                    <a href="/manage/results/view/<?php echo urlencode($class->uuid); ?>?action=publish" 
                       onclick="return confirm('Publish all recorded marks to parent and student portals?');"
                       class="w-full inline-flex items-center justify-center gap-2 py-2.5 px-4 bg-brand-blue hover:bg-[#022c61] text-white rounded-xl text-xs font-bold transition-all shadow-sm no-underline">
                        <i class="fas fa-globe text-[#FDC801]"></i>
                        <span>Publish to Portals</span>
                    </a>
                <?php else: ?>
                    <a href="/manage/results/view/<?php echo urlencode($class->uuid); ?>?action=unpublish" 
                       onclick="return confirm('Unpublish and restrict portal visibility?');"
                       class="w-full inline-flex items-center justify-center gap-2 py-2.5 px-4 bg-amber-500 hover:bg-amber-600 text-white rounded-xl text-xs font-bold transition-all shadow-sm no-underline">
                        <i class="fas fa-eye-slash text-white"></i>
                        <span>Unpublish from Portals</span>
                    </a>
                <?php endif; ?>

                <?php if (!$isLocked): ?>
                    <a href="/manage/results/view/<?php echo urlencode($class->uuid); ?>?action=lock" 
                       onclick="return confirm('Lock mark sheet against further educator edits?');"
                       class="w-full inline-flex items-center justify-center gap-2 py-2.5 px-4 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold transition-all shadow-sm no-underline">
                        <i class="fas fa-lock text-white"></i>
                        <span>Lock Marks Against Edits</span>
                    </a>
                <?php else: ?>
                    <a href="/manage/results/view/<?php echo urlencode($class->uuid); ?>?action=unlock" 
                       onclick="return confirm('Unlock mark sheet to allow educator amendments?');"
                       class="w-full inline-flex items-center justify-center gap-2 py-2.5 px-4 bg-slate-600 hover:bg-slate-700 text-white rounded-xl text-xs font-bold transition-all shadow-sm no-underline">
                        <i class="fas fa-unlock text-white"></i>
                        <span>Unlock for Amendments</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php render_footer(); ?>
