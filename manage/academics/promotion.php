<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

$currentSession = activeSession(); // '2026/2027'
$parts = explode('/', $currentSession);
$defaultTargetSession = (count($parts) === 2 && is_numeric($parts[0])) 
    ? ((int)$parts[0] + 1) . '/' . ((int)$parts[1] + 1) 
    : '2027/2028';

$targetSession = $_GET['target_session'] ?? $defaultTargetSession;
$isFetched = isset($_GET['fetch']);
$activeClass = $_GET['class'] ?? 'Pre Nursery';
$activeArm = $_GET['arm'] ?? '';

// Promotion Progression Map (All 14 School Classes)
$promotionMap = [
    'Pre Nursery' => 'Nursery 1',
    'Nursery 1' => 'Nursery 2',
    'Nursery 2' => 'Primary 1',
    'Primary 1' => 'Primary 2',
    'Primary 2' => 'Primary 3',
    'Primary 3' => 'Primary 4',
    'Primary 4' => 'Primary 5',
    'Primary 5' => 'JSS 1',
    'JSS 1' => 'JSS 2',
    'JSS 2' => 'JSS 3',
    'JSS 3' => 'SS 1',
    'SS 1' => 'SS 2',
    'SS 2' => 'SS 3',
    'SS 3' => 'Graduated'
];

