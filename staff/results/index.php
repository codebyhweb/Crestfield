<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmStaffLogin();

$db = new Database();
$staff_id = (int) $_SESSION['staff_id'];

/*
 * Teaching scope.
 *
 * A teacher teaches a specific SUBJECT in a specific CLASS, so both dropdowns
 * are driven by the per-class assignment (`staff_class_subjects`):
 *
 *   Target Class       → the classes this teacher has at least one subject in
 *   Curriculum Subject → only the subjects taught IN THE CHOSEN CLASS
 *
 * Example: SS 1 → Mathematics, SS 2 → Biology + Physics, SS 3 → Physics +
 * Chemistry. Choosing SS 3 offers Physics and Chemistry and nothing else.
 *
 * There is deliberately NO "fall back to all classes/subjects" branch: that
 * used to hand every unassigned teacher the entire school. No classes at all
 * means the page renders the empty state below.
 */
$teachingClasses = staffTeachingClasses($db, $staff_id);
$isClassTeacher  = staffIsClassTeacher($db, $staff_id);

$classOptions = [];
foreach ($teachingClasses as $c) {
    $classOptions[(int) $c->id] = (string) $c->display_name;
}

$scopeEmpty = empty($classOptions);

/*
 * The SUBJECT dropdown is populated after a class is chosen, by
 * `/staff/ajax/get-class-subjects.php`, which returns the intersection of the
 * teacher's assigned subjects and that class's curriculum. Building it here as
 * well would duplicate that rule, so the page only renders the class list.
 */

$upload_enabled = getSetting('result_upload_enabled', '1');

render_header("Results");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Assessment Results Workspace</h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">Select instructional class class and subject to enter continuous assessment and exam marks.</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/staff/academics/classes" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-chalkboard text-xs"></i> My Classes
            </a>
            <a href="/staff/academics/subjects" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-book text-xs"></i> My Subjects
            </a>
        </div>
    </div>

    <?php if ($upload_enabled == '0'): ?>
        <div class="card p-4 bg-rose-50 border-rose-200 mb-6 flex items-start gap-3">
            <div class="w-10 h-10 rounded-xl bg-white border border-rose-200 text-rose-600 flex items-center justify-center shrink-0 shadow-sm mt-0.5">
                <i class="fas fa-lock text-sm"></i>
            </div>
            <div>
                <h4 class="text-xs font-bold text-rose-900 m-0 mb-1">Results Are Locked</h4>
                <p class="text-xs text-rose-700 m-0 leading-relaxed">
                    The administrative office has locked score submissions for this term. Please contact the examination officer or registrar to unlock grading access.
                </p>
            </div>
        </div>
    <?php endif; ?>

    <!-- TARGET SELECTION CARD -->
    <?php if ($scopeEmpty): ?>
        <div class="card p-8 text-center">
            <div class="w-14 h-14 rounded-full mx-auto mb-4 flex items-center justify-center" style="background:#eef2f7; color:var(--brand-blue);">
                <i class="fas fa-lock text-xl"></i>
            </div>
            <h3 class="text-base font-bold m-0 mb-2" style="color:var(--brand-blue); font-family:'Marcellus',serif;">No subjects assigned to you yet</h3>
            <p class="text-sm text-[#5a6678] m-0 mb-1">
                Results entry is limited to the subjects and classes the school assigns to you.
            </p>
            <p class="text-sm text-[#9aa3b0] m-0">
                Ask the school office to assign your subjects under
                <strong>Teachers &amp; Staff &rarr; Assign Academics</strong>.
            </p>
            <?php if ($isClassTeacher): ?>
                <p class="text-xs text-[#9aa3b0] m-0 mt-3">
                    You are marked as a class teacher, but no subjects have been linked yet.
                </p>
            <?php endif; ?>
        </div>
    <?php else: ?>
    <div class="card p-6">
        <h3 class="text-base font-bold text-slate-800 mb-4 m-0 flex items-center gap-2" style="font-family:'Marcellus',serif;">
            <i class="fas fa-crosshairs text-brand-blue"></i> Select Instructional Scope
        </h3>

        <form id="scopeForm" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 items-end" onsubmit="openScoreSheet(event)">
            <!-- Class Selection -->
            <div>
                <label style="margin-top:0;">Target Class <span class="text-red-500">*</span></label>
                <select name="class_id" id="classSelect" required>
                    <option value="">— Select Class —</option>
                    <?php foreach($classOptions as $cid => $cname): ?>
                        <option value="<?php echo (int) $cid; ?>"><?php echo htmlspecialchars($cname); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Subject Selection -->
            <div>
                <label style="margin-top:0;">Curriculum Subject <span class="text-red-500">*</span></label>
                <select name="subject_id" id="subjectSelect" required>
                    <option value="">Choose Class First</option>
                </select>
            </div>

            <!-- Term Selection -->
            <div>
                <label style="margin-top:0;">Academic Term</label>
                <select name="term" id="termSelect">
                    <option value="First Term">First Term</option>
                    <option value="Second Term">Second Term</option>
                    <option value="Third Term">Third Term</option>
                </select>
            </div>

            <!-- Action -->
            <div>
                <button type="submit" <?php echo ($upload_enabled == '0') ? 'disabled' : ''; ?> class="w-full bg-brand-blue hover:bg-brand-blue/90 text-white text-xs font-semibold px-4 h-[42px] rounded-xl shadow transition-all flex items-center justify-center gap-2 cursor-pointer <?php echo ($upload_enabled == '0') ? 'opacity-50 cursor-not-allowed' : ''; ?>">
                    <i class="fas fa-edit text-xs"></i>
                    <span>Open Score Sheet</span>
                </button>
            </div>
        </form>
    </div>

    <!-- PROTOCOL INFO CARDS -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-6">
        <div class="card p-5 flex items-start gap-3.5 bg-slate-50/70 border-slate-200">
            <div class="w-10 h-10 rounded-xl bg-blue-50 border border-blue-200 text-blue-700 flex items-center justify-center shrink-0">
                <i class="fas fa-shield-alt text-base"></i>
            </div>
            <div>
                <h4 class="text-xs font-bold text-slate-800 m-0 mb-1">Grading Ledger Standards</h4>
                <p class="text-xs text-slate-500 m-0 leading-relaxed">
                    Enter Continuous Assessments (CA1, CA2) and terminal examination scores out of the maximum score. All total marks are computed dynamically with automatic letter grade derivation.
                </p>
            </div>
        </div>

        <div class="card p-5 flex items-start gap-3.5 bg-slate-50/70 border-slate-200">
            <div class="w-10 h-10 rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-700 flex items-center justify-center shrink-0">
                <i class="fas fa-save text-base"></i>
            </div>
            <div>
                <h4 class="text-xs font-bold text-slate-800 m-0 mb-1">Draft & Submission Control</h4>
                <p class="text-xs text-slate-500 m-0 leading-relaxed">
                    Scores remain in a revisable draft state until you finalize and commit. Final submissions are locked and sent for administrative terminal report compilation.
                </p>
            </div>
        </div>
    </div>
    <?php endif; ?>

