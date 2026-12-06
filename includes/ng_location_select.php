<?php
/**
 * Cascading Nigeria "State of Origin" + "LGA" dropdowns.
 *
 * Usage inside a form:
 *
 *   <?php ngLocationFields($s->state_of_origin ?? '', $s->lga ?? ''); ?>
 *
 * Options: the wrapper grid is 2 columns by default (md:grid-cols-2) so it
 * drops straight into an existing `grid` container. Pass a different
 * `wrapper_class` to change it.
 *
 * Degradation: if the `states` table has not been migrated yet,
 * ngStates() returns an empty array and this renders the original free-text
 * inputs, so the form keeps working instead of showing an empty select.
 *
 * $stateValue and $lgaValue may come from the database (a legacy free-text
 * value such as "Oyo State" or "Ibadan North") — matching is case-insensitive
 * and tolerant of a trailing " State", so saved data still shows as selected.
 */

if (!function_exists('ngNormalizeStateName')) {
    /**
     * Map a stored value onto a canonical state name, or '' when unknown.
     */
    function ngNormalizeStateName(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        $needle = strtolower(preg_replace('/\s+state$/i', '', $value) ?? $value);

        foreach (ngStates() as $state) {
            $name = strtolower((string) $state->name);
            if ($name === $needle || strtolower((string) $state->code) === $needle) {
                return (string) $state->name;
            }
        }

        // "FCT" / "Abuja" are common shorthands for "FCT Abuja".
        if (in_array($needle, ['fct', 'abuja', 'fct abuja'], true)) {
            return 'FCT Abuja';
        }

        return '';
    }
}

if (!function_exists('ngMatchLga')) {
    /**
     * Normalise an LGA name for comparison.
     *
     * Free-text entry produced many near-misses ("Nassarawa" vs the official
     * "Nasarawa", "Ibadan North-East" vs "Ibadan North East"). Only the
     * characters that actually vary are folded here, so two genuinely
     * different LGAs never collide.
     */
    function ngLgaKey(string $name): string
    {
        $k = strtolower(trim($name));
        $k = str_replace(['-', '_'], ' ', $k);   // North-East -> North East
        $k = preg_replace('/\s+/', ' ', $k) ?? $k;
        $k = str_replace(['ss', 'sh'], ['s', 's'], $k); // Nassarawa/Nasarawa
        $k = str_replace(['ph', 'ck'], ['f', 'k'], $k); // rare but cheap
        return $k;
    }

    /**
     * Return the stored LGA when it belongs to $state, else ''.
     * Falls back to a normalised comparison so a legacy spelling still maps
     * onto the official name instead of being treated as an unknown value.
     */
    function ngMatchLga(?string $value, string $state): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        foreach (ngLgas($state) as $lga) {
            if (strcasecmp($lga, $value) === 0) {
                return $lga;
            }
        }

        $needle = ngLgaKey($value);
        foreach (ngLgas($state) as $lga) {
            if (ngLgaKey($lga) === $needle) {
                return $lga;
            }
        }

        return '';
    }
}

