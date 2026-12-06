<?php
/**
 * Student portal query helpers.
 *
 * The student pages historically assumed columns that do not exist in this
 * deployment (timetable_entries.class_id / staff_id / start_time, etc.).
 * These helpers centralise the real join paths so every page agrees.
 */

require_once __DIR__ . '/Database.php';

if (!function_exists('student_timetable_rows')) {
    /**
     * Returns timetable entries for a class, joined to the real supporting tables.
     *
     * Real schema:
     *   timetable_configs(id, uuid, class_id, session, term, days_active, ...)
     *   timetable_slots(id, config_id, period_no, label, start_time, end_time, is_break)
     *   timetable_entries(id, slot_id, day_of_week, subject_id, teacher_id, classroom_id)
     *   staff(id, first_name, last_name)
     *
     * NOTE: `timetable_configs` uses `session` (NOT `academic_session`) and
     * `timetable_slots` has `label` + `period_no` (NOT `slot_name`). Using the
     * wrong names threw "Unknown column" and blanked the whole timetable page.
     *
     * @param Database   $db
     * @param int        $classId
     * @param string|null $session
     * @param string|null $term
     * @param string|null $day     Optional single day filter.
     * @return array
     */
    function student_timetable_rows(Database $db, int $classId, ?string $session = null, ?string $term = null, ?string $day = null): array
    {
        $where = ['tc.class_id = :cid'];
        if ($session !== null && $session !== '') {
            $where[] = 'tc.session = :sess';
        }
        if ($term !== null && $term !== '') {
            $where[] = 'tc.term = :term';
        }
        if ($day !== null && $day !== '') {
            $where[] = 'te.day_of_week = :day';
        }

        $sql = "SELECT te.*, ts.period_no, ts.label AS slot_name, ts.start_time, ts.end_time, ts.is_break,
                       sub.subject_name, sub.subject_code,
                       st.first_name AS teacher_first, st.last_name AS teacher_last
                FROM timetable_entries te
                JOIN timetable_slots ts ON te.slot_id = ts.id
                JOIN timetable_configs tc ON ts.config_id = tc.id
                JOIN subjects sub ON te.subject_id = sub.id
                LEFT JOIN staff st ON te.teacher_id = st.id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY FIELD(te.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'),
                         ts.start_time ASC";

        $db->query($sql);
        $db->bind(':cid', $classId);
        if ($session !== null && $session !== '') {
            $db->bind(':sess', $session);
        }
        if ($term !== null && $term !== '') {
            $db->bind(':term', $term);
        }
        if ($day !== null && $day !== '') {
            $db->bind(':day', $day);
        }

        return $db->resultSet() ?: [];
    }
}

if (!function_exists('student_current_class_id')) {
    /**
     * Resolves the student's class id, preferring the DB over a stale session.
     *
     * NOTE: `student_academic` has no `id` column (its key is `student_id`), so
     * this must not ORDER BY id — doing so threw and made the helper silently
     * return the fallback for every learner.
     */
    function student_current_class_id(Database $db, int $studentId, $fallback = null)
    {
        try {
            $db->query("SELECT class_id FROM student_academic WHERE student_id = :sid LIMIT 1");
            $db->bind(':sid', $studentId);
            $row = $db->single();
            if ($row && !empty($row->class_id)) {
                return (int) $row->class_id;
            }
        } catch (Throwable $e) {
            // fall through
        }
        return $fallback !== null ? (int) $fallback : null;
    }
}

if (!function_exists('staff_fullname_sql')) {
    /**
     * SQL expression for a staff member's display name on an aliased table.
     *
     * The staff table stores first_name/last_name; older code assumed a
     * full_name column that does not exist in this deployment.
     *
     * @param Database $db
     * @param string   $alias e.g. 'st'
     * @return string
     */
    function staff_fullname_sql(Database $db, string $alias = 'st'): string
    {
        if ($db->hasColumn('staff', 'full_name')) {
            return "{$alias}.full_name";
        }
        return "TRIM(CONCAT_WS(' ', {$alias}.first_name, {$alias}.last_name))";
    }
}

if (!function_exists('staff_has_passport')) {
    /**
     * Whether the staff table has a passport/photo column.
     */
    function staff_has_passport(Database $db): bool
    {
        return $db->hasColumn('staff', 'passport');
    }
}

if (!function_exists('passport_url')) {
    /**
     * Public URL for a stored passport/photo value.
     *
     * The database stores a bare filename (e.g. "P_UPD_123_OGW_2026_0001.png").
     * Emitting that straight into an <img src> makes the browser resolve it
     * relative to the current page, so on /student/profile it requested
     * /student/P_UPD_....png — which the router answered with the HTML app
     * shell, leaving a broken image. Every portal must use this helper so the
     * prefix is applied consistently.
     *
     * Returns '' when there is no photo, so callers can fall back to initials.
     * Already-absolute values (http://, //, /, or a data: URI) and column
     * values that include a path are passed through unchanged.
     *
     * @param string|null $value Raw column value.
     * @param string      $dir   Directory holding the uploads.
     */
    function passport_url(?string $value, string $dir = '/assets/img/passports/'): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        // Absolute URL / site-root path / inline data — leave alone.
        if (preg_match('#^(https?:)?//#i', $value)
            || str_starts_with($value, '/')
            || str_starts_with($value, 'data:')) {
            return $value;
        }

        // Legacy rows stored the whole path instead of just the filename.
        if (str_contains($value, '/')) {
            $value = basename($value);
        }

        return rtrim($dir, '/') . '/' . rawurlencode($value);
    }
}