<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';

confirmAdminLogin();

// Canonical path: /manage/timetable/view/{config uuid}
adminRouteCanonicalize('view.php');
$configUuid = adminRouteIdentifier('view.php');
if ($configUuid === '') { redirect('/manage/timetable', 'Operational  missing.', 'error'); }

$db = new Database();

// Resolve ID from UUID
$db->query("SELECT id FROM timetable_configs WHERE uuid = :uuid");
$db->bind(':uuid', $configUuid);
$configNode = $db->single();
if (!$configNode) { redirect('/manage/timetable', 'Invalid operational .', 'error'); }
$configId = $configNode->id;

// Fetch Config & Slots
$db->query("SELECT tc.*, c.class_name, c.arm 
            FROM timetable_configs tc 
            JOIN classes c ON tc.class_id = c.id 
            WHERE tc.id = :id");
$db->bind(':id', $configId);
$config = $db->single();

if(!$config) { redirect('/manage/timetable', 'Timetable configuration not found.', 'error'); }

$db->query("SELECT * FROM timetable_slots WHERE config_id = :id ORDER BY start_time ASC");
$db->bind(':id', $configId);
$slots = $db->resultSet();

$db->query("SELECT te.*, s.subject_name, st.first_name, st.last_name, r.room_name
            FROM timetable_entries te 
            JOIN subjects s ON te.subject_id = s.id 
            JOIN staff st ON te.teacher_id = st.id 
            LEFT JOIN classrooms r ON te.classroom_id = r.id
            JOIN timetable_slots ts ON te.slot_id = ts.id
            WHERE ts.config_id = :id");
$db->bind(':id', $configId);
$entries = $db->resultSet();

$grid = [];
foreach($entries as $e) { $grid[$e->slot_id][$e->day_of_week] = $e; }

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Timetable - <?php echo $config->class_name; ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: { fontFamily: { sans: ['Jost', 'sans-serif'], serif: ['Marcellus', 'serif'] } } } };
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Jost:wght@400;500;600;700&family=Marcellus&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        body { font-family: Jost, sans-serif; background-color: #f1f5f9; color: #0f172a; }
        .rounded-15 { border-radius: 15px; }
        .rounded-12 { border-radius: 12px; }
        @media print {
            body { background-color: white; padding: 0; }
            .no-print { display: none; }
            .print-container { padding: 0 !important; box-shadow: none !important; border: none !important; margin: 0 !important; width: 100% !important; max-width: 100% !important; }
        }
    </style>
                    <style>
        /* Global 15px border radius enforcement */
        [class*="rounded-"]:not(.rounded-full), .rounded {
            border-radius: 15px !important;
        }
        
                /* Global Input Styling to match the Gender Select */
        input:not([type="checkbox"]):not([type="radio"]):not([type="submit"]):not([type="file"]):not([type="hidden"]), select, textarea {
            background-color: #f8fafc !important;
            color: #1e293b !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 15px !important;
            height: 45px !important;
            padding-top: 0 !important;
            padding-bottom: 0 !important;
            outline: none !important;
            transition: all 0.2s ease-in-out !important;
            box-shadow: none !important;
        }

        /* Default horizontal padding only when not explicitly overridden by utility classes */
        input:not([type="checkbox"]):not([type="radio"]):not([type="submit"]):not([type="file"]):not([type="hidden"]):not([class*="pl-"]), 
        select:not([class*="pl-"]), 
        textarea:not([class*="pl-"]) {
            padding-left: 1rem;
        }
        input:not([type="checkbox"]):not([type="radio"]):not([type="submit"]):not([type="file"]):not([type="hidden"]):not([class*="pr-"]), 
        select:not([class*="pr-"]), 
        textarea:not([class*="pr-"]) {
            padding-right: 1rem;
        }

        /* Ensure left padding utility classes are strictly respected */
        input[class*="pl-6"], select[class*="pl-6"] { padding-left: 1.5rem !important; }
        input[class*="pl-7"], select[class*="pl-7"] { padding-left: 1.75rem !important; }
        input[class*="pl-8"], select[class*="pl-8"] { padding-left: 2rem !important; }
        input[class*="pl-9"], select[class*="pl-9"] { padding-left: 2.25rem !important; }
        input[class*="pl-10"], select[class*="pl-10"] { padding-left: 2.5rem !important; }
        input[class*="pl-11"], select[class*="pl-11"] { padding-left: 2.75rem !important; }
        input[class*="pl-12"], select[class*="pl-12"] { padding-left: 3rem !important; }
        input[class*="pl-14"], select[class*="pl-14"] { padding-left: 3.5rem !important; }
        input[class*="pl-16"], select[class*="pl-16"] { padding-left: 4rem !important; }
        input[class*="pl-20"], select[class*="pl-20"] { padding-left: 5rem !important; }
        input[class*="pl-24"], select[class*="pl-24"] { padding-left: 6rem !important; }

        @media (min-width: 1024px) {
            input[class*="lg:pl-12"], select[class*="lg:pl-12"] { padding-left: 3rem !important; }
            input[class*="lg:pl-14"], select[class*="lg:pl-14"] { padding-left: 3.5rem !important; }
        }

        /* Ensure right padding utility classes are strictly respected */
        input[class*="pr-4"], select[class*="pr-4"] { padding-right: 1rem !important; }
        input[class*="pr-6"], select[class*="pr-6"] { padding-right: 1.5rem !important; }
        input[class*="pr-8"], select[class*="pr-8"] { padding-right: 2rem !important; }
        input[class*="pr-10"], select[class*="pr-10"] { padding-right: 2.5rem !important; }
        input[class*="pr-12"], select[class*="pr-12"] { padding-right: 3rem !important; }
        input[class*="pr-14"], select[class*="pr-14"] { padding-right: 3.5rem !important; }
        input[class*="pr-16"], select[class*="pr-16"] { padding-right: 4rem !important; }
        input[class*="pr-20"], select[class*="pr-20"] { padding-right: 5rem !important; }
        input[class*="pr-24"], select[class*="pr-24"] { padding-right: 6rem !important; }

                /* Automatic protection: any input paired with an absolute left icon gets generous breathing room (52px+) */
        .relative:has(> [data-lucide].left-3) > input,
        .relative:has(> [data-lucide].left-4) > input,
        .relative:has(> svg.left-3) > input,
        .relative:has(> svg.left-4) > input,
        .relative:has(> i.left-3) > input,
        .relative:has(> i.left-4) > input,
        .relative:has(> .absolute.left-3) > input,
        .relative:has(> .absolute.left-4) > input,
        .relative:has(> .absolute.left-0) > input,
        .relative:has(> .absolute.inset-y-0.left-0) > input,
        .relative > [data-lucide].left-3 ~ input,
        .relative > [data-lucide].left-4 ~ input,
        .relative > svg.left-3 ~ input,
        .relative > svg.left-4 ~ input,
        .relative > i.left-3 ~ input,
        .relative > i.left-4 ~ input,
        .relative > .absolute.left-3 ~ input,
        .relative > .absolute.left-4 ~ input,
        .relative > .absolute.left-0 ~ input,
        .relative > .absolute.inset-y-0.left-0 ~ input,
        .relative > input:has(~ [data-lucide].left-3),
        .relative > input:has(~ [data-lucide].left-4),
        .relative > input:has(~ svg.left-3),
        .relative > input:has(~ svg.left-4),
        .relative > input:has(~ i.left-3),
        .relative > input:has(~ i.left-4) {
            padding-left: 3.25rem !important; /* 52px */
        }

        .relative:has(> [data-lucide].left-5) > input,
        .relative:has(> svg.left-5) > input,
        .relative:has(> i.left-5) > input,
        .relative:has(> .absolute.left-5) > input,
        .relative > [data-lucide].left-5 ~ input,
        .relative > svg.left-5 ~ input,
        .relative > i.left-5 ~ input,
        .relative > .absolute.left-5 ~ input,
        .relative > input:has(~ [data-lucide].left-5),
        .relative > input:has(~ svg.left-5),
        .relative > input:has(~ i.left-5) {
            padding-left: 3.75rem !important; /* 60px */
        }

        /* Automatic protection for right-side icons */
        .relative:has(> [data-lucide].right-3) > input,
        .relative:has(> [data-lucide].right-4) > input,
        .relative:has(> svg.right-3) > input,
        .relative:has(> svg.right-4) > input,
        .relative:has(> i.right-3) > input,
        .relative:has(> i.right-4) > input,
        .relative:has(> .absolute.right-3) > input,
        .relative:has(> .absolute.right-4) > input,
        .relative > [data-lucide].right-3 ~ input,
        .relative > [data-lucide].right-4 ~ input,
        .relative > svg.right-3 ~ input,
        .relative > svg.right-4 ~ input,
        .relative > i.right-3 ~ input,
        .relative > i.right-4 ~ input,
        .relative > input:has(~ [data-lucide].right-3),
        .relative > input:has(~ [data-lucide].right-4),
        .relative > input:has(~ svg.right-3),
        .relative > input:has(~ svg.right-4),
        .relative > input:has(~ i.right-3),
        .relative > input:has(~ i.right-4) {
            padding-right: 3rem !important; /* 48px */
        }

        /* Ensure icons positioned inside inputs stay visible and allow clicking through to input */
        .relative > [data-lucide].absolute,
        .relative > svg.lucide.absolute,
        .relative > i.absolute,
        .relative > .absolute > [data-lucide],
        .relative > .absolute > svg.lucide,
        .relative > .absolute > i {
            z-index: 10 !important;
            pointer-events: none !important;
        }

        textarea {
            height: auto !important;
            min-height: 80px !important;
            padding-top: 0.75rem !important;
            padding-bottom: 0.75rem !important;
        }
        input:focus, select:focus, textarea:focus {
            border-color: rgba(22, 101, 52, 0.4) !important;
            background-color: #ffffff !important;
        }

        /* Action Buttons Loading & Disabled States */
        .btn-loading,
        button.is-loading,
        button[aria-busy="true"],
        a.is-loading {
            position: relative !important;
            pointer-events: none !important;
            cursor: not-allowed !important;
            opacity: 0.75 !important;
            user-select: none !important;
            -webkit-user-select: none !important;
            transition: opacity 0.2s ease, transform 0.2s ease !important;
        }

        .btn-spinner {
            display: inline-block !important;
            width: 1.15em !important;
            height: 1.15em !important;
            border: 2px solid currentColor !important;
            border-right-color: transparent !important;
            border-radius: 50% !important;
            animation: btn-spin 0.65s linear infinite !important;
            vertical-align: -0.15em !important;
            flex-shrink: 0 !important;
        }

        @keyframes btn-spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        button:disabled,
        button[disabled],
        .btn:disabled,
        .btn[disabled],
        [aria-disabled="true"] {
            opacity: 0.6 !important;
            cursor: not-allowed !important;
            pointer-events: none !important;
            box-shadow: none !important;
            transform: none !important;
        }
    </style>
</head>
<body class="p-4 md:p-12">

    <div class="max-w-6xl mx-auto space-y-8 print-container bg-white p-6 rounded-[2rem] shadow-2xl border border-slate-100 relative overflow-hidden">
        
        <!-- Action bar -->
        <div class="no-print flex justify-between items-center mb-10 pb-10 border-b border-slate-50">
            <a href="/manage/timetable" class="w-10 h-10 bg-slate-50 border border-slate-100 rounded-12 flex items-center justify-center text-slate-400 hover:text-primary transition-all">
                <i data-lucide="arrow-left" class="w-5 h-5"></i>
            </a>
            <div class="flex space-x-3">
                <button onclick="window.print()" class="bg-primary text-white px-8 h-[45px] rounded-15 font-medium tracking-widest text-[11px] flex items-center shadow-lg shadow-primary/20 hover:scale-[1.02] transition-all">
                    <i data-lucide="printer" class="w-4 h-4 mr-3"></i> Print PDF 
                </button>
            </div>
        </div>

        <!-- Header -->
        <div class="flex flex-col md:flex-row justify-between items-start md:items-end gap-6 mb-12">
            <div>
                <h1 class="text-2xl font-semibold text-slate-900 tracking-tighter ">Academic <span class="text-primary">Schedule</span></h1>
                <p class="text-[10px] font-semibold text-slate-400 tracking-[0.4em] mt-1">Timetable</p>
                <div class="mt-8 flex items-center space-x-4">
                    <div class="w-12 h-12 bg-primary/5 border border-primary/10 rounded-15 flex items-center justify-center text-primary">
                        <i data-lucide="calendar" class="w-6 h-6"></i>
                    </div>
                    <div>
                        <p class="text-[10px] font-medium text-slate-400 tracking-widest">Active Configuration</p>
                        <p class="text-sm font-medium text-slate-700 "><?php echo $config->session; ?> • <?php echo $config->term; ?></p>
                    </div>
                </div>
            </div>
            <div class="text-right">
                <div class="inline-block bg-slate-50 border border-slate-100 rounded-15 px-8 py-6 shadow-sm">
                    <div class="text-[10px] font-medium text-slate-400 mb-1 tracking-widest">Assigned Class</div>
                    <div class="text-3xl font-semibold text-primary transition-all"><?php echo $config->class_name." ".$config->arm; ?></div>
                </div>
            </div>
        </div>

        <!-- Grid -->
        <div class="overflow-x-auto rounded-15 border border-slate-100 shadow-sm">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50">
                        <th class="p-6 border-b border-r border-slate-100 text-[10px] font-medium text-slate-500 text-center tracking-widest">Period Interval</th>
                        <?php foreach(['Monday','Tuesday','Wednesday','Thursday','Friday'] as $day): ?>
                        <th class="p-6 border-b border-r border-slate-100 text-[10px] font-medium text-slate-900 text-center tracking-widest"><?php echo $day; ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach($slots as $s): ?>
                    <tr class="hover:bg-slate-50/20 transition-colors">
                        <td class="p-6 border-r border-slate-100 text-center bg-slate-50/10">
                            <div class="text-[11px] font-semibold text-primary "><?php echo $s->label; ?></div>
                            <div class="text-[9px] font-medium text-slate-400 mt-1 tracking-tighter"><?php echo date('H:i', strtotime($s->start_time)); ?> — <?php echo date('H:i', strtotime($s->end_time)); ?></div>
                        </td>

                        <?php if($s->is_break): ?>
                            <td colspan="5" class="p-5 bg-slate-50 border-r border-slate-100 text-center relative overflow-hidden group">
                                <span class="text-[10px] font-semibold tracking-[0.6em] text-slate-300 transition-all group-hover:tracking-[1em] group-hover:text-primary/50"><?php echo strtoupper($s->label); ?> </span>
                            </td>
                        <?php else: ?>
                            <?php foreach(['Monday','Tuesday','Wednesday','Thursday','Friday'] as $day): 
                                $entry = $grid[$s->id][$day] ?? null;
                            ?>
                            <td class="p-5 border-r border-slate-100 min-w-[160px] relative transition-colors <?php echo $entry ? 'bg-white' : 'bg-slate-50/10'; ?>">
                                <?php if($entry): ?>
                                    <div class="space-y-1">
                                        <p class="text-[11px] font-medium text-slate-900 leading-none tracking-tighter mb-1.5"><?php echo htmlspecialchars($entry->subject_name); ?></p>
                                        <div class="flex items-center space-x-2">
                                            <div class="w-1.5 h-1.5 bg-primary/40 rounded-full"></div>
                                            <p class="text-[10px] font-medium text-slate-400 tracking-tighter"><?php echo $entry->first_name . ' ' . $entry->last_name; ?></p>
                                        </div>
                                        <?php if($entry->room_name): ?>
                                            <div class="inline-block bg-primary/5 text-primary border border-primary/10 px-2.5 py-1 rounded-lg text-[8px] font-medium mt-3 tracking-widest"><?php echo $entry->room_name; ?></div>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="h-10 opacity-5 border-2 border-dashed border-slate-200 rounded-lg"></div>
                                <?php endif; ?>
                            </td>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Footer -->
        <div class="pt-12 border-t border-slate-50 flex flex-col md:flex-row justify-between items-center gap-8 opacity-40">
            <div class="flex items-center space-x-6">
                 <div class="w-12 h-12 bg-slate-100 rounded-15 flex items-center justify-center">
                    <i data-lucide="shield-check" class="w-6 h-6 text-slate-300"></i>
                 </div>
                <div>
                    <div class="text-[10px] font-semibold text-slate-900 tracking-wider leading-none">Verified</div>
                    <div class="text-[9px] text-slate-500 mt-1.5 font-medium tracking-tighter">Generated via <?php echo htmlspecialchars(getSetting('school_short_name', 'OGWNPS'), ENT_QUOTES, 'UTF-8'); ?> Institutional Logistics </div>
                </div>
            </div>
            <div class="text-right">
                <div class="text-[10px] font-semibold text-slate-900 tracking-wider leading-none">Security Token Verified</div>
                <div class="text-[11px] text-slate-500 mt-1.5 font-medium tracking-[0.2em]"><?php echo date('d M Y | H:i:s'); ?></div>
            </div>
        </div>

    </div>

    <script>lucide.createIcons();</script>
    <script src="/assets/js/actions.js"></script>
</body>
</html>
