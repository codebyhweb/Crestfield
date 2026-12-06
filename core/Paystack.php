<?php
/**
 * core/Paystack.php — dependency-free Paystack client.
 *
 * No Composer, no SDK. Uses cURL (present on this host).
 *
 * CREDENTIALS COME FROM `.env` ONLY (never the database, never a page):
 *   PAYSTACK_PUBLIC_KEY=pk_test_...
 *   PAYSTACK_SECRET_KEY=sk_test_...        (full secret key)  OR
 *   PAYSTACK_SECRET_KEY=rk_test_...        (RESTRICTED key — recommended)
 *   PAYSTACK_MODE=test|live
 *   PAYSTACK_WEBHOOK_URL=https://school.example/paystack/webhook
 *   PAYSTACK_WEBHOOK_SECRET=...            (optional; HMAC key only)
 *
 * RESTRICTED KEYS (`rk_`): the recommended setup. Create a Restricted Key in
 * the Paystack dashboard granting only the scopes this app uses —
 *   Transactions: Initialize, Verify
 * and set PAYSTACK_SECRET_KEY to that rk_ value. Both sk_ and rk_ authenticate
 * the same way (Authorization: Bearer). Paystack signs webhook payloads with
 * the ACCOUNT secret, so if webhook verification fails with a restricted key,
 * put the account secret in PAYSTACK_WEBHOOK_SECRET (used for HMAC only).
 *
 * Why env-only: a secret key typed into a Manage screen is stored in the DB in
 * plain text and is visible to anyone who can read the database or a backup.
 * `.env` is deploy-managed, blocked from web access, and never echoed back into
 * a form. The admin screen now only READS the state (configured / not, test or
 * live) and tells the operator which variable is missing.
 *
 * NEVER expose the secret key to a page. Only `publicKey()` may reach the
 * browser (it is safe by design).
 */

require_once __DIR__ . '/Database.php';

