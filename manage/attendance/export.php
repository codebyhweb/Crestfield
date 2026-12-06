<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';

confirmAdminLogin();

$db = new Database();

// Filters
$class_id = $_GET['class_id'] ?? '';
$status = $_GET['status'] ?? '';
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-d');
$search = $_GET['search'] ?? '';
$format = $_GET['format'] ?? 'csv';

// Build Query
$query = "SELECT a.*, s.first_name, s.last_name, s.student_id as sid, c.class_name, c.arm 
          FROM attendance a
          JOIN students s ON a.student_id = s.id
          JOIN classes c ON a.class_id = c.id
          WHERE a.date BETWEEN :start AND :end";

$params = [
    ':start' => $start_date,
    ':end' => $end_date
];

if (!empty($class_id)) {
    $query .= " AND a.class_id = :cid";
    $params[':cid'] = $class_id;
}

if (!empty($status)) {
    $query .= " AND a.status = :status";
    $params[':status'] = $status;
}

if (!empty($search)) {
    $query .= " AND (s.first_name LIKE :search OR s.last_name LIKE :search OR s.student_id LIKE :search)";
    $params[':search'] = "%$search%";
}

$query .= " ORDER BY a.date DESC, c.class_name ASC, s.last_name ASC";

$db->query($query);
foreach($params as $k => $v) $db->bind($k, $v);
$data = $db->resultSet();

if ($format === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=Attendance_Export_' . date('Ymd') . '.csv');
    
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Date', 'Day', 'Student ID', 'First Name', 'Last Name', 'Class', 'Arm', 'Status', 'Category', 'Time In'], ',', '"', '');
    
    foreach ($data as $row) {
        fputcsv($output, [
            $row->date,
            date('l', strtotime((string) $row->date)),
            $row->sid,
            $row->first_name,
            $row->last_name,
            $row->class_name,
            $row->arm,
            $row->status,
            $row->reason_category,
            $row->time_in
        ], ',', '"', '');
    }
    fclose($output);
    exit();
}

