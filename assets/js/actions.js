/**
 * Global Action Button Handling: Loading Animation & Disabled States
 */
(function () {
    'use strict';

    function setButtonLoading(btn) {
        if (!btn || btn.classList.contains('is-loading')) return;

        // Save original button content if not already saved
        if (!btn.dataset.originalHtml) {
            btn.dataset.originalHtml = btn.innerHTML;
        }

        // Lock button dimensions to prevent layout jitter
        const rect = btn.getBoundingClientRect();
        if (rect.width > 0) {
            btn.style.minWidth = rect.width + 'px';
        }
        if (rect.height > 0) {
            btn.style.minHeight = rect.height + 'px';
        }

        // Create spinner element
        const spinner = document.createElement('span');
        spinner.className = 'btn-spinner mr-2';
        spinner.setAttribute('aria-hidden', 'true');

        // Look for existing icon to replace or hide
        const existingIcon = btn.querySelector('svg.lucide, i[data-lucide], .lucide');
        if (existingIcon) {
            existingIcon.dataset.replacedBySpinner = 'true';
            existingIcon.style.display = 'none';
            existingIcon.parentNode.insertBefore(spinner, existingIcon);
        } else {
            btn.insertBefore(spinner, btn.firstChild);
        }

        // Apply disabled and loading states
        btn.classList.add('is-loading', 'btn-loading');
        btn.setAttribute('disabled', 'disabled');
        btn.setAttribute('aria-busy', 'true');
    }

    function resetButtonLoading(btn) {
        if (!btn) return;
        btn.removeAttribute('disabled');
        btn.removeAttribute('aria-busy');
        btn.classList.remove('is-loading', 'btn-loading');

        if (btn.dataset.originalHtml) {
            btn.innerHTML = btn.dataset.originalHtml;
            delete btn.dataset.originalHtml;
        } else {
            const spinner = btn.querySelector('.btn-spinner');
            if (spinner) spinner.remove();
            const hiddenIcon = btn.querySelector('[data-replaced-by-spinner]');
            if (hiddenIcon) {
                hiddenIcon.style.display = '';
                delete hiddenIcon.dataset.replacedBySpinner;
            }
        }

        btn.style.minWidth = '';
        btn.style.minHeight = '';

        if (window.lucide && typeof window.lucide.createIcons === 'function') {
            window.lucide.createIcons();
        }
    }

    // Expose helpers globally
    window.setButtonLoading = setButtonLoading;
    window.resetButtonLoading = resetButtonLoading;

    // Track clicked submit button in forms
    let lastClickedSubmitBtn = null;
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('button, input[type="submit"], a.btn-action, [data-loading]');
        if (!btn) return;

        // If it's a submit button inside a form, remember it
        if (btn.type === 'submit' || (btn.tagName === 'BUTTON' && !btn.type && btn.form)) {
            lastClickedSubmitBtn = btn;
        }

        // If it's an action button explicitly flagged with data-loading or .btn-action
        if (btn.matches('[data-loading], .btn-action, [data-action="true"]')) {
            setButtonLoading(btn);
        }
    }, true);

    // Form submission listener
    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!form || form.tagName !== 'FORM') return;

        // If client-side validation fails, do not enter loading state
        if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
            return;
        }

        // Locate submit button
        let submitBtn = lastClickedSubmitBtn;
        if (!submitBtn || submitBtn.form !== form) {
            submitBtn = form.querySelector('button[type="submit"], button:not([type="button"]):not([type="reset"])');
        }

        if (submitBtn) {
            // Guarantee that submit button's name & value are sent to PHP even when disabled
            if (submitBtn.name) {
                let existingHidden = form.querySelector(`input[type="hidden"][name="${CSS.escape(submitBtn.name)}"]`);
                if (!existingHidden) {
                    const hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = submitBtn.name;
                    hidden.value = submitBtn.value || '';
                    form.appendChild(hidden);
                }
            }

            // Put button into loading state
            setButtonLoading(submitBtn);

            // If the form targets a popup or new tab, restore button after a short delay
            if (form.target === '_blank') {
                setTimeout(function () {
                    resetButtonLoading(submitBtn);
                }, 3000);
            }
        }
    });

    // Reset button states on bfcache navigation (back / forward buttons)
    window.addEventListener('pageshow', function () {
        document.querySelectorAll('.is-loading, .btn-loading, [aria-busy="true"]').forEach(resetButtonLoading);
    });

    // Enforce generous breathing room for all inputs paired with left/right icons
    function enforceInputIconPadding() {
        document.querySelectorAll('.relative').forEach(function (rel) {
            const input = rel.querySelector('input');
            if (!input) return;

            // Check for left-aligned icon or icon container
            const leftIcon5 = rel.querySelector('[data-lucide].left-5, svg.left-5, i.left-5, .absolute.left-5');
            const leftIcon = rel.querySelector('[data-lucide].left-3, [data-lucide].left-4, svg.left-3, svg.left-4, i.left-3, i.left-4, .absolute.left-0, .absolute.inset-y-0.left-0, .absolute.left-3, .absolute.left-4, [data-lucide].left-3\\.5, svg.left-3\\.5');
            
            // Check for right-aligned icon
            const rightIcon = rel.querySelector('[data-lucide].right-3, [data-lucide].right-4, svg.right-3, svg.right-4, i.right-3, i.right-4, .absolute.right-3, .absolute.right-4');

            if (leftIcon5) {
                input.style.setProperty('padding-left', '3.75rem', 'important');
            } else if (leftIcon) {
                input.style.setProperty('padding-left', '3.25rem', 'important');
            }

            if (rightIcon) {
                input.style.setProperty('padding-right', '3rem', 'important');
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', enforceInputIconPadding);
    } else {
        enforceInputIconPadding();
    }
    window.addEventListener('load', enforceInputIconPadding);
    setTimeout(enforceInputIconPadding, 200);
    setTimeout(enforceInputIconPadding, 600);
})();