if (!class_exists('PaystackGateway')) {
    class PaystackGateway
    {
        private const BASE = 'https://api.paystack.co';

        private string $publicKey = '';
        private string $secretKey = '';
        private string $webhookSecret = '';
        private bool   $testMode  = true;
        private bool   $enabled   = false;
        private string $publicKeyProblem = '';
        private string $secretKeyProblem = '';

        /** Last error from a failed call, for logging/debug. */
        public string $lastError = '';

        /** Unmolested decoded response of the last call (array or null). */
        public $lastResponse = null;

        /**
         * Values that look like a key but are obviously not one. A placeholder
         * accepted as real is worse than a missing key: the app reports "ready"
         * and the first checkout fails with Paystack's "Invalid key".
         */
        private const PLACEHOLDER_HINTS = ['dummy', 'your_', 'yourkey', 'xxxx', 'changeme', 'replace_me', 'example'];

        public function __construct(?Database $db = null)
        {
            // `$db` is accepted for backwards compatibility with the call sites
            // that already pass one; nothing is read from it any more.
            $this->publicKey = trim((string) (env('PAYSTACK_PUBLIC_KEY', '') ?? ''));
            $this->secretKey = trim((string) (env('PAYSTACK_SECRET_KEY', '') ?? ''));

            $isLive = strtolower(trim((string) (env('PAYSTACK_MODE', 'test') ?? 'test'))) === 'live';
            $this->testMode = !$isLive;

            $this->enabled = (string) env('PAYSTACK_ENABLED', '1') !== '0';

            $this->publicKeyProblem = $this->keyProblem($this->publicKey, ['pk_'], 'PAYSTACK_PUBLIC_KEY');
            /*
             * The server-side key may be EITHER a full secret key (sk_) OR a
             * RESTRICTED key (rk_). Restricted keys are the recommended option:
             * give the key only the scopes this app needs (Transactions →
             * Initialize + Verify) and keep full account access out of the
             * server. Both prefixes authenticate identically via the
             * `Authorization: Bearer ...` header.
             */
            $this->secretKeyProblem = $this->keyProblem($this->secretKey, ['sk_', 'rk_'], 'PAYSTACK_SECRET_KEY');

            // A gateway with a missing/placeholder secret can never verify a payment.
            if ($this->secretKeyProblem !== '') {
                $this->enabled = false;
            }

            // A test key while PAYSTACK_MODE=live (or vice versa) fails on the
            // first charge. Catch it here so the operator sees the real cause.
            // Works for both sk_test_/sk_live_ and rk_test_/rk_live_ keys.
            if ($this->secretKey !== '' && $this->secretKeyProblem === '') {
                $keyIsTest = (bool) preg_match('/^(?:sk|rk)_test_/i', $this->secretKey);
                if ($keyIsTest !== $this->testMode) {
                    $this->secretKeyProblem = $keyIsTest
                        ? 'PAYSTACK_SECRET_KEY is a TEST key but PAYSTACK_MODE=live.'
                        : 'PAYSTACK_SECRET_KEY is a LIVE key but PAYSTACK_MODE=test.';
                    $this->enabled = false;
                }
            }

            /*
             * Webhook signature verification may need the account's FULL secret
             * key even when the API calls use a restricted key (Paystack signs
             * webhook payloads with the account secret). PAYSTACK_WEBHOOK_SECRET
             * lets the operator supply that for HMAC only; it defaults to
             * PAYSTACK_SECRET_KEY so nothing changes for a full-key install.
             */
            $this->webhookSecret = trim((string) (env('PAYSTACK_WEBHOOK_SECRET', '') ?? ''));
            if ($this->webhookSecret === '') { $this->webhookSecret = $this->secretKey; }
        }

        /**
         * Human-readable reason a key is unusable ('' when it looks valid).
         *
         * @param string[] $prefixes accepted key prefixes (e.g. ['sk_','rk_'])
         */
        private function keyProblem(string $key, array $prefixes, string $label = ''): string
        {
            if ($key === '') {
                return 'not set in .env';
            }
            if (strlen($key) < 20) {
                return 'looks too short to be a Paystack key';
            }
            foreach (self::PLACEHOLDER_HINTS as $hint) {
                if (stripos($key, $hint) !== false) {
                    return 'still a placeholder value';
                }
            }
            foreach ($prefixes as $prefix) {
                if (str_starts_with($key, $prefix)) { return ''; }
            }
            $quoted = implode('" or "', $prefixes);
            return 'should start with "' . $quoted . '"';
        }

        /** Browser-safe key. Empty string when not configured. */
        public function publicKey(): string
        {
            return $this->publicKeyProblem === '' ? $this->publicKey : '';
        }

        public function isEnabled(): bool
        {
            return $this->enabled;
        }

        public function isTestMode(): bool
        {
            return $this->testMode;
        }

        public function isReady(): bool
        {
            return $this->enabled
                && $this->secretKeyProblem === ''
                && $this->publicKeyProblem === '';
        }

        /**
         * Configuration diagnostics for the admin screen.
         *
         * @return array{ready:bool, enabled:bool, test_mode:bool, public_key_set:bool,
         *               secret_key_set:bool, public_problem:string, secret_problem:string,
         *               webhook_url:string, webhook_configured:bool}
         */
        public function diagnostics(): array
        {
            $webhook = self::webhookUrl();
            return [
                'ready'               => $this->isReady(),
                'enabled'             => $this->enabled,
                'test_mode'           => $this->testMode,
                'public_key_set'      => $this->publicKeyProblem === '',
                'secret_key_set'      => $this->secretKeyProblem === '',
                'public_problem'      => $this->publicKeyProblem,
                'secret_problem'      => $this->secretKeyProblem,
                'secret_is_restricted' => (bool) preg_match('/^rk_/i', $this->secretKey),
                'webhook_url'         => $webhook,
                'webhook_configured'  => (string) env('PAYSTACK_WEBHOOK_URL', '') !== '',
            ];
        }

        /**
         * The public URL Paystack should call for `charge.success`.
         *
         * `PAYSTACK_WEBHOOK_URL` wins when set (the canonical, deploy-managed
         * value). Otherwise it is derived from the request/base URL so a
         * correctly-hosted install still reports something usable instead of a
         * hard-coded domain.
         */
        public static function webhookUrl(): string
        {
            $configured = trim((string) (env('PAYSTACK_WEBHOOK_URL', '') ?? ''));
            if ($configured !== '') {
                return $configured;
            }
            $base = self::baseUrl();
            return $base !== '' ? $base . '/paystack/webhook' : '';
        }

        /**
         * Absolute origin for callback/webhook URLs.
         *
         * APP_URL is the deploy-managed value, so it wins; the current request
         * host is only a fallback for installs that never set APP_URL.
         */
        public static function baseUrl(): string
        {
            $appUrl = rtrim(trim((string) (env('APP_URL', '') ?? '')), '/');
            if ($appUrl !== '') {
                if (!preg_match('~^https?://~i', $appUrl)) {
                    $appUrl = 'https://' . $appUrl;
                }
                return $appUrl;
            }

            $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
            if ($host === '') {
                return '';
            }
            $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['SERVER_PORT'] ?? '') == 443)
                || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
            return ($https ? 'https' : 'http') . '://' . $host;
        }

        /**
         * Initialise a hosted checkout.
         *
         * @return array{ok:bool, url?:string, reference?:string, access_code?:string, error?:string}
         */
        public function initialize(string $email, float $amountMajor, string $reference, string $callbackUrl, array $metadata = []): array
        {
            if (!$this->isReady()) {
                return ['ok' => false, 'error' => 'Paystack is not configured.'];
            }

            // Paystack works in the smallest currency unit (kobo for NGN).
            $amountMinor = (int) round($amountMajor * 100);

            $payload = [
                'email'        => $email,
                'amount'       => $amountMinor,
                'reference'    => $reference,
                'callback_url' => $callbackUrl,
                'metadata'     => $metadata,
            ];

            $res = $this->request('POST', '/transaction/initialize', $payload);
            if (!$res['ok']) {
                return ['ok' => false, 'error' => $res['error']];
            }

            $data = $res['data']['data'] ?? [];
            $url  = (string) ($data['authorization_url'] ?? '');
            if ($url === '') {
                return ['ok' => false, 'error' => 'Paystack did not return a checkout URL.'];
            }

            return [
                'ok'          => true,
                'url'         => $url,
                'reference'   => (string) ($data['reference'] ?? $reference),
                'access_code' => (string) ($data['access_code'] ?? ''),
            ];
        }

        /**
         * Verify a transaction by reference (server-side, authoritative).
         *
         * @return array{ok:bool, status?:string, amount?:float, reference?:string, metadata?:array, raw?:array, error?:string}
         */
        public function verify(string $reference): array
        {
            if (!$this->isReady()) {
                return ['ok' => false, 'error' => 'Paystack is not configured.'];
            }

            $res = $this->request('GET', '/transaction/verify/' . rawurlencode($reference));
            if (!$res['ok']) {
                return ['ok' => false, 'error' => $res['error']];
            }

            $data = $res['data']['data'] ?? [];
            if (empty($data)) {
                return ['ok' => false, 'error' => 'Paystack returned an empty verification payload.'];
            }

            return [
                'ok'        => true,
                'status'    => strtolower((string) ($data['status'] ?? '')),
                'amount'    => ((int) ($data['amount'] ?? 0)) / 100,
                'currency'  => (string) ($data['currency'] ?? 'NGN'),
                'reference' => (string) ($data['reference'] ?? $reference),
                'metadata'  => is_array($data['metadata'] ?? null) ? $data['metadata'] : [],
                'raw'       => $data,
            ];
        }

        /**
         * Validate the `x-paystack-signature` header against the raw body.
         * HMAC SHA-512 of the body, keyed with the webhook secret.
         *
         * The webhook secret defaults to PAYSTACK_SECRET_KEY but can be set
         * separately (PAYSTACK_WEBHOOK_SECRET) when the API key is a restricted
         * `rk_` key — Paystack signs webhook payloads with the account secret.
         */
        public function signatureIsValid(string $rawBody, string $signature): bool
        {
            if ($this->webhookSecret === '' || $signature === '') { return false; }
            return hash_equals(hash_hmac('sha512', $rawBody, $this->webhookSecret), strtolower($signature));
        }

        /**
         * @return array{ok:bool, code?:int, data?:array, error?:string}
         */
        private function request(string $method, string $path, ?array $body = null): array
        {
            if (!function_exists('curl_init')) {
                return ['ok' => false, 'error' => 'cURL is not available on this server.'];
            }
            if ($this->secretKeyProblem !== '') {
                // Never send a placeholder/missing key to Paystack: the round
                // trip only ever returns a useless "Invalid key".
                $this->lastError = 'Paystack is not configured: PAYSTACK_SECRET_KEY ' . $this->secretKeyProblem . '.';
                return ['ok' => false, 'error' => $this->lastError];
            }

            $ch = curl_init(self::BASE . $path);
            $headers = [
                'Authorization: Bearer ' . $this->secretKey,
                'Content-Type: application/json',
                'Cache-Control: no-cache',
            ];
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST  => $method,
                CURLOPT_HTTPHEADER     => $headers,
                // Fail FAST. A hung outbound connection used to leave the
                // checkout "Processing..." spinner on screen for a long time
                // with no feedback. 8s to connect / 20s total turns a network
                // problem into a prompt, actionable error instead.
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT        => 20,
                CURLOPT_NOSIGNAL       => true,
                CURLOPT_TCP_KEEPALIVE  => 1,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
            }

            $raw  = curl_exec($ch);
            $err  = curl_error($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($raw === false) {
                $this->lastError = 'cURL error: ' . $err;
                return ['ok' => false, 'error' => $this->lastError];
            }

            $decoded = json_decode((string) $raw, true);
            $this->lastResponse = $decoded;

            if (!is_array($decoded)) {
                $this->lastError = 'Paystack returned an unreadable response (HTTP ' . $code . ').';
                return ['ok' => false, 'code' => $code, 'error' => $this->lastError];
            }

            if (($decoded['status'] ?? false) !== true) {
                $this->lastError = (string) ($decoded['message'] ?? 'Paystack rejected the request.');
                return ['ok' => false, 'code' => $code, 'data' => $decoded, 'error' => $this->lastError];
            }

            return ['ok' => true, 'code' => $code, 'data' => $decoded];
        }
    }
}
