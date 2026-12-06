<?php
/**
 * Shared snippet for the materials forms: the teacher's OWN class+subject
 * pairs, instead of "every subject of every assigned class".
 *
 * Usage (after $db and $staff_id exist):
 *   require __DIR__ . '/assignment-scope.php';
 *   // $subjs  => objects (id, subject_name)
 *   // $cls    => class rows (id, class_name, arm, display_name)
 *   // $pairs  => [ classId => [subjectId, ...] ]
 */
$materialsScope = ['subjects' => [], 'classes' => [], 'pairs' => []];

$materialsClasses = staffTeachingClasses($db, (int) $staff_id);
$subjectMap = [];

foreach ($materialsClasses as $class) {
    $cid = (int) $class->id;
    $materialsScope['classes'][] = $class;
    $materialsScope['pairs'][$cid] = [];

    foreach (staffSubjectsForClass($db, (int) $staff_id, $cid) as $s) {
        $sid = (int) $s->id;
        $materialsScope['pairs'][$cid][] = $sid;
        if (!isset($subjectMap[$sid])) {
            $subjectMap[$sid] = (object) ['id' => $sid, 'subject_name' => $s->subject_name];
        }
    }
}

$subjectMap = array_values($subjectMap);
usort($subjectMap, static fn($a, $b) => strcasecmp($a->subject_name, $b->subject_name));

$subjs = $subjectMap;
$cls   = $materialsScope['classes'];
$pairs = $materialsScope['pairs'];