// Handle Mass Promotion
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['promote_students'])) {
    $studentIds = $_POST['student_ids'] ?? [];
    $nextClasses = $_POST['next_classes'] ?? [];
    $postTargetSession = trim($_POST['target_session'] ?? $targetSession);
    $backUrl = "/manage/academics/promotion?fetch=1&class=" . urlencode($activeClass) . "&arm=" . urlencode($activeArm) . "&target_session=" . urlencode($postTargetSession);

    if (empty($studentIds)) {
        setFlashAndReload("No students were selected for promotion.", "error", $backUrl);
    }

    /*
     * Only learners who are ACTUALLY in the selected class/cohort may be
     * promoted. `student_ids[]` arrives from the browser, so without this an
     * authenticated admin (or a replayed request) could promote or graduate any
     * student id in the school, not just the class on screen.
     */
    $allowedIds = [];
    $idPlaceholders = implode(',', array_fill(0, count($studentIds), '?'));
    $scopeSql = "SELECT s.id
                 FROM students s
                 JOIN student_academic sa ON s.id = sa.student_id
                 WHERE s.id IN ($idPlaceholders)
                   AND sa.current_class = ?
                   AND sa.current_session IN (?, ?)
                   AND (s.status IS NULL OR s.status NOT IN ('Alumni', 'Graduated'))
                   AND sa.current_class <> 'Graduated'";
    $scopeParams = array_merge(
        array_map('intval', $studentIds),
        [$activeClass, $currentSession, $postTargetSession]
    );
    if ($activeArm !== '') {
        $scopeSql .= " AND sa.arm = ?";
        $scopeParams[] = $activeArm;
    }
    $scopeStmt = $db->pdo()->prepare($scopeSql);
    $scopeStmt->execute($scopeParams);
    foreach ($scopeStmt->fetchAll(PDO::FETCH_OBJ) as $row) {
        $allowedIds[(int) $row->id] = true;
    }

    if (empty($allowedIds)) {
        setFlashAndReload(
            "None of the selected learners belong to {$activeClass} in {$currentSession}. Nothing was changed.",
            "error",
            $backUrl
        );
    }

    /*
     * A whole session must be closed before its cohort moves on.
     * Promotion writes current_session = the NEXT year, so running it mid-Term
     * would pull learners out of the term they are still being taught.
     */
    $activeRow = getActiveSession();
    if ($activeRow && !empty($activeRow->term) && $activeRow->term !== 'Third Term') {
        setFlashAndReload(
            "The active session ({$activeRow->name}) is still on {$activeRow->term}. "
            . "Promotion runs after Third Term — close the remaining terms in Settings → Academic Sessions first.",
            "error",
            $backUrl
        );
    }

    try {
        $db->beginTransaction();
        $promotedCount = 0;
        $skipped = [];

        foreach ($studentIds as $sid) {
            $sid = (int) $sid;
            // Reject anything outside the class the admin was actually looking at.
            if (!isset($allowedIds[$sid])) { continue; }

            $nextClass = $nextClasses[$sid] ?? null;
            if (!$nextClass) { continue; }

            // Resolve the destination class so class_id stays in step with
            // current_class — every other portal looks the class up by class_id.
            $nextClassId = null;
            if ($nextClass !== 'Graduated') {
                $db->query("SELECT id FROM classes WHERE class_name = :c ORDER BY id ASC LIMIT 1");
                $db->bind(':c', $nextClass);
                $found = $db->single();
                if (!$found) {
                    $skipped[] = "class \"{$nextClass}\" not found";
                    continue;
                }
                $nextClassId = (int) $found->id;
            }

            if ($nextClass === 'Graduated') {
                $db->query("UPDATE students SET status = 'Alumni' WHERE id = :sid");
                $db->bind(':sid', $sid);
                $db->execute();

                $db->query("UPDATE student_academic
                               SET current_class = 'Graduated', class_id = NULL,
                                   current_session = :ns, current_term = 'Third Term'
                             WHERE student_id = :sid");
                $db->bind(':ns', $postTargetSession);
                $db->bind(':sid', $sid);
                $db->execute();
            } else {
                // Repeat a class / move up: the learner starts the new year at First Term.
                $db->query("UPDATE student_academic
                               SET current_class = :nc, class_id = :cid,
                                   current_session = :ns, current_term = 'First Term'
                             WHERE student_id = :sid");
                $db->bind(':nc', $nextClass);
                $db->bind(':cid', $nextClassId);
                $db->bind(':ns', $postTargetSession);
                $db->bind(':sid', $sid);
                $db->execute();
            }
            $promotedCount++;
        }

        $db->commit();

        if ($promotedCount === 0) {
            setFlashAndReload(
                "Nothing was promoted. " . implode('; ', array_unique($skipped)),
                "error",
                $backUrl
            );
        }

        logActivity('admin', $_SESSION['admin_id'], "Promoted $promotedCount students from $activeClass to $postTargetSession");
        $_SESSION['flash_msg'] = "$promotedCount students successfully promoted into $postTargetSession (First Term).";
        $_SESSION['flash_type'] = "success";
        redirect($backUrl);
    } catch(Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        setFlashAndReload("Promotion Failure: " . $e->getMessage(), "error");
    }
}

// Fetch Students for selected class & cohort ONLY when fetch requested
$students = [];
if ($isFetched) {
    $armSql = "";
    if ($activeArm !== '') {
        $armSql = " AND sa.arm = :a";
    }

    /*
     * Cohort matching is deliberately loose on the session.
     *
     * After a rollover there are two valid cohort states:
     *   - nobody promoted yet  → learners still carry the OLD session, and
     *   - already promoted      → learners carry the target session.
     * Filtering strictly on the active session would show an empty list in the
     * first case, which is exactly when the wizard is needed.
     */
    $db->query("SELECT s.id, s.first_name, s.last_name, s.admission_no, s.gender, sa.current_class, sa.arm, sa.current_session,
                (SELECT AVG(average_score) FROM student_reports sr WHERE sr.student_id = s.id AND sr.session = :sess) as annual_avg
                FROM students s 
                JOIN student_academic sa ON s.id = sa.student_id 
                WHERE sa.current_class = :c AND sa.current_session IN (:sess2, :target) $armSql
                ORDER BY s.last_name ASC, s.first_name ASC");

    $db->bind(':sess', $currentSession);
    $db->bind(':sess2', $currentSession);
    $db->bind(':target', $targetSession);
    $db->bind(':c', $activeClass);
    if ($activeArm !== '') {
        $db->bind(':a', $activeArm);
    }
    $students = $db->resultSet();
}

$allClassesList = array_keys($promotionMap);
$nextClassDefault = $promotionMap[$activeClass] ?? 'Graduated';

render_header("Promotion Wizard");
?>

<div class="pb-20">

    <!-- PAGE HEADER -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <span class="block w-1.5 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
            <div>
                <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Promotion Wizard</h2>
                <p class="m-0 mt-1 text-[#5a6678] text-sm">Roll over students from <strong><?php echo $currentSession; ?></strong> to <strong><?php echo $targetSession; ?></strong>.</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-amber-50 text-amber-800 rounded-xl text-xs font-semibold border border-amber-200">
                <i class="fas fa-shield-halved text-[11px]"></i> Session Rollover Module
            </span>
        </div>
    </div>

    <!-- CONFIGURATION & STATS CARDS -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 mb-6">
        
        <!-- COHORT FILTER FORM (8 COLS) -->
        <div class="lg:col-span-8 card mb-0">
            <h3 class="text-sm font-bold uppercase tracking-wider text-slate-500 mb-3" style="font-family:'Marcellus',serif;">Class Filter</h3>
            <form action="" method="GET" class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <input type="hidden" name="fetch" value="1">
                <div class="space-y-1">
                    <label class="font-semibold text-slate-600 text-xs">Current Class</label>
                    <select name="class" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-800 h-[42px] outline-none">
                        <?php foreach ($allClassesList as $cm): ?>
                            <option value="<?php echo htmlspecialchars($cm); ?>" <?php echo ($activeClass === $cm) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cm); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="space-y-1">
                    <label class="font-semibold text-slate-600 text-xs">Class Arm <span class="text-slate-400 font-normal">(Optional)</span></label>
                    <select name="arm" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-800 h-[42px] outline-none">
                        <option value="" <?php echo ($activeArm === '') ? 'selected' : ''; ?>>All / No Arm</option>
                        <option value="A" <?php echo ($activeArm === 'A') ? 'selected' : ''; ?>>Arm A</option>
                        <option value="B" <?php echo ($activeArm === 'B') ? 'selected' : ''; ?>>Arm B</option>
                        <option value="C" <?php echo ($activeArm === 'C') ? 'selected' : ''; ?>>Arm C</option>
                    </select>
                </div>
                <div class="space-y-1">
                    <label class="font-semibold text-slate-600 text-xs">Target Session</label>
                    <input type="text" name="target_session" value="<?php echo htmlspecialchars($targetSession); ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-800 h-[42px] outline-none font-semibold">
                </div>
                <div class="sm:col-span-3 pt-1">
                    <button type="submit" class="w-full bg-brand-blue hover:bg-brand-blue/90 text-white h-[42px] rounded-xl text-xs font-semibold tracking-wide shadow transition-all flex items-center justify-center gap-2">
                        <i class="fas fa-users"></i> Fetch Eligible Students
                    </button>
                </div>
            </form>
        </div>

        <!-- STAT PREVIEW (4 COLS) -->
        <div class="lg:col-span-4 flex flex-col gap-4">
            <div class="card p-4 mb-0 flex items-center justify-between">
                <div>
                    <span class="text-xs text-slate-400 font-bold uppercase tracking-wider block mb-1">Eligible Pool</span>
                    <h3 class="text-2xl font-bold text-brand-blue m-0"><?php echo $isFetched ? count($students) : '--'; ?></h3>
                    <span class="text-[11px] text-slate-500"><?php echo $isFetched ? ('Students in ' . htmlspecialchars($activeClass . ($activeArm ? ' ' . $activeArm : ''))) : 'Select class and click Fetch'; ?></span>
                </div>
                <div class="w-12 h-12 bg-blue-50 text-blue-700 rounded-2xl flex items-center justify-center text-lg">
                    <i class="fas fa-user-graduate"></i>
                </div>
            </div>

            <div class="card p-4 mb-0 bg-brand-blue text-white border-0">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-[#FDC801]">Auto-Progression Rule</span>
                    <i class="fas fa-arrow-right text-[#FDC801] text-xs"></i>
                </div>
                <div class="text-xs text-slate-200 leading-relaxed">
                    Default target: <strong class="text-white"><?php echo htmlspecialchars($nextClassDefault); ?></strong>
                </div>
                <div class="text-[11px] text-slate-300 mt-1">
                    Students are pre-selected. You can adjust individual destinations below before executing.
                </div>
            </div>
        </div>

    </div>

    <!-- STUDENTS SELECTION TABLE (SHOWN ONLY ONCE FETCHED) -->
    <?php if (!$isFetched): ?>
        <div class="card text-center py-16">
            <div class="w-14 h-14 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3 text-xl">
                <i class="fas fa-users-viewfinder"></i>
            </div>
            <h4 class="text-base font-bold text-slate-800 mb-1" style="font-family:'Marcellus',serif;">No Class Selected Yet</h4>
            <p class="text-xs text-slate-400 max-w-md mx-auto mb-0">
                Choose the current class, optional arm, and target academic session above, then click <strong>Fetch Eligible Students</strong> to preview and execute progression.
            </p>
        </div>
    <?php else: ?>
        <div class="card">
            <?php if (empty($students)): ?>
                <div class="text-center py-16">
                    <i class="fas fa-user-slash text-4xl text-slate-200 mb-4"></i>
                    <h4 class="text-base font-bold text-slate-700 mb-1">No Students Found in <?php echo htmlspecialchars($activeClass); ?></h4>
                    <p class="text-xs text-slate-400 max-w-md mx-auto mb-4">
                        There are no enrolled students matching this class for session <strong><?php echo $currentSession; ?></strong>. Select another class from the filter above.
                    </p>
                </div>
            <?php else: ?>
                <form action="" method="POST" id="promotionForm" onsubmit="return confirmPromotion(<?php echo count($students); ?>)">
                    <input type="hidden" name="target_session" value="<?php echo htmlspecialchars($targetSession); ?>">

                    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 mb-4 border-b border-[#E6E8EC]">
                        <div class="flex items-center gap-3">
                            <label class="flex items-center gap-2 cursor-pointer font-semibold text-xs text-slate-700">
                                <input type="checkbox" id="checkAll" onclick="toggleAll(this)" checked class="w-4 h-4 rounded text-brand-blue focus:ring-0">
                                Select All (<?php echo count($students); ?> Students)
                            </label>
                        </div>
                        <div class="text-xs text-slate-400">
                            Configure individual destination classes below, then execute at bottom.
                        </div>
                    </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-slate-100 bg-slate-50">
                                <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide w-12">Select</th>
                                <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Student Details</th>
                                <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Admission No</th>
                                <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Current Class</th>
                                <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Annual Average</th>
                                <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Target Class</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($students as $st): 
                                $avg = $st->annual_avg ? round($st->annual_avg, 1) : null;
                            ?>
                                <tr class="hover:bg-slate-50/60 transition-colors">
                                    <td class="px-4 py-3.5">
                                        <input type="checkbox" name="student_ids[]" value="<?php echo $st->id; ?>" checked class="student-checkbox w-4 h-4 rounded text-brand-blue focus:ring-0">
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <div class="font-bold text-slate-800"><?php echo htmlspecialchars($st->last_name . ' ' . $st->first_name); ?></div>
                                        <div class="text-xs text-slate-400"><?php echo htmlspecialchars($st->gender ?: 'N/A'); ?></div>
                                    </td>
                                    <td class="px-4 py-3.5 text-xs font-mono text-slate-600 font-medium">
                                        <?php echo htmlspecialchars($st->admission_no); ?>
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-50 text-blue-700 border border-blue-200">
                                            <?php echo htmlspecialchars($st->current_class . ($st->arm ? ' ' . $st->arm : '')); ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <?php if ($avg !== null): ?>
                                            <span class="font-bold <?php echo ($avg >= 50) ? 'text-[#006808]' : 'text-amber-600'; ?>">
                                                <?php echo $avg; ?>%
                                            </span>
                                        <?php else: ?>
                                            <span class="text-slate-400 text-xs italic">No Records</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-3.5">
                                        <select name="next_classes[<?php echo $st->id; ?>]" class="bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-800 outline-none">
                                            <?php foreach ($allClassesList as $cl): ?>
                                                <option value="<?php echo htmlspecialchars($cl); ?>" <?php echo ($cl === $nextClassDefault) ? 'selected' : ''; ?>>
                                                    Promote to <?php echo htmlspecialchars($cl); ?>
                                                </option>
                                            <?php endforeach; ?>
                                            <option value="<?php echo htmlspecialchars($activeClass); ?>">Repeat <?php echo htmlspecialchars($activeClass); ?></option>
                                            <option value="Graduated" <?php echo ($nextClassDefault === 'Graduated') ? 'selected' : ''; ?>>Graduate Student</option>
                                        </select>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="pt-5 mt-4 border-t border-[#E6E8EC] flex items-center justify-between">
                    <span class="text-xs text-slate-500 font-medium">Ready to promote selected students into session <strong><?php echo htmlspecialchars($targetSession); ?></strong>.</span>
                    <button type="submit" name="promote_students" class="inline-flex items-center gap-2 bg-[#006808] hover:bg-[#006808]/90 text-white text-xs font-semibold px-6 h-[40px] rounded-xl shadow transition-all">
                        <i class="fas fa-check-double"></i> Execute Promotion
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>

</div>

<script>
function toggleAll(master) {
    const checkboxes = document.querySelectorAll('.student-checkbox');
    checkboxes.forEach(cb => cb.checked = master.checked);
}

function confirmPromotion(total) {
    const checked = document.querySelectorAll('.student-checkbox:checked').length;
    if (checked === 0) {
        alert("Please select at least one student to promote.");
        return false;
    }
    return confirm(`Are you sure you want to promote ${checked} student(s) to academic session <?php echo addslashes($targetSession); ?>?\nThis will advance their academic records.`);
}
</script>

<?php render_footer(); ?>
