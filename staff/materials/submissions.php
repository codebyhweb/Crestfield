<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Students.php';
require_once __DIR__ . '/../layout.php';

confirmStaffLogin();

$staff_id = $_SESSION['staff_id'];
$db = new Database();

$materialId = resolveUuidId($db, 'academic_materials', (string) ($_GET['id'] ?? ''));
if ($materialId <= 0) { 
    redirect('/staff/materials'); 
}

// 1. Fetch Material Info
$db->query("SELECT am.*, s.subject_name, c.class_name, c.arm 
            FROM academic_materials am 
            JOIN subjects s ON am.subject_id = s.id 
            JOIN classes c ON am.class_id = c.id 
            WHERE am.id = :id LIMIT 1");
$db->bind(':id', $materialId);
$m = $db->single();

if (!$m) {
    redirect('/staff/materials', 'Assignment not localized.', 'error');
}

// 2. Fetch Students in the targeted class
$db->query("SELECT s.id, CONCAT(s.first_name, ' ', s.last_name) as full_name, s.student_id, s.admission_no, s.passport 
            FROM students s 
            JOIN student_academic sa ON s.id = sa.student_id 
            WHERE sa.class_id = :cid OR sa.current_class = :cname 
            ORDER BY s.last_name ASC, s.first_name ASC");
$db->bind(':cid', $m->class_id);
$db->bind(':cname', $m->class_name);
$students = $db->resultSet() ?: [];

// 3. Fetch Submissions
$db->query("SELECT * FROM material_submissions WHERE material_id = :mid");
$db->bind(':mid', $materialId);
$subs_raw = $db->resultSet() ?: [];
$submissions = [];
foreach($subs_raw as $sr) { 
    $submissions[$sr->student_id] = $sr; 
}

$totalStudents = count($students);
$turnedInCount = count($submissions);
$gradedCount = count(array_filter($submissions, fn($s) => ($s->status ?? '') === 'Graded'));
$pendingCount = $turnedInCount - $gradedCount;

$classDisplay = $m->class_name . (!empty($m->arm) ? ' ' . $m->arm : '');

render_header("Submissions");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                    Submissions &mdash; <?php echo htmlspecialchars($m->title); ?>
                </h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">
                    Class: <strong class="text-brand-blue"><?php echo htmlspecialchars($classDisplay); ?></strong> &middot; 
                    Subject: <strong class="text-brand-blue"><?php echo htmlspecialchars($m->subject_name); ?></strong> &middot; 
                    Max Marks: <strong class="text-brand-blue"><?php echo (int)($m->max_score ?? 20); ?></strong>
                </p>
            </div>
        </div>
        <a href="/staff/materials" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
            <i class="fas fa-arrow-left text-xs"></i> Back to Library
        </a>
    </div>

    <!-- STAT METRIC CARDS -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-users"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue);"><?php echo number_format($totalStudents); ?></div>
                <div class="stat-label">Enrolled Students</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-emerald-50 text-emerald-700"><i class="fas fa-inbox"></i></div>
            <div>
                <div class="stat-number" style="color:#006808;"><?php echo number_format($turnedInCount); ?></div>
                <div class="stat-label">Turned In</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-amber-50 text-amber-700"><i class="fas fa-hourglass-half"></i></div>
            <div>
                <div class="stat-number" style="color:#b45309;"><?php echo number_format($pendingCount); ?></div>
                <div class="stat-label">Awaiting Grade</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="ic bg-blue-50 text-blue-700"><i class="fas fa-check-circle"></i></div>
            <div>
                <div class="stat-number" style="color:var(--brand-blue);"><?php echo number_format($gradedCount); ?></div>
                <div class="stat-label">Graded & Returned</div>
            </div>
        </div>
    </div>

    <!-- SUBMISSIONS TABLE -->
    <div class="card p-0 overflow-hidden mb-0">
        <div class="p-4 border-b border-[#E6E8EC] flex items-center justify-between">
            <h3 class="text-base font-bold text-slate-800 m-0" style="font-family:'Marcellus',serif;">
                Student Submissions Roster
            </h3>
            <span class="pill pill-info"><?php echo $turnedInCount; ?> / <?php echo $totalStudents; ?> Received</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead>
                    <tr>
                        <th>Student Details</th>
                        <th>Submitted At</th>
                        <th class="text-center">Score</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($students)): ?>
                        <tr>
                            <td colspan="5" class="text-center py-12 text-slate-400">
                                <i class="fas fa-users-slash text-2xl text-slate-300 mb-2 block"></i>
                                No enrolled students found for this class.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach($students as $s): ?>
                        <?php 
                            $sub = $submissions[$s->id] ?? null;
                            $hasSubmitted = !empty($sub);
                            $initials = portal_name_initials($s->full_name, 'ST');
                            $subDate = $sub->created_at ?? ($sub->submission_date ?? null);
                            $isLate = ($hasSubmitted && !empty($m->due_date) && !empty($subDate) && strtotime($subDate) > strtotime($m->due_date));
                            $score = $sub->score ?? ($sub->obtained_score ?? null);
                            $status = $sub->status ?? ($hasSubmitted ? 'Submitted' : 'Pending');
                        ?>
                        <tr>
                            <td>
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-xl bg-slate-100 border border-slate-200 text-brand-blue flex items-center justify-center font-bold text-xs shrink-0 overflow-hidden">
                                        <?php if (passport_url((string) ($s->passport ?? '')) !== ''): ?>
                                            <img src="<?php echo htmlspecialchars(passport_url((string) $s->passport), ENT_QUOTES, 'UTF-8'); ?>" alt="" class="w-full h-full object-cover">
                                        <?php else: ?>
                                            <span><?php echo htmlspecialchars($initials); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <div class="font-semibold text-xs text-slate-900"><?php echo htmlspecialchars($s->full_name); ?></div>
                                        <div class="font-mono text-[11px] text-slate-400"><?php echo htmlspecialchars($s->admission_no ?? $s->student_id); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php if ($hasSubmitted && !empty($subDate)): ?>
                                    <div class="text-xs font-semibold text-slate-800"><?php echo date('M d, H:i', strtotime($subDate)); ?></div>
                                    <?php if ($isLate): ?>
                                        <span class="text-[11.5px] text-rose-600 font-bold">Late Submission</span>
                                    <?php else: ?>
                                        <span class="text-[11.5px] text-emerald-600 font-medium">On Time</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-xs text-slate-400">No submission yet</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($hasSubmitted && $score !== null && $score !== ''): ?>
                                    <span class="font-bold text-sm text-emerald-700"><?php echo $score; ?></span>
                                    <span class="text-xs text-slate-400">/ <?php echo (int)($m->max_score ?? 20); ?></span>
                                <?php elseif ($hasSubmitted): ?>
                                    <span class="text-xs font-semibold text-amber-600">Ungraded</span>
                                <?php else: ?>
                                    <span class="text-xs text-slate-300">&mdash;</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($status === 'Graded'): ?>
                                    <span class="pill pill-success">Graded</span>
                                <?php elseif ($hasSubmitted): ?>
                                    <span class="pill pill-warning">Turned In</span>
                                <?php else: ?>
                                    <span class="pill bg-slate-100 text-slate-500 border-slate-200">Pending</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <?php if ($hasSubmitted): ?>
                                    <a href="/staff/materials/grade/<?php echo rawurlencode(rowUuid($db, 'material_submissions', (int) $sub->id)); ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-semibold shadow transition-all">
                                        <i class="fas fa-edit text-[11.5px]"></i> Grade
                                    </a>
                                <?php else: ?>
                                    <span class="text-xs text-slate-300">Awaiting Turn-in</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<?php render_footer(); ?>
