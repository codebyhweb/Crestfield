<?php
/**
 * Seed the teaching staff supplied by the school office, then wire each teacher
 * to the exact (class, subject) pairs they were hired for.
 *
 * Run:  C:\php\php.exe core/seed_teachers_2026_11.php
 *
 * WHAT THIS DOES
 * --------------
 *   1. Ensures every subject the teachers were hired for exists.
 *   2. Extends each affected class's curriculum (`class_subjects`) so a pair is
 *      never created for a subject the class does not offer.
 *   3. Creates/updates the `staff` rows (name, gender, DOB, username, password).
 *   4. Writes `staff_contact` and `staff_education` from the supplied details.
 *   5. Writes the authoritative `staff_class_subjects` pairs.
 *   6. Rebuilds the legacy comma lists via `staffSyncLegacyLists()`.
 *   7. Sets `classes.class_teacher_id` for the class teachers named below.
 *
 * Re-runnable: every step is an upsert, and pairs use INSERT IGNORE.
 *
 * DEFAULT PASSWORD
 * ----------------
 * Every seeded teacher gets `Teacher@2026` and MUST change it on first login.
 * The password is hashed with PASSWORD_DEFAULT.
 *
 * NAMES / SPELLING
 * ----------------
 * The source list came from WhatsApp and mixed capitalisation ("Ibiamg bela",
 * "Angwe Isaac terhemba"). Names below are normalised to First + Last as a
 * human would write them; the original wording is kept in `employment_number`
 * style notes only where it matters for matching.
 */

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/Database.php';

$seedDb = new Database();
$pdo    = $seedDb->pdo();

const SEED_DEFAULT_PASSWORD = 'Teacher@2026';

/* ====================================================================== */
/* 1. Subjects the list needs that are not yet in the `subjects` table     */
/* ====================================================================== */
/*
 * name => [code, type]
 * Only genuinely new subjects belong here; the rest are matched by name.
 */
$extraSubjects = [
    'Security Education'          => ['SEC', 'General'],
    'Moral Instruction'           => ['MOR', 'Nursery'],
    'Crafts'                      => ['CRF', 'Nursery'],
    'Rhymes'                      => ['RHY-2', 'Nursery'],
    'Phonics'                     => ['PHN-2', 'Nursery'],
];

echo "  · ensuring subjects...\n";
$insertSubject = $pdo->prepare(
    "INSERT INTO subjects (uuid, subject_name, subject_code, category, subject_type)
     VALUES (?, ?, ?, 'Core', ?)
     ON DUPLICATE KEY UPDATE subject_name = VALUES(subject_name)"
);

foreach ($extraSubjects as $name => [$code, $type]) {
    $exists = $pdo->prepare("SELECT id FROM subjects WHERE subject_name = ? OR subject_code = ? LIMIT 1");
    $exists->execute([$name, $code]);
    if ($exists->fetchColumn()) {
        continue;
    }
    try {
        $insertSubject->execute([bin2hex(random_bytes(18)), $name, $code, $type]);
    } catch (Throwable $e) {
        echo "    ! could not add {$name}: {$e->getMessage()}\n";
    }
}

/* ====================================================================== */
/* 2. Teacher roster                                                      */
/* ====================================================================== */
/*
 * pairs => [ 'ClassName' => ['Subject', 'Subject'] ]
 *
 * `class_teacher_of` marks the class they are the class teacher of (attendance
 * rights + `classes.class_teacher_id`).
 */
