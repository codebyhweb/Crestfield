<?php 
require_once '../../core/functions.php';
require_once '../../core/Database.php';
require_once '../layout.php';

// Auth Guard
if(!isset($_SESSION['student_id'])) { header("Location: ../auth/login"); exit(); }

$db = new Database();
$sid = $_SESSION['student_id'];

// Build the SELECT list from the live schema. The production database and this
// code base have drifted before (e.g. `student_parents` gained parent_name /
// parent_phone / parent_relationship in a later migration). Naming a column
// that does not exist there is an uncaught PDOException and a blank 500 page,
// so any missing optional column is skipped instead of fatal.
$profileColumns = static function (Database $db, string $table, string $alias, array $cols): array {
    $have = $db->columns($table);
    if (empty($have)) {
        return [];
    }
    $out = [];
    foreach ($cols as $col) {
        if (in_array($col, $have, true)) {
            $out[] = "`{$alias}`.`{$col}` AS `{$col}`";
        } else {
            // Keep the alias present so the template's property reads stay sane.
            $out[] = "NULL AS `{$col}`";
        }
    }
    return $out;
};

$selectParts = ['`s`.`id` AS `id`', '`s`.`uuid` AS `uuid`'];
$selectParts = array_merge($selectParts, $profileColumns($db, 'students', 's', [
    'student_id', 'admission_no', 'admission_number', 'admission_year',
    'first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth',
    'passport', 'username', 'status', 'created_at',
]));
$selectParts[] = "TRIM(CONCAT_WS(' ', `s`.`first_name`, `s`.`last_name`)) AS `full_name`";
$selectParts = array_merge($selectParts, $profileColumns($db, 'student_academic', 'sa', [
    'class_id', 'current_class', 'arm', 'current_session',
    'entry_class', 'admission_date', 'boarding_type',
]));
$selectParts = array_merge($selectParts, $profileColumns($db, 'student_parents', 'sp', [
    'parent_name', 'parent_phone', 'parent_relationship',
    'father_name', 'father_phone', 'father_occupation',
    'mother_name', 'mother_phone', 'mother_occupation',
]));
$selectParts = array_merge($selectParts, $profileColumns($db, 'student_contact', 'sc', [
    'residential_address', 'state_of_origin', 'lga',
]));
$selectParts = array_merge($selectParts, $profileColumns($db, 'classes', 'c', ['class_name']));

// joined `*.id` columns would otherwise shadow students.id
$db->query("SELECT " . implode(",\n                   ", $selectParts) . "
            FROM students s
            LEFT JOIN student_academic sa ON s.id = sa.student_id
            LEFT JOIN student_parents sp ON s.id = sp.student_id
            LEFT JOIN student_contact sc ON s.id = sc.student_id
            LEFT JOIN classes c ON sa.class_id = c.id
            WHERE s.id = :sid
            LIMIT 1");
$db->bind(':sid', $sid);
$student = $db->single();

if (!$student) {
    setFlashAndReload('Student record not found.', 'error', '/student/dashboard');
}

render_student_header("My Profile");

// The profile body lives in a partial. A deployment that uploaded index.php
// but missed the partial produced:
//   Warning: require(...): Failed to open stream: No such file
//   Fatal error: Failed opening required ...
// `require` on a missing file is a fatal Error, and on shared hosting it is
// NOT catchable in every configuration. Check first and degrade deliberately.
//
// NOTE: the partial is named without a leading underscore on purpose — some
// deploy/sync tools skip `_`-prefixed files, which caused a production 500.
$profileBody = __DIR__ . '/profile-body.php';

if (!is_file($profileBody)) {
    // Tolerate a deploy that still has the previous name.
    $profileBody = is_file(__DIR__ . '/_body.php') ? __DIR__ . '/_body.php' : '';
}

if ($profileBody === '') {
    error_log('[student/profile] profile-body.php missing next to ' . __FILE__);
    ?>
    <div class="card m-0">
        <h3 class="m-0 mb-3">Profile temporarily unavailable</h3>
        <p class="m-0 text-sm text-[#5a6678]">
            This record is being updated by the school registry. Please check back shortly,
            or contact the school office if this continues.
        </p>
    </div>
    <?php
} else {
    // Render the profile body defensively: a schema/data difference on one
    // deployment must not turn the learner's own record into a blank 500 page.
    try {
        require $profileBody;
    } catch (Throwable $e) {
        error_log('[student/profile] ' . get_class($e) . ': ' . $e->getMessage()
            . ' @ ' . $e->getFile() . ':' . $e->getLine());

        // Diagnostics: only when explicitly requested (?diag=1) or when debugging
        // is on. Never leak paths/SQL to a learner in normal operation.
        $showDetail = (defined('APP_DEBUG') && APP_DEBUG) || (($_GET['diag'] ?? '') === '1');
        ?>
        <div class="card m-0">
            <h3 class="m-0 mb-3">Profile temporarily unavailable</h3>
            <p class="m-0 text-sm text-[#5a6678]">
                We could not load part of your record. The school registry has been notified.
                Please try again, or contact the school office if this continues.
            </p>
            <?php if ($showDetail): ?>
                <pre class="mt-4 p-3 rounded-xl text-xs overflow-auto" style="background:#f7f8fa;color:#b91c1c;white-space:pre-wrap;"><?php
                    echo htmlspecialchars(
                        get_class($e) . ': ' . $e->getMessage()
                        . "\n\nat " . $e->getFile() . ':' . $e->getLine()
                        . "\n\n" . $e->getTraceAsString(),
                        ENT_QUOTES, 'UTF-8'
                    );
                ?></pre>
            <?php endif; ?>
        </div>
        <?php
    }
}

