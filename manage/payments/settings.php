<?php
/**
 * Manage → Payments → Payment Settings
 *
 * Route: /manage/payments/settings
 *        (generic /manage/<module>/<action> fallback — no router edit needed)
 *
 * Paystack CREDENTIALS ARE NOT EDITABLE HERE. They live in `.env`
 * (PAYSTACK_PUBLIC_KEY / PAYSTACK_SECRET_KEY / PAYSTACK_MODE /
 * PAYSTACK_WEBHOOK_URL / PAYSTACK_WEBHOOK_SECRET) so a secret key is never
 * written into the database in plain text or echoed back into a form.
 * PAYSTACK_SECRET_KEY may be a full `sk_` key OR a restricted `rk_` key.
 * This screen only READS the resulting state and tells the operator exactly
 * which variable to fix.
 *
 * Prices, wallet switches and the school bank details are still stored in
 * `system_settings`.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Paystack.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();
$feedback = '';

/*
 * RESULT-ACCESS GOVERNANCE
 * ------------------------
 * "Result Check Enabled" decides whether learners PAY for results or see them
 * free. It is a revenue switch, so it is reserved for the Super Admin (developer
 * account / admin id 1) and the `results_access` permission module.
 *
 * A Super Admin also needs the `payments` screen itself, so the two checks are
 * combined: $isSuperAdmin for the switch, $canSave for the rest of the page.
 */
$currentRole  = (string) ($_SESSION['admin_role'] ?? '');
$isSuperAdmin = ($currentRole === 'super_admin') || ((int) ($_SESSION['admin_id'] ?? 0) === 1);

