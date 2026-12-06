<?php
/**
 * Migration 022 — let a CLASS TEACHER correct learner details.
 *
 * The staff portal now has `/staff/students/edit/<student>` (class teacher of
 * that class only, enforced server-side). Access is decided by
 * `classes.class_teacher_id`, NOT by the role permission alone — a teacher with
 * no class can never reach a learner.
 *
 * The `students` permission already exists on every staff role, but the
 * `can_edit` column was only set on some of them. This grants `can_edit` for the
 * `students` module to the staff roles whose job is teaching (class_teacher,
 * teacher, exam_officer), leaving roles such as librarian/nurse untouched.
 *
 * Idempotent: safe to re-run.
 */
return function (PDO $pdo): void {
    $slugs = ['class_teacher', 'teacher', 'exam_officer'];

    $roles = $pdo->prepare("SELECT id, role_slug FROM roles WHERE role_type = 'staff' AND role_slug = ?");
    $has   = $pdo->prepare("SELECT id, can_view, can_edit FROM permissions WHERE role_id = ? AND module_slug = 'students' LIMIT 1");
    $ins   = $pdo->prepare("INSERT INTO permissions (role_id, module_slug, can_view, can_edit)
                            VALUES (?, 'students', 1, 1)");
    $upd   = $pdo->prepare("UPDATE permissions SET can_view = 1, can_edit = 1 WHERE id = ?");

    foreach ($slugs as $slug) {
        $roles->execute([$slug]);
        foreach ($roles->fetchAll(PDO::FETCH_OBJ) as $role) {
            $has->execute([(int) $role->id]);
            $row = $has->fetch(PDO::FETCH_OBJ);
            if ($row) {
                $upd->execute([(int) $row->id]);
                echo "  ~ {$slug}: students edit granted\n";
            } else {
                $ins->execute([(int) $role->id]);
                echo "  + {$slug}: students permission added\n";
            }
        }
    }
};
