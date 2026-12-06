<?php
/**
 * Parent portal query helpers.
 *
 * The parent pages assumed columns that do not exist in this deployment
 * (students.full_name, parent_student.relationship, etc.). These helpers
 * centralise the correct SQL so every page agrees.
 */

require_once __DIR__ . '/Database.php';

if (!function_exists('student_fullname_sql')) {
    /**
     * SQL expression for a student's display name on an aliased table.
     *
     * @param Database $db
     * @param string   $alias e.g. 's'
     * @return string
     */
    function student_fullname_sql(Database $db, string $alias = 's'): string
    {
        if ($db->hasColumn('students', 'full_name')) {
            return "{$alias}.full_name";
        }
        return "TRIM(CONCAT_WS(' ', {$alias}.first_name, {$alias}.last_name))";
    }
}

if (!function_exists('parent_children')) {
    /**
     * Returns the children linked to a parent, with class information.
     *
     * @param Database $db
     * @param int      $parentId
     * @return array
     */
    function parent_children(Database $db, int $parentId): array
    {
        $name = student_fullname_sql($db, 's');
        $sql = "SELECT s.id, s.uuid, s.student_id, s.admission_no, s.first_name, s.middle_name,
                       s.last_name, s.gender, s.date_of_birth, s.passport, s.status,
                       $name AS full_name,
                       sa.class_id, sa.arm, sa.current_class, sa.current_session,
                       c.class_name
                FROM parent_student ps
                JOIN students s ON ps.student_id = s.id
                LEFT JOIN student_academic sa ON s.id = sa.student_id
                LEFT JOIN classes c ON sa.class_id = c.id
                WHERE ps.parent_id = :pid
                ORDER BY s.first_name ASC";

        $db->query($sql);
        $db->bind(':pid', $parentId);
        return $db->resultSet() ?: [];
    }
}

if (!function_exists('parent_owns_student')) {
    /**
     * True when the given student is linked to this parent.
     */
    function parent_owns_student(Database $db, int $parentId, int $studentId): bool
    {
        $db->query("SELECT 1 AS ok FROM parent_student WHERE parent_id = :pid AND student_id = :sid LIMIT 1");
        $db->bind(':pid', $parentId);
        $db->bind(':sid', $studentId);
        return (bool) $db->single();
    }
}

if (!function_exists('parent_relationship_sql')) {
    /**
     * The parent_student table has no relationship column in this deployment.
     * Falls back to a harmless literal so pages can always render a label.
     */
    function parent_relationship_sql(Database $db, string $alias = 'ps'): string
    {
        if ($db->hasColumn('parent_student', 'relationship')) {
            return "{$alias}.relationship";
        }
        return "'Parent / Guardian'";
    }
}