if (!function_exists('ngLocationScript')) {
    /**
     * Print the state -> LGA map + cascading script once per page.
     *
     * Call it anywhere the form is rendered (typically right after the
     * closing </form>); it is idempotent.
     */
    function ngLocationScript(): void
    {
        static $printed = false;
        if ($printed) {
            return;
        }
        $printed = true;

        $map = ngStateLgaMap();
        if (empty($map)) {
            return;
        }
        ?>
        <script>window.__NG_STATE_LGA_MAP__ = <?php
            echo json_encode($map, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
        ?>;</script>
        <script src="/assets/js/ng-location.js?v=1"></script>
        <?php
    }
}

if (!function_exists('ngLocationFields')) {
    function ngLocationFields(
        ?string $stateValue = '',
        ?string $lgaValue = '',
        string $wrapperClass = 'grid grid-cols-1 md:grid-cols-2 gap-4',
        string $stateName = 'state_of_origin',
        string $lgaName = 'lga'
    ): void {
        $states = ngStates();

        // --- Fallback: schema not migrated yet -> keep the old free-text inputs
        if (empty($states)) {
            ?>
            <div class="<?php echo htmlspecialchars($wrapperClass, ENT_QUOTES, 'UTF-8'); ?>">
                <div>
                    <label style="margin-top:0;">State of Origin</label>
                    <input type="text" name="<?php echo htmlspecialchars($stateName, ENT_QUOTES, 'UTF-8'); ?>"
                           value="<?php echo htmlspecialchars((string) $stateValue, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div>
                    <label style="margin-top:0;">Local Government Area (LGA)</label>
                    <input type="text" name="<?php echo htmlspecialchars($lgaName, ENT_QUOTES, 'UTF-8'); ?>"
                           value="<?php echo htmlspecialchars((string) $lgaValue, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
            </div>
            <?php
            return;
        }

        $selectedState = ngNormalizeStateName($stateValue);
        $savedLga      = trim((string) $lgaValue);
        $lgaList       = $selectedState !== '' ? ngLgas($selectedState) : [];
        $selectedLga   = ngMatchLga($savedLga, $selectedState);

        // A saved LGA that is not in the official list (legacy free text) is
        // preserved as an extra option so saving the form does not silently
        // discard it.
        $legacyLga = ($savedLga !== '' && $selectedLga === '') ? $savedLga : '';
        ?>
        <div class="<?php echo htmlspecialchars($wrapperClass, ENT_QUOTES, 'UTF-8'); ?>"
             data-ng-location>
            <div>
                <label style="margin-top:0;">State of Origin</label>
                <select name="<?php echo htmlspecialchars($stateName, ENT_QUOTES, 'UTF-8'); ?>"
                        data-ng-state
                        data-lga-target="<?php echo htmlspecialchars($lgaName, ENT_QUOTES, 'UTF-8'); ?>">
                    <option value="">— Select State —</option>
                    <?php foreach ($states as $state): ?>
                        <option value="<?php echo htmlspecialchars((string) $state->name, ENT_QUOTES, 'UTF-8'); ?>"
                            <?php echo ($selectedState === (string) $state->name) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars((string) $state->name, ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                    <?php if ($selectedState === '' && $savedLga !== ''): ?>
                        <?php /* state was free text we could not map — keep it visible */ ?>
                        <option value="<?php echo htmlspecialchars((string) $stateValue, ENT_QUOTES, 'UTF-8'); ?>" selected>
                            <?php echo htmlspecialchars((string) $stateValue, ENT_QUOTES, 'UTF-8'); ?> (saved value)
                        </option>
                    <?php endif; ?>
                </select>
            </div>
            <div>
                <label style="margin-top:0;">Local Government Area (LGA)</label>
                <select name="<?php echo htmlspecialchars($lgaName, ENT_QUOTES, 'UTF-8'); ?>"
                        data-ng-lga
                        data-saved-lga="<?php echo htmlspecialchars($selectedLga !== '' ? $selectedLga : $legacyLga, ENT_QUOTES, 'UTF-8'); ?>"
                        <?php echo $selectedState === '' ? 'disabled' : ''; ?>>
                    <option value="">— Select Local Government —</option>
                    <?php foreach ($lgaList as $lga): ?>
                        <option value="<?php echo htmlspecialchars($lga, ENT_QUOTES, 'UTF-8'); ?>"
                            <?php echo ($selectedLga === $lga) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($lga, ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                    <?php if ($legacyLga !== ''): ?>
                        <option value="<?php echo htmlspecialchars($legacyLga, ENT_QUOTES, 'UTF-8'); ?>" selected>
                            <?php echo htmlspecialchars($legacyLga, ENT_QUOTES, 'UTF-8'); ?> (saved value)
                        </option>
                    <?php endif; ?>
                </select>
            </div>
        </div>
        <?php
    }
}
