<?php
/**
 * core/Uploads.php — Layer 9 & 10: safe file upload handling.
 *
 * Principles:
 *   - Never trust $_FILES['name'] or its extension.
 *   - Verify the real MIME from the file's bytes, not the client header.
 *   - Generate a random filename; never reuse the client's.
 *   - Store outside the document root where possible, or in a directory that
 *     cannot execute PHP (an .htaccess is dropped automatically).
 */

if (!defined('UPLOADS_LOADED')) {
    define('UPLOADS_LOADED', true);

    /** Allow-lists per purpose. */
    function sec_upload_rules(): array
    {
        return [
            'image' => [
                'ext'  => ['jpg', 'jpeg', 'png', 'gif', 'webp'],
                'mime' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
                'max'  => 5 * 1024 * 1024,
            ],
            'document' => [
                'ext'  => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv'],
                'mime' => [
                    'application/pdf',
                    'application/msword',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'application/vnd.ms-excel',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'application/vnd.ms-powerpoint',
                    'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                    'text/plain', 'text/csv', 'application/csv',
                ],
                'max'  => 20 * 1024 * 1024,
            ],
            'media' => [
                'ext'  => ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'doc', 'docx', 'mp4', 'mp3'],
                'mime' => [
                    'image/jpeg', 'image/png', 'image/webp',
                    'application/pdf',
                    'application/msword',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'video/mp4', 'audio/mpeg',
                ],
                'max'  => 50 * 1024 * 1024,
            ],
        ];
    }

    /**
     * Ensure a directory exists and cannot execute PHP.
     */
    function sec_secure_upload_dir(string $dir): bool
    {
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }
        $ht = rtrim($dir, '/\\') . '/.htaccess';
        if (!is_file($ht)) {
            $rules = "# Deny execution of scripts in this upload directory\n"
                   . "<FilesMatch \"\\.(php|phtml|php3|php4|php5|php7|phps|pht|phar|cgi|pl|py|sh|asp|aspx|jsp)$\">\n"
                   . "    Require all denied\n"
                   . "</FilesMatch>\n"
                   . "RemoveHandler .php .phtml .phar\n"
                   . "RemoveType .php .phtml .phar\n"
                   . "php_flag engine off\n"
                   . "Options -ExecCGI -Indexes\n";
            @file_put_contents($ht, $rules, LOCK_EX);
        }
        $idx = rtrim($dir, '/\\') . '/index.html';
        if (!is_file($idx)) {
            @file_put_contents($idx, '');
        }
        return true;
    }

    /**
     * Validates and stores an uploaded file.
     *
     * @param array  $file    One entry from $_FILES.
     * @param string $dir     Absolute destination directory.
     * @param string $purpose Key into SEC_UPLOAD_RULES.
     * @param string $prefix  Filename prefix (e.g. "NOTICE_").
     * @return array{ok:bool, filename?:string, path?:string, error?:string}
     */
    function sec_handle_upload(array $file, string $dir, string $purpose = 'document', string $prefix = 'FILE_'): array
    {
        $all   = sec_upload_rules();
        $rules = $all[$purpose] ?? $all['document'];

        if (!isset($file['error']) || is_array($file['error'])) {
            return ['ok' => false, 'error' => 'Malformed upload.'];
        }

        switch ($file['error']) {
            case UPLOAD_ERR_OK:         break;
            case UPLOAD_ERR_NO_FILE:    return ['ok' => false, 'error' => 'No file was uploaded.'];
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:  return ['ok' => false, 'error' => 'File is larger than the server allows.'];
            case UPLOAD_ERR_PARTIAL:    return ['ok' => false, 'error' => 'Upload was interrupted. Please retry.'];
            default:                    return ['ok' => false, 'error' => 'Upload failed (code ' . (int) $file['error'] . ').'];
        }

        if (!is_uploaded_file($file['tmp_name'])) {
            return ['ok' => false, 'error' => 'Invalid upload source.'];
        }

        // Size
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > $rules['max']) {
            $mb = round($rules['max'] / 1048576, 1);
            return ['ok' => false, 'error' => "File must be under {$mb} MB."];
        }

        // Extension (from the client name) is only used as a sanity check.
        $clientName = (string) ($file['name'] ?? '');
        $ext = strtolower(pathinfo($clientName, PATHINFO_EXTENSION));
        if ($ext === '' || !in_array($ext, $rules['ext'], true)) {
            return ['ok' => false, 'error' => 'That file type is not allowed. Allowed: ' . implode(', ', $rules['ext']) . '.'];
        }

        /*
         * Double extension / polyglot names.
         * `evil.php.png` passes the extension check above but a misconfigured
         * server can still execute the earlier `.php`. Reject any name that
         * carries a second, executable-looking extension anywhere before the
         * last dot.
         */
        $nameParts = array_map('strtolower', array_slice(explode('.', $clientName), 0, -1));
        $blockedParts = ['php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8', 'pht', 'cgi', 'pl', 'py', 'sh', 'asp', 'aspx', 'jsp', 'jspx', 'htaccess', 'htm', 'html', 'xhtml', 'js', 'mjs', 'svg', 'exe', 'bat', 'cmd', 'com', 'dll', 'so'];
        foreach ($nameParts as $part) {
            if (in_array($part, $blockedParts, true)) {
                return ['ok' => false, 'error' => 'That file name is not allowed. Please rename the file and try again.'];
            }
        }

        // Real MIME from the bytes.
        $mime = null;
        if (function_exists('finfo_open')) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            if ($fi) {
                $mime = finfo_file($fi, $file['tmp_name']) ?: null;
                finfo_close($fi);
            }
        }
        if ($mime === null && function_exists('mime_content_type')) {
            $mime = @mime_content_type($file['tmp_name']) ?: null;
        }

        $allowedMimes = $rules['mime'];
        // Browsers/OSes report CSV as several possible types.
        if ($mime !== null) {
            $mimeOk = in_array($mime, $allowedMimes, true);
            if (!$mimeOk && in_array($ext, ['csv', 'txt'], true)) {
                $mimeOk = str_starts_with($mime, 'text/');
            }
            if (!$mimeOk) {
                return ['ok' => false, 'error' => 'File content does not match its extension (detected: ' . $mime . ').'];
            }
        }

        // Block files that contain PHP tags even with an image extension.
        $head = (string) @file_get_contents($file['tmp_name'], false, null, 0, 4096);
        if (preg_match('/<\?(php|=)/i', $head)) {
            return ['ok' => false, 'error' => 'File rejected: it contains executable code.'];
        }

        if (!sec_secure_upload_dir($dir)) {
            return ['ok' => false, 'error' => 'Upload directory is not writable.'];
        }

        $prefix = preg_replace('/[^A-Za-z0-9_\-]/', '', $prefix) ?: 'FILE_';
        $filename = $prefix . bin2hex(random_bytes(12)) . '.' . $ext;
        $target   = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $filename;

        // Re-encode images so embedded payloads/metadata are stripped.
        if ($purpose === 'image' && in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) && function_exists('imagecreatefromstring')) {
            $data = @file_get_contents($file['tmp_name']);
            $img  = $data !== false ? @imagecreatefromstring($data) : false;
            if ($img !== false) {
                $saved = false;
                if (in_array($ext, ['jpg', 'jpeg'], true)) {
                    $saved = @imagejpeg($img, $target, 88);
                } elseif ($ext === 'png') {
                    $saved = @imagepng($img, $target, 7);
                } elseif ($ext === 'gif') {
                    $saved = @imagegif($img, $target);
                } elseif ($ext === 'webp' && function_exists('imagewebp')) {
                    $saved = @imagewebp($img, $target, 88);
                }
                imagedestroy($img);
                if ($saved) {
                    return ['ok' => true, 'filename' => $filename, 'path' => $target];
                }
            }
            // fall through to a plain move if re-encoding is unavailable
        }

        if (!@move_uploaded_file($file['tmp_name'], $target)) {
            return ['ok' => false, 'error' => 'Could not save the uploaded file.'];
        }
        @chmod($target, 0644);

        return ['ok' => true, 'filename' => $filename, 'path' => $target];
    }

    /**
     * Deletes an uploaded file, refusing anything outside $dir.
     */
    function sec_delete_upload(string $dir, string $filename): bool
    {
        $filename = basename($filename);
        if ($filename === '' || str_contains($filename, '..')) return false;
        $path = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $filename;
        $real = realpath($path);
        $base = realpath($dir);
        if ($real === false || $base === false || !str_starts_with($real, $base)) return false;
        return @unlink($real);
    }
}
