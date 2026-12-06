<?php
/**
 * /manage/results/class-settings/{class uuid}
 *
 * DEPRECATED — kept only so old links and bookmarks do not 404.
 *
 * Assessment is now configured PER LEVEL (Nursery / Primary / Junior / Senior)
 * in /manage/results/assessment-structure. Each class follows its level's
 * structure via `classes.assessment_level`, so a per-class override here would
 * be a second source of truth that the score sheets ignore. This page simply
 * forwards to the level that owns this class.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Assessment.php';
require_once __DIR__ . '/../layout.php';

confirmAdminLogin();

$db = new Database();

adminRouteCanonicalize('class-settings.php');
$classUuid = adminRouteIdentifier('class-settings.php');
if ($classUuid === '') {
    redirect('/manage/results', 'Class identification missing.', 'error');
}

$db->query("SELECT class_name, arm FROM classes WHERE uuid = :uuid LIMIT 1");
$db->bind(':uuid', $classUuid);
$class = $db->single();

if (!$class) {
    redirect('/manage/results', 'Class record not found.', 'error');
}

$className = trim((string) ($class->class_name ?? '') . ' ' . (string) ($class->arm ?? ''));
setFlashAndReload(
    "Assessment is now set per class. Open {$className} in Assessment Structure to change its tests and exams.",
    'success',
    '/manage/results/assessment-structure'
);
