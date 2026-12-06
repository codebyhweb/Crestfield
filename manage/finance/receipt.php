<?php 
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';

confirmAdminLogin();

$db = new Database();

// Canonical path: /manage/finance/receipt/{receipt no}
adminRouteCanonicalize('receipt.php', ['no']);
$receiptNo = adminRouteIdentifier('receipt.php', ['no']);
if ($receiptNo === '') {
    redirect('/manage/finance', 'Receipt number missing.');
}

// Fetch Payment Details
$db->query("SELECT p.*, CONCAT(s.first_name, ' ', s.last_name) as full_name, s.admission_no, c.class_name, c.arm, fs.term, fs.session, 
            sl.total_due, sl.balance as current_balance, sl.amount_paid as total_paid_so_far,
            a.full_name as cashier_name
            FROM fee_payments p 
            JOIN students s ON p.student_id = s.id 
            JOIN student_fees_ledger sl ON p.ledger_id = sl.id
            JOIN fee_structures fs ON sl.structure_id = fs.id
            JOIN classes c ON fs.class_id = c.id
            LEFT JOIN admins a ON p.collected_by = a.id
            WHERE p.receipt_no = :no");
$db->bind(':no', $receiptNo);
$pay = $db->single();

if (!$pay) {
    redirect('/manage/finance', 'Receipt not found.');
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt <?php echo $receiptNo; ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: { fontFamily: { sans: ['Jost', 'sans-serif'], serif: ['Marcellus', 'serif'] } } } };
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Jost:wght@400;500;600;700&family=Marcellus&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        body { font-family: Jost, sans-serif; background-color: #f8fafc; color: #1e293b; }
        @media print {
            body { background-color: white; }
            .no-print { display: none; }
            .print-container { padding: 0 !important; box-shadow: none !important; border: none !important; margin: 0 !important; }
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
<body class="p-4 sm:p-8">

    <div class="max-w-xl mx-auto space-y-8 print-container bg-white p-6 sm:p-12 rounded-15 shadow-2xl border border-slate-100 relative overflow-hidden">
        
        <!-- Decoration -->
        <div class="absolute top-0 right-0 w-32 h-32 bg-indigo-50 rounded-full -mr-16 -mt-16"></div>
        <div class="absolute bottom-0 left-0 w-24 h-24 bg-indigo-50 rounded-full -ml-12 -mb-12"></div>

        <!-- Header -->
        <div class="relative z-10 flex justify-between items-start border-b border-slate-100 pb-8">
            <div>
                <h1 class="text-2xl font-semibold text-indigo-600 tracking-tighter"><?php echo SITE_NAME; ?></h1>
                <p class="text-[10px] font-medium text-slate-400 tracking-widest mt-1">Official payment receipt</p>
                <div class="mt-6">
                    <div class="text-[9px] font-semibold text-slate-400 tracking-widest">Date</div>
                    <div class="text-sm font-medium "><?php echo date('d M, Y', strtotime($pay->payment_date ?: $pay->created_at ?: 'now')); ?></div>
                </div>
            </div>
            <div class="text-right">
                <div class="text-[10px] font-semibold text-slate-400 mb-1 tracking-widest">Receipt no.</div>
                <div class="text-lg font-semibold text-slate-900"><?php echo $pay->receipt_no; ?></div>
                <div class="mt-4">
                    <img src="https://api.qrserver.com/v1/create-qr-code/?size=100x100&data=<?php echo urlencode(SITE_URL . 'receipt/' . $pay->receipt_no); ?>" class="w-16 h-16 ml-auto rounded-lg border border-slate-100 p-1">
                </div>
            </div>
        </div>

        <!-- Student Info -->
        <div class="relative z-10 grid grid-cols-2 gap-8 bg-slate-50 p-6 rounded-15 border border-slate-100">
            <div>
                <div class="text-[9px] font-semibold text-slate-400 mb-1 tracking-widest">Student / Payer</div>
                <div class="font-medium text-slate-900"><?php echo $pay->full_name; ?></div>
                <div class="text-[10px] text-slate-500 font-medium"><?php echo $pay->admission_no; ?> • <?php echo $pay->class_name." ".$pay->arm; ?></div>
            </div>
            <div class="text-right">
                <div class="text-[9px] font-semibold text-slate-400 mb-1 tracking-widest">Academic session</div>
                <div class="font-medium text-slate-900"><?php echo $pay->session; ?></div>
                <div class="text-[10px] text-slate-500 font-medium"><?php echo $pay->term; ?></div>
            </div>
        </div>

        <!-- Transaction Table -->
        <div class="relative z-10 py-4">
            <div class="space-y-4">
                <div class="flex justify-between items-center py-4 border-b border-dashed border-slate-200">
                    <span class="text-sm font-medium text-slate-600 italic">Financial obligation</span>
                    <span class="text-sm font-semibold text-slate-800">₦<?php echo number_format($pay->total_due, 2); ?></span>
                </div>
                <div class="flex justify-between items-center py-6 bg-indigo-600 rounded-15 px-8 text-white shadow-lg shadow-indigo-600/20">
                    <span class="text-base font-semibold tracking-widest italic">Amount paid</span>
                    <span class="text-3xl font-semibold italic">₦<?php echo number_format((float) ($pay->amount ?? $pay->amount_paid ?? 0), 2); ?></span>
                </div>
                <div class="flex justify-between items-center py-4 border-b border-dashed border-slate-200">
                    <span class="text-sm font-medium text-slate-600 italic">Remaining balance</span>
                    <span class="text-sm font-semibold text-red-500">₦<?php echo number_format($pay->current_balance, 2); ?></span>
                </div>
            </div>
        </div>

        <!-- Meta -->
        <div class="relative z-10 grid grid-cols-2 gap-8 text-[10px]">
            <div>
                <div class="font-semibold text-slate-400 mb-1 tracking-widest">Payment method</div>
                <div class="font-medium text-slate-700"><?php echo $pay->payment_method; ?> <?php echo $pay->reference_no ? "($pay->reference_no)" : ""; ?></div>
            </div>
            <div class="text-right">
                <div class="font-semibold text-slate-400 mb-1 tracking-widest">Collected by</div>
                <div class="font-medium text-slate-700"><?php echo $pay->cashier_name ?? 'School system'; ?></div>
            </div>
        </div>

        <!-- Footer Seal -->
        <div class="relative z-10 pt-8 border-t border-slate-100 flex justify-between items-end">
            <div class="space-y-4">
                <img src="https://upload.wikimedia.org/wikipedia/commons/e/ea/Seal_of_Nigeria.svg" class="h-12 opacity-10">
                <p class="text-[8px] text-slate-400 max-w-[200px] leading-relaxed italic">This is a system-generated receipt. Authentic documents must carry the school's digital QR code stamp.</p>
            </div>
            <div class="text-right space-y-2">
                <div class="h-12 w-32 border-b border-slate-200 ml-auto"></div>
                <p class="text-[9px] font-semibold text-indigo-500 italic tracking-widest">Accountant's sign</p>
            </div>
        </div>

        <!-- Print Action -->
        <div class="no-print pt-8">
            <button onclick="window.print()" class="w-full bg-slate-900 text-white flex items-center justify-center p-4 rounded-15 font-semibold text-xs tracking-widest h-[45px]">
                <i data-lucide="printer" class="w-4 h-4 mr-3"></i> Print receipt
            </button>
            <a href="/manage/finance" class="block text-center mt-4 text-xs font-medium text-slate-400 hover:text-indigo-500 transition-colors">Back to Treasury</a>
        </div>

    </div>

    <script>lucide.createIcons();</script>
    <script src="/assets/js/actions.js"></script>
</body>
</html>
