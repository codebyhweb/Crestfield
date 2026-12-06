<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

if (!isset($_GET['uuid'])) {
    redirect('/manage/academics/materials', 'Select a material.', 'error');
}
$uuid = $_GET['uuid'];

$db = new Database();

// Fetch Material Details
$db->query("SELECT * FROM academic_materials WHERE uuid = :uuid");
$db->bind(':uuid', $uuid);
$material = $db->single();

if (!$material) {
    redirect('/manage/academics/materials', 'Material  not found.', 'error');
}

// Fetch Subjects (Filtered by Material Class) & All Classes
$db->query("SELECT DISTINCT sub.id, sub.subject_name 
            FROM class_subjects cs 
            JOIN subjects sub ON cs.subject_id = sub.id 
            WHERE cs.class_id = :cid 
            ORDER BY sub.subject_name");
$db->bind(':cid', $material->class_id);
$subjects = $db->resultSet();

$classes = getFilteredClasses();

render_header("Edit Material: " . $material->title);
?>

<div class="max-w-6xl mx-auto space-y-8 pb-32">
    <!-- Header -->
    <div class="flex items-center space-x-6">
        <div>
            <h1 class="text-2xl font-medium text-slate-900 tracking-tight">Modify <span class="text-primary">Resource</span></h1>
            <p class="text-xs text-slate-500 font-medium">Update pedagogical instructions or adjust resource parameters.</p>
        </div>
    </div>


    <form id="uploadForm" action="/api/manage/upload-material.php" method="POST" enctype="multipart/form-data">
        <input type="hidden" name="material_uuid" value="<?php echo $material->uuid; ?>">
        <input type="hidden" name="existing_file" value="<?php echo $material->file_path; ?>">

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

            <!-- Main Content Area (8 Cols) -->
            <div class="lg:col-span-8 space-y-8">
                <div class="bg-white p-6 rounded-15 border border-slate-100 shadow-sm space-y-8">
                    <div class="space-y-2">
                        <label class="text-[11px] font-semibold text-slate-400 tracking-widest ml-1">Material Designation</label>
                        <input type="text" name="title" value="<?php echo htmlspecialchars($material->title); ?>"
                            class="w-full bg-slate-50 border border-slate-200 rounded-xl px-6 py-4 text-base font-medium text-slate-900 focus:border-primary/40 outline-none transition-all" required>
                    </div>

                    <div class="space-y-2">
                        <label class="text-[11px] font-semibold text-slate-400 tracking-widest ml-1">Pedagogical Instructions</label>
                        <div id="editor-container" class="h-64 bg-slate-50 rounded-2xl border border-slate-200 overflow-hidden"></div>
                        <input type="hidden" name="instructions" id="instructionsInput">
                    </div>

                    <div id="uploadStatus" class="hidden space-y-4 pt-4 border-t border-slate-50">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center space-x-3">
                                <div class="w-8 h-8 bg-primary/10 text-primary rounded-lg flex items-center justify-center animate-pulse">
                                    <i data-lucide="refresh-cw" class="w-4 h-4"></i>
                                </div>
                                <span class="text-xs font-medium text-slate-700 tracking-tight">Saving changes...</span>
                            </div>
                            <span id="progressPercent" class="text-xs font-semibold text-primary">0%</span>
                        </div>
                        <div class="h-2 w-full bg-slate-100 rounded-full overflow-hidden">
                            <div id="progressBar" class="h-full bg-primary transition-all duration-300" style="width: 0%"></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Sidebar Controls (4 Cols) -->
            <div class="lg:col-span-4 space-y-8">
                <div class="bg-white p-6 rounded-15 border border-slate-100 shadow-sm space-y-6">
                    <h3 class="text-[11px] font-semibold text-slate-400 tracking-widest mb-2">Classification</h3>

                    <div class="space-y-2">
                        <label class="text-[10px] font-medium text-slate-500 ml-1">Material Category</label>
                        <select name="material_type" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3.5 text-sm font-medium text-slate-700 outline-none focus:border-primary/30 transition-all h-[45px]">
                            <?php foreach (['Note', 'Revision', 'Past Question', 'Project'] as $t): ?>
                                <option value="<?php echo $t; ?>" <?php echo ($material->material_type == $t) ? 'selected' : ''; ?>><?php echo $t; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="space-y-2">
                        <label class="text-[10px] font-medium text-slate-500 ml-1">Audience</label>
                        <select name="class_id" id="classSelect" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3.5 text-sm font-medium text-slate-700 outline-none focus:border-primary/30 transition-all h-[45px]" required>
                            <?php foreach ($classes as $c): ?>
                                <option value="<?php echo $c->id; ?>" <?php echo ($material->class_id == $c->id) ? 'selected' : ''; ?>><?php echo htmlspecialchars($c->class_name . ($c->arm ? ' ' . $c->arm : '')); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="space-y-2">
                        <label class="text-[10px] font-medium text-slate-500 ml-1">Target Subject</label>
                        <select name="subject_id" id="subjectSelect" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3.5 text-sm font-medium text-slate-700 outline-none focus:border-primary/30 transition-all h-[45px]" required>
                            <?php foreach ($subjects as $s): ?>
                                <option value="<?php echo $s->id; ?>" <?php echo ($material->subject_id == $s->id) ? 'selected' : ''; ?>><?php echo $s->subject_name; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="bg-white p-6 rounded-15 border border-slate-100 shadow-sm space-y-6">
                    <h3 class="text-[11px] font-semibold text-slate-400 tracking-widest mb-2">Digital Payload</h3>

                    <div class="space-y-2">
                        <label class="text-[10px] font-medium text-slate-500 ml-1">Reference File</label>
                        <div class="relative group">
                            <input type="file" name="content_file" id="fileInput" data-upload="media" class="absolute inset-0 opacity-0 cursor-pointer z-10">
                            <div class="w-full bg-slate-50 border-2 border-dashed border-slate-200 rounded-xl p-6 text-center group-hover:border-primary/30 transition-all">
                                <i data-lucide="file-plus" class="w-6 h-6 text-slate-300 mx-auto mb-2 group-hover:text-primary transition-colors"></i>
                                <p id="fileName" class="text-[10px] font-semibold <?php echo $material->file_path ? 'text-primary' : 'text-slate-400'; ?> tracking-tight">
                                    <?php echo $material->file_path ?: 'Replace Reference File'; ?>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <button type="submit" class="w-full bg-slate-900 text-white h-[45px] rounded-15 font-medium text-xs tracking-widest shadow-2xl shadow-slate-900/20 hover:scale-[1.02] active:scale-95 transition-all">
                    Update Repository
                </button>
            </div>
        </div>
    </form>
</div>

<!-- Include Quill Library -->
<link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
<script src="https://cdn.quilljs.com/1.3.6/quill.js"></script>

<style>
    .ql-toolbar.ql-snow {
        border: none !important;
        border-bottom: 1px solid #f1f5f9 !important;
        padding: 12px 20px !important;
    }

    .ql-container.ql-snow {
        border: none !important;
        font-family: inherit !important;
        font-size: 14px !important;
    }

    .ql-editor {
        padding: 20px !important;
        min-height: 200px !important;
    }
</style>

<script>
    // Initialize Quill
    const quill = new Quill('#editor-container', {
        theme: 'snow',
        placeholder: 'Enter comprehensive learning instructions or notes text here...',
        modules: {
            toolbar: [
                ['bold', 'italic', 'underline'],
                [{
                    'list': 'ordered'
                }, {
                    'list': 'bullet'
                }],
                ['link', 'clean']
            ]
        }
    });

    // Load Existing Content
    quill.root.innerHTML = <?php echo json_encode($material->instructions); ?>;

    // File Name Display
    document.getElementById('fileInput').addEventListener('change', function(e) {
        const name = e.target.files[0]?.name || 'Select Reference File';
        document.getElementById('fileName').innerText = name;
        document.getElementById('fileName').classList.add('text-primary');
    });

    // Form Submission with Progress
    // Dynamic Subject Fetching
    const classSelect = document.getElementById('classSelect');
    const subjectSelect = document.getElementById('subjectSelect');

    classSelect.addEventListener('change', async () => {
        const classId = classSelect.value;
        if (!classId) {
            subjectSelect.innerHTML = '<option value="">Select Class First</option>';
            subjectSelect.disabled = true;
            return;
        }

        subjectSelect.innerHTML = '<option value="">Loading Subjects...</option>';
        subjectSelect.disabled = true;

        try {
            const response = await fetch(`/api/manage/class-subject-mapping.php?class_id=${classId}`);
            const data = await response.json();

            if (data.success) {
                if (data.subjects.length > 0) {
                    subjectSelect.innerHTML = '<option value="">Choose Subject</option>';
                    data.subjects.forEach(sub => {
                        const option = document.createElement('option');
                        option.value = sub.id;
                        option.textContent = sub.subject_name;
                        subjectSelect.appendChild(option);
                    });
                    subjectSelect.disabled = false;
                } else {
                    subjectSelect.innerHTML = '<option value="">No Subjects Assigned</option>';
                }
            } else {
                subjectSelect.innerHTML = '<option value="">Error Loading</option>';
            }
        } catch (error) {
            subjectSelect.innerHTML = '<option value="">Fetch Error</option>';
        }
    });

    const form = document.getElementById('uploadForm');
    form.addEventListener('submit', async (e) => {
        e.preventDefault();

        // Sync Quill content
        document.getElementById('instructionsInput').value = quill.root.innerHTML;

        const formData = new FormData(form);
        const status = document.getElementById('uploadStatus');
        const bar = document.getElementById('progressBar');
        const percent = document.getElementById('progressPercent');

        status.classList.remove('hidden');

        const xhr = new XMLHttpRequest();
        xhr.open('POST', form.action, true);

        xhr.upload.onprogress = (e) => {
            if (e.lengthComputable) {
                const p = Math.round((e.loaded / e.total) * 100);
                bar.style.width = p + '%';
                percent.innerText = p + '%';
            }
        };

        xhr.onload = () => {
            const response = JSON.parse(xhr.responseText);
            if (response.success) {
                window.location.href = '/manage/academics/materials?msg=Material  updated successfully';
            } else {
                alert(response.error || 'Could not save. Please try again..');
                status.classList.add('hidden');
            }
        };

        xhr.send(formData);
    });
</script>

<?php render_footer(); ?>