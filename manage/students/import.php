<?php
/**
 * manage/students/import.php
 *
 * Bulk student loading from a CSV file.
 * Route: /manage/students/import
 *
 * The browser parses the CSV, previews it, then posts one row at a time to
 * api/manage/students-import.php so progress is live and the server never
 * buffers the whole file.
 *
 * CSV columns (header row required, case-insensitive, order-independent):
 *   name, class, gender, dob, parent, phone, religion, address, state, lga,
 *   blood_group, genotype, allergies, admission_no, admission_year, arm, session
 *
 * Only `name` and `class` are strictly required.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// CSV template download ------------------------------------------------
if (isset($_GET['template'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="student_bulk_template.csv"');
    $out = fopen('php://output', 'w');

    $csvWrite = static function ($fh, array $fields): void {
        fputcsv($fh, $fields, ',', '"', '\\');
    };

    $csvWrite($out, [
        'name', 'class', 'gender', 'dob', 'parent', 'phone',
        'religion', 'address', 'state', 'lga',
        'blood_group', 'genotype', 'allergies',
        'admission_no', 'admission_year', 'arm', 'session',
    ]);
    $csvWrite($out, ['Garba Raheemah Chizavam', 'Pre Nursery', 'Female', '11/02/2025', 'Mr & Mrs Garba', '09134881324', 'Christianity', '14 Harmony Avenue, Lagos', 'FCT', 'Bwari', 'O+', 'AA', '', '', '', '', '']);
    $csvWrite($out, ['Johnson Eucharia', 'Pre Nursery', 'Female', '24/11/2024', 'Mr & Mrs Johnson', '08132827525', 'Christianity', '14 Harmony Avenue, Lagos', 'FCT', 'Bwari', 'A+', 'AS', 'Peanuts', '', '', 'A', '']);
    $csvWrite($out, ['Kabiru Abduwasiu', 'Pre Nursery', 'Male', '26/03/2023', 'Mr & Mrs Kabiru', '07051719386', 'Islam', '14 Harmony Avenue, Lagos', 'Kaduna', 'Zaria', '', '', '', '', '', '', '']);
    fclose($out);
    exit();
}

// Known classes, so the browser can flag bad rows during preview.
$validClasses = [];
try {
    $db->query("SELECT class_name FROM classes ORDER BY class_name");
    $validClasses = array_map(static fn($r) => trim((string) $r->class_name), $db->resultSet());
} catch (Throwable $e) {
    $validClasses = [];
}
if (empty($validClasses)) {
    try {
        $db->query("SELECT setting_value FROM student_settings WHERE setting_key = 'class' AND setting_group = 'dropdown' AND is_active = 1");
        $validClasses = array_map(static fn($r) => trim((string) $r->setting_value), $db->resultSet());
    } catch (Throwable $e) {
        $validClasses = [];
    }
}

render_header("Bulk Student Import");
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h1 class="text-xl md:text-2xl font-bold tracking-tight m-0" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                Bulk Student Loading
            </h1>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">
                Preview, validate and import many students from a CSV file
            </p>
        </div>
    </div>
    <div class="flex items-center gap-2">
        <a href="/manage/students" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50 no-underline">
            <i class="fas fa-arrow-left text-xs text-[#9aa3b0]"></i> Registry
        </a>
        <a href="/manage/students/add" class="btn-view" style="padding:7px 16px;">
            <i class="fas fa-user-plus text-xs"></i> Single Entry
        </a>
    </div>
</div>

<!-- ============================ STEP 1: UPLOAD ============================ -->
<div id="stepUpload" class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <div class="lg:col-span-8">
        <div class="card">
            <h3 style="margin:0 0 6px;"><i class="fas fa-file-csv text-xs mr-1 text-[#5a6678]"></i> Choose a CSV File</h3>
            <p class="text-xs text-[#5a6678] m-0 mb-4">
                The file is read in your browser and previewed before anything is saved.
            </p>

            <label id="dropZone"
                   class="block border-2 border-dashed rounded-xl p-8 text-center cursor-pointer transition-colors"
                   style="border-color:#d7dbe2;background:#fafbfc;">
                <input type="file" id="csvFile" accept=".csv,text/csv" class="hidden">
                <i class="fas fa-cloud-arrow-up text-2xl mb-3" style="color:var(--brand-blue);"></i>
                <div class="text-sm font-semibold text-brand-blue mb-1">Click to select, or drag a CSV here</div>
                <div class="text-[11px] text-[#9aa3b0]">Maximum 5 MB &middot; first row must be a header row</div>
                <div id="fileName" class="text-xs font-semibold mt-3 hidden" style="color:#1F8A5B;"></div>
            </label>

            <div class="flex items-center gap-2 mt-4">
                <button type="button" id="btnParse" class="btn-view" style="padding:9px 20px;" disabled>
                    <i class="fas fa-eye text-xs"></i> Preview Rows
                </button>
                <button type="button" id="btnReset1" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50">
                    <i class="fas fa-rotate-left text-xs text-[#9aa3b0]"></i> Clear
                </button>
            </div>

            <div id="parseError" class="hidden mt-4 p-3 rounded-xl bg-red-50 border border-red-100 text-xs" style="color:#a3202f;"></div>
        </div>
    </div>

    <div class="lg:col-span-4 space-y-6">
        <div class="card">
            <h3 style="margin:0 0 12px;"><i class="fas fa-download text-xs mr-1 text-[#5a6678]"></i> Template</h3>
            <p class="text-xs text-[#5a6678] m-0 mb-3 leading-relaxed">
                Start from the template for the exact column names.
            </p>
            <a href="/manage/students/import?template=1" class="quick-link">
                <span class="ic" style="background:#e7f6ee;color:#1F8A5B;"><i class="fas fa-file-csv"></i></span>
                Download CSV Template
            </a>
        </div>

        <div class="card">
            <h3 style="margin:0 0 12px;"><i class="fas fa-circle-info text-xs mr-1 text-[#5a6678]"></i> Column Reference</h3>
            <div class="space-y-2 text-xs">
                <?php
                $cols = [
                    ['name', 'Student full name, surname first', true],
                    ['class', 'Placement class', true],
                    ['gender', 'Male / Female', false],
                    ['dob', 'Date of birth (d/m/Y or Y-m-d)', false],
                    ['parent', 'Parent / guardian name', false],
                    ['phone', 'Guardian phone', false],
                    ['religion', 'Religion', false],
                    ['address', 'Residential address', false],
                    ['state', 'State of origin', false],
                    ['lga', 'Local government area', false],
                    ['blood_group', 'e.g. O+', false],
                    ['genotype', 'e.g. AA', false],
                    ['allergies', 'Medical notes', false],
                    ['admission_no', 'Leave blank to auto-generate', false],
                    ['admission_year', 'Leave blank to derive from class', false],
                    ['arm', 'Class arm, e.g. A', false],
                    ['session', 'Defaults to active session', false],
                ];
                foreach ($cols as [$c, $desc, $req]):
                ?>
                <div class="flex items-start gap-2 pb-2" style="border-bottom:1px solid #f1f3f6;">
                    <code class="text-[10.5px] font-mono px-1.5 py-0.5 rounded shrink-0" style="background:#eef2f7;color:var(--brand-blue);"><?php echo $c; ?></code>
                    <span class="text-[#5a6678] leading-snug">
                        <?php echo htmlspecialchars($desc, ENT_QUOTES, 'UTF-8'); ?>
                        <?php if ($req): ?><strong class="text-red-500">*</strong><?php endif; ?>
                    </span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card" style="background:#fdf9ec;border-color:#f3e2b0;">
            <h3 style="margin:0 0 10px;"><i class="fas fa-lightbulb text-xs mr-1" style="color:#b45309;"></i> Notes</h3>
            <ul class="text-xs m-0 pl-4 space-y-1.5" style="color:#8a5a08;">
                <li>Duplicate admission numbers are skipped automatically.</li>
                <li>Unknown classes are rejected — check your spelling.</li>
                <li>No portal password is set. Students activate their account at <code>/student/claim</code> using their admission number.</li>
            </ul>
        </div>
    </div>
</div>

<!-- =========================== STEP 2: PREVIEW =========================== -->
<div id="stepPreview" class="hidden">
    <div class="card mb-6">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <div>
                <h3 style="margin:0 0 4px;"><i class="fas fa-table-list text-xs mr-1 text-[#5a6678]"></i> Preview</h3>
                <p class="text-xs text-[#5a6678] m-0" id="previewSummary">—</p>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" id="btnBack1" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50">
                    <i class="fas fa-arrow-left text-xs text-[#9aa3b0]"></i> Choose another file
                </button>
                <button type="button" id="btnStart" class="btn-view" style="padding:9px 20px;">
                    <i class="fas fa-upload text-xs"></i> Start Import
                </button>
            </div>
        </div>

        <div class="flex flex-wrap gap-2 mb-4">
            <span class="pill pill-green" id="tagValid">0 ready</span>
            <span class="pill pill-red" id="tagInvalid">0 invalid</span>
        </div>

        <div class="overflow-x-auto" style="max-height:60vh;">
            <table class="w-full text-xs">
                <thead class="sticky top-0" style="background:#f8f9fa;">
                    <tr class="text-left" style="border-bottom:1px solid #E6E8EC;">
                        <th class="py-2 px-2 font-semibold text-[#5a6678]">Line</th>
                        <th class="py-2 px-2 font-semibold text-[#5a6678]">Status</th>
                        <th class="py-2 px-2 font-semibold text-[#5a6678]">Name</th>
                        <th class="py-2 px-2 font-semibold text-[#5a6678]">Class</th>
                        <th class="py-2 px-2 font-semibold text-[#5a6678]">Gender</th>
                        <th class="py-2 px-2 font-semibold text-[#5a6678]">DOB</th>
                        <th class="py-2 px-2 font-semibold text-[#5a6678]">Guardian</th>
                        <th class="py-2 px-2 font-semibold text-[#5a6678]">Admission No</th>
                        <th class="py-2 px-2 font-semibold text-[#5a6678]">Issue</th>
                    </tr>
                </thead>
                <tbody id="previewBody"></tbody>
            </table>
        </div>
        <p class="text-[11px] text-[#9aa3b0] mt-3 mb-0" id="previewMore"></p>
    </div>
</div>

<!-- ========================== STEP 3: PROGRESS =========================== -->
<div id="stepProgress" class="hidden">
    <div class="card mb-6">
        <div class="flex items-center justify-between mb-4">
            <h3 style="margin:0;"><i class="fas fa-gears text-xs mr-1 text-[#5a6678]"></i> Importing…</h3>
            <span class="text-xs font-semibold" id="progressCount" style="color:var(--brand-blue);">0 / 0</span>
        </div>

        <div class="w-full rounded-full overflow-hidden mb-2" style="height:10px;background:#eef2f7;">
            <div id="progressBar" class="h-full transition-all duration-200" style="width:0%;background:var(--brand-blue);"></div>
        </div>
        <div class="flex items-center justify-between text-[11px] text-[#9aa3b0] mb-5">
            <span id="progressLabel">Starting…</span>
            <span id="progressPct">0%</span>
        </div>

        <div id="liveLog" class="space-y-1.5 overflow-y-auto" style="max-height:340px;"></div>

        <div class="flex items-center gap-2 mt-5">
            <button type="button" id="btnCancel" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold hover:bg-gray-50" style="color:#a3202f;">
                <i class="fas fa-xmark text-xs"></i> Stop
            </button>
        </div>
    </div>
</div>

<!-- =========================== STEP 4: RESULT ============================ -->
<div id="stepResult" class="hidden">
    <div class="card mb-6">
        <div class="flex items-start gap-3 mb-4">
            <i class="fas fa-circle-check text-lg mt-0.5" style="color:#1F8A5B;"></i>
            <div>
                <h3 style="margin:0 0 4px;">Import Complete</h3>
                <p class="text-xs text-[#5a6678] m-0" id="resultSummary">—</p>
            </div>
        </div>

        <div id="resultErrors" class="hidden mb-4">
            <h4 class="text-xs font-bold text-[#a3202f] mb-2">Skipped Rows</h4>
            <div id="resultErrorList" class="space-y-1.5 max-h-64 overflow-y-auto"></div>
        </div>

        <div class="flex items-center gap-2">
            <a href="/manage/students" class="btn-view" style="padding:9px 20px;">
                <i class="fas fa-users text-xs"></i> View Registry
            </a>
            <button type="button" id="btnAgain" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg bg-white border border-[#E6E8EC] text-xs font-semibold text-[#3a4250] hover:bg-gray-50">
                <i class="fas fa-plus text-xs text-[#9aa3b0]"></i> Import Another File
            </button>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';

    var KNOWN_CLASSES = <?php echo json_encode(array_values($validClasses), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    // Clean URL (no .php): the app 301-redirects .php paths, and a 301 would
    // drop the POST body. Keep this extension-less.
    var API = '/api/manage/students-import';
    var MAX_BYTES = 5 * 1024 * 1024;
    var PREVIEW_LIMIT = 300;

    var state = { header: [], rows: [], valid: 0, invalid: 0, file: null, cancelled: false };

    var $ = function (id) { return document.getElementById(id); };
    var show = function (id) {
        ['stepUpload', 'stepPreview', 'stepProgress', 'stepResult'].forEach(function (s) {
            $(s).classList.toggle('hidden', s !== id);
        });
    };

    // ---------- CSV parsing (RFC 4180-ish, handles quotes + embedded commas) ----------
    function parseCSV(text) {
        var rows = [], row = [], field = '', inQuotes = false, i = 0;
        // Strip BOM
        if (text.charCodeAt(0) === 0xFEFF) { text = text.slice(1); }
        while (i < text.length) {
            var ch = text[i];
            if (inQuotes) {
                if (ch === '"') {
                    if (text[i + 1] === '"') { field += '"'; i += 2; continue; }
                    inQuotes = false; i++; continue;
                }
                field += ch; i++; continue;
            }
            if (ch === '"') { inQuotes = true; i++; continue; }
            if (ch === ',') { row.push(field); field = ''; i++; continue; }
            if (ch === '\r') { i++; continue; }
            if (ch === '\n') { row.push(field); rows.push(row); row = []; field = ''; i++; continue; }
            field += ch; i++;
        }
        if (field !== '' || row.length) { row.push(field); rows.push(row); }
        return rows.filter(function (r) { return r.some(function (c) { return String(c).trim() !== ''; }); });
    }

    function normKey(h) {
        return String(h).toLowerCase().trim().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
    }

    function dobOk(v) {
        if (!v) { return true; } // optional
        return /^\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}$/.test(v)
            || /^\d{4}-\d{2}-\d{2}$/.test(v)
            || !isNaN(Date.parse(v));
    }

    // ---------- file selection ----------
    var fileInput = $('csvFile');
    var dropZone = $('dropZone');

    dropZone.addEventListener('click', function () { fileInput.click(); });
    dropZone.addEventListener('dragover', function (e) {
        e.preventDefault(); dropZone.style.borderColor = 'var(--brand-blue)';
    });
    dropZone.addEventListener('dragleave', function () {
        dropZone.style.borderColor = '#d7dbe2';
    });
    dropZone.addEventListener('drop', function (e) {
        e.preventDefault(); dropZone.style.borderColor = '#d7dbe2';
        if (e.dataTransfer.files.length) { fileInput.files = e.dataTransfer.files; onFilePicked(); }
    });
    fileInput.addEventListener('change', onFilePicked);

    function onFilePicked() {
        $('parseError').classList.add('hidden');
        var f = fileInput.files[0];
        if (!f) {
            $('btnParse').disabled = true;
            $('fileName').classList.add('hidden');
            return;
        }
        if (f.size > MAX_BYTES) {
            showError('That file is ' + (f.size / 1048576).toFixed(1) + ' MB. The limit is 5 MB.');
            $('btnParse').disabled = true;
            return;
        }
        if (!/\.(csv|txt)$/i.test(f.name)) {
            showError('Please choose a .csv file.');
            $('btnParse').disabled = true;
            return;
        }
        state.file = f;
        $('fileName').textContent = f.name + '  ·  ' + (f.size / 1024).toFixed(1) + ' KB';
        $('fileName').classList.remove('hidden');
        $('btnParse').disabled = false;
    }

    function showError(msg) {
        var el = $('parseError');
        el.textContent = msg;
        el.classList.remove('hidden');
    }

    // ---------- preview ----------
    $('btnParse').addEventListener('click', function () {
        var f = state.file;
        if (!f) { return; }

        $('btnParse').disabled = true;
        $('btnParse').innerHTML = '<i class="fas fa-spinner fa-spin text-xs"></i> Reading…';
        $('parseError').classList.add('hidden');

        var reader = new FileReader();
        reader.onload = function (e) {
            try {
                buildPreview(String(e.target.result));
            } catch (err) {
                showError('Could not read that file: ' + err.message);
            }
            $('btnParse').disabled = false;
            $('btnParse').innerHTML = '<i class="fas fa-eye text-xs"></i> Preview Rows';
        };
        reader.onerror = function () {
            showError('The file could not be read.');
            $('btnParse').disabled = false;
            $('btnParse').innerHTML = '<i class="fas fa-eye text-xs"></i> Preview Rows';
        };
        reader.readAsText(f);
    });

    function buildPreview(text) {
        var all = parseCSV(text);
        if (!all.length) { showError('That file is empty.'); return; }

        var header = all[0].map(normKey);
        if (header.indexOf('name') === -1 || header.indexOf('class') === -1) {
            showError('The CSV needs at least "name" and "class" columns. Download the template for the expected format.');
            return;
        }

        var classSet = {};
        KNOWN_CLASSES.forEach(function (c) { classSet[String(c).toLowerCase().replace(/\s+/g, ' ')] = c; });

        state.header = header;
        state.rows = [];
        state.valid = 0;
        state.invalid = 0;

        var tbody = $('previewBody');
        tbody.innerHTML = '';

        for (var r = 1; r < all.length; r++) {
            var cells = all[r];
            var obj = {};
            for (var c = 0; c < header.length; c++) {
                if (header[c]) { obj[header[c]] = (cells[c] !== undefined ? String(cells[c]).trim() : ''); }
            }

            var issues = [];
            var name = obj.name || '';
            var cls  = obj.class || '';

            if (!name) { issues.push('missing name'); }
            if (!cls)  { issues.push('missing class'); }
            else if (!classSet[cls.toLowerCase().replace(/\s+/g, ' ')]) { issues.push('unknown class "' + cls + '"'); }
            if (obj.gender && !/^(m|f)/i.test(obj.gender)) { issues.push('gender unclear'); }
            if (!dobOk(obj.dob || '')) { issues.push('bad date'); }

            var ok = issues.length === 0;
            if (ok) { state.valid++; } else { state.invalid++; }

            state.rows.push({ line: r + 1, data: obj, ok: ok, issues: issues });

            if (r <= PREVIEW_LIMIT) {
                var tr = document.createElement('tr');
                tr.style.borderBottom = '1px solid #f1f3f6';
                tr.innerHTML =
                    '<td class="py-2 px-2 text-[#9aa3b0] font-mono">' + (r + 1) + '</td>' +
                    '<td class="py-2 px-2">' + (ok
                        ? '<span class="pill pill-green">Ready</span>'
                        : '<span class="pill pill-red">Skip</span>') + '</td>' +
                    '<td class="py-2 px-2 font-semibold" style="color:var(--brand-blue);">' + esc(name || '—') + '</td>' +
                    '<td class="py-2 px-2 text-[#3a4250]">' + esc(cls || '—') + '</td>' +
                    '<td class="py-2 px-2 text-[#3a4250]">' + esc(obj.gender || 'Male') + '</td>' +
                    '<td class="py-2 px-2 text-[#3a4250]">' + esc(obj.dob || '—') + '</td>' +
                    '<td class="py-2 px-2 text-[#3a4250]">' + esc(obj.parent || '—') + '</td>' +
                    '<td class="py-2 px-2 font-mono text-[#3a4250]">' + esc(obj.admission_no || 'auto') + '</td>' +
                    '<td class="py-2 px-2 text-[#a3202f]">' + esc(issues.join(', ') || '') + '</td>';
                tbody.appendChild(tr);
            }
        }

        var total = state.rows.length;
        $('previewSummary').textContent = total + ' row' + (total === 1 ? '' : 's') + ' found in ' + state.file.name;
        $('tagValid').textContent = state.valid + ' ready';
        $('tagInvalid').textContent = state.invalid + ' invalid';
        $('previewMore').textContent = total > PREVIEW_LIMIT
            ? 'Showing the first ' + PREVIEW_LIMIT + ' of ' + total + ' rows. All rows will be processed.'
            : '';

        show('stepPreview');
    }

    function esc(s) {
        return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (m) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m];
        });
    }

    // ---------- navigation ----------
    $('btnBack1').addEventListener('click', function () { show('stepUpload'); });
    $('btnReset1').addEventListener('click', function () {
        fileInput.value = '';
        state = { header: [], rows: [], valid: 0, invalid: 0, file: null, cancelled: false };
        $('fileName').classList.add('hidden');
        $('parseError').classList.add('hidden');
        $('btnParse').disabled = true;
    });
    $('btnAgain').addEventListener('click', function () { location.reload(); });

    // ---------- import ----------
    function api(payload) {
        return fetch(API, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify(payload)
        }).then(function (res) {
            return res.json().then(function (j) {
                if (!res.ok) { throw new Error(j.error || ('HTTP ' + res.status)); }
                return j;
            });
        });
    }

    $('btnStart').addEventListener('click', runImport);

    function runImport() {
        var rows = state.rows;
        if (!rows.length) { return; }

        state.cancelled = false;
        show('stepProgress');
        $('liveLog').innerHTML = '';
        setProgress(0, rows.length, 'Preparing…');

        var done = 0, imported = 0, skipped = 0, errors = [];

        var logLine = function (html, color) {
            var d = document.createElement('div');
            d.className = 'text-xs px-3 py-1.5 rounded-lg';
            d.style.background = color === 'bad' ? '#fdf2f4' : '#f4f7f5';
            d.style.color = color === 'bad' ? '#a3202f' : '#2f6b4a';
            d.innerHTML = html;
            $('liveLog').appendChild(d);
            $('liveLog').scrollTop = $('liveLog').scrollHeight;
        };

        api({ action: 'init', filename: state.file.name, total: rows.length })
            .then(function () { return next(0); });

        function next(i) {
            if (state.cancelled) { return finish(true); }
            if (i >= rows.length) { return finish(false); }

            var row = rows[i];

            api({ action: 'row', index: i, data: row.data })
                .then(function (res) {
                    done++;
                    if (res.status === 'imported') {
                        imported++;
                        logLine('<i class="fas fa-check mr-1" style="color:#1F8A5B;"></i> ' +
                            esc(res.name) + ' &rarr; <strong>' + esc(res.admission_no) + '</strong>');
                    } else {
                        skipped++;
                        errors.push(res.message || ('Line ' + res.line + ': skipped'));
                        logLine('<i class="fas fa-triangle-exclamation mr-1" style="color:#b45309;"></i> ' +
                            esc(res.message || 'Row skipped'), 'bad');
                    }
                    updateProgress(done, rows.length, imported, skipped);
                    next(i + 1);
                })
                .catch(function (err) {
                    done++;
                    skipped++;
                    errors.push('Line ' + row.line + ': ' + err.message);
                    logLine('<i class="fas fa-circle-xmark mr-1"></i> Line ' + row.line + ': ' + esc(err.message), 'bad');
                    updateProgress(done, rows.length, imported, skipped);
                    next(i + 1);
                });
        }

        function finish(cancelled) {
            api({ action: cancelled ? 'cancel' : 'finish' })
                .catch(function () { /* summary is best-effort */ })
                .then(function () {
                    setProgress(done, rows.length, cancelled ? 'Stopped.' : 'Complete.');
                    showResult(imported, skipped, errors, cancelled);
                });
        }
    }

    function setProgress(done, total, label) {
        var pct = total ? Math.round((done / total) * 100) : 0;
        $('progressBar').style.width = pct + '%';
        $('progressPct').textContent = pct + '%';
        $('progressCount').textContent = done + ' / ' + total;
        $('progressLabel').textContent = label;
    }

    function updateProgress(done, total, imported, skipped) {
        setProgress(done, total, imported + ' imported · ' + skipped + ' skipped');
    }

    function showResult(imported, skipped, errors, cancelled) {
        show('stepResult');

        $('resultSummary').textContent =
            (cancelled ? 'Import stopped early. ' : '') +
            imported + ' record' + (imported === 1 ? '' : 's') + ' imported' +
            (skipped > 0 ? ', ' + skipped + ' skipped.' : '.');

        var wrap = $('resultErrors');
        var list = $('resultErrorList');
        list.innerHTML = '';
        if (errors.length) {
            wrap.classList.remove('hidden');
            errors.slice(0, 200).forEach(function (msg) {
                var d = document.createElement('div');
                d.className = 'text-xs px-3 py-2 rounded-lg bg-red-50 border border-red-100';
                d.style.color = '#a3202f';
                d.textContent = msg;
                list.appendChild(d);
            });
        } else {
            wrap.classList.add('hidden');
        }
    }

    $('btnCancel').addEventListener('click', function () {
        state.cancelled = true;
        $('progressLabel').textContent = 'Stopping…';
    });
})();
</script>

<?php render_footer(); ?>
