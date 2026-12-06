<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();
$term = activeTerm();
$session = activeSession();

// Handle Publish/Lock/Compute Actions
if (isset($_GET['action']) && isset($_GET['uuid'])) {
    $action = $_GET['action'];
    $uuid = $_GET['uuid'];
    
    // Resolve ID from UUID
    $db->query("SELECT id, class_name, arm FROM classes WHERE uuid = :uuid LIMIT 1");
    $db->bind(':uuid', $uuid);
    $classRecord = $db->single();
    
    if (!$classRecord) {
        redirect('/manage/results', 'Invalid class specified.', 'error');
    }
    $cid = (int) $classRecord->id;
    
    if ($action === 'publish') {
        /*
         * Publish = make visible to families. Student and parent pages filter on
         * `status = 'Approved'`, so flipping `is_published` alone published
         * nothing. Both flags now move together, and this ONLY affects rows that
         * actually carry marks (a blank row should not appear on a report card).
         */
        $db->query("UPDATE results
                       SET is_published = 1, status = 'Approved'
                     WHERE class_id = :cid
                       AND COALESCE(total_score, 0) > 0");
        $db->bind(':cid', $cid);
        $db->execute();
        $published = (int) $db->rowCount();
        setFlashAndReload(
            "Published {$published} result row(s) for {$classRecord->class_name} to the student/parent portals.",
            "success",
            "/manage/results"
        );
    } elseif ($action === 'unpublish') {
        $db->query("UPDATE results
                       SET is_published = 0,
                           status = CASE WHEN status = 'Approved' THEN 'Submitted' ELSE status END
                     WHERE class_id = :cid");
        $db->bind(':cid', $cid);
        $db->execute();
        $withdrawn = (int) $db->rowCount();
        setFlashAndReload(
            "Withdrew {$withdrawn} result row(s) for {$classRecord->class_name} from the public portals.",
            "info",
            "/manage/results"
        );
    } elseif ($action === 'lock') {
        $db->query("UPDATE results SET is_locked = 1 WHERE class_id = :cid");
        $db->bind(':cid', $cid);
        $db->execute();
        setFlashAndReload("Mark sheet locked. Further educator edits restricted.", "success", "/manage/results");
    } elseif ($action === 'unlock') {
        $db->query("UPDATE results SET is_locked = 0 WHERE class_id = :cid");
        $db->bind(':cid', $cid);
        $db->execute();
        setFlashAndReload("Mark sheet unlocked for educator revisions.", "info", "/manage/results");
    } elseif ($action === 'compute') {
        // Nigerian standard: MEAN of the approved subject totals on the class
        // ceiling (normally 100) — never sum/(subjects*100).
        require_once __DIR__ . '/../../core/Assessment.php';
        $scheme     = AssessmentScheme::forClass($classRecord, $db);
        $subjectMax = AssessmentScheme::subjectMax($scheme);

        // Compute Rankings and Summaries
        $db->query("SELECT s.id 
                    FROM students s 
                    JOIN student_academic sa ON s.id = sa.student_id 
                    WHERE sa.class_id = :cid OR (sa.current_class = :cname AND (sa.arm = :arm OR :arm = ''))");
        $db->bind(':cid', $cid);
        $db->bind(':cname', $classRecord->class_name);
        $db->bind(':arm', $classRecord->arm ?? '');
        $students = $db->resultSet() ?: [];
        
        foreach ($students as $st) {
            $db->query("SELECT total_score
                        FROM results 
                        WHERE student_id = :sid AND class_id = :cid AND term = :term
                          AND session = :session AND status = 'Approved'");
            $db->bind(':sid', $st->id); 
            $db->bind(':cid', $cid); 
            $db->bind(':term', $term); 
            $db->bind(':session', $session);
            $res = $db->resultSet() ?: [];
            
            $total = 0.0;
            foreach ($res as $rr) { $total += (float) $rr->total_score; }
            $subjects = count($res);
            $avg = AssessmentScheme::average($res, $subjectMax);
            
            $db->query("INSERT INTO student_reports (student_id, class_id, term, session, total_score, average_score, total_subjects) 
                        VALUES (:sid, :cid, :term, :session, :total, :avg, :sub)
                        ON DUPLICATE KEY UPDATE total_score = :total, average_score = :avg, total_subjects = :sub");
            $db->bind(':sid', $st->id); 
            $db->bind(':cid', $cid); 
            $db->bind(':term', $term); 
            $db->bind(':session', $session);
            $db->bind(':total', $total); 
            $db->bind(':avg', $avg); 
            $db->bind(':sub', $subjects);
            $db->execute();
        }
        
        // After computing averages for all, calculate positions
        $db->query("SELECT student_id, average_score 
                    FROM student_reports 
                    WHERE class_id = :cid AND term = :term AND session = :session 
                    ORDER BY average_score DESC");
        $db->bind(':cid', $cid); 
        $db->bind(':term', $term); 
        $db->bind(':session', $session);
        $rankings = $db->resultSet() ?: [];
        $averages = array_column($rankings, 'average_score');
        
        foreach ($rankings as $rank) {
            $pos = function_exists('calculatePosition') ? calculatePosition($rank->average_score, $averages) : '1st';
            $db->query("UPDATE student_reports SET class_position = :pos 
                        WHERE student_id = :sid AND class_id = :cid AND term = :term AND session = :session");
            $db->bind(':pos', $pos);
            $db->bind(':sid', $rank->student_id);
            $db->bind(':cid', $cid); 
            $db->bind(':term', $term); 
            $db->bind(':session', $session);
            $db->execute();
        }
        
        setFlashAndReload("Rankings, averages, and terminal standings computed for {$classRecord->class_name}!", "success", "/manage/results");
    }
}

// Global Metric Summaries
$db->query("SELECT 
            COUNT(*) as total_entries,
            COUNT(DISTINCT student_id) as total_students_graded,
            AVG(total_score) as mean_score,
            SUM(CASE WHEN is_published = 1 THEN 1 ELSE 0 END) as published_records
            FROM results 
            WHERE term = :term AND session = :session");
$db->bind(':term', $term);
$db->bind(':session', $session);
$globalStats = $db->single();

// Fetch all classes and their result summary
$search = trim($_GET['search'] ?? '');
$searchWhere = "";
$params = [];
if (!empty($search)) {
    $searchWhere = " AND (c.class_name LIKE :s OR c.arm LIKE :s)";
    $params[':s'] = "%$search%";
}

$db->query("SELECT c.*, 
            (SELECT COUNT(*) FROM results r WHERE r.class_id = c.id AND r.term = :term AND r.session = :session) as total_entries,
            (SELECT COUNT(DISTINCT r.student_id) FROM results r WHERE r.class_id = c.id AND r.term = :term1 AND r.session = :session1) as graded_students,
            (SELECT COUNT(*) FROM student_academic sa WHERE sa.class_id = c.id OR (sa.current_class = c.class_name AND (sa.arm = c.arm OR c.arm = ''))) as total_enrolled,
            (SELECT is_published FROM results r WHERE r.class_id = c.id AND r.term = :term2 AND r.session = :session2 LIMIT 1) as published_status,
            (SELECT is_locked FROM results r WHERE r.class_id = c.id AND r.term = :term3 AND r.session = :session3 LIMIT 1) as locked_status
            FROM classes c 
            WHERE 1=1 $searchWhere
            ORDER BY c.class_name ASC, c.arm ASC");
$db->bind(':term', $term);
$db->bind(':session', $session);
$db->bind(':term1', $term);
$db->bind(':session1', $session);
$db->bind(':term2', $term);
$db->bind(':session2', $session);
$db->bind(':term3', $term);
$db->bind(':session3', $session);
foreach ($params as $k => $v) $db->bind($k, $v);
$summaries = $db->resultSet() ?: [];

render_header("Results");
?>

<!-- Page Header with Gold Bar Accent -->
<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Results</h2>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">
                Enter scores, calculate grades and print report cards &middot; 
                <strong class="text-brand-blue"><?php echo htmlspecialchars($session . ' - ' . $term); ?></strong>
            </p>
        </div>
    </div>
    <div class="flex items-center gap-2">
        <a href="/manage/results/assessment-structure" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
            <i class="fas fa-layer-group text-[#FDC801]"></i> Assessment Structure
        </a>
        <a href="/manage/results/settings" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
            <i class="fas fa-sliders-h text-[#FDC801]"></i> Grade &amp; Test Settings
        </a>
    </div>
</div>

<!-- Stat Cards -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="stat-card">
        <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-book-open"></i></div>
        <div>
            <div class="stat-number" style="color:var(--brand-blue);"><?php echo (int)($globalStats->total_entries ?? 0); ?></div>
            <div class="stat-label">Subject Marks Compiled</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-green-50 text-green-700"><i class="fas fa-user-graduate"></i></div>
        <div>
            <div class="stat-number" style="color:#006808;"><?php echo (int)($globalStats->total_students_graded ?? 0); ?></div>
            <div class="stat-label">Graded Students</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-yellow-50 text-yellow-700"><i class="fas fa-chart-line"></i></div>
        <div>
            <div class="stat-number" style="color:#92400e;"><?php echo round($globalStats->mean_score ?? 0, 1); ?>%</div>
            <div class="stat-label">Class Average</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="ic bg-purple-50 text-purple-700"><i class="fas fa-globe"></i></div>
        <div>
            <div class="stat-number" style="color:#4c1d95;"><?php echo (int)($globalStats->published_records ?? 0); ?></div>
            <div class="stat-label">Published Entries</div>
        </div>
    </div>
</div>

<!-- Search Filter Card -->
<div class="card mb-6 p-4">
    <form action="" method="GET" class="flex flex-wrap gap-3 items-center">
        <div class="relative flex-1 min-w-[220px]">
            <i class="fas fa-search absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
            <input type="text" name="search" placeholder="Search class name or arm..." value="<?php echo htmlspecialchars($search); ?>"
                class="w-full pl-9 pr-4 py-2 border border-[#E6E8EC] rounded-xl text-xs outline-none focus:border-brand-blue transition-all bg-slate-50/50">
        </div>
        <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-white text-xs font-bold transition-all shadow-sm" style="background:var(--brand-blue);">
            <i class="fas fa-filter text-[#FDC801]"></i> Filter
        </button>
        <?php if (!empty($search)): ?>
            <a href="/manage/results" class="inline-flex items-center gap-1 px-3 py-2 rounded-xl border border-[#E6E8EC] text-xs font-semibold text-slate-500 hover:bg-slate-50">
                Clear
            </a>
        <?php endif; ?>
    </form>
</div>

<!-- Master Class Results Table -->
<div class="card p-0 overflow-hidden mb-6">
    <div class="p-4 border-b border-[#E6E8EC] bg-white flex items-center justify-between">
        <h3 class="font-bold text-brand-blue text-sm m-0" style="font-family:'Marcellus',serif;">Class Gradebooks &amp; Terminal Portfolios</h3>
        <span class="text-xs text-slate-500 font-semibold"><?php echo count($summaries); ?> classes available</span>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-slate-50/80 border-b border-[#E6E8EC] text-[11px] font-bold uppercase tracking-wider text-slate-500">
                    <th class="py-3.5 px-4">Class</th>
                    <th class="py-3.5 px-3">Arm</th>
                    <th class="py-3.5 px-3 text-center">Enrolled</th>
                    <th class="py-3.5 px-3 text-center">Marks Recorded</th>
                    <th class="py-3.5 px-3 text-center">Lock Status</th>
                    <th class="py-3.5 px-3 text-center">Portal Visibility</th>
                    <th class="py-3.5 px-4 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#E6E8EC] text-xs">
                <?php if (empty($summaries)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-slate-400 py-12">
                            <i class="fas fa-folder-open text-2xl mb-2 block opacity-30"></i>
                            No classes matched the selected search criteria.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($summaries as $s):
                        $isPublished = (bool) ($s->published_status ?? 0);
                        $isLocked    = (bool) ($s->locked_status ?? 0);
                        $entries     = (int) $s->total_entries;
                        $enrolled    = (int) $s->total_enrolled;
                    ?>
                        <tr class="hover:bg-slate-50/60 transition-colors">
                            <td class="py-3.5 px-4">
                                <span class="font-bold text-brand-blue block"><?php echo htmlspecialchars($s->class_name); ?></span>
                            </td>
                            <td class="py-3.5 px-3 text-slate-600 font-medium">
                                <?php echo htmlspecialchars($s->arm ?: '--'); ?>
                            </td>
                            <td class="py-3.5 px-3 text-center font-mono font-semibold text-slate-700">
                                <?php echo $enrolled; ?>
                            </td>
                            <td class="py-3.5 px-3 text-center">
                                <span class="font-mono font-bold <?php echo ($entries > 0) ? 'text-brand-blue' : 'text-slate-400'; ?>">
                                    <?php echo $entries; ?>
                                </span>
                            </td>
                            <td class="py-3.5 px-3 text-center">
                                <?php if ($isLocked): ?>
                                    <span class="pill pill-danger"><i class="fas fa-lock text-[10px] mr-1"></i> Locked</span>
                                <?php else: ?>
                                    <span class="pill pill-success"><i class="fas fa-lock-open text-[10px] mr-1"></i> Open</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-3.5 px-3 text-center">
                                <?php if ($isPublished): ?>
                                    <span class="pill pill-green"><i class="fas fa-check-circle text-[10px] mr-1"></i> Published</span>
                                <?php else: ?>
                                    <span class="pill pill-amber"><i class="fas fa-eye-slash text-[10px] mr-1"></i> Draft</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-3.5 px-4 text-right">
                                <a href="/manage/results/view/<?php echo urlencode($s->uuid); ?>"
                                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-brand-blue hover:bg-[#022c61] text-white text-[11px] font-bold transition-all shadow-sm no-underline">
                                    <i class="fas fa-sliders-h text-[#FDC801] text-[10px]"></i>
                                    <span>Manage</span>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Universal Table Footer -->
    <?php render_table_footer(count($summaries), 1, max(1, count($summaries))); ?>
</div>

<?php render_footer(); ?>
