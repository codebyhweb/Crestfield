<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

// Canonical path: /manage/academics/class-subjects/{class uuid}
adminRouteCanonicalize('class-subjects.php');
$selectedClassUuid = adminRouteIdentifier('class-subjects.php');

$db = new Database();

// Fetch all classes ordered by ID (Pre Nursery to SS 3)
$classes = getFilteredClasses('', 'c.id ASC');

// Fetch all subjects
$db->query("SELECT * FROM subjects ORDER BY subject_name ASC");
$subjects = $db->resultSet();

render_header("Subject Mapping");
?>

<div class="pb-20">

    <!-- PAGE HEADER -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Subject Mapping</h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">Assign curriculum subjects and electives to individual classes.</p>
            </div>
        </div>
        <div class="flex items-center gap-3">
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-50 text-blue-800 rounded-xl text-xs font-semibold border border-blue-100">
                <i class="fas fa-layer-group text-[11px]"></i> Classes: <strong><?php echo count($classes); ?></strong>
            </span>
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-amber-50 text-amber-800 rounded-xl text-xs font-semibold border border-amber-100">
                <i class="fas fa-book text-[11px]"></i> Subjects: <strong><?php echo count($subjects); ?></strong>
            </span>
        </div>
    </div>

    <style>
    .custom-scrollbar::-webkit-scrollbar {
        width: 6px;
    }
    .custom-scrollbar::-webkit-scrollbar-track {
        background: #f8fafc;
    }
    .custom-scrollbar::-webkit-scrollbar-thumb {
        background: #cbd5e1;
        border-radius: 999px;
    }
    .custom-scrollbar::-webkit-scrollbar-thumb:hover {
        background: #94a3b8;
    }
    </style>

    <!-- MAIN TWO COLUMN WORKSPACE -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-stretch">

        <!-- LEFT COLUMN: CLASS SELECTOR -->
        <div class="lg:col-span-4">
            <div class="card p-0 flex flex-col" style="height: 660px; max-height: calc(100vh - 160px); min-height: 520px; overflow: hidden !important; padding: 0 !important; margin-bottom: 0;">
                <div class="p-4 bg-slate-50 border-b border-[#E6E8EC] flex items-center justify-between shrink-0">
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Select Class</span>
                    <span class="text-xs text-slate-400 font-medium"><?php echo count($classes); ?> available</span>
                </div>
                <div class="flex-1 overflow-y-auto divide-y divide-slate-100 custom-scrollbar" id="classList" style="min-height: 0;">
                    <?php foreach ($classes as $index => $c): 
                        $displayName = htmlspecialchars($c->class_name . ($c->arm ? ' ' . $c->arm : ''));
                        $sectionBadge = match(true) {
                            str_contains($c->section, 'Nursery') => 'bg-amber-50 text-amber-700 border-amber-200',
                            str_contains($c->section, 'Primary') => 'bg-blue-50 text-blue-700 border-blue-200',
                            str_contains($c->section, 'Junior') => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                            str_contains($c->section, 'Senior') => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                            default => 'bg-slate-50 text-slate-700 border-slate-200'
                        };
                    ?>
                        <button onclick="loadClassSubjects(<?php echo $c->id; ?>, this, '<?php echo addslashes($displayName); ?>', '<?php echo addslashes($c->section); ?>')" 
                                class="class-btn w-full text-left px-4 py-3.5 flex items-center justify-between transition-all border-l-4 <?php echo ($index === 0) ? 'bg-slate-50/80 border-l-[#FDC801]' : 'border-l-transparent hover:bg-slate-50/50'; ?>"
                                data-id="<?php echo $c->id; ?>">
                            <div class="flex items-center gap-3">
                                <div class="w-9 h-9 rounded-xl flex items-center justify-center font-bold text-xs <?php echo ($index === 0) ? 'bg-brand-blue text-[#FDC801]' : 'bg-slate-100 text-slate-600'; ?> class-icon transition-all">
                                    <i class="fas fa-graduation-cap"></i>
                                </div>
                                <div>
                                    <div class="text-sm font-bold text-slate-800 class-title"><?php echo $displayName; ?></div>
                                    <div class="text-xs text-slate-400"><?php echo htmlspecialchars($c->section); ?></div>
                                </div>
                            </div>
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold border <?php echo $sectionBadge; ?>">
                                <?php echo htmlspecialchars($c->section); ?>
                            </span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- RIGHT COLUMN: SUBJECTS GRID -->
        <div class="lg:col-span-8">
            <div class="card p-0 flex flex-col" style="height: 660px; max-height: calc(100vh - 160px); min-height: 520px; overflow: hidden !important; padding: 0 !important; margin-bottom: 0;">
                <!-- Workspace Header -->
                <div class="p-5 bg-white border-b border-[#E6E8EC] flex flex-wrap items-center justify-between gap-3 shrink-0">
                    <div>
                        <h3 class="text-lg font-bold text-brand-blue m-0" id="selectedClassName" style="font-family:'Marcellus',serif;">
                            Loading Class Curriculum...
                        </h3>
                        <p class="text-xs text-slate-400 m-0 mt-0.5">Toggle subjects to attach or detach them from this class syllabus.</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <div id="saveToast" class="hidden inline-flex items-center gap-1.5 px-3 py-1 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-lg text-xs font-semibold animate-fade">
                            <i class="fas fa-check-circle"></i> Saved
                        </div>
                    </div>
                </div>

                <!-- Subjects Container (Scrollable) -->
                <div class="flex-1 overflow-y-auto p-5 custom-scrollbar" style="min-height: 0;">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5" id="subjectsContainer">
                        <div class="col-span-full py-16 text-center">
                            <div class="w-8 h-8 border-2 border-slate-200 border-t-brand-blue rounded-full animate-spin mx-auto mb-3"></div>
                            <p class="text-xs font-semibold text-slate-400">Loading curriculum mapping...</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
