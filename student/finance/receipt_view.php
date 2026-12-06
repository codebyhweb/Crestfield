<?php
/**
 * Student Portal — Payment receipt
 * Canonical path: /student/finance/receipt_view/{payment uuid}
 * Legacy (301):   /student/finance/receipt_view?uuid=...
 */
require_once '../../core/functions.php';
require_once '../../core/Database.php';

// Auth Guard
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['student_id'])) { header("Location: /student/auth/login"); exit(); }

$db = new Database();
$sid = (int) $_SESSION['student_id'];

// Accept the uuid from the path segment or the legacy query string
$segments = array_values(array_filter(explode('/', trim(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '', '/'))));
$last = end($segments);
$uuid = $_GET['uuid'] ?? '';
if ($uuid === '' && $last !== false && $last !== 'receipt_view' && $last !== 'receipt_view.php') {
    $uuid = urldecode($last);
}

if ($uuid === '') { header("Location: fees"); exit(); }

// Only the signed-in student's own payments are readable
$db->query("SELECT fp.*, CONCAT(s.first_name, ' ', s.last_name) as student_name, s.admission_no as admission_number, c.class_name, c.arm
            FROM fee_payments fp
            JOIN students s ON fp.student_id = s.id
            LEFT JOIN student_academic sa ON s.id = sa.student_id
            LEFT JOIN classes c ON sa.class_id = c.id
            WHERE fp.uuid = :uuid AND fp.student_id = :sid
            LIMIT 1");
$db->bind(':uuid', $uuid);
$db->bind(':sid', $sid);
$p = $db->single();

if (!$p) { header("Location: fees"); exit(); }

$paymentDate = $p->payment_date ?? $p->created_at ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Receipt | <?php echo htmlspecialchars(substr((string) $p->uuid, 0, 8)); ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Jost:wght@400;500;600;700&family=Marcellus&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        body { font-family: Jost, sans-serif; background: #f6f7f9; color: #0f172a; }
        .receipt-container { max-width: 760px; margin: 40px auto; background: #fff; padding: 48px; border: 1px solid #e8ebf0; border-radius: 15px; }
        .dotted-divider { border-top: 2px dashed #eef1f5; margin: 28px 0; }
        @media print {
            body { background: #fff; }
            .no-print { display: none !important; }
            .receipt-container { border: none; margin: 0; padding: 0; max-width: 100%; border-radius: 0; }
        }
    </style>
</head>
<body>

<div class="no-print" style="max-width:760px;margin:24px auto 0;padding:0 16px;display:flex;justify-content:space-between;align-items:center;">
    <a href="fees" style="display:inline-flex;align-items:center;gap:8px;font-size:12px;font-weight:600;color:#475569;text-decoration:none;">
        <i data-lucide="arrow-left" class="w-4 h-4"></i> Back to Fees
    </a>
    <button onclick="window.print()" style="display:inline-flex;align-items:center;gap:8px;background:var(--brand-blue);color:#fff;border:0;border-radius:15px;padding:12px 20px;font-size:12px;font-weight:600;cursor:pointer;">
        <i data-lucide="printer" class="w-4 h-4"></i> Print Receipt
    </button>
</div>

<div class="receipt-container" style="margin-top:24px;">
    <?php
    $schoolName = getSetting('school_name', 'Oviajul Godswisdom School Limited');
    $schoolAddress = getSetting('school_address', '');
    ?>
    <div style="text-align:center;margin-bottom:32px;">
        <h1 style="font-family:Marcellus,serif;font-size:22px;font-weight:700;color:var(--brand-blue);margin:0 0 6px;">
            <?php echo htmlspecialchars($schoolName); ?>
        </h1>
        <?php if ($schoolAddress): ?>
            <p style="font-size:11px;color:#94a3b8;margin:0;"><?php echo htmlspecialchars($schoolAddress); ?></p>
        <?php endif; ?>
        <p style="font-size:10px;letter-spacing:2px;text-transform:uppercase;color:#cbd5e1;margin:10px 0 0;">Official Payment Receipt</p>
    </div>

    <div class="dotted-divider"></div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;font-size:12px;">
        <div>
            <p style="font-size:9px;letter-spacing:1.5px;text-transform:uppercase;color:#94a3b8;margin:0 0 4px;">Student</p>
            <p style="font-weight:600;margin:0;color:#0f172a;"><?php echo htmlspecialchars($p->student_name ?? '—'); ?></p>
            <p style="color:#64748b;margin:2px 0 0;">Admission No: <?php echo htmlspecialchars($p->admission_number ?? '—'); ?></p>
            <p style="color:#64748b;margin:2px 0 0;">Class: <?php echo htmlspecialchars(trim(($p->class_name ?? '—') . ' ' . ($p->arm ?? ''))); ?></p>
        </div>
        <div style="text-align:right;">
            <p style="font-size:9px;letter-spacing:1.5px;text-transform:uppercase;color:#94a3b8;margin:0 0 4px;">Receipt</p>
            <p style="font-weight:600;margin:0;color:var(--brand-blue);font-family:monospace;"><?php echo htmlspecialchars($p->receipt_no ?? '—'); ?></p>
            <p style="color:#64748b;margin:2px 0 0;">Date: <?php echo $paymentDate ? date('M d, Y H:i', strtotime($paymentDate)) : '—'; ?></p>
            <p style="color:#64748b;margin:2px 0 0;">Method: <?php echo htmlspecialchars($p->payment_method ?? $p->method ?? '—'); ?></p>
        </div>
    </div>

    <div class="dotted-divider"></div>

    <table style="width:100%;border-collapse:collapse;font-size:12px;">
        <thead>
            <tr style="text-align:left;color:#94a3b8;font-size:9px;letter-spacing:1.5px;text-transform:uppercase;">
                <th style="padding-bottom:10px;font-weight:600;">Description</th>
                <th style="padding-bottom:10px;text-align:right;font-weight:600;">Amount</th>
            </tr>
        </thead>
        <tbody>
            <tr style="border-top:1px solid #f1f5f9;">
                <td style="padding:14px 0;color:#334155;">
                    <?php echo htmlspecialchars($p->description ?? $p->narration ?? 'School fees payment'); ?>
                </td>
                <td style="padding:14px 0;text-align:right;font-weight:600;color:#0f172a;">
                    ₦<?php echo number_format((float) ($p->amount ?? 0), 2); ?>
                </td>
            </tr>
        </tbody>
        <tfoot>
            <tr style="border-top:2px solid var(--brand-blue);">
                <td style="padding:18px 0;font-weight:700;color:var(--brand-blue);font-size:13px;">Total Paid</td>
                <td style="padding:18px 0;text-align:right;font-weight:700;color:var(--brand-blue);font-size:16px;">
                    ₦<?php echo number_format((float) ($p->amount ?? 0), 2); ?>
                </td>
            </tr>
        </tfoot>
    </table>

    <div class="dotted-divider"></div>

    <p style="font-size:10px;color:#94a3b8;line-height:1.7;margin:0;text-align:center;">
        This receipt is computer generated and validated against the school records.<br>
        Reference: <?php echo htmlspecialchars((string) $p->uuid); ?>
    </p>
</div>

<script>lucide.createIcons();</script>
</body>
</html>