</div>

<?php if (!$scopeEmpty): ?>
<script>
/*
 * The subject list is fetched AFTER a class is chosen, and the endpoint returns
 * ONLY the subjects assigned to this teacher for that class — never the whole
 * curriculum. If nothing comes back the teacher sees an explicit message
 * instead of a silently empty dropdown.
 *
 * Canonical URL: /staff/results/entry/<class>/<subject>
 * The class segment is the class NAME (the dropdown value); the entry page
 * resolves it to a class id. No query string is produced.
 */
(function () {
    var classSelect   = document.getElementById('classSelect');
    var subjectSelect = document.getElementById('subjectSelect');

    if (!classSelect || !subjectSelect) { return; }

    function resetSubjects(message) {
        subjectSelect.innerHTML = '';
        var opt = document.createElement('option');
        opt.value = '';
        opt.textContent = message;
        subjectSelect.appendChild(opt);
        subjectSelect.disabled = (message !== '— Select Subject —');
    }

    function loadSubjects() {
        var classId = classSelect.value;

        if (!classId) {
            resetSubjects('Choose Class First');
            return;
        }

        resetSubjects('Loading subjects…');

        fetch('/staff/ajax/get-class-subjects.php?class_id=' + encodeURIComponent(classId), {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        })
            .then(function (response) {
                if (!response.ok) { throw new Error('HTTP ' + response.status); }
                return response.json();
            })
            .then(function (data) {
                if (!Array.isArray(data) || data.length === 0) {
                    resetSubjects('No subjects assigned for this class');
                    return;
                }

                subjectSelect.innerHTML = '';
                var placeholder = document.createElement('option');
                placeholder.value = '';
                placeholder.textContent = '— Select Subject —';
                subjectSelect.appendChild(placeholder);

                data.forEach(function (sub) {
                    var opt = document.createElement('option');
                    opt.value = sub.id;
                    opt.textContent = sub.subject_name;
                    subjectSelect.appendChild(opt);
                });

                subjectSelect.disabled = false;
            })
            .catch(function (error) {
                console.error('Error fetching subjects:', error);
                resetSubjects('Could not load subjects — try again');
            });
    }

    classSelect.addEventListener('change', loadSubjects);

    // Keep the subject state honest on first paint (no class preselected).
    if (!classSelect.value) {
        resetSubjects('Choose Class First');
    }

    window.openScoreSheet = function (event) {
        event.preventDefault();
        var cls     = classSelect.value;
        var subject = subjectSelect.value;
        var termEl  = document.getElementById('termSelect');
        var term    = termEl ? termEl.value : '';

        if (!cls || !subject) {
            return;
        }

        var url = '/staff/results/entry/'
            + encodeURIComponent(cls) + '/'
            + encodeURIComponent(subject);
        if (term) {
            url += '?term=' + encodeURIComponent(term);
        }
        window.location.href = url;
    };
})();
</script>
<?php endif; ?>

<?php render_footer(); ?>