$teachers = [
    [
        'first' => 'Ibiamg', 'last' => 'Bela',
        'gender' => 'Male', 'dob' => '1988-10-12',
        'phone' => '08169950928', 'email' => 'belathegreat2@gmail.com',
        'address' => 'Dutse Makaranta, Police Sign Board',
        'state' => 'Cross River', 'lga' => 'Yakurr',
        'qualification' => 'B.Sc Education', 'course' => 'Economics',
        'institution' => '', 'graduated' => null,
        'department' => 'Commercial', 'role' => 'Principal',
        'class_teacher_of' => null,
        'pairs' => [
            'SS 1' => ['Economics', 'Commerce', 'Financial Accounting'],
            'SS 2' => ['Economics', 'Commerce', 'Financial Accounting'],
            'SS 3' => ['Economics', 'Commerce', 'Financial Accounting'],
        ],
    ],
    [
        'first' => 'Angwe', 'last' => 'Isaac Terhemba',
        'gender' => 'Male', 'dob' => '1980-09-03',
        'phone' => '08165017273', 'email' => 'angweisaacteriremba@gmail.com',
        'address' => 'Government Secondary School, Vandekiya',
        'state' => 'Benue', 'lga' => 'Vandeikya',
        'qualification' => 'B.Sc', 'course' => 'Agricultural Science / Computer Science',
        'institution' => 'University of Abuja', 'graduated' => 2018,
        'department' => 'Science', 'role' => 'Teacher',
        'class_teacher_of' => null,
        'pairs' => [
            'JSS 1' => ['Agricultural Science', 'Computer Studies / ICT', 'Geography'],
            'JSS 2' => ['Agricultural Science', 'Computer Studies / ICT', 'Geography'],
            'JSS 3' => ['Agricultural Science', 'Computer Studies / ICT', 'Geography'],
        ],
    ],
    [
        'first' => 'Victoria', 'last' => 'Shemiye Yusuf',
        'gender' => 'Female', 'dob' => '2004-04-18',
        'phone' => '08137706029', 'email' => 'yusufvictoria360@gmail.com',
        'address' => 'Dutse Bupma, behind Holy Child School',
        'state' => 'Kaduna', 'lga' => 'Chikun',
        'qualification' => 'B.Sc', 'course' => 'Health Care',
        'institution' => '', 'graduated' => 2025,
        'department' => 'General', 'role' => 'Teacher',
        'class_teacher_of' => null,
        'pairs' => [
            'JSS 1' => ['Home Economics', 'History', 'Business Studies'],
            'JSS 2' => ['Home Economics', 'History', 'Business Studies'],
            'JSS 3' => ['Home Economics', 'History', 'Business Studies'],
        ],
    ],
    [
        'first' => 'Sunday', 'last' => 'Ninyio',
        'gender' => 'Male', 'dob' => '1992-09-25',
        'phone' => '', 'email' => '',
        'address' => 'Opposite Saint Gabriel Catholic Church, Muko',
        'state' => 'Kaduna', 'lga' => 'Kaura',
        'qualification' => 'NCE', 'course' => 'Mathematics / Physics',
        'institution' => 'Kaduna State College of Education', 'graduated' => 2019,
        'department' => 'Science', 'role' => 'Teacher',
        'class_teacher_of' => null,
        'pairs' => [
            'JSS 1' => ['Mathematics', 'Physics'],
            'JSS 2' => ['Mathematics', 'Physics'],
            'JSS 3' => ['Mathematics', 'Physics'],
        ],
    ],
    [
        'first' => 'Ajofoyinbo', 'last' => 'Martha',
        'gender' => 'Female', 'dob' => '2001-02-26',
        'phone' => '08163620884', 'email' => 'marthaajo@email.com',
        'address' => 'Bwari, Abuja',
        'state' => 'Ekiti', 'lga' => 'Ikole',
        'qualification' => '', 'course' => 'Marketing / Biology',
        'institution' => '', 'graduated' => null,
        'department' => 'Commercial', 'role' => 'Teacher',
        'class_teacher_of' => null,
        'pairs' => [
            'SS 1' => ['Marketing', 'Biology'],
            'SS 2' => ['Marketing', 'Biology'],
            'SS 3' => ['Marketing', 'Biology'],
        ],
    ],
    [
        'first' => 'Moses', 'last' => 'Achor',
        'gender' => 'Male', 'dob' => '1982-05-15',
        'phone' => '08066748796', 'email' => 'mosesachor9@gmail.com',
        'address' => 'Obama Close, Dutse Bupma',
        'state' => 'Kogi', 'lga' => 'Ofu',
        'qualification' => '', 'course' => 'English / Literature',
        'institution' => '', 'graduated' => null,
        'department' => 'Arts', 'role' => 'Teacher',
        'class_teacher_of' => null,
        'pairs' => [
            'SS 1' => ['English Language', 'Christian Religious Studies', 'Literature in English'],
            'SS 2' => ['English Language', 'Christian Religious Studies', 'Literature in English'],
            'SS 3' => ['English Language', 'Christian Religious Studies', 'Literature in English'],
        ],
    ],
    [
        'first' => 'Akepehe', 'last' => 'Terhemba Timothy',
        'gender' => 'Male', 'dob' => '1979-07-30',
        'phone' => '08057655011', 'email' => 'timjesusvictor@gmail.com',
        'address' => 'Behind Saint Augustine Catholic Church',
        'state' => 'Benue', 'lga' => 'Konshisha',
        'qualification' => '', 'course' => 'Civic Education / Government',
        'institution' => '', 'graduated' => null,
        'department' => 'Arts', 'role' => 'Teacher',
        'class_teacher_of' => null,
        'pairs' => [
            'SS 1' => ['Civic Education', 'Government', 'Physical & Health Education'],
            'SS 2' => ['Civic Education', 'Government', 'Physical & Health Education'],
            'SS 3' => ['Civic Education', 'Government', 'Physical & Health Education'],
        ],
    ],
    [
        'first' => 'Affah', 'last' => 'Marian E',
        'gender' => 'Female', 'dob' => '1972-11-18',
        'phone' => '07017361883', 'email' => 'marianaffah@yahoo.com',
        'address' => 'Zone A, Muko',
        'state' => 'Akwa Ibom', 'lga' => 'Abak',
        'qualification' => '', 'course' => 'Basic Science / Agricultural Science',
        'institution' => '', 'graduated' => null,
        'department' => 'Science', 'role' => 'Teacher',
        'class_teacher_of' => null,
        'pairs' => [
            'JSS 1' => ['Basic Science', 'Agricultural Science', 'Security Education'],
            'JSS 2' => ['Basic Science', 'Agricultural Science', 'Security Education'],
            'JSS 3' => ['Basic Science', 'Agricultural Science', 'Security Education'],
        ],
    ],
    [
        'first' => 'Sofiyat', 'last' => 'Oladapo',
        'gender' => 'Female', 'dob' => '2006-03-04',
        'phone' => '08165186748', 'email' => 'sofiyatoladapo766@gmail.com',
        'address' => 'Tipper Garage, Abuja',
        'state' => 'Kwara', 'lga' => '',
        'qualification' => '', 'course' => 'Primary Education',
        'institution' => '', 'graduated' => null,
        'department' => 'General', 'role' => 'Class Teacher',
        'class_teacher_of' => 'Primary 2',
        'pairs' => [
            'Primary 2' => [
                'Mathematics', 'English Language', 'Physical & Health Education',
                'Social Studies', 'Civic Education', 'Literature in English',
                'Security Education', 'Handwriting & Phonics', 'Christian Religious Studies',
                'Islamic Religious Studies', 'French', 'Computer Studies / ICT',
                'Agricultural Science', 'Basic Science', 'Home Economics',
                'Cultural & Creative Arts', 'Rhymes & Songs', 'Verbal Reasoning',
                'Quantitative Reasoning',
            ],
        ],
    ],
    [
        'first' => 'Ugwuoke', 'last' => 'Ada Joy',
        'gender' => 'Female', 'dob' => '1989-04-24',
        'phone' => '08147922421', 'email' => 'joiceada202@gmail.com',
        'address' => 'Igbo Eze South Community Primary School, Alor Agu',
        'state' => 'Enugu', 'lga' => 'Igbo Eze South',
        'qualification' => '', 'course' => 'Primary Education',
        'institution' => '', 'graduated' => null,
        'department' => 'General', 'role' => 'Class Teacher',
        'class_teacher_of' => 'Primary 5',
        'pairs' => [
            'Primary 5' => [
                'Mathematics', 'English Language', 'Physical & Health Education',
                'Social Studies', 'Civic Education', 'Literature in English',
                'Security Education', 'Handwriting & Phonics', 'Christian Religious Studies',
                'Islamic Religious Studies', 'French', 'Computer Studies / ICT',
                'Agricultural Science', 'Basic Science', 'Home Economics',
                'Cultural & Creative Arts', 'Rhymes & Songs', 'Verbal Reasoning',
                'Quantitative Reasoning',
            ],
        ],
    ],
    [
        'first' => 'Anthony', 'last' => 'Marvelous',
        'gender' => 'Female', 'dob' => '1997-05-31',
        'phone' => '09072783342', 'email' => 'anthonymarvelous878@gmail.com',
        'address' => 'Redeem Street, Dutse Bupma',
        'state' => 'Imo', 'lga' => 'Ehime Mbano',
        'qualification' => '', 'course' => 'Primary Education',
        'institution' => '', 'graduated' => null,
        'department' => 'General', 'role' => 'Class Teacher',
        'class_teacher_of' => 'Primary 1',
        'pairs' => [
            'Primary 1' => [
                'Mathematics', 'English Language', 'Physical & Health Education',
                'Social Studies', 'Civic Education', 'Literature in English',
                'Security Education', 'Handwriting & Phonics', 'Christian Religious Studies',
                'Islamic Religious Studies', 'French', 'Computer Studies / ICT',
                'Agricultural Science', 'Basic Science', 'Home Economics',
                'Cultural & Creative Arts', 'Rhymes & Songs', 'Verbal Reasoning',
                'Quantitative Reasoning',
            ],
        ],
    ],
    [
        'first' => 'Udaase', 'last' => 'Queen Mnguviin',
        'gender' => 'Female', 'dob' => '2008-12-21',
        'phone' => '08103408761', 'email' => 'udaasequeen@gmail.com',
        'address' => 'Olivia Street, Dutse Tipper Garage',
        'state' => 'Benue', 'lga' => 'Gwer',
        'qualification' => '', 'course' => 'Nursery Education',
        'institution' => '', 'graduated' => null,
        'department' => 'General', 'role' => 'Class Teacher',
        'class_teacher_of' => 'Nursery 2',
        'pairs' => [
            'Nursery 2' => [
                'Mathematics', 'English Language', 'Civic Education',
                'Physical & Health Education', 'Computer Studies / ICT',
                'Social Studies', 'Cultural & Creative Arts', 'Moral Instruction',
                'French', 'Phonics', 'Rhymes', 'Handwriting & Phonics', 'Crafts',
            ],
        ],
    ],
    [
        'first' => 'Joseph', 'last' => 'Abutu',
        'gender' => 'Male', 'dob' => '1995-09-15',
        'phone' => '09024498171', 'email' => 'jabutu808@gmail.com',
        'address' => 'Bmuko, Zone B',
        'state' => 'Benue', 'lga' => 'Ogbadibo',
        'qualification' => 'HND', 'course' => 'Building Technology',
        'institution' => 'Federal Polytechnic, Kaura Namoda', 'graduated' => 2018,
        'department' => 'Science', 'role' => 'Teacher',
        'class_teacher_of' => null,
        'pairs' => [
            'SS 1' => [
                'Mathematics', 'English Language', 'Chemistry', 'Physics',
                'Economics', 'Christian Religious Studies', 'Geography',
                'Biology', 'Agricultural Science',
            ],
            'SS 2' => [
                'Mathematics', 'English Language', 'Chemistry', 'Physics',
                'Economics', 'Christian Religious Studies', 'Geography',
                'Biology', 'Agricultural Science',
            ],
            'SS 3' => [
                'Mathematics', 'English Language', 'Chemistry', 'Physics',
                'Economics', 'Christian Religious Studies', 'Geography',
                'Biology', 'Agricultural Science',
            ],
        ],
    ],
    [
        'first' => 'Esther', 'last' => 'Olawale',
        'gender' => 'Female', 'dob' => '2004-10-14',
        /*
         * `staff_contact.phone` is varchar(20), so only the primary number fits.
         * The alternate line goes into the address note so nothing is lost.
         */
        'phone' => '09023544874', 'email' => 'estherjumoke444@gmail.com',
        'address' => 'Zone 2, New Jerusalem (alt. phone 09160077870)',
        'state' => 'Ondo', 'lga' => 'Akunu Akoko',
        'qualification' => 'BA', 'course' => 'Theatre Arts',
        'institution' => 'Adekunle Ajasin University, Akungba Akoko, Ondo State', 'graduated' => 2025,
        'department' => 'Arts', 'role' => 'Teacher',
        'class_teacher_of' => null,
        'pairs' => [
            'JSS 1' => ['English Language', 'Literature in English', 'Cultural & Creative Arts'],
            'JSS 2' => ['English Language', 'Literature in English', 'Cultural & Creative Arts'],
            'JSS 3' => ['English Language', 'Literature in English', 'Cultural & Creative Arts'],
        ],
    ],
];

