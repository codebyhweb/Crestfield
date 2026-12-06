<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Handle Global Settings Update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_global'])) {
    $uploadStatus = isset($_POST['result_upload_enabled']) ? '1' : '0';
    
    $db->query("SELECT id FROM system_settings WHERE setting_key = 'result_upload_enabled'");
    if ($db->single()) {
        $db->query("UPDATE system_settings SET setting_value = :val WHERE setting_key = 'result_upload_enabled'");
    } else {
        $db->query("INSERT INTO system_settings (setting_key, setting_value, display_title, setting_group) VALUES ('result_upload_enabled', :val, 'Teacher Result Upload Status', 'Academic')");
    }
    $db->bind(':val', $uploadStatus);
    $db->execute();
    setFlashAndReload("Global assessment portal configuration synchronized!", "success", "/manage/results/settings");
}

/**
 * Validate a grading rule payload.
 *
 * Returns [ok, errorMessage, normalisedFields]. Ranges must be sane and inside
 * 0..100: a scale of 120%–80% would silently never match a score, which is the
 * kind of typo an admin cannot see in the table.
 */
function grading_rule_validate(array $in): array
{
    $grade = trim((string) ($in['grade'] ?? ''));
    $rem   = trim((string) ($in['remarks'] ?? ''));
    $min   = isset($in['min_score']) && $in['min_score'] !== '' ? (float) $in['min_score'] : null;
    $max   = isset($in['max_score']) && $in['max_score'] !== '' ? (float) $in['max_score'] : null;

    if ($grade === '') {
        return [false, 'Grade label is required.', []];
    }
    if (mb_strlen($grade) > 10) {
        return [false, 'Grade label must be 10 characters or fewer.', []];
    }
    if ($rem === '') {
        return [false, 'Standard remark is required.', []];
    }
    if ($min === null || $max === null) {
        return [false, 'Minimum and maximum scores are both required.', []];
    }
    if ($min < 0 || $max > 100) {
        return [false, 'Scores must fall between 0 and 100.', []];
    }
    if ($min > $max) {
        return [false, 'Minimum score cannot be greater than the maximum score.', []];
    }

    return [true, '', [
        'grade'     => $grade,
        'min_score' => $min,
        'max_score' => $max,
        'remarks'   => $rem,
    ]];
}

// Handle Grading Rule Addition
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_grade'])) {
    [$ok, $error, $data] = grading_rule_validate($_POST);

    if (!$ok) {
        setFlashAndReload($error, "error", "/manage/results/settings");
    }

    $db->query("INSERT INTO grading_system (grade, min_score, max_score, remarks) VALUES (:grade, :min, :max, :rem)");
    $db->bind(':grade', $data['grade']);
    $db->bind(':min', $data['min_score']);
    $db->bind(':max', $data['max_score']);
    $db->bind(':rem', $data['remarks']);
    $db->execute();
    setFlashAndReload("Grading rule scale added successfully!", "success", "/manage/results/settings");
}

// Handle Grading Rule Update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_grade'])) {
    $gid = (int) ($_POST['grade_id'] ?? 0);
    [$ok, $error, $data] = grading_rule_validate($_POST);

    if ($gid <= 0) {
        setFlashAndReload('That grading rule could not be found.', "error", "/manage/results/settings");
    }
    if (!$ok) {
        setFlashAndReload($error, "error", "/manage/results/settings");
    }

    $db->query("UPDATE grading_system SET grade = :grade, min_score = :min, max_score = :max, remarks = :rem WHERE id = :id");
    $db->bind(':grade', $data['grade']);
    $db->bind(':min', $data['min_score']);
    $db->bind(':max', $data['max_score']);
    $db->bind(':rem', $data['remarks']);
    $db->bind(':id', $gid);
    $db->execute();
    setFlashAndReload("Grading rule updated successfully!", "success", "/manage/results/settings");
}

