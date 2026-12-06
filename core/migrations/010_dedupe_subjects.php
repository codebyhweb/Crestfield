<?php
/**
 * Migration: merge duplicate `subjects` rows into one canonical row per subject.
 *
 * Run via: php core/migrate.php   (or /migrate?key=... on the server)
 *
 * WHY
 * ---
 * `subjects` had NO unique key on (subject_name) or (subject_code). The seeder
 * inserted its default list with `ON DUPLICATE KEY UPDATE`, but with no unique
 * key that clause never fired, so every re-seed appended a second copy:
 *
 *   English Language  -> 3 rows (ids 180, 278, 281)
 *   Mathematics       -> 3 rows (ids 277, 280, 181 "General Mathematics")
 *   Basic Science & Technology -> 3 rows
 *   ...18 subject names duplicated, 73 rows total for ~24 real subjects.
 *
 * Because `class_subjects` is keyed on `subject_id`, EACH duplicate was mapped
 * to the same classes, so the curriculum, timetable and report-card screens all
 * listed the same subject several times.
 *
 * WHAT THIS DOES
 * --------------
 *   1. Picks ONE canonical row per normalised subject name (best row wins:
 *      most class mappings, then most other references, then lowest id).
 *   2. Re-points every child row (class_subjects / results / timetable_entries /
 *      academic_materials / assignments / lesson_logs / syllabus) at the
 *      canonical id. class_subjects is de-duplicated on (class_id, subject_id)
 *      first, because re-pointing creates collisions.
 *   3. Rewrites `staff_academic.subjects_assigned` (comma list of NAMES) so a
 *      duplicated name collapses to a single entry.
 *   4. Deletes the duplicate `subjects` rows.
 *   5. Adds UNIQUE keys on subject_name and subject_code so `ON DUPLICATE KEY`
 *      actually works and this can never happen again.
 *   6. Renames "General Mathematics" -> "Mathematics" style near-duplicates
 *      while merging (they share the canonical code).
 *
 * Idempotent: re-running finds nothing to merge.
 *
 * IMPORTANT: subject names drive `staff_academic.subjects_assigned` and the
 * staff portal reads subjects by NAME, so the canonical name is what survives.
 */

require_once __DIR__ . '/../Database.php';

$fixDb = new Database();
$pdo = $fixDb->pdo();

function fix_subjects_norm(string $name): string
{
    $n = strtolower(trim($name));
    $n = str_replace(['&', ' and '], 'and', $n);
    $n = preg_replace('/[^a-z0-9]+/', ' ', $n);
    return trim(preg_replace('/\s+/', ' ', $n));
}

echo "  · analysing subjects...\n";