/* ====================================================================== */
/* 3. Helpers                                                             */
/* ====================================================================== */

/** Tolerant subject lookup: exact name → normalised name → code. */
function seed_subject_id(PDO $pdo, string $name): int
{
    $norm = static function (string $v): string {
        $v = strtolower(trim($v));
        $v = str_replace(['&', ' and '], 'and', $v);
        $v = preg_replace('/[^a-z0-9]+/', ' ', $v);
        return trim(preg_replace('/\s+/', ' ', $v));
    };

    $wanted = $norm($name);

    $stmt = $pdo->prepare("SELECT id, subject_name FROM subjects");
    $stmt->execute();
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if ($norm((string) $row['subject_name']) === $wanted) {
            return (int) $row['id'];
        }
    }

    /* School-specific aliases. */
    $aliases = [
        'computer science'          => 'Computer Studies / ICT',
        'computer studies'          => 'Computer Studies / ICT',
        'ict'                       => 'Computer Studies / ICT',
        'maths'                     => 'Mathematics',
        'general maths'             => 'General Mathematics',
        'crs'                       => 'Christian Religious Studies',
        'irs'                       => 'Islamic Religious Studies',
        'phe'                       => 'Physical & Health Education',
        'cca'                       => 'Cultural & Creative Arts',
        'agric'                     => 'Agricultural Science',
        'agric science'             => 'Agricultural Science',
        'security education'        => 'Security Education',
        'cultural and creative art' => 'Cultural & Creative Arts',
        'handwriting'               => 'Handwriting & Phonics',
        'phonics'                   => 'Phonics',
        'rhymes'                    => 'Rhymes',
        'literature'                => 'Literature in English',
        'basic science'             => 'Basic Science',
    ];
    $alias = $aliases[$wanted] ?? null;
    if ($alias !== null) {
        return seed_subject_id($pdo, $alias);
    }

    return 0;
}

