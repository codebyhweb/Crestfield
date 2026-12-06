<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';

// Auth Guard
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if(!isset($_SESSION['parent_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$uuid = $_GET['uuid'] ?? null;
$pid = $_SESSION['parent_id'];

if(!$uuid) { header("Location: registry"); exit(); }

// 1. Fetch Verified Transaction Intelligence
$db->query("SELECT fp.*, CONCAT(s.first_name, ' ', s.last_name) as student_name, s.admission_no as admission_number, c.class_name 
            FROM fee_payments fp
            JOIN students s ON fp.student_id = s.id
            JOIN student_academic sa ON s.id = sa.student_id
            JOIN classes c ON sa.class_id = c.id
            JOIN parent_student ps ON s.id = ps.student_id
            WHERE fp.uuid = :uuid AND ps.parent_id = :pid");
$db->bind(':uuid', $uuid);
$db->bind(':pid', $pid);
$p = $db->single();

if(!$p) { header("Location: registry"); exit(); }

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt | <?php echo substr($p->uuid, 0, 8); ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: { fontFamily: { sans: ['Jost', 'sans-serif'], serif: ['Marcellus', 'serif'] } } } };
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Jost:wght@400;500;600;700&family=Marcellus&display=swap" rel="stylesheet">
    <style>
        body { font-family: Jost, sans-serif; background: #fff; color: #000; }
        .receipt-container { max-width: 800px; margin: 0 auto; padding: 40px; border: 1px solid #eee; }
        @media print {
            body { background: white; padding: 0; }
            .receipt-container { border: none; padding: 10px; width: 100%; max-width: 100%; }
            .no-print { display: none; }
        }
        .dotted-divider { border-top: 2px dashed #eee; margin: 30px 0; }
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
        .relative:has(> svg.left-3) > input,
        .relative:has(> svg.left-4) > input,
        .relative:has(> i.left-3) > input,
        .relative:has(> i.left-4) > input,
        .relative:has(> .absolute.left-3) > input,
        .relative:has(> .absolute.left-4) > input,
        .relative:has(> .absolute.left-0) > input,
        .relative:has(> .absolute.inset-y-0.left-0) > input,
        .relative > svg.left-3 ~ input,
        .relative > svg.left-4 ~ input,
        .relative > i.left-3 ~ input,
        .relative > i.left-4 ~ input,
        .relative > .absolute.left-3 ~ input,
        .relative > .absolute.left-4 ~ input,
        .relative > .absolute.left-0 ~ input,
        .relative > .absolute.inset-y-0.left-0 ~ input,
        .relative > input:has(~ svg.left-3),
        .relative > input:has(~ svg.left-4),
        .relative > input:has(~ i.left-3),
        .relative > input:has(~ i.left-4) {
            padding-left: 3.25rem !important; /* 52px */
        }
        .relative:has(> svg.left-5) > input,
        .relative:has(> i.left-5) > input,
        .relative:has(> .absolute.left-5) > input,
        .relative > svg.left-5 ~ input,
        .relative > i.left-5 ~ input,
        .relative > .absolute.left-5 ~ input,
        .relative > input:has(~ svg.left-5),
        .relative > input:has(~ i.left-5) {
            padding-left: 3.75rem !important; /* 60px */
        }

        /* Automatic protection for right-side icons */
        .relative:has(> svg.right-3) > input,
        .relative:has(> svg.right-4) > input,
        .relative:has(> i.right-3) > input,
        .relative:has(> i.right-4) > input,
        .relative:has(> .absolute.right-3) > input,
        .relative:has(> .absolute.right-4) > input,
        .relative > svg.right-3 ~ input,
        .relative > svg.right-4 ~ input,
        .relative > i.right-3 ~ input,
        .relative > i.right-4 ~ input,
        .relative > input:has(~ svg.right-3),
        .relative > input:has(~ svg.right-4),
        .relative > input:has(~ i.right-3),
        .relative > input:has(~ i.right-4) {
            padding-right: 3rem !important; /* 48px */
        }

        /* Ensure icons positioned inside inputs stay visible and allow clicking through to input */
        .relative > svg.lucide.absolute,
        .relative > i.absolute,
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
<body class="bg-slate-50 py-5">

    <!-- TOP ACTIONS -->
    <div class="max-w-[800px] mx-auto mb-6 flex justify-between items-center no-print px-4">
         <a href="<?php echo parentChildUrl($db, (int) $p->student_id, 'fees'); ?>" class="text-xs font-semibold text-slate-500 hover:text-primary transition-colors flex items-center">
            <i class="fas fa-arrow-left w-4 h-4 mr-2"></i> Back to Fees
         </a>
         <button onclick="window.print()" class="bg-emerald-600 text-white px-8 h-[45px] rounded-xl font-semibold text-[11.5px] tracking-wide shadow-xl shadow-emerald-600/20 hover:scale-105 transition-all flex items-center">
            <i class="fas fa-print w-4 h-4 mr-3"></i> Print
         </button>
    </div>

    <!-- RECEIPT SHEET -->
    <div class="receipt-container bg-white shadow-sm relative overflow-hidden">
        
        <!-- HEADER -->
        <div class="flex justify-between items-start mb-6">
            <div>
                <div class="w-16 h-16 bg-rose-600 rounded-2xl flex items-center justify-center text-white mb-6">
                    <i class="fas fa-shield-halved w-8 h-8"></i>
                </div>
                <h1 class="text-2xl font-semibold tracking-tighter text-slate-900 leading-none">Hweb<span class="text-rose-600">School</span></h1>
                <p class="text-[11px] font-semibold text-slate-400 tracking-wide mt-1">Official Payment Receipt</p>
            </div>
            <div class="text-right">
                <h4 class="text-sm font-semibold text-rose-600 tracking-wide mb-1">Official Receipt</h4>
                <p class="text-[11.5px] font-medium text-slate-400">UUID: <?php echo strtoupper($p->uuid); ?></p>
                <p class="text-[11.5px] font-medium text-slate-700 mt-2">Date: <?php echo date('M d, Y • H:i', strtotime($p->payment_date)); ?></p>
            </div>
        </div>

        <!-- IDENTITY -->
        <div class="grid grid-cols-2 gap-5 mb-6 p-5 bg-slate-50 rounded-3xl border border-slate-100">
             <div>
                <p class="text-[11px] font-semibold text-slate-400 tracking-wide mb-1">Payer / Student</p>
                <h5 class="text-xs font-semibold text-slate-800"><?php echo $p->student_name; ?></h5>
             </div>
             <div class="text-right">
                <p class="text-[11px] font-semibold text-slate-400 tracking-wide mb-1">Admission Number</p>
                <h5 class="text-xs font-semibold text-slate-800"><?php echo $p->admission_number; ?></h5>
             </div>
        </div>

        <!-- TRANSACTION DETAILS -->
        <div class="mb-6">
             <div class="flex justify-between items-center py-4 border-b border-slate-100">
                  <span class="text-[11.5px] font-semibold text-slate-500 tracking-wide">Description</span>
                  <span class="text-[11.5px] font-semibold text-slate-500 tracking-wide">Amount (₦)</span>
             </div>
             <div class="flex justify-between items-center py-4">
                  <div>
                      <h5 class="text-sm font-semibold text-slate-900">School Fees Payment</h5>
                      <p class="text-[11.5px] font-medium text-slate-400 mt-1">Method: <?php echo $p->payment_method; ?></p>
                  </div>
                  <span class="text-xl font-semibold text-slate-900"><?php echo number_format($p->amount_paid, 2); ?></span>
             </div>
             
             <div class="dotted-divider"></div>

             <div class="flex justify-between items-center py-4">
                  <span class="text-[11.5px] font-semibold text-slate-700 tracking-wide underline decoration-2 decoration-emerald-500">Total Settlement Received</span>
                  <span class="text-3xl font-semibold text-emerald-600 tracking-tighter">₦<?php echo number_format($p->amount_paid, 2); ?></span>
             </div>
        </div>

        <!-- AUTHENTICATION -->
        <div class="flex justify-between items-end">
             <div class="space-y-4">
                  <div class="w-12 h-12 bg-emerald-500/10 text-emerald-600 rounded-xl flex items-center justify-center">
                       <i class="fas fa-circle-check w-6 h-6"></i>
                  </div>
                  <div>
                       <p class="text-[11px] font-semibold text-slate-900 tracking-wide leading-none">Statutorily Verified</p>
                       <p class="text-[11px] font-medium text-slate-400 tracking-wide mt-1"><?php echo htmlspecialchars(getSetting("school_name",SITE_NAME),ENT_QUOTES,"UTF-8"); ?> Finance Cloud</p>
                  </div>
             </div>
             <div class="text-right opacity-20">
                  <i class="fas fa-qrcode w-16 h-16 text-slate-900"></i>
             </div>
        </div>

    </div>
    <script src="/assets/js/actions.js"></script>
</body>
</html>