if ($format === 'pdf') {
    // For PDF, we render a clean HTML view that auto-prints
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Attendance Audit Report - <?php echo date('Y-m-d'); ?></title>
        <script src="https://cdn.tailwindcss.com"></script>
        <script>
            tailwind.config = { theme: { extend: { fontFamily: { sans: ['Jost', 'sans-serif'], serif: ['Marcellus', 'serif'] } } } };
        </script>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Jost:wght@400;500;600;700&family=Marcellus&display=swap" rel="stylesheet">
        <style>
            body { font-family: Jost, sans-serif; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            @page { margin: 20mm; size: A4 landscape; }
            @media print {
                .no-print { display: none; }
                body { padding: 0; }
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

        /* Automatic protection: any input paired with an absolute left icon gets adequate breathing room */
        .relative:has(> [data-lucide].left-3) > input:not([class*="pl-"]),
        .relative:has(> [data-lucide].left-4) > input:not([class*="pl-"]),
        .relative:has(> svg.left-3) > input:not([class*="pl-"]),
        .relative:has(> svg.left-4) > input:not([class*="pl-"]),
        .relative:has(> .absolute.left-0) > input:not([class*="pl-"]),
        .relative:has(> .absolute.inset-y-0.left-0) > input:not([class*="pl-"]),
        .relative > [data-lucide].left-3 ~ input:not([class*="pl-"]),
        .relative > [data-lucide].left-4 ~ input:not([class*="pl-"]),
        .relative > svg.left-3 ~ input:not([class*="pl-"]),
        .relative > svg.left-4 ~ input:not([class*="pl-"]),
        .relative > .absolute.left-0 ~ input:not([class*="pl-"]),
        .relative > .absolute.inset-y-0.left-0 ~ input:not([class*="pl-"]),
        .relative > input:has(~ [data-lucide].left-3):not([class*="pl-"]),
        .relative > input:has(~ [data-lucide].left-4):not([class*="pl-"]),
        .relative > input:has(~ svg.left-3):not([class*="pl-"]),
        .relative > input:has(~ svg.left-4):not([class*="pl-"]) {
            padding-left: 2.85rem !important;
        }

        .relative:has(> [data-lucide].left-5) > input:not([class*="pl-"]),
        .relative:has(> svg.left-5) > input:not([class*="pl-"]),
        .relative > [data-lucide].left-5 ~ input:not([class*="pl-"]),
        .relative > svg.left-5 ~ input:not([class*="pl-"]),
        .relative > input:has(~ [data-lucide].left-5):not([class*="pl-"]),
        .relative > input:has(~ svg.left-5):not([class*="pl-"]) {
            padding-left: 3.25rem !important;
        }

        /* Ensure icons positioned inside inputs stay visible and allow clicking through to input */
        .relative > [data-lucide].absolute,
        .relative > svg.lucide.absolute,
        .relative > .absolute > [data-lucide],
        .relative > .absolute > svg.lucide {
            z-index: 10;
            pointer-events: none;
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
    <body class="bg-white p-6" onload="window.print()">
        <div class="max-w-6xl mx-auto">
            <!-- Report Header -->
            <div class="flex justify-between items-start border-b-2 border-slate-900 pb-8 mb-8">
                <div>
                    <h1 class="text-3xl font-semibold text-slate-900 tracking-tighter ">Attendance Report</h1>
                    <p class="text-xs font-medium text-slate-500 tracking-widest mt-1">Generated: <?php echo date('l, d F Y | h:i A'); ?></p>
                </div>
                <div class="text-right">
                    <h2 class="text-lg font-semibold text-slate-900 tracking-tight"><?php echo getSetting('school_name', SITE_NAME); ?></h2>
                    <p class="text-[10px] font-medium text-slate-400 tracking-widest mt-1">Academic Session: <?php echo activeSession(); ?></p>
                </div>
            </div>

            <!-- Audit Scope -->
            <div class="bg-slate-50 p-6 rounded-15 border border-slate-100 mb-8 flex items-center justify-between">
                <div>
                    <p class="text-[9px] font-semibold text-slate-400 tracking-widest mb-1">Audit scope</p>
                    <p class="text-xs font-medium text-slate-900"><?php echo date('M d, Y', strtotime($start_date)); ?> — <?php echo date('M d, Y', strtotime($end_date)); ?></p>
                </div>
                <div class="text-right">
                    <p class="text-[9px] font-semibold text-slate-400 tracking-widest mb-1">Total entries</p>
                    <p class="text-xs font-semibold text-primary "><?php echo count($data); ?> Personnel Logged</p>
                </div>
            </div>

            <!-- Data Registry -->
            <table class="w-full text-left text-[11px] border-collapse">
                <thead>
                    <tr class="bg-slate-900 text-white">
                        <th class="p-4 font-medium tracking-widest text-[9px] border border-slate-900">Date</th>
                        <th class="p-4 font-medium tracking-widest text-[9px] border border-slate-900">Student ID</th>
                        <th class="p-4 font-medium tracking-widest text-[9px] border border-slate-900">Full Name</th>
                        <th class="p-4 font-medium tracking-widest text-[9px] border border-slate-900">Class/Arm</th>
                        <th class="p-4 font-medium tracking-widest text-[9px] border border-slate-900 text-center">Status</th>
                            <th class="p-4 font-medium tracking-widest text-[9px] border border-slate-900">Category</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($data as $row): ?>
                        <tr class="border-b border-slate-100">
                            <td class="p-4 font-medium text-slate-900 border border-slate-50"><?php echo date('d M, Y', strtotime($row->date)); ?></td>
                            <td class="p-4 font-medium text-primary border border-slate-50"><?php echo $row->sid; ?></td>
                            <td class="p-4 font-semibold text-slate-900 border border-slate-50 tracking-tighter"><?php echo $row->first_name . ' ' . $row->last_name; ?></td>
                            <td class="p-4 font-medium text-slate-500 border border-slate-50"><?php echo $row->class_name . ' ' . $row->arm; ?></td>
                            <td class="p-4 border border-slate-50 text-center">
                                <span class="font-semibold tracking-widest text-[9px]"><?php echo $row->status; ?></span>
                            </td>
                            <td class="p-4 text-slate-500 italic border border-slate-50 text-[10px]"><?php echo htmlspecialchars($row->reason_category ?: '--'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <!-- Footer -->
            <div class="mt-12 pt-8 border-t border-slate-100 flex justify-between items-end">
                <div class="w-48 border-b border-slate-900 pb-2">
                    <p class="text-[9px] font-semibold text-slate-400 tracking-widest">Authorized Signature</p>
                </div>
                <p class="text-[9px] font-medium text-slate-300 tracking-widest">Page 1 of 1</p>
            </div>

            <div class="mt-8 no-print flex justify-center">
                <button onclick="window.history.back()" class="bg-slate-900 text-white px-8 h-[45px] rounded-15 font-semibold text-[10px] tracking-widest shadow-xl">Return to Portal</button>
            </div>
        </div>
        <script src="/assets/js/actions.js"></script>
</body>
    </html>
    <?php
    exit();
}
