<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

// Canonical path: /manage/academics/submissions/{material uuid}
adminRouteCanonicalize('submissions.php');
$uuid = adminRouteIdentifier('submissions.php');
if ($uuid === '') {
    redirect('/manage/academics/materials', 'Select a material.', 'error');
}

$db = new Database();

// Handle Grading
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['grade_submission'])) {
    $subId = $_POST['submission_id'];
    $score = $_POST['score'];
    $remarks = $_POST['remarks'];

    $db->query("UPDATE material_submissions SET score = :score, remarks = :rem, status = 'Graded', graded_at = NOW(), graded_by = :gb WHERE id = :sid");
    $db->bind(':score', $score);
    $db->bind(':rem', $remarks);
    $db->bind(':gb', $_SESSION['admin_id']);
    $db->bind(':sid', $subId);

    if ($db->execute()) {
        $_SESSION['flash_msg'] = "Submission graded successfully!";
        $_SESSION['flash_type'] = "success";
    }
}

// Fetch Material Details
$db->query("SELECT m.*, s.subject_name, c.class_name, c.arm 
            FROM academic_materials m 
            JOIN subjects s ON m.subject_id = s.id 
            JOIN classes c ON m.class_id = c.id 
            WHERE m.uuid = :uuid");
$db->bind(':uuid', $uuid);
$material = $db->single();

if (!$material) {
    redirect('/manage/academics/materials', 'Material  not found.', 'error');
}

// Pagination Logic
$limit = 20;
$offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;

// Fetch Submissions
$db->query("SELECT ms.*, s.first_name, s.last_name, s.student_id as reg_no 
            FROM material_submissions ms 
            JOIN students s ON ms.student_id = s.id 
            WHERE ms.material_id = :mid 
            ORDER BY ms.submitted_at DESC
            LIMIT :limit OFFSET :offset");
$db->bind(':mid', $material->id);
$db->bind(':limit', (int)$limit);
$db->bind(':offset', (int)$offset);
$submissions = $db->resultSet();

// Handle AJAX for Infinite Scroll
if (isset($_GET['ajax'])) {
    foreach ($submissions as $s):
        $fullName = $s->first_name . ' ' . $s->last_name;
?>
        <tr onclick="openGrading('<?php echo $s->id; ?>', '<?php echo addslashes($fullName); ?>', '<?php echo addslashes($s->answer_text); ?>', '<?php echo $s->score; ?>', '<?php echo addslashes($s->remarks); ?>')" class="hover:bg-slate-50/50 transition-colors cursor-pointer group animate-in fade-in slide-in-from-bottom-2 duration-300">
            <td class="px-8 py-5">
                <div class="font-medium text-slate-900"><?php echo $fullName; ?></div>
                <div class="text-[10px] text-slate-400 font-medium "><?php echo $s->reg_no; ?></div>
            </td>
            <td class="px-6 py-5 text-slate-500">
                <?php echo date('d M, H:i', strtotime($s->submitted_at)); ?>
            </td>
            <td class="px-6 py-5">
                <span class="px-2 py-0.5 rounded-lg text-[10px] font-medium border <?php echo ($s->status == 'Graded') ? 'bg-emerald-50 text-emerald-600 border-emerald-100' : 'bg-amber-50 text-amber-600 border-amber-100'; ?>">
                    <?php echo $s->status; ?>
                </span>
            </td>
            <td class="px-8 py-5 text-right font-medium text-slate-900">
                <?php echo ($s->status == 'Graded') ? '<span class="text-primary">' . $s->score . '</span>' . " / " . $material->max_score : '--'; ?>
            </td>
        </tr>
<?php endforeach;
    exit;
}

$db->query("SELECT COUNT(*) as total FROM material_submissions WHERE material_id = :mid");
$db->bind(':mid', $material->id);
$totalSubmissionsCount = $db->single()->total;

render_header("Submissions: " . $material->title);
?>

<div class="space-y-8 pb-20">
    <div class="flex items-center space-x-6">
        <a href="/manage/academics/materials" class="w-10 h-10 bg-white border border-slate-100 rounded-15 flex items-center justify-center text-slate-400 hover:text-primary transition-all shadow-sm">
            <i data-lucide="arrow-left" class="w-5 h-5"></i>
        </a>
        <div>
            <h1 class="text-2xl font-medium text-slate-900"><?php echo htmlspecialchars($material->title); ?></h1>
            <p class="text-sm text-slate-500">
                <span class="font-medium text-primary text-[10px] bg-primary/5 px-2 py-0.5 rounded border border-primary/10 mr-2"><?php echo $material->material_type; ?></span>
                <?php echo $material->subject_name; ?> • <?php echo $material->class_name . " " . $material->arm; ?>
            </p>
        </div>
    </div>


    <!-- TOP CONTEXT & METRICS -->
    <div class="grid grid-cols-1 lg:grid-cols-4 gap-6 mb-12">
        <div class="lg:col-span-2 bg-white p-6 rounded-15 border border-slate-100 shadow-sm flex flex-col justify-between">
            <div>
                <h3 class="text-[10px] font-semibold text-slate-400 tracking-widest mb-4">Material Context</h3>
                <p class="text-xs text-slate-600 leading-relaxed font-medium "><?php echo htmlspecialchars($material->instructions ?: 'No specific instructions provided.'); ?></p>
            </div>
            <?php if ($material->file_path): ?>
                <div class="mt-6 pt-6 border-t border-slate-50">
                    <a href="/uploads/materials/<?php echo $material->file_path; ?>" target="_blank" class="flex items-center text-xs font-medium text-primary hover:underline group">
                        <div class="w-8 h-8 rounded-lg bg-primary/5 flex items-center justify-center mr-3 group-hover:scale-110 transition-transform">
                            <i data-lucide="file-text" class="w-4 h-4"></i>
                        </div>
                        Download Reference Attachment
                    </a>
                </div>
            <?php endif; ?>
        </div>

        <div>
            <p class="text-[10px] font-semibold text-slate-400 tracking-widest mb-1">Submissions</p>
            <h3 class="text-2xl font-medium text-slate-900"><?php echo $totalSubmissionsCount; ?> <span class="text-slate-300 font-medium text-sm">/ 45</span></h3>
        </div>
        <div class="w-12 h-12 bg-indigo-50 rounded-2xl flex items-center justify-center text-indigo-500">
            <i data-lucide="inbox" class="w-6 h-6"></i>
        </div>
    </div>

    <div>
        <?php $rate = ($totalSubmissionsCount > 0) ? round(($totalSubmissionsCount / 45) * 100) : 0; ?>
        <h4 class="text-[10px] font-semibold tracking-widest mb-2 opacity-50">Submission Ratio</h4>
        <div class="text-2xl font-semibold text-white"><?php echo $rate; ?><span class="text-primary">%</span></div>
    </div>
    <div class="h-1.5 w-full bg-white/10 rounded-full overflow-hidden mt-4">
        <div class="h-full bg-primary" style="width: <?php echo min(100, $rate); ?>%"></div>
    </div>
</div>
<!-- /metrics card -->

<div class="space-y-8">
    <!-- SUBMISSIONS REGISTRY -->
    <div class="w-full">
        <div class="bg-white rounded-15 border border-slate-100 shadow-sm overflow-hidden">
            <div class="p-6 bg-slate-50/50 border-b border-slate-100">
                <h3 class="text-[11px] font-medium text-slate-400 tracking-wider">Student Submissions</h3>
            </div>
            <table class="w-full text-left text-[13px]">
                <thead>
                    <tr class="border-b border-slate-50">
                        <th class="px-8 py-4 font-medium text-slate-500 whitespace-nowrap">Student</th>
                        <th class="px-6 py-4 font-medium text-slate-500 whitespace-nowrap">Submitted</th>
                        <th class="px-6 py-4 font-medium text-slate-500 whitespace-nowrap">Status</th>
                        <th class="px-8 py-4 font-medium text-slate-500 text-right whitespace-nowrap">Evaluation</th>
                    </tr>
                </thead>
                <tbody id="submissionRegistry" class="divide-y divide-slate-50">
                    <?php foreach ($submissions as $s):
                        $fullName = $s->first_name . ' ' . $s->last_name;
                    ?>
                        <tr onclick="openGrading('<?php echo $s->id; ?>', '<?php echo addslashes($fullName); ?>', '<?php echo addslashes($s->answer_text); ?>', '<?php echo $s->score; ?>', '<?php echo addslashes($s->remarks); ?>')" class="hover:bg-slate-50/50 transition-colors cursor-pointer group">
                            <td class="px-8 py-5">
                                <div class="font-medium text-slate-900"><?php echo $fullName; ?></div>
                                <div class="text-[10px] text-slate-400 font-medium "><?php echo $s->reg_no; ?></div>
                            </td>
                            <td class="px-6 py-5 text-slate-500">
                                <?php echo date('d M, H:i', strtotime($s->submitted_at)); ?>
                            </td>
                            <td class="px-6 py-5">
                                <span class="px-2 py-0.5 rounded-lg text-[10px] font-medium border <?php echo ($s->status == 'Graded') ? 'bg-emerald-50 text-emerald-600 border-emerald-100' : 'bg-amber-50 text-amber-600 border-amber-100'; ?>">
                                    <?php echo $s->status; ?>
                                </span>
                            </td>
                            <td class="px-8 py-5 text-right font-medium text-slate-900">
                                <?php echo ($s->status == 'Graded') ? '<span class="text-primary">' . $s->score . '</span>' . " / " . $material->max_score : '--'; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($submissions)): ?>
                        <tr>
                            <td colspan="4" class="px-8 py-20 text-center text-slate-400 font-medium ">No submissions detected for this academic .</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php render_table_footer((int)$totalSubmissionsCount, 1, max(1, count($submissions))); ?>
    </div>

    <!-- COLUMN 4: CONTEXTUAL DATA -->
    <div class="lg:col-span-4 space-y-8">
        <div class="bg-white p-6 rounded-15 border border-slate-100 shadow-sm">
            <h3 class="text-[11px] font-medium text-slate-400 mb-6">Material Context</h3>
            <div class="space-y-6">
                <div>
                    <p class="text-[11px] font-medium text-slate-400 mb-2">Instructions</p>
                    <p class="text-xs text-slate-600 leading-relaxed font-medium "><?php echo htmlspecialchars($material->instructions ?: 'No specific instructions provided.'); ?></p>
                </div>
                <?php if ($material->file_path): ?>
                    <div class="pt-6 border-t border-slate-50">
                        <a href="/uploads/materials/<?php echo $material->file_path; ?>" target="_blank" class="flex items-center text-xs font-medium text-primary hover:underline group">
                            <div class="w-8 h-8 rounded-lg bg-primary/5 flex items-center justify-center mr-3 group-hover:scale-110 transition-transform">
                                <i data-lucide="file-text" class="w-4 h-4"></i>
                            </div>
                            Download Attachment
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="bg-slate-900 p-6 rounded-15 text-white shadow-xl shadow-slate-900/10">
            <h3 class="text-[11px] font-medium text-slate-500 mb-6">Interaction Metrics</h3>
            <div class="flex items-end justify-between mb-4">
                <?php
                $rate = (count($submissions) > 0) ? round((count($submissions) / 45) * 100) : 0;
                ?>
                <div class="text-3xl font-semibold text-white"><?php echo $rate; ?><span class="text-primary">%</span></div>
                <div class="text-[10px] text-slate-500 font-medium ">Submission Ratio</div>
            </div>
            <div class="h-2 w-full bg-white/5 rounded-full overflow-hidden">
                <div class="h-full bg-primary" style="width: <?php echo min(100, $rate); ?>%"></div>
            </div>
            <p class="text-[10px] text-slate-500 font-medium mt-4 leading-relaxed">
                Based on an estimated class population of 45 students.
            </p>
        </div>
    </div>
</div>
<!-- /space-y-8 -->

<!-- Evaluation Modal -->
<div id="gradingModal" class="fixed inset-0 z-[100] flex items-center justify-center p-6 hidden">
    <div class="absolute inset-0 bg-slate-900/80 backdrop-blur-sm" onclick="this.parentElement.classList.add('hidden')"></div>
    <div class="bg-white w-full max-w-4xl rounded-15 border border-slate-100 shadow-2xl relative z-10 overflow-hidden flex flex-col md:flex-row h-[80vh]">
        <!-- RESPONSE VIEWPORT -->
        <div class="flex-grow p-10 flex flex-col">
            <div class="mb-8 border-b border-slate-50 pb-6">
                <h3 class="text-[11px] font-medium text-primary mb-2">Student Response </h3>
                <h4 id="gradeStudentName" class="text-2xl font-medium text-slate-900 mb-1"></h4>
            </div>
            <div class="flex-grow overflow-y-auto pr-4">
                <div id="gradeAnswerText" class="p-8 bg-slate-50 rounded-15 border border-slate-100 text-slate-700 text-sm leading-loose whitespace-pre-line font-medium shadow-inner"></div>
            </div>
        </div>

        <!-- EVALUATION CONTROLS -->
        <div class="w-full md:w-80 bg-slate-50 p-6 border-l border-slate-100 flex flex-col">
            <h3 class="text-[11px] font-medium text-slate-400 mb-10">Administrative Panel</h3>
            <form action="" method="POST" class="space-y-6 flex-grow">
                <input type="hidden" name="submission_id" id="gradeSubmissionId">
                <div class="space-y-2">
                    <label class="text-[11px] font-medium text-slate-500 ml-1">Assigned Score / <?php echo $material->max_score; ?></label>
                    <input type="number" name="score" id="gradeScoreInput" class="w-full bg-white border border-slate-200 rounded-15 p-5 text-4xl font-medium text-slate-900 outline-none focus:border-primary/40 transition-all shadow-sm h-[45px]">
                </div>
                <div class="space-y-2">
                    <label class="text-[11px] font-medium text-slate-500 ml-1">Professional Remarks</label>
                    <textarea name="remarks" id="gradeRemarksInput" placeholder="Enter academic feedback..." class="w-full bg-white border border-slate-200 rounded-15 p-4 text-[13px] text-slate-600 h-48 outline-none focus:border-primary/40 transition-all shadow-sm"></textarea>
                </div>
                <button type="submit" name="grade_submission" class="w-full bg-primary text-white h-[45px] rounded-15 font-medium text-sm shadow-xl shadow-primary/20 hover:scale-[1.01] transition-all mt-auto tracking-wide">
                    Commit Grade
                </button>
            </form>
            <button onclick="document.getElementById('gradingModal').classList.add('hidden')" class="w-full mt-4 text-[11px] font-medium text-slate-400 hover:text-slate-600 transition-colors  h-[45px]">
                Cancel Evaluation
            </button>
        </div>
    </div>
</div>

<script>
    function openGrading(id, name, text, score, remarks) {
        document.getElementById('gradingModal').classList.remove('hidden');
        document.getElementById('gradeSubmissionId').value = id;
        document.getElementById('gradeStudentName').innerText = name;
        document.getElementById('gradeAnswerText').innerText = text || 'No textual response provided for this submission.';
        document.getElementById('gradeScoreInput').value = score || '';
        document.getElementById('gradeRemarksInput').value = remarks || '';
    }

    // Infinite Scroll Engine
    let offset = <?php echo $limit; ?>;
    let loading = false;
    let allLoaded = <?php echo ($totalSubmissionsCount <= count($submissions)) ? 'true' : 'false'; ?>;

    const observer = new IntersectionObserver((entries) => {
        if (entries[0].isIntersecting && !loading && !allLoaded) {
            loadMore();
        }
    }, {
        threshold: 0.1
    });

    if (document.getElementById('loadMoreSentinel')) {
        observer.observe(document.getElementById('loadMoreSentinel'));
    }

    async function loadMore() {
        loading = true;
        const sentinel = document.getElementById('loadMoreSentinel');

        try {
            const response = await fetch(`/manage/academics/submissions/<?php echo rawurlencode($uuid); ?>?ajax=1&offset=${offset}`);
            const html = await response.text();

            if (html.trim() === '') {
                allLoaded = true;
                if (sentinel) sentinel.classList.add('hidden');
            } else {
                const container = document.getElementById('submissionRegistry');
                container.insertAdjacentHTML('beforeend', html);

                offset += <?php echo $limit; ?>;

                // Check if we got fewer items than the limit
                const tempDiv = document.createElement('table');
                tempDiv.innerHTML = html;
                if (tempDiv.querySelectorAll('tr').length < <?php echo $limit; ?>) {
                    allLoaded = true;
                    if (sentinel) sentinel.classList.add('hidden');
                }
            }
        } catch (error) {
            console.error('Failed to load submissions:', error);
        } finally {
            loading = false;
        }
    }
</script>

<?php render_footer(); ?>