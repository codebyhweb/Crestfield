/**
 * Cascading State -> LGA dropdowns (Nigeria).
 *
 * Every [data-ng-location] block rendered by includes/ng_location_select.php
 * is enhanced here. The full state -> LGA map is read from the JSON payload
 * that ngLocationScript() prints, so no extra HTTP request is made.
 *
 * Works on a normal page load and after dynamically inserted markup
 * (re-run initNgLocation() if you inject a block later).
 */
(function () {
    'use strict';

    var STATE_KEY = '__NG_STATE_LGA_MAP__';

    function map() {
        return window[STATE_KEY] || {};
    }

    function fillLgas(block) {
        var stateSel = block.querySelector('[data-ng-state]');
        var lgaSel   = block.querySelector('[data-ng-lga]');
        if (!stateSel || !lgaSel) { return; }

        var chosen = stateSel.value;
        var saved  = lgaSel.getAttribute('data-saved-lga') || '';
        var list   = (chosen && map()[chosen]) ? map()[chosen] : [];

        // Remember the current pick only when we are re-rendering for the same
        // state; switching state must reset the LGA.
        var keep = (lgaSel.getAttribute('data-current-state') === chosen) ? lgaSel.value : saved;

        var html = '<option value="">— Select Local Government —</option>';
        for (var i = 0; i < list.length; i++) {
            var name = list[i];
            var sel = (name === keep) ? ' selected' : '';
            html += '<option value="' + escapeHtml(name) + '"' + sel + '>' + escapeHtml(name) + '</option>';
        }

        // A stored LGA that is not in the official list stays selectable.
        if (list.length === 0 && keep) {
            html += '<option value="' + escapeHtml(keep) + '" selected>' + escapeHtml(keep) + '</option>';
        }

        lgaSel.innerHTML = html;
        lgaSel.disabled = !chosen;
        lgaSel.setAttribute('data-current-state', chosen);
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function initNgLocation(root) {
        var scope = root || document;
        var blocks = scope.querySelectorAll('[data-ng-location]');

        for (var i = 0; i < blocks.length; i++) {
            var block = blocks[i];
            if (block.getAttribute('data-ng-bound') === '1') {
                // Already wired — just re-render so injected values apply.
                fillLgas(block);
                continue;
            }
            block.setAttribute('data-ng-bound', '1');

            var stateSel = block.querySelector('[data-ng-state]');
            if (!stateSel) { continue; }

            var lgaSel = block.querySelector('[data-ng-lga]');
            if (lgaSel) {
                lgaSel.setAttribute('data-current-state', stateSel.value);
            }

            stateSel.addEventListener('change', function () {
                // Clear the saved hint: the user has made an explicit choice.
                var l = this.closest('[data-ng-location]').querySelector('[data-ng-lga]');
                if (l) {
                    l.removeAttribute('data-saved-lga');
                    l.setAttribute('data-current-state', '');
                }
                fillLgas(this.closest('[data-ng-location]'));
            });

            fillLgas(block);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { initNgLocation(); });
    } else {
        initNgLocation();
    }

    window.initNgLocation = initNgLocation;
})();
