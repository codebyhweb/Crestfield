<?php
/**
 * includes/signatories.php — the named people who sign school documents.
 *
 * Every value is stored in `system_settings` (Manage → Settings → Signatories)
 * so the names and signature images on report cards, print-outs and receipts
 * always match what the school last saved.
 *
 * Roles are fixed so the markup never has to guess:
 *   proprietor, principal, vice_principal, registrar
 */

if (!function_exists('signatory_roles')) {
    /**
     * @return array<string, array{label:string, title:string}>
     */
    function signatory_roles(): array
    {
        return [
            'proprietor'    => ['label' => 'Proprietor',    'title' => 'Founder & Proprietor'],
            'principal'     => ['label' => 'Principal',     'title' => 'Principal'],
            'vice_principal'=> ['label' => 'Vice Principal','title' => 'Vice Principal'],
            'registrar'     => ['label' => 'Registrar',     'title' => 'Registrar'],
        ];
    }
}

if (!function_exists('signatory_setting_key')) {
    function signatory_setting_key(string $role, string $field): string
    {
        $role = preg_replace('/[^a-z0-9_]/', '', strtolower($role));
        return $field === 'sig' ? $role . '_sig' : $role . '_name';
    }
}

if (!function_exists('signatory')) {
    /**
     * Resolve one signatory.
     *
     * @return array{role:string, label:string, title:string, name:string, sig_file:string, sig_url:string}
     */
    function signatory(string $role): array
    {
        $roles = signatory_roles();
        $role = strtolower($role);
        $meta = $roles[$role] ?? ['label' => ucwords(str_replace('_', ' ', $role)), 'title' => ''];

        $name = trim((string) getSetting(signatory_setting_key($role, 'name'), ''));
        $sig  = trim((string) getSetting(signatory_setting_key($role, 'sig'), ''));

        $sigUrl = '';
        if ($sig !== '') {
            $path = __DIR__ . '/../uploads/settings/' . $sig;
            if (is_file($path)) {
                $sigUrl = '/uploads/settings/' . rawurlencode($sig);
            }
        }

        return [
            'role'     => $role,
            'label'    => $meta['label'],
            'title'    => $meta['title'],
            'name'     => $name,
            'sig_file' => $sig,
            'sig_url'  => $sigUrl,
        ];
    }
}

if (!function_exists('school_signatories')) {
    /**
     * All configured signatories, keyed by role.
     *
     * @return array<string, array{role:string, label:string, title:string, name:string, sig_file:string, sig_url:string}>
     */
    function school_signatories(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $cache = [];
        foreach (array_keys(signatory_roles()) as $role) {
            $cache[$role] = signatory($role);
        }
        return $cache;
    }
}

if (!function_exists('signatory_label_with_name')) {
    /**
     * "Principal" or "Principal · Mrs. A. Bello" depending on whether a name
     * has been saved.
     */
    function signatory_label_with_name(string $role): string
    {
        $person = signatory($role);
        return $person['name'] !== '' ? $person['label'] . ' · ' . $person['name'] : $person['label'];
    }
}

if (!function_exists('signatory_signature_html')) {
    /**
     * Inline signature image, or nothing when none has been uploaded.
     *
     * @param string $role
     * @param string $class  Extra CSS classes for the <img>
     * @param string $style  Inline style for the <img>
     */
    function signatory_signature_html(string $role, string $class = 'h-10 object-contain', string $style = ''): string
    {
        $person = signatory($role);
        if ($person['sig_url'] === '') {
            return '';
        }
        return '<img src="' . htmlspecialchars($person['sig_url'], ENT_QUOTES, 'UTF-8') . '"'
            . ' alt="' . htmlspecialchars($person['label'] . ' signature', ENT_QUOTES, 'UTF-8') . '"'
            . ' class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '"'
            . ($style !== '' ? ' style="' . htmlspecialchars($style, ENT_QUOTES, 'UTF-8') . '"' : '')
            . '>';
    }
}
