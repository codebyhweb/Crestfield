<?php

require_once __DIR__ . '/../../core/Students.php';

$fullName = trim((string) ($student->full_name ?? ''));
$initials = function_exists('portal_name_initials') ? portal_name_initials($fullName, 'ST') : 'ST';
$age = null;
if (!empty($student->date_of_birth)) {
    try { $age = (new DateTime($student->date_of_birth))->diff(new DateTime())->y; } catch (Throwable $e) { $age = null; }
}

$pgName  = trim((string) ($student->parent_name ?? ''));
$pgPhone = trim((string) ($student->parent_phone ?? ''));
$pgRel   = trim((string) ($student->parent_relationship ?? ''));
if ($pgName === '')  { $pgName  = trim((string) ($student->father_name ?? '')); }
if ($pgPhone === '') { $pgPhone = trim((string) ($student->father_phone ?? '')); }
if ($pgRel === '')   { $pgRel   = 'Parent / Guardian'; }

$val = fn($v, $fallback = 'Not recorded') => ($v !== null && trim((string) $v) !== '')
    ? htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8')
    : '<span class="text-[#9aa3b0]">' . $fallback . '</span>';
?>

<?php student_page_header(
    'My Profile',
    'Official school record — personal, guardian and academic details.',
    '<a href="/student/profile/print" target="_blank" rel="noopener" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E6E8EC] text-xs font-semibold text-brand-blue hover:bg-slate-50 transition-all shadow-sm no-underline"><i class="fas fa-print text-xs"></i> Print Record</a>'
); ?>

