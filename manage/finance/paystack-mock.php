<?php
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';

// This script would be called by the frontend or as a webhook
// Mocking the Paystack initialization and callback

function initiatePaystack(string $email, float $amount, string $reference) {
    // In a real app, you would call Paystack API here
    $url = "https://api.paystack.co/transaction/initialize";
    $fields = [
        'email' => $email,
        'amount' => $amount * 100, // Kobo
        'reference' => $reference,
        'callback_url' => SITE_URL . "manage/finance/paystack-callback.php"
    ];
    
    // Return mock redirect URL
    return "https://checkout.paystack.com/" . bin2hex(random_bytes(10));
}

function verifyPaystack($reference) {
    // In a real app, verify via Paystack API
    return true; 
}

// Example Hook for Payment Recording
if (isset($_GET['status']) && $_GET['status'] == 'success') {
    $ref = $_GET['reference'];
    if (verifyPaystack($ref)) {
        // Find ledger and record payment automatically
        // This logic would happen in paystack-callback.php
    }
}
?>
<div class="glass p-10 rounded-15 border border-indigo-500/20 text-center">
    <div class="mb-8">
        <img src="https://paystack.com/assets/img/v3/logo-blue.svg" class="h-8 mx-auto grayscale opacity-50">
    </div>
    <h3 class="text-xl font-semibold text-white mb-4">Online payment <span class="text-indigo-500">gateway</span></h3>
    <p class="text-slate-400 text-sm mb-8">Securely pay school fees using Card, Bank Transfer, or USSD via Paystack.</p>
    
    <button onclick="alert('Paystack Integration Ready: API Keys Required in config.php')" class="w-full bg-[#09a5db] text-white h-[45px] rounded-15 font-semibold tracking-widest hover:brightness-110 transition-all flex items-center justify-center">
        <i data-lucide="credit-card" class="w-5 h-5 mr-3"></i> Pay ₦<?php echo number_format($pay_amount ?? 0, 0); ?> now
    </button>
</div>