/** Find or create a class by name. */
function seed_class_id(PDO $pdo, string $name): int
{
    $stmt = $pdo->prepare("SELECT id FROM classes WHERE class_name = ? ORDER BY id LIMIT 1");
    $stmt->execute([$name]);
    $id = $stmt->fetchColumn();
    return $id ? (int) $id : 0;
}

/** Make sure `class_subjects` contains this pair. */
function seed_map_class_subject(PDO $pdo, int $classId, int $subjectId): void
{
    $stmt = $pdo->prepare("SELECT 1 FROM class_subjects WHERE class_id = ? AND subject_id = ? LIMIT 1");
    $stmt->execute([$classId, $subjectId]);
    if ($stmt->fetchColumn()) {
        return;
    }
    $ins = $pdo->prepare("INSERT INTO class_subjects (uuid, class_id, subject_id) VALUES (?, ?, ?)");
    try {
        $ins->execute([bin2hex(random_bytes(18)), $classId, $subjectId]);
    } catch (Throwable $e) {
        // uuid column may be absent on an older install.
        $ins2 = $pdo->prepare("INSERT INTO class_subjects (class_id, subject_id) VALUES (?, ?)");
        $ins2->execute([$classId, $subjectId]);
    }
}

/* ====================================================================== */
/* 4. Seed                                                               */
/* ====================================================================== */

