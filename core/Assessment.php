<?php
/**
 * core/Assessment.php — per-CLASS assessment structure.
 *
 * Every class owns its own scoring shape. Two classes in the same section may
 * legitimately differ (Primary 1 = 2 tests + 1 exam, Primary 5 = 3 tests + 1
 * exam), so the shape is stored on the class itself, NOT on a shared level.
 *
 * Columns on `classes` (migration 018):
 *   test_count, exam_count   how many CA tests / exam papers
 *   test_max, exam_max       JSON arrays of the maximum mark for each
 *   pass_mark                promotion threshold
 *   free_result_check        1 = learners in this class view results with no card
 *
 * `assessment_levels` is kept only as a FALLBACK so an install that has never
 * been re-saved still renders the shape it used to have. Nothing here reads a
 * "category" — the level row is a last resort, never the source of truth.
 *
 * Nothing here writes results — it is purely the SHAPE of a scoresheet.
 */

require_once __DIR__ . '/Database.php';

if (!class_exists('AssessmentScheme')) {
    class AssessmentScheme
    {
        /**
         * Hard ceilings.
         *
         * `results` stores ca1..ca10 and exam, exam2..exam10 (migration 021),
         * so these are the widest shapes a class may be configured to.
         * Anything the editor posts above them is clamped, never truncated at
         * render time — a clamp here means a mark can never silently vanish.
         */
        public const MAX_TESTS = 9;
        public const MAX_EXAMS = 10;

        /** @var array<int,array>|null per-request cache keyed by class id */
        private static ?array $cache = null;

        /** @var string[]|null per-request cache of the score columns that exist */
        private static ?array $resultColumnCache = null;

        /**
         * Guarantee that every physical score column the scheme can address
         * exists on `results`, and return the columns that are actually usable.
         *
         * WHY: the `results` table only gained `ca4..ca10` / `exam2..exam10` in
         * migration 021. An install where that migration was never run (a very
         * common state on production) throws
         *   SQLSTATE[42S22] 1054 Unknown column 'ca4'
         * the moment a teacher saves a class configured for more than 3 tests
         * or more than 1 exam — which is exactly the "submit result shows an
         * error code" report for Primary/Nursery classes.
         *
         * Rather than trusting a migration to have been applied, this CREATES
         * any missing column (best effort) and then reports what really exists
         * so callers can fold anything still missing into the legacy `exam`
         * column instead of crashing.
         *
         * @return string[] lowercase column names present on `results`
         */
        public static function ensureResultScoreColumns(?Database $db = null): array
        {
            if (self::$resultColumnCache !== null) { return self::$resultColumnCache; }

            $want = ['ca1', 'ca2', 'ca3'];
            for ($i = 4; $i <= 10; $i++) { $want[] = 'ca' . $i; }
            $want[] = 'exam';
            for ($i = 2; $i <= 10; $i++) { $want[] = 'exam' . $i; }

            $read = static function (Database $db): array {
                try {
                    $cols = [];
                    foreach ($db->pdo()->query("SHOW COLUMNS FROM `results`")->fetchAll(PDO::FETCH_ASSOC) as $row) {
                        $cols[] = strtolower((string) $row['Field']);
                    }
                    return $cols;
                } catch (Throwable $e) {
                    return [];
                }
            };

            try {
                $db  = $db ?: new Database();
                $have = $read($db);
                if (empty($have)) { return self::$resultColumnCache = []; }

                $missing = array_values(array_diff($want, $have));
                if (!empty($missing)) {
                    $pdo = $db->pdo();
                    foreach ($missing as $col) {
                        try {
                            $pdo->exec("ALTER TABLE `results` ADD COLUMN `{$col}` DECIMAL(5,2) NULL DEFAULT 0.00");
                        } catch (Throwable $e) {
                            // No ALTER privilege (or concurrent add) — leave it,
                            // the caller folds that value into `exam` instead.
                        }
                    }
                    $have = $read($db); // re-read after attempting the ALTERs
                }

                return self::$resultColumnCache = $have;
            } catch (Throwable $e) {
                return self::$resultColumnCache = [];
            }
        }

        /** Forget the per-request caches (used after a structure change). */
        public static function flushScoreColumns(): void
        {
            self::$resultColumnCache = null;
        }

        /**
         * The safe default: 2 CA (20 each) + 1 exam (60), pass at 40.
         *
         * @return array{key:string,label:string,test_count:int,exam_count:int,test_max:float[],exam_max:float[],pass_mark:float,free_result_check:bool}
         */
        public static function fallback(string $key = 'class'): array
        {
            return [
                'key'               => $key,
                'label'             => ucfirst($key),
                'class_id'          => 0,
                'test_count'        => 2,
                'exam_count'        => 1,
                'test_max'          => [20.0, 20.0],
                'exam_max'          => [60.0],
                'pass_mark'         => 40.0,
                'free_result_check' => false,
                'source'            => 'default',
            ];
        }

        /** Shape a raw row (from `classes`) into a scheme array. */
        private static function hydrate(object $row, string $key = 'class'): array
        {
            $testMax = json_decode((string) ($row->test_max ?? ''), true);
            $examMax = json_decode((string) ($row->exam_max ?? ''), true);

            $testMax = is_array($testMax) ? array_map('floatval', $testMax) : [];
            $examMax = is_array($examMax) ? array_map('floatval', $examMax) : [];

            $testCount = min(self::MAX_TESTS, max(0, (int) ($row->test_count ?? count($testMax))));
            $examCount = min(self::MAX_EXAMS, max(0, (int) ($row->exam_count ?? count($examMax))));

            // Trust the counts: trim or pad the max arrays to match.
            $testMax = array_slice($testMax, 0, $testCount);
            while (count($testMax) < $testCount) { $testMax[] = 20.0; }
            $examMax = array_slice($examMax, 0, $examCount);
            while (count($examMax) < $examCount) { $examMax[] = 60.0; }

            return [
                'key'               => $key,
                'label'             => self::classLabel($row),
                'class_id'          => (int) ($row->id ?? 0),
                'test_count'        => $testCount,
                'exam_count'        => $examCount,
                'test_max'          => $testMax,
                'exam_max'          => $examMax,
                'pass_mark'         => (float) ($row->pass_mark ?? 40),
                'free_result_check' => (int) ($row->free_result_check ?? 0) === 1,
                'source'            => 'class',
            ];
        }

        private static function classLabel(object $row): string
        {
            $label = trim((string) ($row->class_name ?? ''));
            if ($label === '') { return 'Class'; }
            $arm = trim((string) ($row->arm ?? ''));
            return $arm !== '' ? $label . ' ' . $arm : $label;
        }

        /** Load (and cache) the configured rows for every class. */
        private static function load(?Database $db = null): array
        {
            if (self::$cache !== null) { return self::$cache; }

            $out = [];
            try {
                $db  = $db ?: new Database();
                $pdo = $db->pdo();

                // `test_max` only exists after migration 018; detect once.
                $hasColumns = false;
                foreach ($pdo->query("SHOW COLUMNS FROM `classes`")->fetchAll(PDO::FETCH_ASSOC) as $c) {
                    if (strtolower((string) $c['Field']) === 'test_max') { $hasColumns = true; break; }
                }
                if (!$hasColumns) { return self::$cache = []; }

                $rows = $pdo->query("SELECT id, class_name, arm, test_count, exam_count,
                                            test_max, exam_max, pass_mark, free_result_check
                                     FROM `classes` WHERE test_max IS NOT NULL")->fetchAll(PDO::FETCH_OBJ);
                foreach ($rows ?: [] as $r) {
                    $out[(int) $r->id] = self::hydrate($r, (string) $r->id);
                }
            } catch (Throwable $e) {
                $out = [];
            }

            return self::$cache = $out;
        }

        /** Forget the per-request cache (call after a save). */
        public static function flush(): void
        {
            self::$cache = null;
        }

        /**
         * Resolve the scheme for a class row, class id, or class name.
         *
         * Prefers that class's own columns. Falls back to the class's legacy
         * `assessment_level` row only when it has never been configured, so an
         * existing install keeps its shape until it is first edited.
         */
        public static function forClass($class, ?Database $db = null): array
        {
            $row = null;

            if (is_object($class)) {
                $row = $class;
            } elseif ((is_int($class) || (is_string($class) && ctype_digit(trim($class)))) && (int) $class > 0) {
                $id  = (int) $class;
                $all = self::load($db);
                if (isset($all[$id])) { return $all[$id]; }
                try {
                    $db  = $db ?: new Database();
                    $row = $db->pdo()->query("SELECT * FROM `classes` WHERE id = " . $id . " LIMIT 1")->fetch(PDO::FETCH_OBJ);
                } catch (Throwable $e) { $row = null; }
            } elseif (is_string($class) && trim($class) !== '') {
                try {
                    $db = $db ?: new Database();
                    $stmt = $db->pdo()->prepare("SELECT * FROM `classes` WHERE class_name = ? LIMIT 1");
                    $stmt->execute([trim($class)]);
                    $row = $stmt->fetch(PDO::FETCH_OBJ);
                } catch (Throwable $e) { $row = null; }
            }

            if (!$row) { return self::fallback('class'); }

            $id = (int) ($row->id ?? 0);
            if ($id > 0) {
                $all = self::load($db);
                if (isset($all[$id])) {
                    $all[$id]['label'] = self::classLabel($row);
                    return $all[$id];
                }
            }

            // Configured on this row already?
            if (trim((string) ($row->test_max ?? '')) !== '') {
                return self::hydrate($row, (string) $id);
            }

            // Last resort: the legacy level row this class points at.
            $scheme = self::fromLegacyLevel($row, $db);
            $scheme['class_id'] = $id;
            $scheme['label']    = self::classLabel($row);
            return $scheme;
        }

        /** Read the old per-level row (only used when a class is unconfigured). */
        private static function fromLegacyLevel(object $row, ?Database $db = null): array
        {
            $key = trim((string) ($row->assessment_level ?? ''));
            if ($key === '') {
                $sec = strtolower((string) ($row->section ?? ''));
                $key = str_contains($sec, 'nursery') ? 'nursery'
                     : (str_contains($sec, 'junior') ? 'junior'
                     : (str_contains($sec, 'senior') ? 'senior' : 'primary'));
            }

            try {
                $db = $db ?: new Database();
                $stmt = $db->pdo()->prepare("SELECT * FROM `assessment_levels` WHERE level_key = ? LIMIT 1");
                $stmt->execute([$key]);
                $lv = $stmt->fetch(PDO::FETCH_OBJ);
                if ($lv) {
                    $testMax = json_decode((string) $lv->test_max, true);
                    $examMax = json_decode((string) $lv->exam_max, true);
                    $testMax = is_array($testMax) ? array_map('floatval', $testMax) : [];
                    $examMax = is_array($examMax) ? array_map('floatval', $examMax) : [];

                    $testCount = min(self::MAX_TESTS, max(0, (int) $lv->test_count));
                    $examCount = min(self::MAX_EXAMS, max(0, (int) $lv->exam_count));

                    /*
                     * CRITICAL: the per-test/per-exam ceilings MUST have exactly
                     * one entry per configured test/exam. A legacy level row
                     * whose `test_count` says 3 but whose `test_max` JSON only
                     * carried 2 entries used to leave the third ceiling as
                     * `$testsMax[2] ?? 0` — the score sheet then rendered a
                     * `max="0"` input (the browser refused to submit a real
                     * mark) and writeColumns() clipped the mark to 0, so the
                     * teacher's scores silently vanished. Pad (or trim) here so
                     * every consumer sees a complete, consistent array.
                     */
                    $testMax = array_slice($testMax, 0, $testCount);
                    while (count($testMax) < $testCount) { $testMax[] = 20.0; }
                    $examMax = array_slice($examMax, 0, $examCount);
                    while (count($examMax) < $examCount) { $examMax[] = 60.0; }

                    return [
                        'key'               => $key,
                        'label'             => self::classLabel($row),
                        'class_id'          => (int) ($row->id ?? 0),
                        'test_count'        => $testCount,
                        'exam_count'        => $examCount,
                        'test_max'          => $testMax,
                        'exam_max'          => $examMax,
                        'pass_mark'         => (float) ($lv->pass_mark ?? 40),
                        'free_result_check' => (int) ($lv->free_result_check ?? 0) === 1,
                        'source'            => 'level',
                    ];
                }
            } catch (Throwable $e) {
                // fall through to the hard-coded default
            }

            $fb = self::fallback($key);
            $fb['label']    = self::classLabel($row);
            $fb['class_id'] = (int) ($row->id ?? 0);
            return $fb;
        }

        /** Total obtainable marks for a scheme (should equal 100). */
        public static function total(array $scheme): float
        {
            $sum = array_sum($scheme['test_max']) + array_sum($scheme['exam_max']);
            return round((float) $sum, 2);
        }

        /**
         * Normalise posted scores to a 0-100 total for a scheme.
         *
         * Anything above its own ceiling is clipped, never silently inflated.
         *
         * @param float[] $tests  one score per test_count
         * @param float[] $exams  one score per exam_count
         */
        public static function normalise(array $scheme, array $tests, array $exams): array
        {
            $total = 0.0;
            foreach ($scheme['test_max'] as $i => $max) {
                $v = (float) ($tests[$i] ?? 0);
                $v = max(0.0, min((float) $max, $v));
                $total += $v;
            }
            foreach ($scheme['exam_max'] as $i => $max) {
                $v = (float) ($exams[$i] ?? 0);
                $v = max(0.0, min((float) $max, $v));
                $total += $v;
            }
            return [
                'tests' => array_slice(array_map('floatval', $tests), 0, $scheme['test_count']),
                'exams' => array_slice(array_map('floatval', $exams), 0, $scheme['exam_count']),
                'total' => round($total, 2),
                'pass'  => $total >= (float) $scheme['pass_mark'],
            ];
        }

        /**
         * The physical `results` column that holds test $index (0-based).
         *
         * ca1..ca10 already exist; there is no ca0, so index 0 is `ca1`.
         */
        public static function testColumn(int $index): ?string
        {
            if ($index < 0 || $index >= self::MAX_TESTS) { return null; }
            return 'ca' . ($index + 1);
        }

        /**
         * The physical `results` column that holds exam $index (0-based).
         *
         * Exam 1 lives in the legacy `exam` column, the rest in exam2..exam10 —
         * so a sheet saved before this change still reads back unchanged.
         */
        public static function examColumn(int $index): ?string
        {
            if ($index < 0 || $index >= self::MAX_EXAMS) { return null; }
            return $index === 0 ? 'exam' : 'exam' . ($index + 1);
        }

        /**
         * Read a learner's per-test / per-exam scores out of one `results` row.
         *
         * Always returns exactly $scheme['test_count'] tests and
         * $scheme['exam_count'] exams (missing columns read as 0.0), so callers
         * can loop without bounds checks.
         *
         * @return array{tests:float[],exams:float[]}
         */
        public static function scores(array $scheme, $row): array
        {
            $tests = [];
            for ($i = 0; $i < (int) $scheme['test_count']; $i++) {
                $col     = self::testColumn($i);
                $tests[] = $col !== null ? (float) ($row->$col ?? 0) : 0.0;
            }

            $exams = [];
            for ($i = 0; $i < (int) $scheme['exam_count']; $i++) {
                $col     = self::examColumn($i);
                $exams[] = $col !== null ? (float) ($row->$col ?? 0) : 0.0;
            }

            return ['tests' => $tests, 'exams' => $exams];
        }

        /**
         * Prepare a score set for storage.
         *
         * Every score is clipped to its OWN ceiling from the scheme (never
         * silently inflated), and the return value carries:
         *   - columns : column => value pairs, only for the configured counts
         *   - total   : the 0-100 total
         *   - gradeInfo: ['grade','remarks'] from the total
         *
         * Scores past the configured counts are DROPPED here — the returned
         * column map is the single source for the INSERT/UPDATE.
         *
         * @param float[] $tests one score per test_count
         * @param float[] $exams one score per exam_count
         * @return array{columns:array<string,float>,tests:float[],exams:float[],total:float,gradeInfo:array{grade:string,remarks:string}}
         */
        public static function writeColumns(array $scheme, array $tests, array $exams): array
        {
            $columns = [];
            $total   = 0.0;

            $keptTests = [];
            for ($i = 0; $i < (int) $scheme['test_count']; $i++) {
                $col   = self::testColumn($i);
                $max   = (float) ($scheme['test_max'][$i] ?? 0);
                $value = max(0.0, min($max, (float) ($tests[$i] ?? 0)));

                $keptTests[] = $value;
                $total      += $value;
                if ($col !== null) { $columns[$col] = round($value, 2); }
            }

            $keptExams = [];
            for ($i = 0; $i < (int) $scheme['exam_count']; $i++) {
                $col   = self::examColumn($i);
                $max   = (float) ($scheme['exam_max'][$i] ?? 0);
                $value = max(0.0, min($max, (float) ($exams[$i] ?? 0)));

                $keptExams[] = $value;
                $total      += $value;
                if ($col !== null) { $columns[$col] = round($value, 2); }
            }

            $total = round(min(100.0, max(0.0, $total)), 2);

            return [
                'columns'   => $columns,
                'tests'     => $keptTests,
                'exams'     => $keptExams,
                'total'     => $total,
                'gradeInfo' => self::gradeFor($total),
            ];
        }

        /** The school's default grade bands (total is /100). */
        public static function gradeFor(float $total): array
        {
            if ($total >= 70) { return ['grade' => 'A', 'remarks' => 'Distinction']; }
            if ($total >= 60) { return ['grade' => 'B', 'remarks' => 'Very Good']; }
            if ($total >= 50) { return ['grade' => 'C', 'remarks' => 'Credit']; }
            if ($total >= 45) { return ['grade' => 'D', 'remarks' => 'Pass']; }
            if ($total >= 40) { return ['grade' => 'E', 'remarks' => 'Fair']; }
            return ['grade' => 'F', 'remarks' => 'Fail'];
        }

        /**
         * Sum of every test column for a result row.
         *
         * Used by the one-row report-card layouts that print a single "Test"
         * figure instead of one column per test.
         */
        public static function sumTests($row): float
        {
            $sum = 0.0;
            for ($i = 0; $i < self::MAX_TESTS; $i++) {
                $col  = self::testColumn($i);
                $sum += $col !== null ? (float) ($row->$col ?? 0) : 0.0;
            }
            return round($sum, 2);
        }

        /** Sum of every exam column for a result row. */
        public static function sumExams($row): float
        {
            $sum = 0.0;
            for ($i = 0; $i < self::MAX_EXAMS; $i++) {
                $col  = self::examColumn($i);
                $sum += $col !== null ? (float) ($row->$col ?? 0) : 0.0;
            }
            return round($sum, 2);
        }

        /**
         * The maximum a single subject can score, from the class scheme.
         *
         * A Nigerian report card states the subject total out of the SAME
         * ceiling for every subject (usually 100, built from Tests + Exam).
         * Use this as the denominator of an average instead of assuming 100 —
         * a class set to 2 tests of 15 + an exam of 70 tops out at 100, but a
         * class on 20 + 20 + 60 = 100 differs from one on 10 + 10 + 80.
         */
        public static function subjectMax(?array $scheme): float
        {
            if (!$scheme) { return 100.0; }
            $tests = array_sum(array_map('floatval', (array) ($scheme['test_max'] ?? [])));
            $exams = array_sum(array_map('floatval', (array) ($scheme['exam_max'] ?? [])));
            $max   = $tests + $exams;
            return $max > 0 ? round($max, 2) : 100.0;
        }

        /**
         * NIGERIAN SECONDARY SCHOOL AVERAGE.
         *
         *   Subject total = sum of every test + every exam (already /100 scale
         *                   from the class scheme).
         *   Average       = (sum of subject totals) / (number of subjects) —
         *                   i.e. the MEAN of the subject totals, which stay on
         *                   the same percentile as the grade bands (A ≥ 70 …).
         *
         * This is the number a Nigerian report card prints as "Average".
         * Do NOT divide by (subjects × 100) a second time: that treats the sum
         * as though each subject were out of 100 AND the sum were a raw score,
         * which double-counts the denominator whenever a subject ceiling is not
         * exactly 100.
         *
         * @param  iterable $rows  result rows (objects with total_score, or arrays)
         * @param  float    $subjectMax  ceiling per subject (defaults to 100)
         * @return float
         */
        public static function average(iterable $rows, float $subjectMax = 100.0): float
        {
            $sum = 0.0;
            $n   = 0;
            foreach ($rows as $row) {
                $total = is_array($row)
                    ? (float) ($row['total_score'] ?? 0)
                    : (float) ($row->total_score ?? 0);
                $sum += $total;
                $n++;
            }
            if ($n === 0) { return 0.0; }
            // Subject totals already carry the /100 percentile, so the mean IS
            // the average percentage. Guard a non-100 ceiling by rescaling.
            $mean = $sum / $n;
            if ($subjectMax > 0 && abs($subjectMax - 100.0) > 0.001) {
                $mean = ($mean / $subjectMax) * 100.0;
            }
            return round($mean, 1);
        }

        /**
         * Whole-number interpretation used on printed cards:
         * total obtainable = subjects × subject ceiling.
         */
        public static function obtainable(int $subjectCount, float $subjectMax = 100.0): float
        {
            return round($subjectCount * ($subjectMax > 0 ? $subjectMax : 100.0), 2);
        }

        /** Column headings for a scoresheet, e.g. ['Test 1 (10)', 'Test 2 (10)', 'Exam (80)']. */
        public static function columns(array $scheme): array
        {
            $cols = [];
            foreach ($scheme['test_max'] as $i => $max) {
                $cols[] = ['kind' => 'test', 'index' => $i, 'label' => 'Test ' . ($i + 1), 'max' => (float) $max];
            }
            $exams = $scheme['exam_max'];
            foreach ($exams as $i => $max) {
                $label = count($exams) > 1 ? 'Exam ' . ($i + 1) : 'Exam';
                $cols[] = ['kind' => 'exam', 'index' => $i, 'label' => $label, 'max' => (float) $max];
            }
            return $cols;
        }

        /**
         * Persist ONE class's structure (validated).
         *
         * @param int   $classId the class being configured
         * @param array $data    test_count / exam_count / test_max[] / exam_max[] / pass_mark / free_result_check
         * @param array $meta    ['actor' => 'admin|staff:12'] recorded on the row
         * @return array{0:bool,1:string} [ok, error]
         */
        public static function saveClass(int $classId, array $data, ?Database $db = null, array $meta = []): array
        {
            if ($classId <= 0) { return [false, 'Pick a class first.']; }

            /*
             * Capped at the stored columns: `results` has ca1..ca10 and
             * exam, exam2..exam10 (migration 021). Going higher would quietly
             * drop marks off the score sheet, so it is clamped here, not later.
             */
            $testCount = max(0, min(self::MAX_TESTS, (int) ($data['test_count'] ?? 0)));
            $examCount = max(0, min(self::MAX_EXAMS, (int) ($data['exam_count'] ?? 1)));

            $testMax = [];
            for ($i = 0; $i < $testCount; $i++) {
                $testMax[] = round(max(0.0, (float) ($data['test_max'][$i] ?? 0)), 2);
            }
            $examMax = [];
            for ($i = 0; $i < $examCount; $i++) {
                $examMax[] = round(max(0.0, (float) ($data['exam_max'][$i] ?? 0)), 2);
            }

            $total = array_sum($testMax) + array_sum($examMax);
            if (abs($total - 100) > 0.01) {
                $shown = rtrim(rtrim(number_format($total, 2, '.', ''), '0'), '.');
                return [false, 'The scores must add up to exactly 100. Current total: ' . $shown . '.'];
            }

            $passMark = max(0, min(100, (float) ($data['pass_mark'] ?? 40)));
            $free     = !empty($data['free_result_check']) ? 1 : 0;
            $actor    = trim((string) ($meta['actor'] ?? ''));

            try {
                $db  = $db ?: new Database();
                $pdo = $db->pdo();
                $stmt = $pdo->prepare("UPDATE `classes`
                    SET test_count = ?, exam_count = ?, test_max = ?, exam_max = ?,
                        pass_mark = ?, free_result_check = ?,
                        assessment_set_by = ?, assessment_set_at = NOW()
                    WHERE id = ?");
                $stmt->execute([
                    $testCount,
                    $examCount,
                    json_encode($testMax),
                    json_encode($examMax),
                    $passMark,
                    $free,
                    $actor !== '' ? $actor : null,
                    $classId,
                ]);

                if ($stmt->rowCount() === 0) {
                    // The row may exist but be unchanged — confirm it is real.
                    $check = $pdo->prepare("SELECT 1 FROM `classes` WHERE id = ? LIMIT 1");
                    $check->execute([$classId]);
                    if (!$check->fetchColumn()) {
                        return [false, 'That class no longer exists.'];
                    }
                }

                self::flush();
                return [true, ''];
            } catch (Throwable $e) {
                error_log('[assessment] saveClass failed: ' . $e->getMessage());
                return [false, 'Could not save the assessment structure.'];
            }
        }

        /** Every class with its current scheme, ordered for display. */
        public static function allClasses(?Database $db = null): array
        {
            try {
                $db  = $db ?: new Database();
                $rows = $db->pdo()->query("SELECT * FROM `classes` ORDER BY id ASC")->fetchAll(PDO::FETCH_OBJ);
            } catch (Throwable $e) {
                return [];
            }

            $all = self::load($db);
            $out = [];
            foreach ($rows ?: [] as $r) {
                $id  = (int) $r->id;
                $lvl = trim((string) ($r->assessment_level ?? ''));
                $out[$id] = $all[$id] ?? self::forClass($r, $db);
                $out[$id]['label']   = self::classLabel($r);
                $out[$id]['section'] = (string) ($r->section ?? '');
                $out[$id]['teacher'] = (int) ($r->class_teacher_id ?? 0);
                $out[$id]['level']   = $lvl;
                $out[$id]['set_by']  = (string) ($r->assessment_set_by ?? '');
                $out[$id]['set_at']  = (string) ($r->assessment_set_at ?? '');
            }
            return $out;
        }
    }
}
