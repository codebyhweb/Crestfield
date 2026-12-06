<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Students.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

// Canonical path: /manage/results/domains/{class uuid}/{student id}
adminRouteCanonicalize('domains.php', ['uuid'], ['student_id'], ['term', 'session']);
$classUuid = adminRouteIdentifier('domains.php', ['uuid'], $tail);
if ($classUuid === '') {
    redirect('/manage/results', 'Select a class.', 'error');
}
// Trailing path segment (if any) is the student id
if (empty($_GET['student_id']) && isset($tail[0]) && $tail[0] !== '') {
    $_GET['student_id'] = (int) $tail[0];
}

// Resolve ID from UUID
$db->query("SELECT * FROM classes WHERE uuid = :uuid LIMIT 1");
$db->bind(':uuid', $classUuid);
$class = $db->single();

if (!$class) { 
    redirect('/manage/results', 'Invalid class.', 'error'); 
}
$classId = (int) $class->id;
$session = activeSession();
$term = activeTerm();
$className = trim($class->class_name . ' ' . ($class->arm ?? ''));

// Handle Domain Update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_domains'])) {
    $backUrl = adminManageUrl('results/domains', $classUuid);
    $sid = (int) ($_POST['student_id'] ?? 0);
    $sname = trim($_POST['student_name'] ?? 'Student');

    if ($sid <= 0) {
        setFlashAndReload('Select a student before saving traits.', 'error', $backUrl);
    }

    // Attendance numbers
    $tds = max(0, (int) ($_POST['total_days_school'] ?? 0));
    $dp  = max(0, (int) ($_POST['days_present'] ?? 0));
    if ($dp > $tds) { $dp = $tds; }
    $dab = max(0, $tds - $dp);
    $ap  = ($tds > 0) ? round(($dp / $tds) * 100, 2) : 0;

    // Trait scores are 1..5; clamp so a crafted POST can't corrupt the card.
    $trait = function (string $key, int $default = 4): int {
        return max(1, min(5, (int) ($_POST[$key] ?? $default)));
    };

    $fields = [
        'punctuality'      => $trait('punctuality', 4),
        'attendance_rating'=> $trait('attendance_rating', 4),
        'behaviour'        => $trait('behaviour', 4),
        'leadership'       => $trait('leadership', 3),
        'neatness'         => $trait('neatness', 4),
        'discipline'       => $trait('discipline', 4),
        'social_behaviour' => $trait('social_behaviour', 4),
        'participation'    => $trait('participation', 4),
        'sports'           => $trait('sports', 3),
        'handwriting'      => $trait('handwriting', 3),
        'creativity'       => $trait('creativity', 4),
    ];
    $teacherComment   = trim($_POST['teacher_comment'] ?? '');
    $principalComment = trim($_POST['principal_comment'] ?? '');

    try {
        // Explicit upsert. Relying on ON DUPLICATE KEY alone is fragile because
        // the unique key may be named/defined differently between deployments.
        $db->query("SELECT id FROM student_reports
                    WHERE student_id = :sid AND class_id = :cid AND term = :term AND session = :sess
                    ORDER BY id DESC LIMIT 1");
        $db->bind(':sid', $sid);
        $db->bind(':cid', $classId);
        $db->bind(':term', $term);
        $db->bind(':sess', $session);
        $existing = $db->single();

        if ($existing) {
            $db->query("UPDATE student_reports SET
                            punctuality = :p, attendance_rating = :a, behaviour = :b, leadership = :l,
                            neatness = :n, discipline = :dis, social_behaviour = :sb, participation = :part,
                            sports = :sp, handwriting = :h, creativity = :c,
                            teacher_comment = :tc, principal_comment = :pc,
                            total_days_school = :tds, days_present = :dp, days_absent = :dab,
                            attendance_percentage = :ap
                        WHERE id = :id");
            $db->bind(':id', $existing->id);
        } else {
            /*
             * `student_reports` has NO `uuid` column in the live schema. The old
             * INSERT named one, so every first-time trait save died with
             * "Unknown column 'uuid' in 'field list'". Build the column list from
             * the real schema instead of assuming.
             */
            $haveCols = dbTableColumns('student_reports');
            $cols = ['student_id', 'class_id', 'term', 'session'];
            $vals = [':sid', ':cid', ':term', ':sess'];
            $map = [
                'punctuality' => ':p', 'attendance_rating' => ':a', 'behaviour' => ':b',
                'leadership' => ':l', 'neatness' => ':n', 'discipline' => ':dis',
                'social_behaviour' => ':sb', 'participation' => ':part', 'sports' => ':sp',
                'handwriting' => ':h', 'creativity' => ':c',
                'teacher_comment' => ':tc', 'principal_comment' => ':pc',
                'total_days_school' => ':tds', 'days_present' => ':dp',
                'days_absent' => ':dab', 'attendance_percentage' => ':ap',
            ];
            foreach ($map as $col => $placeholder) {
                if (in_array($col, $haveCols, true)) {
                    $cols[] = $col;
                    $vals[] = $placeholder;
                }
            }
            $db->query("INSERT INTO student_reports (" . implode(', ', $cols) . ")
                        VALUES (" . implode(', ', $vals) . ")");
            $db->bind(':sid', $sid);
            $db->bind(':cid', $classId);
            $db->bind(':term', $term);
            $db->bind(':sess', $session);
        }

        // Map each column to its SQL placeholder.
        $aliases = [
            'punctuality' => 'p', 'attendance_rating' => 'a', 'behaviour' => 'b',
            'leadership' => 'l', 'neatness' => 'n', 'discipline' => 'dis',
            'social_behaviour' => 'sb', 'participation' => 'part', 'sports' => 'sp',
            'handwriting' => 'h', 'creativity' => 'c',
        ];
        foreach ($fields as $column => $value) {
            $db->bind(':' . $aliases[$column], $value);
        }
        $db->bind(':tc', $teacherComment);
        $db->bind(':pc', $principalComment);
        $db->bind(':tds', $tds);
        $db->bind(':dp', $dp);
        $db->bind(':dab', $dab);
        $db->bind(':ap', $ap);
        $db->execute();

        logActivity('admin', $_SESSION['admin_id'] ?? 0, "Recorded behavioural traits for {$sname} in {$className}.");
        setFlashAndReload("Behavioural traits & evaluation for {$sname} saved.", 'success', $backUrl);
    } catch (Throwable $e) {
        error_log('domains save failed: ' . $e->getMessage());
        setFlashAndReload('Failed to save the behavioural evaluation.', 'error', $backUrl);
    }
}


// Fetch Students in Class
$db->query("SELECT s.*, sa.current_class, sa.arm as student_arm,
            sr.teacher_comment, sr.principal_comment, 
            sr.punctuality, sr.attendance_rating, sr.behaviour, sr.leadership, sr.neatness, 
            sr.discipline, sr.social_behaviour, sr.participation,
            sr.sports, sr.handwriting, sr.creativity,
            sr.total_days_school, sr.days_present
            FROM students s 
            JOIN student_academic sa ON s.id = sa.student_id 
            LEFT JOIN student_reports sr ON s.id = sr.student_id AND sr.class_id = :cid AND sr.term = :term AND sr.session = :sess
            WHERE sa.class_id = :cid1 OR (sa.current_class = :cname AND (sa.arm = :arm OR :arm = ''))
            ORDER BY s.last_name ASC, s.first_name ASC");
$db->bind(':cid', $classId);
$db->bind(':term', $term);
$db->bind(':sess', $session);
$db->bind(':cid1', $classId);
$db->bind(':cname', $class->class_name);
$db->bind(':arm', $class->arm ?? '');
$students = $db->resultSet() ?: [];

render_header("Behavioral Traits & Remarks &mdash; " . $className);
?>

<!-- Page Header with Gold Bar Accent -->
<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">
                Affective &amp; Psychomotor Domains &mdash; <?php echo htmlspecialchars($className); ?>
            </h2>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">
                Session: <strong class="text-brand-blue"><?php echo htmlspecialchars($session); ?></strong> &middot; 
                Term: <strong class="text-brand-blue"><?php echo htmlspecialchars($term); ?></strong> &middot;
                Evaluate character traits, attendance summary, and institutional remarks.
            </p>
        </div>
    </div>
    <div class="flex items-center gap-2">
        <a href="<?php echo adminManageUrl('results/class-reports', $classUuid); ?>" 
           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
            <i class="fas fa-id-card text-slate-400"></i> Report Cards
        </a>
        <a href="/manage/results" 
           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm">
            <i class="fas fa-arrow-left text-xs"></i> Oversight
        </a>
    </div>
</div>

<?php if (empty($students)): ?>
    <div class="card p-12 text-center text-slate-400">
        <i class="fas fa-users-slash text-3xl mb-3 block opacity-30"></i>
        <h3 class="font-serif text-lg font-bold text-brand-blue mb-1">No Students Assigned</h3>
        <p class="text-xs text-slate-500">There are currently no active students allocated to this class.</p>
    </div>
<?php else: ?>
    <div class="space-y-6 mb-8">
        <?php foreach ($students as $s): 
            $fullName = trim(($s->first_name ?? '') . ' ' . ($s->last_name ?? ''));
            $initials = portal_name_initials($fullName, 'ST');
            $adm = $s->admission_no ?? ($s->student_id ?? '--');
        ?>
            <div class="card p-6 bg-white border border-[#E6E8EC] rounded-2xl shadow-sm">
                <form action="" method="POST">
                    <input type="hidden" name="student_id" value="<?php echo $s->id; ?>">
                    <input type="hidden" name="student_name" value="<?php echo htmlspecialchars($fullName); ?>">

                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                        <!-- Left Column: Learner Details & Attendance & Remarks (4 cols) -->
                        <div class="lg:col-span-4 space-y-4">
                            <div class="flex items-center gap-3.5 pb-3 border-b border-[#E6E8EC]">
                                <div class="w-12 h-12 rounded-xl border border-slate-200 overflow-hidden bg-slate-50 text-brand-blue flex items-center justify-center font-bold text-sm shrink-0">
                                    <?php if (!empty($s->passport)): ?>
                                        <img src="<?php echo htmlspecialchars(passport_url($s->passport), ENT_QUOTES, 'UTF-8'); ?>" class="w-full h-full object-cover">
                                    <?php else: ?>
                                        <span><?php echo htmlspecialchars($initials); ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="min-w-0">
                                    <h3 class="font-bold text-base text-brand-blue m-0 truncate"><?php echo htmlspecialchars($fullName); ?></h3>
                                    <div class="text-xs font-mono text-slate-500 mt-0.5"><?php echo htmlspecialchars($adm); ?></div>
                                </div>
                            </div>

                            <!-- Attendance summary inputs -->
                            <div class="p-3.5 bg-slate-50 rounded-xl border border-[#E6E8EC]">
                                <span class="block text-[11px] font-bold uppercase tracking-wider text-brand-blue mb-2">Termly Attendance Count</span>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-[10px] text-slate-500 mb-1">Days School Opened</label>
                                        <input type="number" name="total_days_school" value="<?php echo (int)($s->total_days_school ?? 0); ?>" min="0"
                                               class="w-full bg-white border border-[#E6E8EC] rounded-lg px-2.5 py-1.5 text-xs text-center font-mono font-bold text-brand-blue outline-none focus:border-brand-blue">
                                    </div>
                                    <div>
                                        <label class="block text-[10px] text-slate-500 mb-1">Days Present</label>
                                        <input type="number" name="days_present" value="<?php echo (int)($s->days_present ?? 0); ?>" min="0"
                                               class="w-full bg-white border border-[#E6E8EC] rounded-lg px-2.5 py-1.5 text-xs text-center font-mono font-bold text-emerald-700 outline-none focus:border-brand-blue">
                                    </div>
                                </div>
                            </div>

                            <!-- Comments -->
                            <div class="space-y-3">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Class Teacher's Remark</label>
                                    <textarea name="teacher_comment" rows="2" placeholder="e.g. A dedicated and attentive student..."
                                              class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg p-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white resize-y"><?php echo htmlspecialchars($s->teacher_comment ?? ''); ?></textarea>
                                    <p class="text-[10px] text-slate-400 mt-1 m-0">Shown as the class teacher's remark on the report card.</p>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Principal's Remarks</label>
                                    <textarea name="principal_comment" rows="2" placeholder="e.g. Excellent terminal performance. Recommended for prize..." 
                                              class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-lg p-2.5 text-xs text-slate-800 outline-none focus:border-brand-blue focus:bg-white resize-y"><?php echo htmlspecialchars($s->principal_comment ?? ''); ?></textarea>
                                </div>
                            </div>
                        </div>

                        <!-- Right Column: Traits 1-5 Grid (8 cols) -->
                        <div class="lg:col-span-8 flex flex-col justify-between h-full space-y-4">
                            <div>
                                <h4 class="font-bold text-xs uppercase tracking-wider text-slate-400 mb-3">Behavioral &amp; Skill Ratings (Scale: 1 = Poor, 5 = Excellent)</h4>
                                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3">
                                    <?php 
                                    $traits = [
                                        'punctuality'       => 'Punctuality',
                                        'attendance_rating' => 'Attendance Standing', 
                                        'behaviour'         => 'General Conduct', 
                                        'leadership'        => 'Leadership Trait', 
                                        'neatness'          => 'Personal Neatness', 
                                        'discipline'        => 'Self Discipline',
                                        'social_behaviour'  => 'Social Interaction', 
                                        'participation'     => 'Class Engagement',
                                        'sports'            => 'Physical / Sports', 
                                        'handwriting'       => 'Handwriting Quality', 
                                        'creativity'        => 'Creativity &amp; Arts'
                                    ];
                                    foreach ($traits as $key => $label): 
                                        $val = (int) ($s->$key ?? 4);
                                    ?>
                                        <div class="p-2.5 bg-slate-50 rounded-xl border border-[#E6E8EC]">
                                            <label class="block text-[10px] font-bold text-slate-600 mb-1 truncate" title="<?php echo strip_tags($label); ?>">
                                                <?php echo $label; ?>
                                            </label>
                                            <select name="<?php echo $key; ?>" 
                                                    class="w-full bg-white border border-[#E6E8EC] rounded-lg px-2 py-1 text-xs font-semibold text-slate-800 outline-none focus:border-brand-blue">
                                                <option value="5" <?php echo ($val == 5) ? 'selected' : ''; ?>>5 &mdash; Excellent</option>
                                                <option value="4" <?php echo ($val == 4) ? 'selected' : ''; ?>>4 &mdash; Very Good</option>
                                                <option value="3" <?php echo ($val == 3) ? 'selected' : ''; ?>>3 &mdash; Good</option>
                                                <option value="2" <?php echo ($val == 2) ? 'selected' : ''; ?>>2 &mdash; Fair</option>
                                                <option value="1" <?php echo ($val == 1) ? 'selected' : ''; ?>>1 &mdash; Poor</option>
                                            </select>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="pt-3 border-t border-[#E6E8EC] flex justify-end">
                                <button type="submit" name="save_domains" 
                                        class="inline-flex items-center gap-2 px-5 py-2 bg-brand-blue hover:bg-[#022c61] text-white rounded-lg text-xs font-bold transition-all shadow-sm">
                                    <i class="fas fa-save text-[#FDC801]"></i>
                                    <span>Save Traits for <?php echo htmlspecialchars($s->first_name ?? 'Student'); ?></span>
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php render_footer(); ?>
