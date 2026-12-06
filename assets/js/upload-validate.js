/**
 * assets/js/upload-validate.js — live file-upload feedback in the browser.
 *
 * WHY
 * ---
 * Every upload control used to accept any file silently; the learner/admin
 * only discovered the problem *after* the form posted (a flash error, or
 * nothing at all). This validates the choice the moment it is made and shows
 * a clear PASS / FAIL panel with a fix-it hint.
 *
 * The rules here MIRROR core/Uploads.php → sec_upload_rules() so the browser
 * agrees with the server. The server remains authoritative: this is a
 * convenience layer, never a security boundary.
 *
 * USAGE
 * -----
 * Any <input type="file"> is picked up automatically. The purpose is inferred
 * from `accept`, or set explicitly:
 *
 *   <input type="file" name="passport" data-upload="image">
 *   <input type="file" name="attachment" data-upload="document">
 *   <input type="file" name="content_file" data-upload="media">
 *
 * Optional overrides:
 *   data-upload-max="2"        max size in MB (must not exceed the purpose max)
 *   data-upload-label="Photo"  name used in the message
 *
 * The panel is inserted after the input's closest wrapper, so it works with
 * the hidden/"click the avatar" pattern used by the passport controls.
 */
(function () {
    'use strict';

    /* ---- Rules: keep in sync with core/Uploads.php:sec_upload_rules() ---- */
    var RULES = {
        image: {
            ext: ['jpg', 'jpeg', 'png', 'gif', 'webp'],
            max: 5 * 1024 * 1024,
            label: 'an image (JPG, PNG, GIF or WEBP)'
        },
        document: {
            ext: ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv'],
            max: 20 * 1024 * 1024,
            label: 'a document (PDF, Word, Excel, PowerPoint, TXT or CSV)'
        },
        media: {
            ext: ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'doc', 'docx', 'mp4', 'mp3'],
            max: 50 * 1024 * 1024,
            label: 'a file (image, PDF, Word, MP4 or MP3)'
        },
        /**
         * "Here is my work" uploads (assignment submissions, staff vault).
         * The UI says "PDF or image", so BOTH must be accepted — a document-only
         * rule rejected perfectly valid screenshots. Capped by data-upload-max.
         */
        coursework: {
            ext: ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'txt', 'csv'],
            max: 20 * 1024 * 1024,
            label: 'a PDF, Word document or image (JPG, PNG, WEBP)'
        }
    };

    function humanSize(bytes) {
        if (!bytes) { return '0 KB'; }
        if (bytes >= 1048576) { return (bytes / 1048576).toFixed(1).replace(/\.0$/, '') + ' MB'; }
        return Math.ceil(bytes / 1024) + ' KB';
    }

    function extOf(name) {
        var i = String(name || '').lastIndexOf('.');
        return i === -1 ? '' : String(name).slice(i + 1).toLowerCase();
    }

    /* Executable-looking parts anywhere before the final dot (evil.php.png). */
    var BLOCKED_PARTS = ['php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8',
        'pht', 'cgi', 'pl', 'py', 'sh', 'asp', 'aspx', 'jsp', 'jspx', 'htaccess',
        'htm', 'html', 'xhtml', 'js', 'mjs', 'svg', 'exe', 'bat', 'cmd', 'com', 'dll', 'so'];

    function suspiciousName(name) {
        var parts = String(name || '').toLowerCase().split('.');
        parts.pop();
        for (var i = 0; i < parts.length; i++) {
            if (BLOCKED_PARTS.indexOf(parts[i]) !== -1) { return parts[i]; }
        }
        return '';
    }

    /** Infer a purpose from the accept attribute (or the field name). */
    function inferPurpose(input) {
        var explicit = (input.getAttribute('data-upload') || '').toLowerCase();
        if (RULES[explicit]) { return explicit; }

        var accept = (input.getAttribute('accept') || '').toLowerCase();
        if (accept) {
            if (/image\//.test(accept) && !/pdf|word|excel|video|audio/.test(accept)) { return 'image'; }
            if (/video\/|audio\//.test(accept)) { return 'media'; }
            var exts = accept.split(',').map(function (a) { return a.trim().replace(/^\./, ''); }).filter(Boolean);
            // Mixed image + document list (e.g. ".pdf,.doc,.jpg,.png")
            if (exts.length > 0) {
                var hasImage = exts.some(function (e) { return RULES.image.ext.indexOf(e) !== -1; });
                var hasDoc = exts.some(function (e) { return RULES.document.ext.indexOf(e) !== -1; });
                if (hasImage && hasDoc) { return 'coursework'; }
                if (hasImage && exts.every(function (e) { return RULES.image.ext.indexOf(e) !== -1; })) { return 'image'; }
            }
            if (/pdf|word|excel|powerpoint|msword|sheet|presentation|text/.test(accept)) { return 'document'; }
        }

        var name = (input.getAttribute('name') || '').toLowerCase();
        if (/passport|photo|avatar|logo|image|signature|_sig$/.test(name)) { return 'image'; }
        if (/csv|import/.test(name)) { return 'document'; }
        return 'document';
    }

    /**
     * Validate one File against a rule set.
     * @returns {{ok:boolean, message:string, detail:string}}
     */
    function validate(file, purpose, maxOverrideMb) {
        var rule = RULES[purpose] || RULES.document;
        var max = rule.max;
        if (maxOverrideMb && maxOverrideMb > 0) {
            max = Math.min(rule.max, maxOverrideMb * 1024 * 1024);
        }

        var ext = extOf(file.name);

        if (file.size <= 0) {
            return { ok: false, message: 'That file is empty.', detail: 'Choose a file that actually contains data.' };
        }

        var badPart = suspiciousName(file.name);
        if (badPart) {
            return {
                ok: false,
                message: 'That file name is not allowed.',
                detail: 'Rename the file without ".' + badPart + '" in its name, then choose it again.'
            };
        }

        if (rule.ext.indexOf(ext) === -1) {
            return {
                ok: false,
                message: 'Wrong file type (.' + (ext || 'no extension') + ').',
                detail: 'Please choose ' + rule.label + '. Allowed: ' + rule.ext.join(', ') + '.'
            };
        }

        if (file.size > max) {
            return {
                ok: false,
                message: 'File too large (' + humanSize(file.size) + ').',
                detail: 'The maximum is ' + humanSize(max) + '. Please compress it or choose a smaller file.'
            };
        }

        return {
            ok: true,
            message: 'Ready to upload — ' + file.name,
            detail: humanSize(file.size) + ' · .' + ext
        };
    }

    /* ---- Panel rendering ---- */

    function ensurePanel(input) {
        var existing = input._uvPanel;
        if (existing && document.body.contains(existing)) { return existing; }

        var panel = document.createElement('div');
        panel.className = 'uv-panel';
        panel.setAttribute('role', 'status');
        panel.setAttribute('aria-live', 'polite');

        // Insert after the closest wrapper so the panel sits under the control
        // rather than inside the (often absolutely positioned) file input.
        var host = input.closest('[data-upload-host]')
            || input.parentElement;

        if (host && host !== document.body) {
            // If the host is the transparent overlay (absolute inset-0), go up
            // one more level so the panel is not clipped by overflow:hidden.
            var style = window.getComputedStyle(host);
            if (style.position === 'absolute' || host.classList.contains('absolute')) {
                host = host.parentElement || host;
            }
            host.parentNode.insertBefore(panel, host.nextSibling);
        } else {
            input.parentNode.insertBefore(panel, input.nextSibling);
        }

        input._uvPanel = panel;
        return panel;
    }

    function paint(panel, result) {
        var ok = result.ok;
        var bg = ok ? '#ecfdf5' : '#fef2f2';
        var border = ok ? '#a7f3d0' : '#fecaca';
        var colour = ok ? '#047857' : '#b91c1c';
        var icon = ok ? '✓' : '✕';

        panel.innerHTML = '';
        panel.style.cssText = 'margin-top:8px;padding:9px 11px;border-radius:10px;border:1px solid ' + border
            + ';background:' + bg + ';color:' + colour
            + ';font-size:12px;line-height:1.45;display:block;width:100%;max-width:100%;box-sizing:border-box;';

        var head = document.createElement('div');
        head.style.cssText = 'font-weight:700;display:flex;align-items:center;gap:6px;';
        head.textContent = icon + '  ' + result.message;

        var detail = document.createElement('div');
        detail.style.cssText = 'opacity:.85;margin-top:2px;font-weight:500;';
        detail.textContent = result.detail;

        panel.appendChild(head);
        panel.appendChild(detail);
        panel.setAttribute('data-ok', ok ? '1' : '0');
    }

    function clear(panel) {
        if (!panel) { return; }
        panel.innerHTML = '';
        panel.style.cssText = '';
        panel.removeAttribute('data-ok');
    }

    /* ---- Wiring ---- */

    function bind(input) {
        if (input._uvBound) { return; }
        input._uvBound = true;

        var purpose = inferPurpose(input);
        var maxMb = parseFloat(input.getAttribute('data-upload-max') || '0') || 0;

        input.addEventListener('change', function () {
            var panel = ensurePanel(input);
            var file = input.files && input.files[0];

            if (!file) { clear(panel); return; }

            // If the field allows multiple, report the first failure.
            var files = Array.prototype.slice.call(input.files);
            for (var i = 0; i < files.length; i++) {
                var res = validate(files[i], purpose, maxMb);
                if (!res.ok) {
                    paint(panel, res);
                    input.setCustomValidity(res.message);   // blocks submit
                    input.reportValidity();
                    return;
                }
            }

            input.setCustomValidity('');
            paint(panel, validate(files[0], purpose, maxMb));
        });

        // Clear the block when the user opens the picker again.
        input.addEventListener('click', function () {
            input.setCustomValidity('');
        });
    }

    function initUploadValidation(root) {
        var scope = root || document;
        var inputs = scope.querySelectorAll('input[type="file"]');
        for (var i = 0; i < inputs.length; i++) {
            // Skip inputs that are not ours to manage.
            if (inputs[i].hasAttribute('data-upload-ignore')) { continue; }
            bind(inputs[i]);
        }
    }

    /* Guard form submission: never let a known-bad file through. */
    document.addEventListener('submit', function (ev) {
        var form = ev.target;
        if (!form || form.tagName !== 'FORM') { return; }
        var inputs = form.querySelectorAll('input[type="file"]');
        for (var i = 0; i < inputs.length; i++) {
            var input = inputs[i];
            if (!input.files || !input.files.length) { continue; }
            var purpose = inferPurpose(input);
            var maxMb = parseFloat(input.getAttribute('data-upload-max') || '0') || 0;
            for (var j = 0; j < input.files.length; j++) {
                var res = validate(input.files[j], purpose, maxMb);
                if (!res.ok) {
                    ev.preventDefault();
                    ev.stopPropagation();
                    var panel = ensurePanel(input);
                    paint(panel, res);
                    input.focus();
                    return false;
                }
            }
        }
    }, true);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { initUploadValidation(); });
    } else {
        initUploadValidation();
    }

    // Expose for pages that inject uploads dynamically.
    window.initUploadValidation = initUploadValidation;
    window.uvValidate = validate;
})();
