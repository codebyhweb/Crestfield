<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Students.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Fetch all active staff
$db->query("SELECT s.*, se.role as employment_role 
            FROM staff s 
            LEFT JOIN staff_employment se ON s.id = se.staff_id
            WHERE s.status = 'Active' 
            ORDER BY s.first_name ASC, s.last_name ASC");
$teachers = $db->resultSet() ?: [];

render_header("Staff Academic Assignment");
?>

<div class="space-y-6 pb-20">

    <!-- PAGE HEADER WITH GOLD BAR ACCENT -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Academic Assignment Workspace</h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">Assign curriculum classes and syllabus subjects to instructional personnel.</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <a href="/manage/staff" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
                <i class="fas fa-arrow-left text-xs"></i> Staff Directory
            </a>
            <span class="pill pill-info"><?php echo count($teachers); ?> Active Staff</span>
        </div>
    </div>

    <!-- MAIN TWO-COLUMN WORKSPACE: EQUAL HEIGHT CARDS WITH INTERNAL SCROLL -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-stretch">

        <!-- LEFT CARD: SELECT EDUCATOR (4 COLS) -->
        <div class="lg:col-span-4 flex flex-col">
            <div class="card p-0 flex flex-col" style="height: 700px; max-height: calc(100vh - 160px); min-height: 520px; overflow: hidden !important; padding: 0 !important; margin-bottom: 0;">
                <div class="p-4 border-b border-[#E6E8EC] bg-white flex items-center justify-between">
                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 m-0">Select Educator</h3>
                    </div>
                    <span class="text-xs font-semibold text-slate-400"><?php echo count($teachers); ?> available</span>
                </div>

                <div class="p-3 border-b border-slate-100 bg-slate-50/60">
                    <div class="relative">
                        <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                        <input type="text" id="staffSearchInput" onkeyup="filterStaffList()" placeholder="Filter educators..." class="w-full bg-white border border-slate-200 rounded-xl pl-8 pr-3 py-1.5 text-xs outline-none focus:border-brand-blue transition-all">
                    </div>
                </div>

                <div class="overflow-y-auto flex-grow p-2 space-y-1.5 custom-scrollbar" id="staffButtonsList">
                    <?php if (empty($teachers)): ?>
                        <div class="p-8 text-center text-slate-400 text-xs">
                            <i class="fas fa-user-slash text-2xl text-slate-300 mb-2 block"></i>
                            No active staff available.
                        </div>
                    <?php else: ?>
                        <?php foreach ($teachers as $index => $t): ?>
                        <?php 
                            $fullName = trim(($t->first_name ?? '') . ' ' . ($t->last_name ?? ''));
                            $initials = portal_name_initials($fullName, 'ST');
                            $roleName = !empty($t->employment_role) ? $t->employment_role : 'Educator';
                        ?>
                        <button type="button" 
                                onclick="loadStaffAcademics(<?php echo $t->id; ?>, this)" 
                                class="staff--btn w-full text-left p-3 rounded-xl flex items-center justify-between transition-all border border-transparent cursor-pointer <?php echo ($index === 0) ? 'bg-brand-blue/5 border-brand-blue/20 shadow-sm is-active' : 'hover:bg-slate-50'; ?>"
                                data-id="<?php echo $t->id; ?>"
                                data-name="<?php echo htmlspecialchars(strtolower($fullName . ' ' . $t->staff_id)); ?>">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-10 h-10 rounded-xl border border-slate-200 overflow-hidden bg-white text-brand-blue flex items-center justify-center font-bold text-xs shrink-0 staff-avatar">
                                    <?php if (passport_url((string) ($t->passport ?? '')) !== ''): ?>
                                        <img src="<?php echo htmlspecialchars(passport_url((string) $t->passport), ENT_QUOTES, 'UTF-8'); ?>" alt="" class="w-full h-full object-cover">
                                    <?php else: ?>
                                        <span><?php echo htmlspecialchars($initials); ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-slate-800 truncate staff-name"><?php echo htmlspecialchars($fullName); ?></div>
                                    <div class="text-[11px] text-slate-400 font-mono mt-0.5"><?php echo htmlspecialchars($t->staff_id); ?> &middot; <span class="text-slate-500 font-sans font-medium"><?php echo htmlspecialchars($roleName); ?></span></div>
                                </div>
                            </div>
                            <span class="active-indicator w-2 h-2 rounded-full shrink-0 <?php echo ($index === 0) ? 'bg-[#FDC801]' : 'bg-transparent'; ?>"></span>
                        </button>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- RIGHT CARD: ASSIGNMENT TOGGLES (8 COLS) -->
        <div class="lg:col-span-8 flex flex-col">
            <div class="card p-0 flex flex-col" style="height: 700px; max-height: calc(100vh - 160px); min-height: 520px; overflow: hidden !important; padding: 0 !important; margin-bottom: 0; background: white;">
                
                <!-- Card Header -->
                <div class="p-5 border-b border-[#E6E8EC] flex flex-wrap items-center justify-between gap-3 bg-white">
                    <div>
                        <h3 class="text-lg font-bold text-slate-800 m-0 leading-tight" id="selectedStaffName" style="font-family:'Marcellus',serif;">
                            Loading Profile...
                        </h3>
                        <p class="text-xs text-[#5a6678] m-0 mt-0.5">Toggle classes and subjects to attach or detach them from this educator's schedule.</p>
                    </div>
                    <div id="saveStatus" class="hidden flex items-center gap-1.5 text-emerald-700 text-xs font-semibold bg-emerald-50 border border-emerald-200 px-3 py-1 rounded-full shadow-sm">
                        <i class="fas fa-check-circle"></i>
                        <span>Saved</span>
                    </div>
                </div>

                <!-- Tabs Switcher -->
                <div class="flex border-b border-slate-200 bg-slate-50/50">
                    <button type="button" onclick="switchTab('classes')" id="tab-classes" class="flex-1 py-3 px-4 text-xs font-bold uppercase tracking-wider transition-all border-b-2 border-brand-blue text-brand-blue cursor-pointer flex items-center justify-center gap-2">
                        <i class="fas fa-chalkboard"></i> Classes &amp; Subjects
                    </button>
                </div>

                <!-- Scrollable Content Area -->
                <div class="p-6 flex-grow overflow-y-auto custom-scrollbar bg-slate-50/30">

                    <!-- One card per class; tick the subjects taught IN THAT CLASS -->
                    <div class="space-y-4" id="classesContainer">
                        <div class="py-20 text-center">
                            <div class="w-8 h-8 border-3 border-brand-blue border-t-transparent rounded-full animate-spin mx-auto mb-3"></div>
                            <p class="text-xs font-semibold text-slate-400">Loading Classes...</p>
                        </div>
                    </div>

                </div>
            </div>
        </div>

    </div>
</div>

<script>
/*
 * Assignment model
 * ----------------
 * A teacher teaches a specific SUBJECT in a specific CLASS:
 *
 *     SS 1 → Mathematics
 *     SS 2 → Biology, Physics
 *     SS 3 → Physics, Chemistry
 *
 * Each class card below lists only that class's curriculum, and every tick is
 * saved as one (class, subject) pair. Ticking Physics under SS 2 does NOT tick
 * it under SS 3 — that was the old cross-product bug.
 */
let currentStaffId = null;
let classSubjectMap = {};   // classId -> [ subject rows the class offers ]
let staffPairs = {};        // classId -> [ subject ids the teacher teaches ]

function filterStaffList() {
    const q = document.getElementById('staffSearchInput').value.toLowerCase().trim();
    const items = document.querySelectorAll('.staff--btn');
    items.forEach(item => {
        const text = item.getAttribute('data-name') || '';
        item.style.display = text.includes(q) ? 'flex' : 'none';
    });
}

function switchTab() {
    // Single unified view: classes and their subjects together.
}

async function loadStaffAcademics(staffId, btn) {
    currentStaffId = staffId;

    // Update active state in sidebar
    document.querySelectorAll('.staff--btn').forEach(b => {
        b.classList.remove('bg-brand-blue/5', 'border-brand-blue/20', 'shadow-sm', 'is-active');
        const ind = b.querySelector('.active-indicator');
        if (ind) ind.classList.replace('bg-[#FDC801]', 'bg-transparent');
    });

    btn.classList.add('bg-brand-blue/5', 'border-brand-blue/20', 'shadow-sm', 'is-active');
    const indicator = btn.querySelector('.active-indicator');
    if (indicator) indicator.classList.replace('bg-transparent', 'bg-[#FDC801]');

    const staffName = btn.querySelector('.staff-name').innerText;
    document.getElementById('selectedStaffName').innerText = staffName;

    const container = document.getElementById('classesContainer');
    container.innerHTML = `
        <div class="py-20 text-center">
            <div class="w-8 h-8 border-3 border-brand-blue border-t-transparent rounded-full animate-spin mx-auto mb-3"></div>
            <p class="text-xs font-semibold text-slate-400">Fetching Assignments...</p>
        </div>
    `;

    try {
        const [mapRes, assignRes] = await Promise.all([
            fetch('/api/manage/class-subject-mapping.php?class_id=0'),
            fetch(`/api/manage/staff-academic-mapping.php?staff_id=${staffId}`)
        ]);

        const assignData = await assignRes.json();

        if (!assignData.success) {
            container.innerHTML = `<p class="text-center text-rose-500 text-xs py-10">${assignData.message || 'Failed to load.'}</p>`;
            return;
        }

        staffPairs = assignData.pairs || {};

        /*
         * The assignment API returns every subject row once. Reuse it to build
         * the per-class curriculum map so we do not make one request per class.
         * `class_subjects` is fetched per class below, in parallel.
         */
        const classCurriculum = await Promise.all(
            (assignData.classes || []).map(async (c) => {
                try {
                    const r = await fetch(`/api/manage/class-subject-mapping.php?class_id=${c.id}`);
                    const d = await r.json();
                    if (d.success && Array.isArray(d.subjects)) {
                        return [c.id, d.subjects.filter(s => Number(s.assigned) > 0)];
                    }
                } catch (e) { /* ignore */ }
                return [c.id, []];
            })
        );

        classSubjectMap = Object.fromEntries(classCurriculum);
        window.__classes = assignData.classes || [];

        renderClasses(window.__classes);
    } catch (error) {
        console.error(error);
        container.innerHTML = `<p class="text-center text-rose-500 text-xs py-10">Network or synchronization error.</p>`;
    }
}

function renderClasses(classes) {
    const container = document.getElementById('classesContainer');

    if (!classes || classes.length === 0) {
        container.innerHTML = `<p class="text-center text-slate-400 text-xs py-8">No classes registered.</p>`;
        return;
    }

    /*
     * A teacher with 14 classes × 10 subjects used to render ~140 checkboxes in
     * one endless scroll. Each class is now a compact row showing only WHAT is
     * assigned; the tick list lives in a modal so the page stays short.
     */
    container.innerHTML = classes.map(c => {
        const subjects = classSubjectMap[c.id] || [];
        const ticked = staffPairs[c.id] || [];
        const anyTicked = ticked.length > 0;
        const names = subjects
            .filter(s => ticked.includes(Number(s.id)))
            .map(s => s.subject_name);

        const summary = names.length === 0
            ? '<span class="text-[11px] text-slate-400 italic">No subjects assigned yet</span>'
            : names.map(n => `<span class="inline-flex items-center px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10.5px] font-semibold">${n}</span>`).join(' ');

        return `
        <div class="rounded-xl border ${anyTicked ? 'border-brand-blue/30' : 'border-slate-200'} bg-white px-4 py-3 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-9 h-9 rounded-lg ${anyTicked ? 'bg-brand-blue/10 text-brand-blue' : 'bg-slate-100 text-slate-400'} flex items-center justify-center shrink-0">
                    <i class="fas fa-chalkboard text-sm"></i>
                </div>
                <div class="min-w-0">
                    <h5 class="text-sm font-bold text-slate-800 m-0 truncate">${c.display_name}</h5>
                    <div class="flex flex-wrap items-center gap-1.5 mt-1">
                        ${summary}
                        ${anyTicked ? `<span class="text-[10px] text-slate-400 font-medium">&middot; ${ticked.length} of ${subjects.length}</span>` : ''}
                    </div>
                </div>
            </div>
            <button type="button" onclick="openClassModal(${c.id})"
                    class="shrink-0 inline-flex items-center gap-1.5 px-3 h-8 rounded-lg text-[11.5px] font-bold border-0 cursor-pointer ${anyTicked ? 'bg-brand-blue text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'}">
                <i class="fas fa-pen-to-square text-[10px]"></i> Manage
            </button>
        </div>`;
    }).join('');
}

/** Open the per-class subject picker. */
function openClassModal(classId) {
    const subjects = classSubjectMap[classId] || [];
    const ticked = staffPairs[classId] || [];
    const cls = (window.__classes || []).find(c => Number(c.id) === Number(classId));

    document.getElementById('classModalTitle').textContent = cls ? cls.display_name : 'Subjects';
    const body = document.getElementById('classModalBody');

    if (subjects.length === 0) {
        body.innerHTML = `<p class="text-[12px] text-slate-500 m-0">This class has no subjects mapped yet. Add them under <strong>Academics &rarr; Class Subjects</strong>.</p>`;
    } else {
        body.innerHTML = subjects.map(s => `
            <label class="flex items-center justify-between gap-3 px-3 py-2.5 rounded-lg border ${ticked.includes(Number(s.id)) ? 'border-emerald-200 bg-emerald-50/50' : 'border-slate-200 bg-white'} hover:border-brand-blue/40 transition-all cursor-pointer">
                <span class="text-[12.5px] font-semibold text-slate-700 truncate">${s.subject_name}</span>
                <input type="checkbox"
                       class="accent-[#006808] w-4 h-4 cursor-pointer"
                       data-class-id="${classId}"
                       data-subject-id="${s.id}"
                       ${ticked.includes(Number(s.id)) ? 'checked' : ''}
                       onchange="togglePair(this)">
            </label>`).join('');
    }

    body.innerHTML = `<div class="grid gap-2" style="grid-template-columns:repeat(2,minmax(0,1fr));">${body.innerHTML}</div>`;
    document.getElementById('classModalFooter').textContent =
        `${ticked.length} of ${subjects.length} subject${subjects.length === 1 ? '' : 's'} assigned`;

    const modal = document.getElementById('classModal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    document.body.style.overflow = 'hidden';
}

function closeClassModal() {
    const modal = document.getElementById('classModal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    document.body.style.overflow = '';
    // Refresh the summary row behind the modal.
    renderClasses(window.__classes || []);
}

async function togglePair(checkbox) {
    const classId   = Number(checkbox.getAttribute('data-class-id'));
    const subjectId = Number(checkbox.getAttribute('data-subject-id'));
    const wanted    = checkbox.checked;
    const status    = document.getElementById('saveStatus');

    try {
        const response = await fetch('/api/manage/staff-academic-mapping.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                staff_id:   currentStaffId,
                type:       'pair',
                class_id:   classId,
                subject_id: subjectId,
                assigned:   wanted
            })
        });
        const data = await response.json();

        if (data.success) {
            if (!staffPairs[classId]) { staffPairs[classId] = []; }
            if (wanted) {
                if (!staffPairs[classId].includes(subjectId)) { staffPairs[classId].push(subjectId); }
            } else {
                staffPairs[classId] = staffPairs[classId].filter(id => id !== subjectId);
            }
            checkbox.closest('label').className =
                'flex items-center justify-between gap-3 px-3 py-2.5 rounded-lg border ' +
                (wanted ? 'border-emerald-200 bg-emerald-50/50' : 'border-slate-200 bg-white') +
                ' hover:border-brand-blue/40 transition-all cursor-pointer';

            // Keep the modal footer honest while ticking.
            const foot = document.getElementById('classModalFooter');
            if (foot) {
                const total = (classSubjectMap[classId] || []).length;
                foot.textContent = `${staffPairs[classId].length} of ${total} subject${total === 1 ? '' : 's'} assigned`;
            }

            status.classList.remove('hidden');
            setTimeout(() => status.classList.add('hidden'), 1800);
        } else {
            checkbox.checked = !wanted;
            alert(data.message || 'Failed to update assignment.');
        }
    } catch (error) {
        console.error('Toggle failed', error);
        checkbox.checked = !wanted;
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const firstBtn = document.querySelector('.staff--btn');
    if (firstBtn) firstBtn.click();
});
</script>