<div class="grid grid-cols-1 lg:grid-cols-4 gap-6">

    <!-- Identity card -->
    <div class="lg:col-span-1 space-y-6">
        <div class="card m-0 text-center">
            <div class="w-28 h-28 rounded-2xl overflow-hidden mx-auto mb-4 border-2" style="border-color:var(--brand-gold);">
                <?php if (!empty($student->passport)): ?>
                    <img src="<?php echo htmlspecialchars(passport_url($student->passport), ENT_QUOTES, 'UTF-8'); ?>" alt="" class="w-full h-full object-cover">
                <?php else: ?>
                    <div class="w-full h-full flex items-center justify-center bg-[#eef2f7] font-serif text-2xl" style="color:var(--brand-blue);">
                        <?php echo htmlspecialchars($initials, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>
            </div>
            <h3 class="m-0 text-base font-bold" style="color:var(--brand-blue);"><?php echo $val($fullName, 'Unnamed'); ?></h3>
            <p class="m-0 mt-1 text-xs font-semibold" style="color:var(--brand-gold);"><?php echo $val($student->student_id, '-'); ?></p>

            <div class="mt-5 pt-5 border-t space-y-2.5 text-left" style="border-color:var(--brand-border);">
                <div class="flex justify-between text-xs">
                    <span class="text-[#9aa3b0]">Status</span>
                    <span class="font-semibold text-emerald-600"><?php echo $val($student->status, '—'); ?></span>
                </div>
                <div class="flex justify-between text-xs">
                    <span class="text-[#9aa3b0]">Admission No</span>
                    <span class="font-semibold text-[#3a4250]"><?php echo $val($student->admission_no, '—'); ?></span>
                </div>
                <div class="flex justify-between text-xs">
                    <span class="text-[#9aa3b0]">Class</span>
                    <span class="font-semibold text-[#3a4250]"><?php echo $val(trim(((string)($student->class_name ?? '')) . ' ' . ((string)($student->arm ?? ''))), '—'); ?></span>
                </div>
            </div>
        </div>

        <div class="card m-0">
            <h3 class="m-0 mb-3">Account</h3>
            <div class="space-y-2.5 text-xs">
                <div class="flex justify-between">
                    <span class="text-[#9aa3b0]">Username</span>
                    <span class="font-semibold text-[#3a4250]"><?php echo $val($student->username, '—'); ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-[#9aa3b0]">Registered</span>
                    <span class="font-semibold text-[#3a4250]"><?php echo !empty($student->created_at) ? date('M d, Y', strtotime($student->created_at)) : '—'; ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Detail sections -->
    <div class="lg:col-span-3 space-y-6">

        <div class="card m-0">
            <h3 class="m-0 mb-5">Personal &amp; Residential</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wide text-[#9aa3b0] mb-1">Gender</label>
                    <p class="m-0 text-sm font-medium text-[#3a4250]"><?php echo $val($student->gender); ?></p>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wide text-[#9aa3b0] mb-1">Date of Birth</label>
                    <p class="m-0 text-sm font-medium text-[#3a4250]"><?php echo !empty($student->date_of_birth) ? date('M d, Y', strtotime($student->date_of_birth)) : '<span class="text-[#9aa3b0]">Not recorded</span>'; ?></p>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wide text-[#9aa3b0] mb-1">Age</label>
                    <p class="m-0 text-sm font-medium text-[#3a4250]"><?php echo $age !== null ? $age . ' years' : '<span class="text-[#9aa3b0]">—</span>'; ?></p>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wide text-[#9aa3b0] mb-1">State of Origin</label>
                    <p class="m-0 text-sm font-medium text-[#3a4250]"><?php echo $val($student->state_of_origin, 'Not recorded'); ?></p>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wide text-[#9aa3b0] mb-1">LGA</label>
                    <p class="m-0 text-sm font-medium text-[#3a4250]"><?php echo $val($student->lga, 'Not recorded'); ?></p>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wide text-[#9aa3b0] mb-1">Residential Address</label>
                    <p class="m-0 text-sm font-medium text-[#3a4250]"><?php echo $val($student->residential_address, 'Not recorded'); ?></p>
                </div>
            </div>
        </div>

        <!-- Guardian -->
        <div class="card m-0">
            <h3 class="m-0 mb-5">Parent / Guardian</h3>
            <div class="flex flex-col md:flex-row md:items-center gap-4">
                <div class="w-11 h-11 rounded-xl flex items-center justify-center shrink-0" style="background:#eef2f7;color:var(--brand-blue);">
                    <i class="fas fa-user"></i>
                </div>
                <div class="min-w-0 flex-1">
                    <p class="m-0 text-[11px] font-semibold uppercase tracking-wide text-[#9aa3b0]"><?php echo htmlspecialchars($pgRel, ENT_QUOTES, 'UTF-8'); ?></p>
                    <p class="m-0 mt-0.5 text-[15px] font-semibold text-[#3a4250]"><?php echo $pgName !== '' ? htmlspecialchars($pgName, ENT_QUOTES, 'UTF-8') : '<span class="text-[#9aa3b0]">Not recorded</span>'; ?></p>
                </div>
                <div class="shrink-0">
                    <?php if ($pgPhone !== ''): ?>
                        <a href="tel:<?php echo htmlspecialchars(preg_replace('/[^0-9+]/', '', $pgPhone), ENT_QUOTES, 'UTF-8'); ?>"
                           class="inline-flex items-center gap-2 text-sm font-semibold no-underline" style="color:var(--brand-blue);">
                            <i class="fas fa-phone text-xs"></i> <?php echo htmlspecialchars($pgPhone, ENT_QUOTES, 'UTF-8'); ?>
                        </a>
                    <?php else: ?>
                        <span class="text-xs text-[#9aa3b0]">No phone recorded</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Academic alignment -->
        <div class="card m-0">
            <h3 class="m-0 mb-5">School Record</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wide text-[#9aa3b0] mb-1">Entry Class</label>
                    <p class="m-0 text-sm font-medium text-[#3a4250]"><?php echo $val($student->entry_class); ?></p>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wide text-[#9aa3b0] mb-1">Admission Date</label>
                    <p class="m-0 text-sm font-medium text-[#3a4250]"><?php echo !empty($student->admission_date) ? date('M d, Y', strtotime($student->admission_date)) : '<span class="text-[#9aa3b0]">Not recorded</span>'; ?></p>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wide text-[#9aa3b0] mb-1">Boarding Type</label>
                    <p class="m-0 text-sm font-medium text-[#3a4250]"><?php echo $val($student->boarding_type); ?></p>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wide text-[#9aa3b0] mb-1">Current Session</label>
                    <p class="m-0 text-sm font-medium text-[#3a4250]"><?php echo $val($student->current_session); ?></p>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wide text-[#9aa3b0] mb-1">Arm</label>
                    <p class="m-0 text-sm font-medium text-[#3a4250]"><?php echo $val($student->arm, '—'); ?></p>
                </div>
            </div>
        </div>

        <!-- Curriculum roster -->
        <div class="card m-0">
            <h3 class="m-0 mb-5">Academic Curriculum</h3>
            <?php
            $roster = [];
            if (!empty($student->class_id)) {
                // `single()` returns false (not null) on no row, and a schema
                // difference on another deployment must not take the whole
                // profile page down with an uncaught PDOException.
                try {
                    $staffName = staff_fullname_sql($db, 'st');
                    $db->query("SELECT DISTINCT sub.subject_name, $staffName as teacher_name
                                FROM timetable_entries te
                                JOIN timetable_slots ts ON te.slot_id = ts.id
                                JOIN timetable_configs tc ON ts.config_id = tc.id
                                JOIN subjects sub ON te.subject_id = sub.id
                                LEFT JOIN staff st ON te.teacher_id = st.id
                                WHERE tc.class_id = :cid
                                ORDER BY sub.subject_name ASC");
                    $db->bind(':cid', $student->class_id);
                    $roster = $db->resultSet() ?: [];
                } catch (Throwable $e) {
                    $roster = [];
                }
            }
            ?>
            <?php if (empty($roster)): ?>
                <?php echo student_empty_state('fa-book', 'Curriculum not yet synchronized with the timetable.'); ?>
            <?php else: ?>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <?php foreach ($roster as $item): ?>
                    <div class="flex items-center justify-between gap-3 p-3.5 rounded-xl border" style="border-color:var(--brand-border);">
                        <div class="min-w-0">
                            <h5 class="m-0 text-[13px] font-semibold text-[#3a4250] truncate"><?php echo htmlspecialchars($item->subject_name, ENT_QUOTES, 'UTF-8'); ?></h5>
                            <p class="m-0 mt-0.5 text-[11px] text-[#9aa3b0] truncate">
                                Educator: <?php echo !empty($item->teacher_name) ? htmlspecialchars($item->teacher_name, ENT_QUOTES, 'UTF-8') : 'Not assigned'; ?>
                            </p>
                        </div>
                        <i class="fas fa-book-open text-xs shrink-0" style="color:var(--brand-gold);"></i>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

    </div>
</div>

<?php render_student_footer(); ?>