let currentClassId = null;

async function loadClassSubjects(classId, btn, className, sectionName) {
    currentClassId = classId;
    
    // Update button states
    document.querySelectorAll('.class-btn').forEach(b => {
        b.classList.remove('bg-slate-50/80', 'border-l-[#FDC801]');
        b.classList.add('border-l-transparent');
        const icon = b.querySelector('.class-icon');
        if (icon) {
            icon.classList.remove('bg-brand-blue', 'text-[#FDC801]');
            icon.classList.add('bg-slate-100', 'text-slate-600');
        }
    });

    btn.classList.add('bg-slate-50/80', 'border-l-[#FDC801]');
    btn.classList.remove('border-l-transparent');
    const activeIcon = btn.querySelector('.class-icon');
    if (activeIcon) {
        activeIcon.classList.remove('bg-slate-100', 'text-slate-600');
        activeIcon.classList.add('bg-brand-blue', 'text-[#FDC801]');
    }

    document.getElementById('selectedClassName').innerText = `${className} — Curriculum`;

    const container = document.getElementById('subjectsContainer');
    container.innerHTML = `
        <div class="col-span-full py-16 text-center">
            <div class="w-8 h-8 border-2 border-slate-200 border-t-brand-blue rounded-full animate-spin mx-auto mb-3"></div>
            <p class="text-xs font-semibold text-slate-400">Fetching subjects for ${className}...</p>
        </div>
    `;

    try {
        const response = await fetch(`/api/manage/class-subject-mapping.php?class_id=${classId}`);
        const data = await response.json();

        if (data.success) {
            renderSubjects(data.subjects);
        } else {
            container.innerHTML = `<p class="col-span-full text-center text-rose-500 font-medium text-xs py-10">${data.message || 'Failed to load subjects'}</p>`;
        }
    } catch (error) {
        container.innerHTML = `<p class="col-span-full text-center text-rose-500 font-medium text-xs py-10">Unable to save curriculum. Please retry.</p>`;
    }
}

function renderSubjects(subjects) {
    const container = document.getElementById('subjectsContainer');
    if (!subjects || subjects.length === 0) {
        container.innerHTML = `<div class="col-span-full text-center py-10 text-slate-400 text-xs">No subjects found in curriculum. Add subjects first.</div>`;
        return;
    }

    container.innerHTML = subjects.map(s => {
        const isAssigned = parseInt(s.assigned) > 0;
        const catBadge = (s.category === 'Core') ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-purple-50 text-purple-700 border-purple-200';
        return `
            <div class="flex items-center justify-between p-3.5 rounded-xl border ${isAssigned ? 'border-blue-200 bg-blue-50/20' : 'border-slate-200 bg-white'} hover:border-brand-blue/30 transition-all">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-lg ${isAssigned ? 'bg-brand-blue text-[#FDC801]' : 'bg-slate-100 text-slate-400'} flex items-center justify-center text-xs transition-colors">
                        <i class="fas fa-book"></i>
                    </div>
                    <div>
                        <div class="text-xs font-bold text-slate-800">${escapeHtml(s.subject_name)}</div>
                        <div class="flex items-center gap-1.5 mt-0.5">
                            <span class="text-[10px] font-mono text-slate-400">${escapeHtml(s.subject_code || '')}</span>
                            <span class="inline-flex items-center px-1.5 py-0.2 rounded text-[9px] font-semibold border ${catBadge}">${escapeHtml(s.category || 'Core')}</span>
                        </div>
                    </div>
                </div>
                
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="checkbox" class="sr-only peer" ${isAssigned ? 'checked' : ''} onchange="toggleSubject(${s.id}, this.checked, this)">
                    <div class="w-10 h-5 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-brand-blue"></div>
                </label>
            </div>
        `;
    }).join('');
}

function escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/[&<>"']/g, function(m) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
    });
}

async function toggleSubject(subjectId, assigned, checkbox) {
    const toast = document.getElementById('saveToast');
    const parentCard = checkbox.closest('.flex');
    const iconBox = parentCard.querySelector('.w-9');
    
    try {
        const response = await fetch('/api/manage/class-subject-mapping.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ class_id: currentClassId, subject_id: subjectId, assigned: assigned })
        });
        const data = await response.json();

        if (data.success) {
            if (assigned) {
                parentCard.classList.remove('border-slate-200', 'bg-white');
                parentCard.classList.add('border-blue-200', 'bg-blue-50/20');
                iconBox.classList.remove('bg-slate-100', 'text-slate-400');
                iconBox.classList.add('bg-brand-blue', 'text-[#FDC801]');
            } else {
                parentCard.classList.remove('border-blue-200', 'bg-blue-50/20');
                parentCard.classList.add('border-slate-200', 'bg-white');
                iconBox.classList.remove('bg-brand-blue', 'text-[#FDC801]');
                iconBox.classList.add('bg-slate-100', 'text-slate-400');
            }
            toast.classList.remove('hidden');
            setTimeout(() => toast.classList.add('hidden'), 2000);
        } else {
            alert(data.message || 'Failed to update mapping');
            checkbox.checked = !assigned;
        }
    } catch (error) {
        console.error('Toggle failed', error);
        checkbox.checked = !assigned;
    }
}

// Initial Load: trigger first class
document.addEventListener('DOMContentLoaded', () => {
    const firstBtn = document.querySelector('.class-btn');
    if (firstBtn) firstBtn.click();
});
</script>

<?php render_footer(); ?>