<style>
.custom-scrollbar::-webkit-scrollbar { width: 5px; }
.custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
.custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
.custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
</style>

<!-- Per-class subject picker. Kept out of the flow so 14 classes stay scannable. -->
<!-- NOTE: visibility is driven by the `hidden` class, NOT inline display, because a
     Tailwind `flex` utility would otherwise win over `style="display:none"` and the
     invisible overlay would swallow every click on the page. -->
<div id="classModal" class="hidden fixed inset-0 z-[999] bg-slate-900/50 items-center justify-center p-4" onclick="if(event.target===this) closeClassModal();">
    <div class="bg-white w-full max-w-2xl rounded-2xl shadow-2xl flex flex-col" style="max-height:85vh;">
        <div class="flex items-start justify-between gap-4 px-5 py-4 border-b border-[#E6E8EC]">
            <div class="min-w-0">
                <h3 class="m-0 text-base font-bold truncate" id="classModalTitle" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Subjects</h3>
                <p class="m-0 mt-0.5 text-[11.5px] text-[#9aa3b0]">Tick every subject this educator teaches in this class.</p>
            </div>
            <button type="button" onclick="closeClassModal()" class="shrink-0 w-8 h-8 rounded-lg border border-[#E6E8EC] bg-white text-slate-500 hover:bg-slate-50 cursor-pointer">
                <i class="fas fa-xmark"></i>
            </button>
        </div>
        <div class="px-5 py-4 overflow-y-auto custom-scrollbar flex-grow" id="classModalBody"></div>
        <div class="flex items-center justify-between gap-3 px-5 py-3 border-t border-[#E6E8EC] bg-slate-50/60">
            <span class="text-[11.5px] font-semibold text-[#5a6678]" id="classModalFooter"></span>
            <button type="button" onclick="closeClassModal()" class="inline-flex items-center gap-2 h-9 px-4 rounded-xl text-white text-[12px] font-bold border-0 cursor-pointer" style="background:var(--brand-blue);">
                <i class="fas fa-check text-[10px]"></i> Done
            </button>
        </div>
    </div>
</div>

<?php render_footer(); ?>
