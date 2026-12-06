<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';

confirmAdminLogin();

// Resolve the timetable config.
// Route: /manage/timetable/print/{config uuid} (legacy: ?id={config id})
// Previously only $_GET['id'] was read, so the clean URL always died with
// "Schedule target not specified." even for a valid timetable.
$target = $_GET['uuid'] ?? $_GET['id'] ?? '';
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$parts = explode('/', trim((string) $uriPath, '/'));
$tail  = end($parts);
if ($tail !== false && $tail !== 'print' && $tail !== 'print.php') {
    $target = urldecode((string) $tail);
}

if ($target === '') {
    redirect('/manage/timetable', 'Select a timetable to print.', 'error');
}

$db = new Database();

// Fetch Config & Slots — match either the uuid or the numeric id.
$db->query("SELECT tc.*, c.class_name, c.arm 
            FROM timetable_configs tc 
            JOIN classes c ON tc.class_id = c.id 
            WHERE tc.uuid = :u OR tc.id = :i
            LIMIT 1");
$db->bind(':u', (string) $target);
$db->bind(':i', ctype_digit((string) $target) ? (int) $target : 0);
$config = $db->single();

if (!$config) {
    redirect('/manage/timetable', 'That timetable does not exist.', 'error');
}

$configId = (int) $config->id;

// NB: the slots query used to omit its :id binding, which produced
// "... :id ORDER BY start_time ASC" and a hard 1064 syntax error.
$db->query("SELECT * FROM timetable_slots WHERE config_id = :id ORDER BY start_time ASC");
$db->bind(':id', $configId);
$slots = $db->resultSet();

$db->query("SELECT te.*, s.subject_name,
                   TRIM(CONCAT_WS(' ', st.first_name, st.last_name)) as teacher_name
            FROM timetable_entries te 
            JOIN subjects s ON te.subject_id = s.id 
            LEFT JOIN staff st ON te.teacher_id = st.id 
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
    <title>Timetable - <?php echo $config->class_name." ".$config->arm; ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: { fontFamily: { sans: ['Jost', 'sans-serif'], serif: ['Marcellus', 'serif'] } } } };
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Jost:wght@400;500;600;700&family=Marcellus&display=swap" rel="stylesheet">
    <style>
        body { 
            font-family: Jost, sans-serif; 
            -webkit-print-color-adjust: exact; 
            print-color-adjust: exact; 
        }
        @media print {
            .no-print { display: none; }
            body { background: white !important; }
            .glass { border: 1px solid #ddd !important; box-shadow: none !important; }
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
<body class="bg-slate-50 p-6">

<div class="max-w-6xl mx-auto">
    <div class="flex justify-between items-center mb-12 no-print">
        <h1 class="text-2xl font-semibold text-slate-800 tracking-widest italic">Institutional <span class="text-indigo-600 NOT-italic">Print Hub</span></h1>
        <button onclick="window.print()" class="bg-indigo-600 text-white px-8 h-[45px] rounded-2xl font-semibold text-xs tracking-widest shadow-xl shadow-indigo-600/20 hover:scale-105 transition-all">Print Master Schedule</button>
    </div>

    <!-- TIMETABLE CARD -->
    <div class="bg-white border-4 border-slate-900 rounded-[3rem] overflow-hidden shadow-2xl">
        <div class="bg-slate-900 p-6 text-white flex justify-between items-center">
            <div>
                <h2 class="text-4xl font-semibold italic tracking-tighter"><?php echo $config->class_name." ".$config->arm; ?></h2>
                <p class="text-[10px] font-semibold tracking-[0.5em] text-slate-500 mt-2">Weekly Academic Timetable • <?php echo $config->session; ?></p>
            </div>
            <div class="text-right">
                <p class="text-xs font-semibold tracking-widest text-indigo-400">Verified</p>
                <p class="text-[9px] font-medium text-slate-500 mt-1"><?php echo date('d M, Y'); ?></p>
            </div>
        </div>

        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-slate-100 border-b-2 border-slate-900">
                    <th class="px-8 py-6 text-[11px] font-semibold text-slate-800 tracking-widest border-r-2 border-slate-900 w-48">Time / Period</th>
                    <?php foreach(['Monday','Tuesday','Wednesday','Thursday','Friday'] as $day): ?>
                    <th class="px-6 py-6 text-[11px] font-semibold text-slate-800 tracking-widest text-center border-r-2 border-slate-900 last:border-r-0"><?php echo $day; ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach($slots as $s): ?>
                <tr class="border-b-2 border-slate-200 last:border-b-0">
                    <td class="px-8 py-6 border-r-2 border-slate-900 <?php echo $s->is_break ? 'bg-slate-200' : ''; ?>">
                        <div class="font-semibold text-slate-900 text-sm"><?php echo strtoupper($s->label); ?></div>
                        <div class="text-[9px] text-slate-500 font-medium tracking-widest"><?php echo date('H:i', strtotime($s->start_time)); ?> - <?php echo date('H:i', strtotime($s->end_time)); ?></div>
                    </td>
                    
                    <?php if($s->is_break): ?>
                        <td colspan="5" class="bg-slate-200 text-center py-6 border-r-2 border-slate-900 italic font-semibold text-slate-400 tracking-[0.5em] text-[10px]">
                            <?php echo $s->label; ?>
                        </td>
                    <?php else: ?>
                        <?php foreach(['Monday','Tuesday','Wednesday','Thursday','Friday'] as $day): 
                            $entry = $grid[$s->id][$day] ?? null;
                        ?>
                        <td class="p-2 border-r-2 border-slate-900 last:border-r-0 text-center">
                            <?php if($entry): ?>
                                <div class="px-2 py-3 rounded-xl border border-slate-200 min-h-[60px] flex flex-col justify-center">
                                    <p class="text-[10px] font-semibold text-slate-900 tracking-tighter leading-tight"><?php echo $entry->subject_name; ?></p>
                                    <p class="text-[8px] font-medium text-slate-500 mt-1 truncate"><?php echo $entry->teacher_name; ?></p>
                                    <?php if(!empty($entry->room_name)): ?>
                                    <p class="text-[7px] font-semibold text-indigo-600 mt-1"><?php echo htmlspecialchars($entry->room_name, ENT_QUOTES, 'UTF-8'); ?></p>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <div class="h-12 border-2 border-dotted border-slate-100 rounded-xl"></div>
                            <?php endif; ?>
                        </td>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <!-- Footer -->
        <div class="p-8 bg-slate-50 flex justify-between items-center border-t-2 border-slate-900">
             <div class="text-[9px] font-medium text-slate-500 tracking-widest">
                 System Generated • <?php echo htmlspecialchars(getSetting('school_short_name', 'OGWNPS'), ENT_QUOTES, 'UTF-8'); ?> Institutional OS
             </div>
             <div class="text-[9px] font-semibold text-slate-900 tracking-widest italic">
                 Official Class Schedule
             </div>
        </div>
    </div>
</div>

    <script src="/assets/js/actions.js"></script>
</body>
</html>