// Handle Grading Rule Delete
//
// POST only: a GET link can be triggered by any <img src> on a page an admin
// visits, and this deletes a row. The legacy ?delete_grade= URL is still
// honoured but funnels through the confirm modal, never straight to a delete.
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_grade'])) {
    $gid = (int) ($_POST['grade_id'] ?? 0);
    if ($gid > 0) {
        /*
         * Grading is how every result on every card is interpreted. Removing the
         * LAST rule would leave the school with no way to grade anything, so the
         * final remaining rule is protected and must be replaced, not deleted.
         */
        $db->query("SELECT COUNT(*) AS c FROM grading_system");
        $remaining = (int) ($db->single()->c ?? 0);
        if ($remaining <= 1) {
            setFlashAndReload(
                'At least one grading rule must exist. Add the replacement rule before removing this one.',
                'error',
                '/manage/results/settings'
            );
        }

        $db->query("DELETE FROM grading_system WHERE id = :id");
        $db->bind(':id', $gid);
        $db->execute();

        logActivity('admin', $_SESSION['admin_id'] ?? 0, "Removed grading rule #{$gid}");
        setFlashAndReload("Grading rule removed.", "success", "/manage/results/settings");
    }
    setFlashAndReload("That grading rule could not be found.", "error", "/manage/results/settings");
}

// Fetch Settings
$db->query("SELECT setting_value FROM system_settings WHERE setting_key = 'result_upload_enabled'");
$uploadEnabled = $db->single()->setting_value ?? '1';

$db->query("SELECT * FROM grading_system ORDER BY min_score DESC");
$grades = $db->resultSet() ?: [];

render_header("Assessment Configuration");
?>

<!-- Page Header with Gold Bar Accent -->
<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Assessment &amp; Grading Configuration</h2>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">Define institutional grading scales, pass mark thresholds, and educator upload authorizations.</p>
        </div>
    </div>
    <a href="/manage/results" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
        <i class="fas fa-arrow-left text-xs"></i> Results Oversight
    </a>
