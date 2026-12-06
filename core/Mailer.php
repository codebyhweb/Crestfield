<?php
/**
 * Minimal SMTP mailer — no Composer, no PHPMailer.
 *
 * The school's mail server is already configured in `.env`:
 *
 *   MAIL_HOST, MAIL_PORT, MAIL_ENCRYPTION (ssl|tls), MAIL_USERNAME,
 *   MAIL_PASSWORD, MAIL_FROM_ADDRESS, MAIL_FROM_NAME
 *
 * Only `openssl` + `mbstring` are required (both present).
 *
 * DESIGN NOTES
 * ------------
 * - Plain `mail()` is deliberately NOT used: on this host it is silently
 *   dropped, which is what made "no email ever arrives" so hard to diagnose.
 * - AUTH is negotiated (PLAIN, then LOGIN) so the same code works with cPanel,
 *   Google Workspace and Mailgun-style relays.
 * - Every step records the server's reply, so a failure tells you exactly
 *   which stage broke instead of returning a bare `false`.
 * - Bodies are quoted-printable and wrapped at 76 chars; headers are encoded
 *   with RFC 2047 so accented names survive.
 */

if (!class_exists('SmtpMailer')) {
    class SmtpMailer
    {
        private string $host;
        private int $port;
        private string $encryption;   // 'ssl' | 'tls' | ''
        private string $username;
        private string $password;
        private string $fromAddress;
        private string $fromName;

        /** @var resource|null */
        private $socket = null;

        /** Human-readable transcript of the SMTP conversation. */
        public array $transcript = [];

        public function __construct(array $config = [])
        {
            $this->host        = trim((string) ($config['host'] ?? env('MAIL_HOST', '')));
            $this->port        = (int) ($config['port'] ?? env('MAIL_PORT', 465));
            $this->encryption  = strtolower(trim((string) ($config['encryption'] ?? env('MAIL_ENCRYPTION', 'ssl'))));
            $this->username    = (string) ($config['username'] ?? env('MAIL_USERNAME', ''));
            $this->password    = (string) ($config['password'] ?? env('MAIL_PASSWORD', ''));
            $this->fromAddress = trim((string) ($config['from_address'] ?? env('MAIL_FROM_ADDRESS', $this->username)));
            $this->fromName    = trim((string) ($config['from_name'] ?? env('MAIL_FROM_NAME', 'School')));

            if ($this->port <= 0) {
                $this->port = $this->encryption === 'ssl' ? 465 : 587;
            }
        }

        /** True when host + sender are configured. */
        public function isConfigured(): bool
        {
            return $this->host !== '' && $this->fromAddress !== '';
        }

        /** Short, safe description of the connection for logs. */
        public function describe(): string
        {
            return sprintf('%s:%d (%s)', $this->host, $this->port, $this->encryption ?: 'plain');
        }

        /**
         * Send one message.
         *
         * @param string      $toEmail
         * @param string      $toName
         * @param string      $subject
         * @param string      $htmlBody
         * @param string      $textBody  Optional plain-text alternative.
         * @param string|null $replyTo   Optional reply-to address.
         * @return array{ok:bool, error:string}
         */
        public function send(
            string $toEmail,
            string $toName,
            string $subject,
            string $htmlBody,
            string $textBody = '',
            ?string $replyTo = null
        ): array {
            $this->transcript = [];

            if (!$this->isConfigured()) {
                return ['ok' => false, 'error' => 'SMTP is not configured (MAIL_HOST / MAIL_FROM_ADDRESS).'];
            }
            if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
                return ['ok' => false, 'error' => "Invalid recipient address: {$toEmail}"];
            }

            try {
                $this->connect();
                $this->handshake();
                $this->authenticate();

                $this->command('MAIL FROM:<' . $this->fromAddress . '>', [250]);
                $this->command('RCPT TO:<' . $toEmail . '>', [250, 251]);
                $this->command('DATA', [354]);

                $this->write($this->buildMessage($toEmail, $toName, $subject, $htmlBody, $textBody, $replyTo));
                $this->command('.', [250]);

                $this->command('QUIT', [221, 250]);
                $this->close();

                return ['ok' => true, 'error' => ''];
            } catch (Throwable $e) {
                $this->close();
                return ['ok' => false, 'error' => $e->getMessage()];
            }
        }

        /* ------------------------------------------------------------- */
        /* Connection                                                     */
        /* ------------------------------------------------------------- */

        private function connect(): void
        {
            $context = stream_context_create([
                'ssl' => [
                    'verify_peer'       => true,
                    'verify_peer_name'  => true,
                    'allow_self_signed' => false,
                ],
            ]);

            $target = ($this->encryption === 'ssl')
                ? 'ssl://' . $this->host . ':' . $this->port
                : 'tcp://' . $this->host . ':' . $this->port;

            $errno  = 0;
            $errstr = '';
            $socket = @stream_socket_client(
                $target,
                $errno,
                $errstr,
                20,
                STREAM_CLIENT_CONNECT,
                $context
            );

            if (!is_resource($socket)) {
                throw new RuntimeException(
                    "Could not connect to " . $this->describe() . " — {$errstr} ({$errno})."
                );
            }

            stream_set_timeout($socket, 20);
            $this->socket = $socket;

            $this->expect([220]);
        }

        private function handshake(): void
        {
            $hostname = $_SERVER['SERVER_NAME'] ?? 'localhost';
            $this->command('EHLO ' . $hostname, [250]);

            /* STARTTLS upgrade for port 587 / MAIL_ENCRYPTION=tls. */
            if ($this->encryption === 'tls') {
                $this->command('STARTTLS', [220]);
                $ok = @stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                if ($ok !== true) {
                    throw new RuntimeException('STARTTLS negotiation failed.');
                }
                $this->command('EHLO ' . $hostname, [250]);
            }
        }

        private function authenticate(): void
        {
            if ($this->username === '') {
                return; // Open relay; nothing to negotiate.
            }

            /* AUTH PLAIN -------------------------------------------------- */
            $this->command('AUTH PLAIN ' . base64_encode("\0" . $this->username . "\0" . $this->password), [235, 504, 500, 502]);
            if ($this->lastCode === 235) {
                return;
            }

            /* AUTH LOGIN -------------------------------------------------- */
            $this->command('AUTH LOGIN', [334]);
            $this->command(base64_encode($this->username), [334]);
            $this->command(base64_encode($this->password), [235]);
        }

        /* ------------------------------------------------------------- */
        /* SMTP primitives                                                */
        /* ------------------------------------------------------------- */

        private int $lastCode = 0;

        private function command(string $line, array $expect): string
        {
            $this->write($line);
            return $this->expect($expect);
        }

        private function write(string $data): void
        {
            if (!is_resource($this->socket)) {
                throw new RuntimeException('SMTP socket is closed.');
            }
            $this->transcript[] = '>> ' . (str_starts_with($data, 'AUTH') || preg_match('~^[A-Za-z0-9+/=]{8,}$~', $data) ? '[redacted]' : $this->shorten($data));
            if (@fwrite($this->socket, $data . "\r\n") === false) {
                throw new RuntimeException('Could not write to the SMTP socket.');
            }
        }

        private function expect(array $codes): string
        {
            $response = '';
            while (($line = fgets($this->socket, 515)) !== false) {
                $response .= $line;
                /* Continuation lines look like "250-..." — keep reading. */
                if (strlen($line) >= 4 && $line[3] === ' ') {
                    break;
                }
            }

            if ($response === '') {
                throw new RuntimeException('The SMTP server closed the connection unexpectedly.');
            }

            $code = (int) substr($response, 0, 3);
            $this->lastCode = $code;
            $this->transcript[] = '<< ' . trim($response);

            if (!in_array($code, $codes, true)) {
                throw new RuntimeException(
                    "SMTP error {$code}: " . trim(substr($response, 4)) . ' (expected ' . implode('/', $codes) . ')'
                );
            }

            return $response;
        }

        private function close(): void
        {
            if (is_resource($this->socket)) {
                @fclose($this->socket);
            }
            $this->socket = null;
        }

        private function shorten(string $s): string
        {
            $s = preg_replace('/\r|\n/', ' ', $s);
            return mb_strlen($s) > 120 ? mb_substr($s, 0, 117) . '...' : $s;
        }

        /* ------------------------------------------------------------- */
        /* Message assembly                                               */
        /* ------------------------------------------------------------- */

        /** RFC 2047 encode a header value (names with accents etc.). */
        private function encodeHeader(string $value): string
        {
            if (preg_match('/^[\x20-\x7E]*$/', $value)) {
                return $value;
            }
            return '=?UTF-8?B?' . base64_encode($value) . '?=';
        }

        private function buildMessage(
            string $toEmail,
            string $toName,
            string $subject,
            string $htmlBody,
            string $textBody,
            ?string $replyTo
        ): string {
            $boundary = 'ogw_' . bin2hex(random_bytes(12));
            $domain   = substr(strrchr($this->fromAddress, '@') ?: '@localhost', 1);

            if ($textBody === '') {
                $textBody = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $htmlBody)));
            }

            $headers = [];
            $headers[] = 'Date: ' . date('r');
            $headers[] = 'From: ' . $this->encodeHeader($this->fromName) . ' <' . $this->fromAddress . '>';
            $headers[] = 'To: ' . ($toName !== '' ? $this->encodeHeader($toName) . ' ' : '') . '<' . $toEmail . '>';
            $headers[] = 'Subject: ' . $this->encodeHeader($subject);
            if ($replyTo) {
                $headers[] = 'Reply-To: <' . $replyTo . '>';
            }
            $headers[] = 'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>';
            $headers[] = 'MIME-Version: 1.0';
            $headers[] = 'X-Mailer: OGWNPS Portal';
            $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';

            $body  = implode("\r\n", $headers) . "\r\n\r\n";
            $body .= "--{$boundary}\r\n";
            $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
            $body .= "Content-Transfer-Encoding: quoted-printable\r\n\r\n";
            $body .= quoted_printable_encode($textBody) . "\r\n\r\n";
            $body .= "--{$boundary}\r\n";
            $body .= "Content-Type: text/html; charset=UTF-8\r\n";
            $body .= "Content-Transfer-Encoding: quoted-printable\r\n\r\n";
            $body .= quoted_printable_encode($htmlBody) . "\r\n\r\n";
            $body .= "--{$boundary}--\r\n";

            return $body;
        }
    }
}
