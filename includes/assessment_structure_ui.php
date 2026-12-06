<?php
/**
 * Shared markup + JS for the per-class score structure editor.
 *
 * Included by BOTH:
 *   manage/results/assessment-structure.php   (any admin)
 *   staff/results/assessment-structure.php    (class teacher, own classes only)
 *
 * The caller must define, before including this file:
 *   $asRows        array  class_id => scheme array (from AssessmentScheme::allClasses()
 *                          or a subset filtered to the teacher's classes)
 *   $asPostUrl     string where each modal form POSTs
 *   $asOpenId      int    class id whose modal should reopen after a failed save
 *   $asReopen      array  posted values for that class (test_count/exam_count/...)
 *   $asError       string validation message to show inside the reopened modal
 *   $asEmptyMsg    string shown when there are no classes at all
 *
 * It emits the table of classes, one modal per class, and the JS that keeps the
 * per-test / per-exam max inputs in sync with the count selectors.
 */

$fmtMark = static fn($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');

$asRows    = $asRows    ?? [];
$asPostUrl = $asPostUrl ?? '';
$asOpenId  = (int) ($asOpenId ?? 0);
$asReopen  = $asReopen  ?? [];
$asError   = (string) ($asError ?? '');
$asEmptyMsg = $asEmptyMsg ?? 'No classes have been created yet.';

/*
 * Whether the "View results free" control is shown.
 *
 * POLICY (2026-11-30): paid results => EVERYONE PAYS. There is no free-result
 * exemption anywhere, so this control is hidden by default for BOTH portals.
 * A caller may still set $asShowFree = true to reveal it for a special case,
 * but the access layer (Wallet::freeCheckAllowed) ignores the flag regardless.
 */
$asShowFree = $asShowFree ?? false;

/*
 * Layout switch.
 *   'table'      (default) — the original dense admin table.
 *   'cards'      — a single-column list of cards, one per class. Used by the
 *                  staff portal, where a teacher owns only a handful.
 *   'cards-grid' — the same card, tiled 4-up. Used by the admin portal, which
 *                  has to scan every class at once.
 */
$asLayout = in_array(($asLayout ?? 'table'), ['cards', 'cards-grid'], true) ? $asLayout : 'table';
?>

<?php if (empty($asRows)): ?>
    <div class="card m-0 p-10 text-center">
        <i class="fas fa-chalkboard text-2xl text-slate-300 mb-2 block"></i>
        <p class="m-0 text-[13px] text-[#5a6678]"><?php echo htmlspecialchars($asEmptyMsg, ENT_QUOTES, 'UTF-8'); ?></p>
    </div>
<?php elseif ($asLayout === 'cards' || $asLayout === 'cards-grid'): ?>

<?php $asIsGrid = ($asLayout === 'cards-grid'); ?>
<div class="<?php echo $asIsGrid ? 'grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 items-start' : 'space-y-3'; ?>">
    <?php foreach ($asRows as $cid => $row): ?>
        <?php
            $cid     = (int) $cid;
            $total   = AssessmentScheme::total($row);
            $bad     = abs($total - 100) > 0.01;
            $tests   = implode(' + ', array_map($fmtMark, $row['test_max'])) ?: '0';
            $exams   = implode(' + ', array_map($fmtMark, $row['exam_max'])) ?: '0';
            $modalId = 'classModal-' . $cid;
            $free    = !empty($row['free_result_check']);
        ?>
        <div class="card m-0 p-0 <?php echo $asIsGrid ? ' flex flex-col h-full' : ''; ?>" style="overflow:hidden !important;">
            <!-- Card header: class + results mode -->
            <div class="px-5 py-4 border-b border-[#E6E8EC] flex items-start justify-between gap-3 bg-white">
                <div class="min-w-0">
                    <div class="text-[15px] font-bold text-brand-blue leading-tight truncate" style="font-family:'Marcellus',serif;">
                        <?php echo htmlspecialchars((string) $row['label'], ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                    <?php if (!empty($row['section'])): ?>
                        <div class="text-[11px] text-[#9aa3b0] mt-0.5"><?php echo htmlspecialchars((string) $row['section'], ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>
                </div>
                <?php if ($asShowFree): ?>
                    <?php if ($free): ?>
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10.5px] font-bold border shrink-0" style="color:#006808; border-color:#00680833; background:#00680814;">
                            <i class="fas fa-unlock text-[9px]"></i> Free results
                        </span>
                    <?php else: ?>
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10.5px] font-bold border border-[#E6E8EC] bg-slate-50 text-slate-500 shrink-0">
                            <i class="fas fa-ticket text-[9px]"></i> Scratch card
                        </span>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <!-- Card body: the scoring facts, always a 2 x 2 grid -->
            <div class="px-5 py-4 grid grid-cols-2 gap-x-4 gap-y-4">
                <div class="min-w-0">
                    <div class="text-[10px] font-bold uppercase tracking-wide text-[#9aa3b0]">Tests</div>
                    <div class="text-[13px] text-[#3a4250] font-semibold mt-0.5">
                        <?php echo (int) $row['test_count']; ?>
                        <?php if ((int) $row['test_count'] > 0): ?>
                            <span class="font-mono font-normal text-[#9aa3b0]">(<?php echo htmlspecialchars($tests, ENT_QUOTES, 'UTF-8'); ?>)</span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="min-w-0">
                    <div class="text-[10px] font-bold uppercase tracking-wide text-[#9aa3b0]">Exams</div>
                    <div class="text-[13px] text-[#3a4250] font-semibold mt-0.5">
                        <?php echo (int) $row['exam_count']; ?>
                        <span class="font-mono font-normal text-[#9aa3b0]">(<?php echo htmlspecialchars($exams, ENT_QUOTES, 'UTF-8'); ?>)</span>
                    </div>
                </div>
                <div class="min-w-0">
                    <div class="text-[10px] font-bold uppercase tracking-wide text-[#9aa3b0]">Total</div>
                    <div class="text-[13px] font-mono font-bold mt-0.5" style="color:<?php echo $bad ? '#dc2626' : '#006808'; ?>;">
                        <?php echo $fmtMark($total); ?>
                        <?php if ($bad): ?>
                            <i class="fas fa-triangle-exclamation text-[10px] ml-1" title="Should add up to 100"></i>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="min-w-0">
                    <div class="text-[10px] font-bold uppercase tracking-wide text-[#9aa3b0] whitespace-nowrap">Pass mark</div>
                    <div class="text-[13px] font-mono font-semibold text-[#3a4250] mt-0.5"><?php echo $fmtMark($row['pass_mark']); ?></div>
                </div>
            </div>

            <!-- Card footer: action -->
            <div class="px-5 py-3 border-t border-[#E6E8EC] bg-slate-50/60 flex items-center justify-between gap-3 mt-auto">
                <span class="text-[11px] text-[#9aa3b0]">
                    <?php if (!empty($row['set_at'])): ?>
                        Last set <?php echo htmlspecialchars(date('j M Y', strtotime((string) $row['set_at'])) ?: (string) $row['set_at'], ENT_QUOTES, 'UTF-8'); ?>
                    <?php else: ?>
                        Uses the school default
                    <?php endif; ?>
                </span>
                <button type="button" onclick="openModal('<?php echo $modalId; ?>')"
                        class="inline-flex items-center gap-1.5 px-3.5 h-9 rounded-xl text-[12px] font-bold border-0 cursor-pointer text-white shrink-0"
                        style="background:var(--brand-blue);">
                    <i class="fas fa-sliders-h text-[10px]"></i> Set up
                </button>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php else: ?>

<div class="card p-0 overflow-hidden m-0">
    <div class="overflow-x-auto">
        <table>
            <thead>
                <tr>
                    <th>Class</th>
                    <th>Tests</th>
                    <th>Exams</th>
                    <th>Total</th>
                    <th>Pass mark</th>
                    <th>Results</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($asRows as $cid => $row): ?>
                    <?php
                        $cid     = (int) $cid;
                        $total   = AssessmentScheme::total($row);
                        $bad     = abs($total - 100) > 0.01;
                        $tests   = implode(' + ', array_map($fmtMark, $row['test_max'])) ?: '0';
                        $exams   = implode(' + ', array_map($fmtMark, $row['exam_max'])) ?: '0';
                        $modalId = 'classModal-' . $cid;
                    ?>
                    <tr>
                        <td>
                            <div class="font-semibold text-[#3a4250]"><?php echo htmlspecialchars((string) $row['label'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php if (!empty($row['section'])): ?>
                                <div class="text-[11px] text-[#9aa3b0]"><?php echo htmlspecialchars((string) $row['section'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endif; ?>
                        </td>
                        <td><span class="font-mono"><?php echo (int) $row['test_count']; ?></span> &middot; <?php echo htmlspecialchars($tests, ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><span class="font-mono"><?php echo (int) $row['exam_count']; ?></span> &middot; <?php echo htmlspecialchars($exams, ENT_QUOTES, 'UTF-8'); ?></td>
                        <td>
                            <span class="font-mono font-bold" style="color:<?php echo $bad ? '#dc2626' : '#006808'; ?>;">
                                <?php echo $fmtMark($total); ?>
                            </span>
                        </td>
                        <td class="font-mono"><?php echo $fmtMark($row['pass_mark']); ?></td>
                        <td>
                            <?php if ($asShowFree): ?>
                                <?php if (!empty($row['free_result_check'])): ?>
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-bold border" style="color:#006808; border-color:#00680833; background:#00680814;">
                                        <i class="fas fa-unlock text-[9px]"></i> Free
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-bold border border-[#E6E8EC] bg-slate-50 text-slate-500">
                                        <i class="fas fa-ticket text-[9px]"></i> Card
                                    </span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-bold border border-[#E6E8EC] bg-slate-50 text-slate-500">
                                    <i class="fas fa-ticket text-[9px]"></i> Card
                                </span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:right;">
                            <button type="button" onclick="openModal('<?php echo $modalId; ?>')"
                                    class="inline-flex items-center gap-1.5 px-3 h-8 rounded-lg text-[11.5px] font-bold border-0 cursor-pointer text-white"
                                    style="background:var(--brand-blue);">
                                <i class="fas fa-sliders-h text-[10px]"></i> Set up
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php endif; /* $asLayout === 'cards' / 'cards-grid' ? … : table */ ?>

<?php
/*
 * One modal per class. `div[id$="-modal"]` / `div[id$="Modal"]` is recognised
 * by the theme's modal system, so openModal()/closeModal() work out of the box.
 */
foreach ($asRows as $cid => $row):
    $cid      = (int) $cid;
    $modalId  = 'classModal-' . $cid;
    $isReopen = ($asOpenId === $cid && !empty($asReopen));

    $vals = $isReopen ? $asReopen : [
        'test_count'        => $row['test_count'],
        'exam_count'        => $row['exam_count'],
        'test_max'          => $row['test_max'],
        'exam_max'          => $row['exam_max'],
        'pass_mark'         => $row['pass_mark'],
        'free_result_check' => $row['free_result_check'],
    ];
?>
<div id="<?php echo $modalId; ?>" class="modal-overlay <?php echo $isReopen ? 'open' : 'hidden'; ?>" <?php echo $isReopen ? 'style="display:flex;"' : ''; ?>>
    <div class="modal-box">
        <button type="button" class="modal-close" onclick="closeModal('<?php echo $modalId; ?>')">&times;</button>
        <h3 style="margin-bottom:4px;"><?php echo htmlspecialchars((string) $row['label'], ENT_QUOTES, 'UTF-8'); ?></h3>
        <p class="m-0 mb-5 text-[12.5px] text-[#5a6678]">How many tests and exams this class writes, and what each is out of. The marks must add up to 100.</p>

        <?php if ($isReopen && $asError !== ''): ?>
            <div class="mb-4 px-3 py-2 rounded-lg text-[12px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">
                <?php echo htmlspecialchars($asError, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?php echo htmlspecialchars($asPostUrl, ENT_QUOTES, 'UTF-8'); ?>" class="class-scheme-form" data-class="<?php echo $cid; ?>">
            <input type="hidden" name="class_id" value="<?php echo $cid; ?>">

            <div class="grid grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wide text-slate-500 mb-1.5">Number of tests</label>
                    <select name="test_count" class="test-count w-full h-[44px] bg-[#f8fafc] border border-[#E6E8EC] rounded-xl px-3 text-[13px] outline-none focus:border-brand-blue focus:bg-white">
                        <?php /* 0 to 9: the score sheet stores ca1..ca10 (migration 021). */ ?>
                        <?php for ($n = 0; $n <= AssessmentScheme::MAX_TESTS; $n++): ?>
                            <option value="<?php echo $n; ?>" <?php echo (int) $vals['test_count'] === $n ? 'selected' : ''; ?>><?php echo $n; ?> test<?php echo $n === 1 ? '' : 's'; ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wide text-slate-500 mb-1.5">Number of exams</label>
                    <select name="exam_count" class="exam-count w-full h-[44px] bg-[#f8fafc] border border-[#E6E8EC] rounded-xl px-3 text-[13px] outline-none focus:border-brand-blue focus:bg-white">
                        <?php /* 0 to 10: `exam` + exam2..exam10 (migration 021). */ ?>
                        <?php for ($n = 0; $n <= AssessmentScheme::MAX_EXAMS; $n++): ?>
                            <option value="<?php echo $n; ?>" <?php echo (int) $vals['exam_count'] === $n ? 'selected' : ''; ?>><?php echo $n; ?> exam<?php echo $n === 1 ? '' : 's'; ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
            </div>

            <div class="mb-3">
                <h4 class="m-0 mb-2 text-[11px] font-bold uppercase tracking-wide" style="color:var(--brand-blue);">Max marks &mdash; tests</h4>
                <div class="test-inputs grid grid-cols-3 gap-2.5"></div>
            </div>

            <div class="mb-3">
                <h4 class="m-0 mb-2 text-[11px] font-bold uppercase tracking-wide" style="color:var(--brand-blue);">Max marks &mdash; exams</h4>
                <div class="exam-inputs grid grid-cols-3 gap-2.5"></div>
            </div>

            <div class="flex items-center justify-between p-3 rounded-xl border border-[#E6E8EC] bg-slate-50 mb-4">
                <span class="text-[12.5px] text-slate-600 font-medium">Total</span>
                <span class="sum-display font-mono font-bold text-sm">—</span>
            </div>

            <div class="grid grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wide text-slate-500 mb-1.5">Pass mark (of 100)</label>
                    <input type="number" step="0.5" min="0" max="100" name="pass_mark" value="<?php echo (float) $vals['pass_mark']; ?>"
                           class="w-full h-[44px] bg-[#f8fafc] border border-[#E6E8EC] rounded-xl px-3 text-[13px] font-mono outline-none focus:border-brand-blue focus:bg-white">
                </div>
            </div>

            <?php if ($asShowFree): ?>
            <label class="flex items-start gap-3 p-3 rounded-xl border border-[#E6E8EC] bg-slate-50 cursor-pointer mb-5">
                <input type="checkbox" name="free_result_check" value="1" <?php echo !empty($vals['free_result_check']) ? 'checked' : ''; ?> class="mt-0.5 w-4 h-4 accent-[#006808]">
                <span>
                    <span class="block text-[12.5px] font-semibold text-[#3a4250]">View results free</span>
                    <span class="block text-[11.5px] text-[#5a6678] leading-relaxed">Learners in this class open results without a scratch card.</span>
                </span>
            </label>
            <?php endif; ?>

            <div class="flex items-center justify-end gap-2">
                <button type="button" onclick="closeModal('<?php echo $modalId; ?>')"
                        class="px-4 h-[40px] rounded-xl border border-[#E6E8EC] bg-white text-[12.5px] font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer">
                    Cancel
                </button>
                <button type="submit"
                        class="inline-flex items-center gap-2 px-5 h-[40px] rounded-xl text-white text-[12.5px] font-bold border-0 cursor-pointer" style="background:var(--brand-blue);">
                    <i class="fas fa-save text-[11px]" style="color:#FDC801;"></i> Save
                </button>
            </div>
        </form>
    </div>
</div>
<?php endforeach; ?>

<script>
(function () {
    // Seed arrays so the count selectors and the inputs always agree.
    var initial = <?php
        $map = [];
        foreach ($asRows as $cid => $row) {
            $cid = (int) $cid;
            if ($asOpenId === $cid && !empty($asReopen)) {
                $tests = array_map('floatval', (array) ($asReopen['test_max'] ?? []));
                $exams = array_map('floatval', (array) ($asReopen['exam_max'] ?? []));
            } else {
                $tests = array_map('floatval', $row['test_max']);
                $exams = array_map('floatval', $row['exam_max']);
            }
            $map[$cid] = ['test' => $tests, 'exam' => $exams];
        }
        echo json_encode($map);
    ?>;

    function buildInputs(wrap, kind, values, count) {
        wrap.innerHTML = '';
        for (var i = 0; i < count; i++) {
            var cell  = document.createElement('div');
            var label = document.createElement('label');
            label.className = 'block text-[10px] font-bold text-slate-500 mb-1';
            label.textContent = (kind === 'test' ? 'Test ' : 'Exam ') + (i + 1);

            var input = document.createElement('input');
            input.type  = 'number';
            input.step  = '0.5';
            input.min   = '0';
            input.name  = kind + '_max[' + i + ']';
            input.value = values[i] !== undefined ? values[i] : 0;
            input.className = 'w-full h-[40px] bg-[#f8fafc] border border-[#E6E8EC] rounded-lg px-2 text-[13px] font-mono text-center outline-none focus:border-brand-blue focus:bg-white';

            cell.appendChild(label);
            cell.appendChild(input);
            wrap.appendChild(cell);
        }
    }

    function recalc(form) {
        var total = 0;
        form.querySelectorAll('.test-inputs input, .exam-inputs input').forEach(function (i) {
            total += parseFloat(i.value || 0);
        });
        var el = form.querySelector('.sum-display');
        if (el) {
            el.textContent = total.toFixed(1).replace(/\.0$/, '');
            el.style.color = Math.abs(total - 100) < 0.01 ? '#006808' : '#dc2626';
        }
    }

    document.querySelectorAll('form.class-scheme-form').forEach(function (form) {
        var key       = form.getAttribute('data-class');
        var data      = initial[key] || { test: [], exam: [] };
        var testWrap  = form.querySelector('.test-inputs');
        var examWrap  = form.querySelector('.exam-inputs');
        var testCount = form.querySelector('.test-count');
        var examCount = form.querySelector('.exam-count');

        function capture() {
            data.test = [];
            testWrap.querySelectorAll('input').forEach(function (i) { data.test.push(parseFloat(i.value || 0)); });
            data.exam = [];
            examWrap.querySelectorAll('input').forEach(function (i) { data.exam.push(parseFloat(i.value || 0)); });
        }

        function rebuild() {
            buildInputs(testWrap, 'test', data.test, parseInt(testCount.value, 10) || 0);
            buildInputs(examWrap, 'exam', data.exam, parseInt(examCount.value, 10) || 0);
            recalc(form);
        }

        testCount.addEventListener('change', function () { capture(); rebuild(); });
        examCount.addEventListener('change', function () { capture(); rebuild(); });
        form.addEventListener('input', function (e) {
            if (e.target.matches('.test-inputs input, .exam-inputs input')) { recalc(form); }
        });

        rebuild();
    });
})();
</script>