</div>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
    <!-- Left Column: Global Deployment Controls (5 cols) -->
    <div class="lg:col-span-5 space-y-6">
        <div class="card p-6 bg-white border border-[#E6E8EC] rounded-2xl shadow-sm">
            <h3 class="font-serif text-base font-bold text-brand-blue pb-3 mb-4 border-b border-[#E6E8EC] flex items-center gap-2">
                <i class="fas fa-toggle-on text-[#FDC801]"></i>
                <span>Educator Mark Entry Authorization</span>
            </h3>

            <form action="" method="POST" class="space-y-4">
                <div class="p-4 bg-slate-50/70 rounded-xl border border-[#E6E8EC] flex items-center justify-between gap-4">
                    <div>
                        <span class="block text-xs font-bold text-brand-blue">Staff Portal Score Upload</span>
                        <span class="text-[11px] text-slate-500">Allow subject teachers to enter and save term marks</span>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" name="result_upload_enabled" value="1" <?php echo ($uploadEnabled == '1') ? 'checked' : ''; ?> class="sr-only peer">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-brand-blue"></div>
                    </label>
                </div>

                <div class="p-3.5 bg-blue-50/70 border border-blue-100 rounded-xl flex items-start gap-2.5">
                    <i class="fas fa-info-circle text-blue-600 mt-0.5 shrink-0 text-xs"></i>
                    <p class="text-[11px] text-blue-800 leading-relaxed">
                        When disabled, teachers can review their classes but cannot submit or amend scores. Administrative locks also safeguard completed grading sheets.
                    </p>
                </div>

                <button type="submit" name="update_global" 
                        class="w-full inline-flex items-center justify-center gap-2 py-2.5 bg-brand-blue hover:bg-[#022c61] text-white rounded-xl text-xs font-bold transition-all shadow-sm">
                    <i class="fas fa-save text-[#FDC801]"></i>
                    <span>Save Authorization Status</span>
                </button>
            </form>
        </div>

        <!-- Add Grade Scale Card -->
        <div class="card p-6 bg-white border border-[#E6E8EC] rounded-2xl shadow-sm">
            <h3 class="font-serif text-base font-bold text-brand-blue pb-3 mb-4 border-b border-[#E6E8EC] flex items-center gap-2">
                <i class="fas fa-plus-circle text-[#FDC801]"></i>
                <span>Grading Scale Rules</span>
            </h3>

            <p class="text-[11px] text-slate-500 leading-relaxed m-0 mb-4">
                Grades are assigned automatically from these score ranges. Add a new band, or edit an existing one, without leaving this page.
            </p>

            <button type="button" onclick="openAddGradeModal()"
                    class="w-full inline-flex items-center justify-center gap-1.5 py-2.5 bg-emerald-700 hover:bg-emerald-800 text-white rounded-lg text-xs font-bold transition-all shadow-sm cursor-pointer">
                <i class="fas fa-plus"></i>
                <span>Add Grading Scale</span>
            </button>

            <div class="mt-3 p-3 bg-blue-50/70 border border-blue-100 rounded-xl flex items-start gap-2">
                <i class="fas fa-info-circle text-blue-600 mt-0.5 shrink-0 text-[11px]"></i>
                <p class="text-[11px] text-blue-800 leading-relaxed m-0">
                    Score bands should not overlap. A band that never matches is highlighted when you save it.
                </p>
            </div>
        </div>
    </div>

    <!-- Right Column: Active Grading System Table (7 cols) -->
    <div class="lg:col-span-7">
        <div class="card p-0 overflow-hidden bg-white border border-[#E6E8EC] rounded-2xl shadow-sm">
            <div class="p-4 border-b border-[#E6E8EC] bg-white flex items-center justify-between">
                <h3 class="font-bold text-brand-blue text-sm m-0" style="font-family:'Marcellus',serif;">Active Grading Scales</h3>
                <span class="text-xs text-slate-500 font-semibold"><?php echo count($grades); ?> scales defined</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50/80 border-b border-[#E6E8EC] text-[11px] font-bold uppercase tracking-wider text-slate-500">
                            <th class="py-3 px-4">Grade</th>
                            <th class="py-3 px-3 text-center">Score Range</th>
                            <th class="py-3 px-4">Standard Remark</th>
                            <th class="py-3 px-4 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E6E8EC] text-xs">
                        <?php if (empty($grades)): ?>
                            <tr>
                                <td colspan="4" class="py-8 text-center text-slate-400">
                                    No grading scale protocols established.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($grades as $g): 
                                $min = (float) $g->min_score;
                                $max = (float) $g->max_score;
                                $badgeColor = $min >= 70 ? 'bg-emerald-50 text-emerald-700 border-emerald-200' :
                                             ($min >= 50 ? 'bg-blue-50 text-blue-700 border-blue-200' :
                                             ($min >= 40 ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-rose-50 text-rose-700 border-rose-200'));
                            ?>
                                <tr class="hover:bg-slate-50/60 transition-colors">
                                    <td class="py-3 px-4">
                                        <span class="inline-block px-3 py-1 rounded text-xs font-bold border font-mono <?php echo $badgeColor; ?>">
                                            <?php echo htmlspecialchars($g->grade); ?>
                                        </span>
                                    </td>
                                    <td class="py-3 px-3 text-center font-mono font-bold text-slate-700">
                                        <?php echo $min; ?>% &mdash; <?php echo $max; ?>%
                                    </td>
                                    <td class="py-3 px-4 font-semibold text-brand-blue">
                                        <?php echo htmlspecialchars($g->remarks); ?>
                                    </td>
                                    <td class="py-3 px-4 text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button type="button"
                                                    onclick='openEditGradeModal(<?php echo htmlspecialchars(json_encode([
                                                        "id"        => (int) $g->id,
                                                        "grade"     => $g->grade,
                                                        "min_score" => $min,
                                                        "max_score" => $max,
                                                        "remarks"   => $g->remarks,
                                                    ]), ENT_QUOTES, "UTF-8"); ?>)'
                                                    class="p-1.5 rounded-lg text-brand-blue hover:bg-blue-50 border border-transparent hover:border-blue-100 transition-colors cursor-pointer"
                                                    title="Edit Scale">
                                                <i class="fas fa-pen text-xs"></i>
                                            </button>
                                            <button type="button"
                                                    onclick='openDeleteGradeModal(<?php echo htmlspecialchars(json_encode([
                                                        "id"    => (int) $g->id,
                                                        "grade" => $g->grade,
                                                    ]), ENT_QUOTES, "UTF-8"); ?>)'
                                                    class="p-1.5 rounded-lg text-rose-500 hover:bg-rose-50 border border-transparent hover:border-rose-100 transition-colors cursor-pointer"
                                                    title="Delete Scale">
                                                <i class="fas fa-trash-alt text-xs"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t border-[#E6E8EC] bg-slate-50/50 text-xs text-slate-500">
                Grades are automatically assigned upon score entry using the above threshold ranges.
            </div>
        </div>
    </div>
</div>

<!-- ============================ ADD GRADE MODAL ============================ -->
<div class="modal-overlay hidden" id="addGradeModal">
    <div class="modal-box !max-w-md">
        <div class="flex justify-between items-center mb-4 pb-3 border-b border-slate-100">
            <h3 class="text-lg font-bold text-brand-blue m-0" style="font-family:'Marcellus',serif;">Add Grading Scale</h3>
            <button type="button" onclick="closeGradeModal('addGradeModal')" class="w-8 h-8 flex items-center justify-center rounded-lg bg-slate-100 text-slate-400 hover:text-rose-500 transition-colors text-lg leading-none cursor-pointer">&times;</button>
        </div>

        <form method="POST" action="" class="space-y-4 text-sm" id="addGradeForm">
            <?php echo csrf_field(); ?>
            <div class="grid grid-cols-3 gap-3">
                <div class="space-y-1">
                    <label class="block text-[10px] font-bold uppercase text-slate-500">Grade <span class="text-rose-500">*</span></label>
                    <input type="text" name="grade" required maxlength="10" placeholder="A" autocomplete="off"
                           class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-2.5 py-2 text-sm text-center font-bold text-brand-blue outline-none focus:border-brand-blue">
                </div>
                <div class="space-y-1">
                    <label class="block text-[10px] font-bold uppercase text-slate-500">Min % <span class="text-rose-500">*</span></label>
                    <input type="number" step="0.5" min="0" max="100" name="min_score" required placeholder="70"
                           class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-2.5 py-2 text-sm text-center font-mono text-slate-700 outline-none focus:border-brand-blue">
                </div>
                <div class="space-y-1">
                    <label class="block text-[10px] font-bold uppercase text-slate-500">Max % <span class="text-rose-500">*</span></label>
                    <input type="number" step="0.5" min="0" max="100" name="max_score" required placeholder="100"
                           class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-2.5 py-2 text-sm text-center font-mono text-slate-700 outline-none focus:border-brand-blue">
                </div>
            </div>

            <div class="space-y-1">
                <label class="block text-[10px] font-bold uppercase text-slate-500">Standard Remark <span class="text-rose-500">*</span></label>
                <input type="text" name="remarks" required maxlength="120" placeholder="Excellent, Credit, Pass..."
                       class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-3 py-2 text-sm text-slate-700 outline-none focus:border-brand-blue">
            </div>

            <p id="addGradeError" class="hidden text-[11px] text-rose-600 bg-rose-50 border border-rose-100 rounded-lg px-2.5 py-1.5 m-0"></p>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                <button type="button" onclick="closeGradeModal('addGradeModal')"
                        class="px-4 py-2 rounded-lg bg-slate-100 text-slate-600 text-xs font-semibold hover:bg-slate-200 transition-colors cursor-pointer">
                    Cancel
                </button>
                <button type="submit" name="add_grade"
                        class="inline-flex items-center justify-center gap-1.5 px-4 py-2 bg-emerald-700 hover:bg-emerald-800 text-white rounded-lg text-xs font-bold transition-all shadow-sm cursor-pointer">
                    <i class="fas fa-check"></i> Register Scale
                </button>
            </div>
        </form>
    </div>
</div>

<!-- =========================== EDIT GRADE MODAL =========================== -->
<div class="modal-overlay hidden" id="editGradeModal">
    <div class="modal-box !max-w-md">
        <div class="flex justify-between items-center mb-4 pb-3 border-b border-slate-100">
            <h3 class="text-lg font-bold text-brand-blue m-0" style="font-family:'Marcellus',serif;">Edit Grading Scale</h3>
            <button type="button" onclick="closeGradeModal('editGradeModal')" class="w-8 h-8 flex items-center justify-center rounded-lg bg-slate-100 text-slate-400 hover:text-rose-500 transition-colors text-lg leading-none cursor-pointer">&times;</button>
        </div>

        <form method="POST" action="" class="space-y-4 text-sm" id="editGradeForm">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="grade_id" id="edit_grade_id">

            <div class="grid grid-cols-3 gap-3">
                <div class="space-y-1">
                    <label class="block text-[10px] font-bold uppercase text-slate-500">Grade <span class="text-rose-500">*</span></label>
                    <input type="text" name="grade" id="edit_grade_label" required maxlength="10" autocomplete="off"
                           class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-2.5 py-2 text-sm text-center font-bold text-brand-blue outline-none focus:border-brand-blue">
                </div>
                <div class="space-y-1">
                    <label class="block text-[10px] font-bold uppercase text-slate-500">Min % <span class="text-rose-500">*</span></label>
                    <input type="number" step="0.5" min="0" max="100" name="min_score" id="edit_min_score" required
                           class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-2.5 py-2 text-sm text-center font-mono text-slate-700 outline-none focus:border-brand-blue">
                </div>
                <div class="space-y-1">
                    <label class="block text-[10px] font-bold uppercase text-slate-500">Max % <span class="text-rose-500">*</span></label>
                    <input type="number" step="0.5" min="0" max="100" name="max_score" id="edit_max_score" required
                           class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-2.5 py-2 text-sm text-center font-mono text-slate-700 outline-none focus:border-brand-blue">
                </div>
            </div>

            <div class="space-y-1">
                <label class="block text-[10px] font-bold uppercase text-slate-500">Standard Remark <span class="text-rose-500">*</span></label>
                <input type="text" name="remarks" id="edit_remarks" required maxlength="120"
                       class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-3 py-2 text-sm text-slate-700 outline-none focus:border-brand-blue">
            </div>

            <p id="editGradeError" class="hidden text-[11px] text-rose-600 bg-rose-50 border border-rose-100 rounded-lg px-2.5 py-1.5 m-0"></p>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                <button type="button" onclick="closeGradeModal('editGradeModal')"
                        class="px-4 py-2 rounded-lg bg-slate-100 text-slate-600 text-xs font-semibold hover:bg-slate-200 transition-colors cursor-pointer">
                    Cancel
                </button>
                <button type="submit" name="edit_grade"
                        class="inline-flex items-center justify-center gap-1.5 px-4 py-2 bg-brand-blue hover:bg-[#022c61] text-white rounded-lg text-xs font-bold transition-all shadow-sm cursor-pointer">
                    <i class="fas fa-save"></i> Save Changes
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ========================== DELETE GRADE MODAL ========================== -->
<div class="modal-overlay hidden" id="deleteGradeModal">
    <div class="modal-box !max-w-sm">
        <div class="flex flex-col items-center text-center gap-3">
            <div class="w-12 h-12 rounded-full bg-rose-50 border border-rose-100 flex items-center justify-center">
                <i class="fas fa-trash-alt text-rose-500"></i>
            </div>
            <h3 class="text-base font-bold text-brand-blue m-0" style="font-family:'Marcellus',serif;">Remove Grading Scale?</h3>
            <p class="text-xs text-slate-500 leading-relaxed m-0">
                Grade <strong id="delete_grade_label" class="text-brand-blue font-mono"></strong> will be deleted from the active scale.
                Existing recorded marks are not altered, but this band will no longer be used to derive grades.
            </p>
        </div>

        <form method="POST" action="" class="flex items-center justify-center gap-2 mt-5 pt-4 border-t border-slate-100" id="deleteGradeForm">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="grade_id" id="delete_grade_id">
            <button type="button" onclick="closeGradeModal('deleteGradeModal')"
                    class="px-4 py-2 rounded-lg bg-slate-100 text-slate-600 text-xs font-semibold hover:bg-slate-200 transition-colors cursor-pointer">
                Keep Scale
            </button>
            <button type="submit" name="delete_grade"
                    class="inline-flex items-center justify-center gap-1.5 px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-lg text-xs font-bold transition-all shadow-sm cursor-pointer">
                <i class="fas fa-trash-alt"></i> Delete Scale
            </button>
        </form>
    </div>
</div>

<script>
    function closeGradeModal(id) {
        var m = document.getElementById(id);
        if (!m) { return; }
        m.classList.add('hidden');
        m.classList.remove('open');
        if (typeof closeModal === 'function') { closeModal(id); }
    }

    function showGradeModal(id) {
        var m = document.getElementById(id);
        if (!m) { return; }
        m.classList.remove('hidden');
        m.classList.add('open');
        if (typeof openModal === 'function') { openModal(id); } else { m.style.display = 'flex'; }
    }

    function openAddGradeModal() {
        var form = document.getElementById('addGradeForm');
        if (form) { form.reset(); }
        var err = document.getElementById('addGradeError');
        if (err) { err.classList.add('hidden'); }
        showGradeModal('addGradeModal');
        var first = document.querySelector('#addGradeForm input[name="grade"]');
        if (first) { setTimeout(function () { first.focus(); }, 50); }
    }

    function openEditGradeModal(data) {
        if (!data || typeof data !== 'object') { return; }
        document.getElementById('edit_grade_id').value    = data.id || '';
        document.getElementById('edit_grade_label').value = data.grade || '';
        document.getElementById('edit_min_score').value   = (data.min_score === null || data.min_score === undefined) ? '' : data.min_score;
        document.getElementById('edit_max_score').value   = (data.max_score === null || data.max_score === undefined) ? '' : data.max_score;
        document.getElementById('edit_remarks').value     = data.remarks || '';

        var err = document.getElementById('editGradeError');
        if (err) { err.classList.add('hidden'); }

        showGradeModal('editGradeModal');
        var first = document.getElementById('edit_grade_label');
        if (first) { setTimeout(function () { first.focus(); }, 50); }
    }

    function openDeleteGradeModal(data) {
        if (!data || typeof data !== 'object') { return; }
        document.getElementById('delete_grade_id').value = data.id || '';
        document.getElementById('delete_grade_label').textContent = data.grade || '';
        showGradeModal('deleteGradeModal');
    }

    /*
     * Client-side guard mirroring grading_rule_validate() on the server.
     * The server stays authoritative; this only saves a round trip on the
     * obvious mistakes (empty fields, min > max, out-of-range values).
     */
    function validateGradeForm(formId, errorId) {
        var form = document.getElementById(formId);
        var err  = document.getElementById(errorId);
        if (!form || !err) { return true; }

        var grade = (form.querySelector('[name="grade"]').value || '').trim();
        var rem   = (form.querySelector('[name="remarks"]').value || '').trim();
        var min   = parseFloat(form.querySelector('[name="min_score"]').value);
        var max   = parseFloat(form.querySelector('[name="max_score"]').value);
        var msg   = '';

        if (grade === '')                          { msg = 'Grade label is required.'; }
        else if (rem === '')                       { msg = 'Standard remark is required.'; }
        else if (isNaN(min) || isNaN(max))         { msg = 'Minimum and maximum scores are both required.'; }
        else if (min < 0 || max > 100)             { msg = 'Scores must fall between 0 and 100.'; }
        else if (min > max)                        { msg = 'Minimum score cannot be greater than the maximum score.'; }

        if (msg !== '') {
            err.textContent = msg;
            err.classList.remove('hidden');
            return false;
        }
        err.classList.add('hidden');
        return true;
    }

    document.getElementById('addGradeForm').addEventListener('submit', function (e) {
        if (!validateGradeForm('addGradeForm', 'addGradeError')) { e.preventDefault(); }
    });
    document.getElementById('editGradeForm').addEventListener('submit', function (e) {
        if (!validateGradeForm('editGradeForm', 'editGradeError')) { e.preventDefault(); }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            ['addGradeModal', 'editGradeModal', 'deleteGradeModal'].forEach(closeGradeModal);
        }
    });

    // Deep link support: /manage/results/settings?delete_grade=ID opens the
    // confirmation modal instead of deleting on GET (see the PHP handler).
    (function () {
        var params = new URLSearchParams(window.location.search);
        var gid = params.get('delete_grade');
        if (!gid) { return; }
        var found = null;
        document.querySelectorAll('button[onclick^="openDeleteGradeModal"]').forEach(function (b) {
            var m = /openDeleteGradeModal\((.*)\)/.exec(b.getAttribute('onclick') || '');
            if (!m) { return; }
            try {
                var d = JSON.parse(m[1]);
                if (String(d.id) === String(gid)) { found = d; }
            } catch (err) { /* ignore malformed */ }
        });
        if (found) { openDeleteGradeModal(found); }
    })();
</script>

<?php render_footer(); ?>