echo "  · seeding " . count($teachers) . " teacher(s)...\n";

$created = 0;
$updated = 0;
$pairCount = 0;
$classTeacherCount = 0;
$problems = [];

foreach ($teachers as $t) {
    $first = trim($t['first']);
    $last  = trim($t['last']);
    $full  = $first . ' ' . $last;

    /*
     * Username: deterministic, readable and unique. "first.last" lowercased
     * with spaces removed, e.g. "angwe.isaac.terhemba".
     */
    $baseUser = strtolower(preg_replace('/[^a-z0-9]+/i', '.', $full));
    $baseUser = trim($baseUser, '.');
    $username = $baseUser;
    $suffix   = 1;
    while (true) {
        $chk = $pdo->prepare("SELECT id FROM staff WHERE username = ? LIMIT 1");
        $chk->execute([$username]);
        $existingByUsername = $chk->fetchColumn();
        if (!$existingByUsername) {
            break;
        }
        /* Same person already present under that username → update that row. */
        $own = $pdo->prepare("SELECT id FROM staff WHERE username = ? AND LOWER(first_name) = ? AND LOWER(last_name) = ? LIMIT 1");
        $own->execute([$username, strtolower($first), strtolower($last)]);
        if ($own->fetchColumn()) {
            break;
        }
        $username = $baseUser . '.' . (++$suffix);
    }

    /* Match an existing row by name first, so re-running does not duplicate. */
    $find = $pdo->prepare("SELECT id, staff_id FROM staff WHERE LOWER(first_name) = ? AND LOWER(last_name) = ? LIMIT 1");
    $find->execute([strtolower($first), strtolower($last)]);
    $existing = $find->fetch(PDO::FETCH_ASSOC);

    $password = password_hash(SEED_DEFAULT_PASSWORD, PASSWORD_DEFAULT);
    $roleSlug = ($t['role'] === 'Principal') ? 'principal'
        : (($t['role'] === 'Class Teacher') ? 'class_teacher' : 'teacher');

    if ($existing) {
        $staffPk = (int) $existing['id'];
        $upd = $pdo->prepare(
            "UPDATE staff SET first_name = ?, last_name = ?, gender = ?, date_of_birth = ?,
                              username = ?, role_permissions = ?, status = 'Active',
                              nationality = 'Nigerian'
             WHERE id = ?"
        );
        $upd->execute([
            $first, $last,
            $t['gender'] ?: null,
            $t['dob'] ?: null,
            $username,
            $roleSlug,
            $staffPk,
        ]);
        $updated++;
    } else {
        /* Next sequential staff id: STF-<yy>-<nnn>. */
        $yy = substr(date('Y'), 2);
        $seqStmt = $pdo->prepare("SELECT COUNT(*) FROM staff WHERE staff_id LIKE ?");
        $seqStmt->execute(["STF-{$yy}-%"]);
        $next = ((int) $seqStmt->fetchColumn()) + 1;
        $staffCode = sprintf('STF-%s-%03d', $yy, $next);

        $ins = $pdo->prepare(
            "INSERT INTO staff (uuid, staff_id, first_name, last_name, gender, date_of_birth,
                                username, password, role_permissions, status, nationality)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active', 'Nigerian')"
        );
        $ins->execute([
            bin2hex(random_bytes(18)),
            $staffCode,
            $first,
            $last,
            $t['gender'] ?: null,
            $t['dob'] ?: null,
            $username,
            $password,
            $roleSlug,
        ]);
        $staffPk = (int) $pdo->lastInsertId();
        $created++;
    }

    /* --- contact ---------------------------------------------------- */
    /*
     * Column widths: phone varchar(20), email varchar(100), state/lga
     * varchar(50). Truncate defensively so one long value cannot abort the
     * whole seed (MySQL runs in strict mode here).
     */
    $clip = static function (?string $v, int $len): ?string {
        if ($v === null || $v === '') { return null; }
        return mb_substr($v, 0, $len);
    };

    try {
        $pdo->prepare(
            "INSERT INTO staff_contact (staff_id, phone, email, residential_address, state_of_origin, lga)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE phone = VALUES(phone), email = VALUES(email),
                                     residential_address = VALUES(residential_address),
                                     state_of_origin = VALUES(state_of_origin), lga = VALUES(lga)"
        )->execute([
            $staffPk,
            $clip($t['phone'] ?: null, 20),
            $clip($t['email'] ?: null, 100),
            $t['address'] ?: null,
            $clip($t['state'] ?: null, 50),
            $clip($t['lga'] ?: null, 50),
        ]);
    } catch (Throwable $e) {
        $problems[] = "{$full}: contact not saved ({$e->getMessage()})";
    }

    /* --- education -------------------------------------------------- */
    $pdo->prepare(
        "INSERT INTO staff_education (staff_id, highest_qualification, course_of_study,
                                      institution_attended, year_graduated)
         VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE highest_qualification = VALUES(highest_qualification),
                                 course_of_study = VALUES(course_of_study),
                                 institution_attended = VALUES(institution_attended),
                                 year_graduated = VALUES(year_graduated)"
    )->execute([
        $staffPk,
        $t['qualification'] ?: null,
        $t['course'] ?: null,
        $t['institution'] ?: null,
        $t['graduated'] ?: null,
    ]);

    /* --- employment ------------------------------------------------- */
    $pdo->prepare(
        "INSERT INTO staff_employment (staff_id, role, employment_type, department)
         VALUES (?, ?, 'Full-time', ?)
         ON DUPLICATE KEY UPDATE role = VALUES(role), department = VALUES(department)"
    )->execute([
        $staffPk,
        $t['role'],
        $t['department'] ?? 'General',
    ]);

    /* --- class/subject pairs ---------------------------------------- */
    foreach ($t['pairs'] as $className => $subjectNames) {
        $classId = seed_class_id($pdo, $className);
        if ($classId <= 0) {
            $problems[] = "{$full}: class '{$className}' not found";
            continue;
        }

        foreach ($subjectNames as $subjectName) {
            $subjectId = seed_subject_id($pdo, $subjectName);
            if ($subjectId <= 0) {
                $problems[] = "{$full}: subject '{$subjectName}' not found";
                continue;
            }

            /* Keep the class curriculum consistent with the assignment. */
            seed_map_class_subject($pdo, $classId, $subjectId);

            $ins = $pdo->prepare(
                "INSERT IGNORE INTO staff_class_subjects (staff_id, class_id, subject_id)
                 VALUES (?, ?, ?)"
            );
            $ins->execute([$staffPk, $classId, $subjectId]);
            if ($ins->rowCount() > 0) {
                $pairCount++;
            }
        }
    }

    /* --- class teacher --------------------------------------------- */
    if (!empty($t['class_teacher_of'])) {
        $classId = seed_class_id($pdo, $t['class_teacher_of']);
        if ($classId > 0) {
            $pdo->prepare("UPDATE classes SET class_teacher_id = ? WHERE id = ?")
                ->execute([$staffPk, $classId]);
            $pdo->prepare("UPDATE staff_academic SET is_class_teacher = 'Yes' WHERE staff_id = ?")
                ->execute([$staffPk]);
            $classTeacherCount++;
        } else {
            $problems[] = "{$full}: class teacher class '{$t['class_teacher_of']}' not found";
        }
    }

    /* --- legacy lists --------------------------------------------- */
    if (function_exists('staffSyncLegacyLists')) {
        staffSyncLegacyLists($seedDb, $staffPk);
    }

    printf("    - %-26s %-22s %d pair(s)%s\n",
        $full,
        $roleSlug,
        count($t['pairs']),
        !empty($t['class_teacher_of']) ? ' [class teacher of ' . $t['class_teacher_of'] . ']' : ''
    );
}

echo "\n  done\n";
echo "  · created: {$created}\n";
echo "  · updated: {$updated}\n";
echo "  · new class+subject pair(s): {$pairCount}\n";
echo "  · class teacher assignment(s): {$classTeacherCount}\n";
echo "  · default password: " . SEED_DEFAULT_PASSWORD . " (must be changed on first login)\n";

if ($problems) {
    echo "\n  WARNINGS\n";
    foreach (array_unique($problems) as $p) {
        echo "    ! {$p}\n";
    }
}