$portalPerms = function_exists('portalPermissions') ? portalPermissions('admin') : [];
$canSaveResultAccess = $isSuperAdmin || !empty($portalPerms['results_access']['can_edit']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_payments'])) {
    security_csrf_guard();

    $price     = (float) ($_POST['result_card_price'] ?? 1000);
    if ($price <= 0) { $price = 1000; }
    $walletOn  = isset($_POST['wallet_enabled']) ? '1' : '0';

    /*
     * The result-access switch is NOT taken from the submitted form for anyone
     * who is not allowed to change it. A hidden input mirrors the current value
     * so a non-super-admin saving the rest of the page cannot alter the paywall;
     * a crafted POST is ignored the same way.
     */
    if ($canSaveResultAccess) {
        $checkOn = isset($_POST['result_check_enabled']) ? '1' : '0';
    } else {
        $checkOn = (string) getSetting('result_check_enabled', '1') === '1' ? '1' : '0';
    }

    try {
        $upsert = $db->pdo()->prepare("INSERT INTO system_settings (setting_key, setting_value, display_title, setting_group)
                                       VALUES (?, ?, ?, 'Payments')
                                       ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        $upsert->execute(['result_card_price', (string) $price, 'Result Card Price']);
        $upsert->execute(['wallet_enabled', $walletOn, 'Wallet Enabled']);
        $upsert->execute(['result_check_enabled', $checkOn, 'Result Check Enabled']);

        // School bank details for fee transfers.
        $bankFields = ['school_bank_name', 'school_account_name', 'school_account_number', 'fee_payment_instructions'];
        foreach ($bankFields as $bk) {
            if (array_key_exists($bk, $_POST)) {
                $upsert->execute([$bk, trim((string) $_POST[$bk]), ucwords(str_replace('_', ' ', $bk))]);
            }
        }
        $upsert->execute(['fee_online_enabled', isset($_POST['fee_online_enabled']) ? '1' : '0', 'Fee Online Enabled']);
        $upsert->execute(['fee_transfer_enabled', isset($_POST['fee_transfer_enabled']) ? '1' : '0', 'Fee Transfer Enabled']);

        logActivity('admin', $_SESSION['admin_id'] ?? 0, 'Updated payment settings');
        setFlashAndReload('Payment settings saved.', 'success', '/manage/payments/settings');
    } catch (Throwable $e) {
        $feedback = 'Could not save settings: ' . $e->getMessage();
    }
}

$price        = (float) getSetting('result_card_price', '1000');
$walletOn     = (string) getSetting('wallet_enabled', '1') === '1';
$checkOn      = (string) getSetting('result_check_enabled', '1') === '1';

// Read-only Paystack state straight from `.env`.
$gateway = new PaystackGateway($db);
$payDiag = $gateway->diagnostics();
$ready   = (bool) $payDiag['ready'];

// Fee transfer / online switches and the school's bank details.
$feeOnlineOn    = (string) getSetting('fee_online_enabled', '1') === '1';
$feeTransferOn  = (string) getSetting('fee_transfer_enabled', '1') === '1';
$bankName       = (string) getSetting('school_bank_name', '');
$accountName    = (string) getSetting('school_account_name', '');
$accountNumber  = (string) getSetting('school_account_number', '');
$feeInstructions = (string) getSetting('fee_payment_instructions', '');

render_header('Payment Settings');
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
        <span class="block w-1 h-8 rounded-full shrink-0" style="background:#FDC801;"></span>
        <div>
            <h2 class="text-xl font-bold m-0 leading-none" style="color:var(--brand-blue); font-family:'Marcellus',serif;">Payment Settings</h2>
            <p class="m-0 mt-1 text-[#5a6678] text-sm">Paystack keys, result-card price and wallet switches.</p>
        </div>
    </div>
    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-[11px] font-bold border"
          style="color:<?php echo $ready ? '#006808' : '#b45309'; ?>; border-color:<?php echo $ready ? '#00680833' : '#b4530933'; ?>; background:<?php echo $ready ? '#00680814' : '#b4530914'; ?>;">
        <span class="w-1.5 h-1.5 rounded-full" style="background:<?php echo $ready ? '#006808' : '#b45309'; ?>;"></span>
        <?php echo $ready ? 'Paystack ready' : 'Paystack not active'; ?>
    </span>
</div>

<?php if ($feedback !== ''): ?>
    <div class="mb-5 px-4 py-3 rounded-xl text-[13px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">
        <?php echo htmlspecialchars($feedback, ENT_QUOTES, 'UTF-8'); ?>
    </div>
<?php endif; ?>

<form method="POST" class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
    <!-- Paystack keys -->
    <div class="lg:col-span-2 space-y-6">
        <div class="card m-0 p-6">
            <div class="flex flex-wrap items-start justify-between gap-3 mb-1">
                <h3 class="m-0">Paystack</h3>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-bold border"
                      style="color:<?php echo $ready ? '#006808' : '#b45309'; ?>; border-color:<?php echo $ready ? '#00680833' : '#b4530933'; ?>; background:<?php echo $ready ? '#00680814' : '#b4530914'; ?>;">
                    <?php echo $ready ? ($payDiag['test_mode'] ? 'Ready (test)' : 'Ready (live)') : 'Not configured'; ?>
                </span>
            </div>
            <p class="m-0 mb-5 text-[12.5px] text-[#5a6678]">
                These values are read from the server's <code class="font-mono text-[11.5px]">.env</code> file.
                They are not editable here and the secret key is never sent to a browser.
            </p>

            <div class="space-y-2.5">
                <?php
                $diagRows = [
                    ['PAYSTACK_PUBLIC_KEY', $payDiag['public_key_set'], $payDiag['public_problem']],
                    ['PAYSTACK_SECRET_KEY', $payDiag['secret_key_set'], $payDiag['secret_problem']],
                    ['PAYSTACK_MODE',       true, $payDiag['test_mode'] ? 'test' : 'live'],
                ];                foreach ($diagRows as [$envKey, $ok, $note]):
                    $isMode = $envKey === 'PAYSTACK_MODE';
                ?>
                    <div class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl border <?php echo $ok ? 'border-[#E6E8EC] bg-slate-50' : 'border-amber-200 bg-amber-50'; ?>">
                        <span class="font-mono text-[12px] text-[#3a4250]"><?php echo $envKey; ?></span>
                        <span class="inline-flex items-center gap-1.5 text-[11.5px] font-semibold" style="color:<?php echo $ok ? '#006808' : '#b45309'; ?>;">
                            <i class="fas <?php echo $ok ? 'fa-circle-check' : 'fa-triangle-exclamation'; ?> text-[10px]"></i>
                            <?php
                            if ($isMode) {
                                echo htmlspecialchars((string) $note, ENT_QUOTES, 'UTF-8');
                            } elseif ($ok) {
                                echo 'set';
                            } else {
                                echo htmlspecialchars((string) $note, ENT_QUOTES, 'UTF-8');
                            }
                            ?>
                        </span>
                    </div>
                <?php endforeach; ?>

                <div class="px-3.5 py-2.5 rounded-xl border border-[#E6E8EC] bg-slate-50">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-[12px] text-[#3a4250]">API key type</span>
                        <span class="inline-flex items-center gap-1.5 text-[11.5px] font-semibold" style="color:#006808;">
                            <i class="fas <?php echo $payDiag['secret_is_restricted'] ? 'fa-shield-halved' : 'fa-key'; ?> text-[10px]"></i>
                            <?php echo $payDiag['secret_is_restricted'] ? 'Restricted key (rk_)' : 'Full secret key (sk_)'; ?>
                        </span>
                    </div>
                    <?php if ($payDiag['secret_is_restricted']): ?>
                        <p class="m-0 mt-1.5 text-[11.5px] text-[#5a6678] leading-relaxed">
                            Restricted key in use. It only needs the <strong>Transactions</strong> scopes
                            <em>Initialize</em> and <em>Verify</em>. If webhook signatures are rejected, set
                            <code class="font-mono">PAYSTACK_WEBHOOK_SECRET</code> to the account secret key.
                        </p>
                    <?php else: ?>
                        <p class="m-0 mt-1.5 text-[11.5px] text-[#5a6678] leading-relaxed">
                            A full key works, but a restricted key (<code class="font-mono">rk_</code>) with only
                            Transactions → Initialize + Verify is safer. Paste it as
                            <code class="font-mono">PAYSTACK_SECRET_KEY</code>.
                        </p>
                    <?php endif; ?>
                </div>

                <div class="px-3.5 py-2.5 rounded-xl border <?php echo $payDiag['webhook_configured'] ? 'border-[#E6E8EC] bg-slate-50' : 'border-amber-200 bg-amber-50'; ?>">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-mono text-[12px] text-[#3a4250]">PAYSTACK_WEBHOOK_URL</span>
                        <span class="inline-flex items-center gap-1.5 text-[11.5px] font-semibold" style="color:<?php echo $payDiag['webhook_configured'] ? '#006808' : '#b45309'; ?>;">
                            <i class="fas <?php echo $payDiag['webhook_configured'] ? 'fa-circle-check' : 'fa-triangle-exclamation'; ?> text-[10px]"></i>
                            <?php echo $payDiag['webhook_configured'] ? 'set' : 'using the address below'; ?>
                        </span>
                    </div>
                    <p class="m-0 mt-1.5 text-[11.5px] text-[#5a6678]">
                        Add this in your Paystack dashboard (Settings &rarr; API Keys &amp; Webhooks):
                    </p>
                    <p class="m-0 mt-1 font-mono text-[11.5px] break-all" style="color:var(--brand-blue);">
                        <?php echo htmlspecialchars($payDiag['webhook_url'] !== '' ? $payDiag['webhook_url'] : '(set APP_URL first)', ENT_QUOTES, 'UTF-8'); ?>
                    </p>
                </div>
            </div>

            <?php if (!$ready): ?>
                <div class="mt-4 px-3.5 py-3 rounded-xl text-[12px] leading-relaxed bg-amber-50 text-amber-800 border border-amber-200">
                    Card payments are disabled until the values above are correct. Add the school's Paystack
                    keys to <code class="font-mono">.env</code> on the server, then reload this page.
                </div>
            <?php endif; ?>
        </div>

        <div class="card m-0 p-6">
            <div class="flex items-start justify-between gap-3 mb-4">
                <h3 class="m-0">Result-check card</h3>
                <?php if ($canSaveResultAccess): ?>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[10.5px] font-bold"
                          style="color:#7c2d12; background:#ffedd5;">
                        <i class="fas fa-user-shield"></i> Super Admin only
                    </span>
                <?php endif; ?>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wide text-slate-500 mb-1.5">Card price (&#8358;)</label>
                    <input type="number" step="50" min="0" name="result_card_price" value="<?php echo (float) $price; ?>"
                           class="w-full h-[44px] bg-[#f8fafc] border border-[#E6E8EC] rounded-xl px-3 text-[13px] font-mono outline-none focus:border-brand-blue focus:bg-white">
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wide text-slate-500 mb-1.5">Learners pay for results</label>
                    <?php if ($canSaveResultAccess): ?>
                        <label class="flex items-center gap-2.5 h-[44px] px-3 rounded-xl border border-[#E6E8EC] bg-slate-50 cursor-pointer">
                            <input type="checkbox" name="result_check_enabled" value="1" <?php echo $checkOn ? 'checked' : ''; ?> class="w-4 h-4 accent-[#006808]">
                            <span class="text-[12.5px] font-semibold text-[#3a4250]"><?php echo $checkOn ? 'Yes — a card is required' : 'No — results are free'; ?></span>
                        </label>
                    <?php else: ?>
                        <input type="hidden" name="result_check_enabled" value="<?php echo $checkOn ? '1' : '0'; ?>">
                        <div class="flex items-center gap-2.5 h-[44px] px-3 rounded-xl border border-dashed border-[#E6E8EC] bg-slate-100">
                            <i class="fas fa-lock text-[11px]" style="color:#9aa3b0;"></i>
                            <span class="text-[12px] font-semibold text-[#5a6678]">
                                <?php echo $checkOn ? 'Results are paid' : 'Results are free'; ?>
                                &mdash; Super Admin only
                            </span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <p class="m-0 mt-3 text-[11.5px] text-[#9aa3b0]">
                When <strong>on</strong>, every learner needs a result-check card for each term.
                When <strong>off</strong>, every learner sees results free — the card price is ignored.
                <?php if (!$canSaveResultAccess): ?>
                    Only a Super Admin can change this switch.
                <?php endif; ?>
            </p>
        </div>

        <div class="card m-0 p-6">
            <h3 class="m-0 mb-1">School bank account</h3>
            <p class="m-0 mb-5 text-[12.5px] text-[#5a6678]">Shown to parents and students on the fee payment page for bank transfers.</p>

            <div class="space-y-4">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wide text-slate-500 mb-1.5">Bank name</label>
                        <input type="text" name="school_bank_name" value="<?php echo htmlspecialchars($bankName, ENT_QUOTES, 'UTF-8'); ?>"
                               placeholder="e.g. Zenith Bank"
                               class="w-full h-[44px] bg-[#f8fafc] border border-[#E6E8EC] rounded-xl px-3 text-[13px] outline-none focus:border-brand-blue focus:bg-white">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wide text-slate-500 mb-1.5">Account number</label>
                        <input type="text" name="school_account_number" value="<?php echo htmlspecialchars($accountNumber, ENT_QUOTES, 'UTF-8'); ?>"
                               placeholder="10-digit NUBAN" maxlength="20"
                               class="w-full h-[44px] bg-[#f8fafc] border border-[#E6E8EC] rounded-xl px-3 text-[13px] font-mono outline-none focus:border-brand-blue focus:bg-white">
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wide text-slate-500 mb-1.5">Account name</label>
                    <input type="text" name="school_account_name" value="<?php echo htmlspecialchars($accountName, ENT_QUOTES, 'UTF-8'); ?>"
                           placeholder="e.g. Oviajul God's Wisdom School Ltd"
                           class="w-full h-[44px] bg-[#f8fafc] border border-[#E6E8EC] rounded-xl px-3 text-[13px] outline-none focus:border-brand-blue focus:bg-white">
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wide text-slate-500 mb-1.5">Payment instructions</label>
                    <textarea name="fee_payment_instructions" rows="3"
                              class="w-full bg-[#f8fafc] border border-[#E6E8EC] rounded-xl px-3 py-2.5 text-[13px] outline-none focus:border-brand-blue focus:bg-white"
                              placeholder="e.g. Use your child's admission number as the transfer narration."><?php echo htmlspecialchars($feeInstructions, ENT_QUOTES, 'UTF-8'); ?></textarea>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <label class="flex items-center gap-2.5 p-3 rounded-xl border border-[#E6E8EC] bg-slate-50 cursor-pointer">
                        <input type="checkbox" name="fee_online_enabled" value="1" <?php echo $feeOnlineOn ? 'checked' : ''; ?> class="w-4 h-4 accent-[#006808]">
                        <span class="text-[12.5px] font-semibold text-[#3a4250]">Allow online (Paystack) fee payment</span>
                    </label>
                    <label class="flex items-center gap-2.5 p-3 rounded-xl border border-[#E6E8EC] bg-slate-50 cursor-pointer">
                        <input type="checkbox" name="fee_transfer_enabled" value="1" <?php echo $feeTransferOn ? 'checked' : ''; ?> class="w-4 h-4 accent-[#006808]">
                        <span class="text-[12.5px] font-semibold text-[#3a4250]">Allow bank transfer + receipt upload</span>
                    </label>
                </div>
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit" name="save_payments"
                    class="inline-flex items-center gap-2 px-6 py-2.5 text-white rounded-xl text-xs font-bold transition-all shadow-sm" style="background:var(--brand-blue);">
                <i class="fas fa-save" style="color:#FDC801;"></i> Save settings
            </button>
        </div>
    </div>

    <!-- Wallet switches -->
    <div class="lg:col-span-1 space-y-6">
        <div class="card m-0 p-6">
            <h3 class="m-0 mb-3">Student wallet</h3>
            <label class="flex items-start gap-3 cursor-pointer">
                <input type="checkbox" name="wallet_enabled" value="1" <?php echo $walletOn ? 'checked' : ''; ?> class="mt-0.5 w-4 h-4 accent-[#006808]">
                <span>
                    <span class="block text-[13px] font-semibold text-[#3a4250]">Allow wallet deposits</span>
                    <span class="block text-[12px] text-[#5a6678] leading-relaxed">Learners can top up a wallet with Paystack and pay for cards.</span>
                </span>
            </label>
        </div>

        <div class="card m-0 p-6">
            <h3 class="m-0 mb-3">How it works</h3>
            <ol class="m-0 pl-4 text-[12.5px] text-[#5a6678] leading-relaxed space-y-1.5">
                <li>Learner tops up a wallet with Paystack, or pays for a card directly.</li>
                <li>A card unlocks one term's result sheet.</li>
                <li>Some levels can be set to view results free.</li>
            </ol>
        </div>
    </div>
</form>

<?php render_footer(); ?>