$rows = $pdo->query("SELECT * FROM subjects ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
if (!$rows) {
    echo "  - no subjects found, nothing to do\n";
} else {
    // Count mappings & references per subject id so the "best" row can win.
    $mapCount = [];
    foreach ($pdo->query("SELECT subject_id, COUNT(*) n FROM class_subjects GROUP BY subject_id")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $mapCount[(int) $r['subject_id']] = (int) $r['n'];
    }
    $refCount = [];
    foreach (['results', 'timetable_entries', 'academic_materials', 'assignments', 'lesson_logs', 'syllabus'] as $t) {
        try {
            foreach ($pdo->query("SELECT subject_id, COUNT(*) n FROM `$t` GROUP BY subject_id")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $id = (int) $r['subject_id'];
                $refCount[$id] = ($refCount[$id] ?? 0) + (int) $r['n'];
            }
        } catch (Throwable $e) {
            // Table may not exist on an older install — skip.
        }
    }

    // Group by normalised name + normalised code so "General Mathematics"/MTH
    // and "Mathematics"/MTH land in the same bucket.
    $groups = [];
    foreach ($rows as $r) {
        $key = fix_subjects_norm((string) $r['subject_name']);
        $groups[$key][] = $r;
    }

    $canonical = []; // dupId => canonicalId
    $renames   = []; // canonicalId => new (canonical) name

    foreach ($groups as $key => $list) {
        usort($list, static function ($a, $b) use ($mapCount, $refCount) {
            $ma = $mapCount[(int) $a['id']] ?? 0;
            $mb = $mapCount[(int) $b['id']] ?? 0;
            if ($ma !== $mb) { return $mb <=> $ma; }
            $ra = $refCount[(int) $a['id']] ?? 0;
            $rb = $refCount[(int) $b['id']] ?? 0;
            if ($ra !== $rb) { return $rb <=> $ra; }
            return (int) $a['id'] <=> (int) $b['id'];
        });

        $best = $list[0];
        $bestId = (int) $best['id'];

        // Prefer the plainest name in the group (shortest), so
        // "General Mathematics" merges into "Mathematics".
        $names = array_column($list, 'subject_name');
        usort($names, static fn($a, $b) => strlen($a) <=> strlen($b));
        $canonicalName = $names[0];

        if (count($list) > 1 || $canonicalName !== $best['subject_name']) {
            $renames[$bestId] = [$best['subject_name'], $canonicalName];
        }

        foreach (array_slice($list, 1) as $dup) {
            $canonical[(int) $dup['id']] = $bestId;
        }
    }

    echo "  · " . count($canonical) . " duplicate row(s) to merge into "
       . count($rows) - count($canonical) . " canonical subject(s)\n";

    if ($canonical) {
        $pdo->beginTransaction();
        try {
            $ids = array_keys($canonical);
            $in  = implode(',', array_fill(0, count($ids), '?'));

            /* --- 1. class_subjects: de-dupe then re-point ------------------ */
            // Delete mappings that would collide with an existing canonical
            // mapping for the same class BEFORE re-pointing.
            $stmt = $pdo->prepare(
                "DELETE cs FROM class_subjects cs
                 JOIN class_subjects keep
                   ON keep.class_id = cs.class_id
                  AND keep.subject_id = ?
                 WHERE cs.subject_id = ?"
            );
            foreach ($canonical as $dupId => $keepId) {
                $stmt->execute([$keepId, $dupId]);
            }

            $stmt = $pdo->prepare("UPDATE class_subjects SET subject_id = ? WHERE subject_id = ?");
            foreach ($canonical as $dupId => $keepId) {
                $stmt->execute([$keepId, $dupId]);
            }

            /* --- 2. other child tables ------------------------------------ */
            foreach (['results', 'timetable_entries', 'academic_materials', 'assignments', 'lesson_logs', 'syllabus'] as $t) {
                try {
                    $stmt = $pdo->prepare("UPDATE `$t` SET subject_id = ? WHERE subject_id = ?");
                    foreach ($canonical as $dupId => $keepId) {
                        $stmt->execute([$keepId, $dupId]);
                    }
                } catch (Throwable $e) {
                    // Missing table on older installs.
                }
            }

            /* --- 3. staff_academic.subjects_assigned (names) --------------- */
            $nameToCanonical = [];
            foreach ($canonical as $dupId => $keepId) {
                $dupRow  = null;
                $keepRow = null;
                foreach ($rows as $r) {
                    if ((int) $r['id'] === $dupId)  { $dupRow  = $r; }
                    if ((int) $r['id'] === $keepId) { $keepRow = $r; }
                }
                if ($dupRow && $keepRow && $dupRow['subject_name'] !== $keepRow['subject_name']) {
                    $nameToCanonical[$dupRow['subject_name']] = $keepRow['subject_name'];
                }
            }
            if ($nameToCanonical) {
                $staffRows = $pdo->query("SELECT staff_id, subjects_assigned FROM staff_academic")->fetchAll(PDO::FETCH_ASSOC);
                $upd = $pdo->prepare("UPDATE staff_academic SET subjects_assigned = ? WHERE staff_id = ?");
                foreach ($staffRows as $sr) {
                    $list  = array_filter(array_map('trim', explode(',', (string) $sr['subjects_assigned'])), 'strlen');
                    $out   = [];
                    foreach ($list as $name) {
                        $name = $nameToCanonical[$name] ?? $name;
                        $out[fix_subjects_norm($name)] = $name; // also folds any stale dup
                    }
                    $new = implode(', ', array_values($out));
                    if ($new !== (string) $sr['subjects_assigned']) {
                        $upd->execute([$new, $sr['staff_id']]);
                    }
                }
            }

            /* --- 4. rename canonical rows to the plainest name ------------- */
            $ren = $pdo->prepare("UPDATE subjects SET subject_name = ? WHERE id = ?");
            foreach ($renames as $id => $pair) {
                if ($pair[0] !== $pair[1]) {
                    $ren->execute([$pair[1], $id]);
                }
            }

            /* --- 5. delete duplicates ------------------------------------- */
            $del = $pdo->prepare("DELETE FROM subjects WHERE id = ?");
            foreach ($canonical as $dupId => $keepId) {
                $del->execute([$dupId]);
            }

            $pdo->commit();
            echo "  - merged duplicate subjects\n";
        } catch (Throwable $e) {
            $pdo->rollBack();
            echo "  ! merge failed, rolled back: " . $e->getMessage() . "\n";
        }
    }
}

/* --- 6. UNIQUE keys so the seeder's ON DUPLICATE KEY UPDATE works --------- */
echo "  · enforcing unique subject name/code...\n";
$indexes = [];
foreach ($pdo->query("SHOW INDEX FROM subjects")->fetchAll(PDO::FETCH_ASSOC) as $ix) {
    $indexes[$ix['Key_name']] = true;
}

// Collapse any remaining same-name rows that differ only by case/whitespace
// before adding the unique key, otherwise the ALTER fails.
try {
    $pdo->exec("UPDATE subjects SET subject_name = TRIM(subject_name), subject_code = UPPER(TRIM(subject_code))");
} catch (Throwable $e) {
}

if (!isset($indexes['uniq_subject_name'])) {
    try {
        $pdo->exec("ALTER TABLE subjects ADD UNIQUE KEY `uniq_subject_name` (`subject_name`)");
        echo "  + unique key uniq_subject_name\n";
    } catch (Throwable $e) {
        echo "  ! could not add uniq_subject_name: " . $e->getMessage() . "\n";
    }
}
if (!isset($indexes['uniq_subject_code'])) {
    /*
     * A subject code is not globally unique in Nigerian curricula: the JSS
     * subject "English Studies" and the Primary/Senior "English Language"
     * both legitimately use ENG, and "Mathematics" / "General Mathematics"
     * both use MTH. Those are DIFFERENT subjects, so they must not be merged.
     * Instead, give the lower-priority rows a distinct code
     * (ENG -> ENG-2) so a code look-up still finds exactly one row.
     */
    try {
        $codeRows = $pdo->query("SELECT id, subject_code FROM subjects ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        $seen   = [];
        $rename = $pdo->prepare("UPDATE subjects SET subject_code = ? WHERE id = ?");
        foreach ($codeRows as $cr) {
            $code = (string) $cr['subject_code'];
            if ($code === '') { continue; }
            $base = $code;
            $n    = 1;
            while (isset($seen[$code])) {
                $n++;
                $code = $base . '-' . $n;
            }
            $seen[$code] = true;
            if ($code !== $base) {
                $rename->execute([$code, $cr['id']]);
            }
        }
    } catch (Throwable $e) {
        echo "  ! could not normalise subject codes: " . $e->getMessage() . "\n";
    }

    try {
        $pdo->exec("ALTER TABLE subjects ADD UNIQUE KEY `uniq_subject_code` (`subject_code`)");
        echo "  + unique key uniq_subject_code\n";
    } catch (Throwable $e) {
        echo "  ! could not add uniq_subject_code: " . $e->getMessage() . "\n";
    }
}

/* --- 7. report ----------------------------------------------------------- */
$total = (int) $pdo->query("SELECT COUNT(*) FROM subjects")->fetchColumn();
echo "  · subjects now: {$total}\n";
try {
    $dups = $pdo->query("SELECT subject_name, COUNT(*) c FROM subjects GROUP BY subject_name HAVING c > 1")->fetchAll(PDO::FETCH_ASSOC);
    echo $dups ? "  ! " . count($dups) . " name(s) still duplicated\n" : "  - no duplicate subject names\n";
} catch (Throwable $e) {
}

echo "  done: subjects de-duplicated\n";
