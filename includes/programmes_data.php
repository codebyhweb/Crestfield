<?php
/**
 * Catalogue and renderer for the 5 academic programme pathway pages.
 */

function get_programmes_catalogue(): array
{
    return [
        'primary-school' => [
            'number'      => '01',
            'slug'        => 'primary-school',
            'title'       => 'Primary Foundation',
            'age_band'    => 'Primary 1 – Primary 6 · Ages 5–10',
            'short_desc'  => 'Early literacy, numeracy, and curiosity-led learning for Primary 1–6.',
            'overview'    => 'Our Primary Foundation builds confident readers, articulate communicators, and inquisitive problem solvers. Every classroom balances structured Nigerian and international literacy/numeracy standards with hands-on discovery, creative arts, and attentive pastoral care.',
            'schedule'    => 'Mon–Fri · 7:45 AM – 2:30 PM',
            'assessment'  => 'Continuous Observation, Weekly Literacy/Maths Checks & Termly Reports',
            'class_size'  => 'Max 22 pupils per arm with class & assistant teachers',
            'subjects'    => [
                'English Language & Phonics',
                'Mathematics & Mental Arithmetic',
                'Basic Science & Nature Discovery',
                'ICT & Keyboarding Foundations',
                'Social Studies & Civic Values',
                'French & Nigerian Languages',
                'Creative Arts, Music & Handwriting',
                'Physical & Health Education',
            ],
            'outcomes'    => [
                ['title' => 'Reading Fluency Early', 'desc' => 'Guided phonics and comprehension clubs ensure every child reads confidently ahead of middle primary.'],
                ['title' => 'Numeracy Mastery', 'desc' => 'Concrete-to-abstract maths instruction removes math anxiety and sharpens reasoning.'],
                ['title' => 'Whole-Child Care', 'desc' => 'Dedicated homeroom mentors nurture manners, curiosity, teamwork, and self-discipline.'],
            ],
        ],
        'junior-secondary' => [
            'number'      => '02',
            'slug'        => 'junior-secondary',
            'title'       => 'Junior Secondary',
            'age_band'    => 'JSS 1 – JSS 3 · Ages 10–14',
            'short_desc'  => 'Broad core curriculum preparing JSS 1–3 students for BECE excellence.',
            'overview'    => 'The Junior Secondary pathway bridges childhood learning and specialised academic study. Students explore sciences, humanities, languages, business studies, and technology in dedicated subject rooms while developing strong study habits for the Basic Education Certificate Examination (BECE).',
            'schedule'    => 'Mon–Fri · 7:45 AM – 3:15 PM',
            'assessment'  => 'CA1, CA2, Practical Projects & Termly Examinations',
            'class_size'  => 'Max 25 students per arm with specialist subject teachers',
            'subjects'    => [
                'English Studies & Literature-in-English',
                'Mathematics',
                'Basic Science & Basic Technology',
                'Information & Communication Technology (ICT)',
                'Business Studies & Entrepreneurship',
                'Civic Education & Social Studies',
                'French & Nigerian Languages',
                'Agricultural Science & Home Economics',
            ],
            'outcomes'    => [
                ['title' => 'BECE Readiness', 'desc' => 'Structured mock assessments and past-question clinics build readiness from JSS 2 upward.'],
                ['title' => 'Subject Discovery', 'desc' => 'Guided aptitude profiling helps students choose the right Senior Secondary track in JSS 3.'],
                ['title' => 'Practical Skills', 'desc' => 'Weekly laboratory sessions and technology projects connect theory to real-world work.'],
            ],
        ],
        'senior-secondary' => [
            'number'      => '03',
            'slug'        => 'senior-secondary',
            'title'       => 'Senior Secondary',
            'age_band'    => 'SS 1 – SS 3 · Ages 14–18',
            'short_desc'  => 'Specialised Science, Arts, and Commercial tracks across SS 1–3.',
            'overview'    => 'Senior Secondary students choose one of three focused academic tracks — Science, Arts & Humanities, or Commercial & Business — paired with university career counselling, structured laboratory practicals, and intensive preparation for WAEC, NECO, and UTME.',
            'schedule'    => 'Mon–Fri · 7:45 AM – 3:45 PM (+ Guided Afternoon Clinics)',
            'assessment'  => 'Rigorous CA Testing, Practical Lab Grading & Mock WASSCE',
            'class_size'  => 'Track-based seminar groups with senior subject specialists',
            'subjects'    => [
                'Core: English, Mathematics, Civic Education, Trade/ICT',
                'Science: Biology, Chemistry, Physics, Further Maths',
                'Arts: Literature, Government, History, CRS / IRS',
                'Commercial: Financial Accounting, Commerce, Economics',
                'Geography & Agricultural Science',
                'Data Processing & Digital Productivity',
                'Oral English & Essay Writing Workshops',
                'University & Career Guidance Seminars',
            ],
            'outcomes'    => [
                ['title' => '98% WAEC Distinction Track', 'desc' => 'Consistent top-tier credits across English, Mathematics, and track electives.'],
                ['title' => 'University Placement', 'desc' => 'Dedicated JAMB/UTME subject combination advising and scholarship guidance.'],
                ['title' => 'Independent Research', 'desc' => 'Debate society, lab investigations, and seminar presentations sharpen university-ready habits.'],
            ],
        ],
        'stem-ict' => [
            'number'      => '04',
            'slug'        => 'stem-ict',
            'title'       => 'STEM & Digital Academy',
            'age_band'    => 'Cross-School Enrichment · Primary to SS 3',
            'short_desc'  => 'Practical science laboratories, robotics, coding, and digital fluency.',
            'overview'    => 'Embedded into our timetable and afternoon clubs, the STEM & Digital Academy equips every student with hands-on fluency in modern computing, scientific inquiry, electronics, and algorithmic problem solving — turning passive technology consumers into confident builders.',
            'schedule'    => 'Integrated Weekly Lab Periods + Afternoon Innovation Clubs',
            'assessment'  => 'Capstone Builds, Lab Notebooks & National STEM Competitions',
            'class_size'  => '1-to-1 workstation ratio in our 60-seat ICT & Robotics Lab',
            'subjects'    => [
                'Visual Block Coding & Python Fundamentals',
                'Web Design (HTML, CSS & Interactive Logic)',
                'Robotics, Sensors & Microcontrollers',
                'Physics, Chemistry & Biology Experimental Design',
                'Spreadsheet Modelling & Data Literacy',
                'Digital Citizenship & Cybersecurity Basics',
                'Mathematics Olympiad & Quiz Training',
                'Annual Science & Innovation Exhibition',
            ],
            'outcomes'    => [
                ['title' => 'Project-Based Learning', 'desc' => 'Students build real experiments, web pages, and robotics prototypes every term.'],
                ['title' => 'Competition Excellence', 'desc' => 'Coached teams represent the school in state and national science & coding Olympiads.'],
                ['title' => 'Digital Readiness', 'desc' => 'Graduates leave fluent in productivity software, data analysis, and ethical digital skills.'],
            ],
        ],
        'exam-prep' => [
            'number'      => '05',
            'slug'        => 'exam-prep',
            'title'       => 'Exam & Scholarship Prep',
            'age_band'    => 'Upper Primary, JSS 3 & SS 3 Classes',
            'short_desc'  => 'Targeted coaching for WAEC, NECO, JAMB, and merit placements.',
            'overview'    => 'Examination confidence comes from early mastery, diagnostic feedback, and calm time management. Our dedicated Exam & Scholarship Prep programme pairs subject revision clinics with computer-based testing (CBT) simulations for Common Entrance, BECE, WASSCE, NECO, and JAMB.',
            'schedule'    => 'Diagnostic Reviews, Weekly Mock Clinics & Holiday Bootcamps',
            'assessment'  => 'Timed CBT Mocks, Examiner Marking Guides & Individual Error Logs',
            'class_size'  => 'Small targeted revision classes grouped by diagnostic needs',
            'subjects'    => [
                'National Common Entrance Coaching (Primary 5–6)',
                'BECE Mastery Clinics (JSS 3)',
                'WASSCE & NECO Intensive Revision (SS 3)',
                'JAMB / UTME Computer-Based Test (CBT) Drills',
                'Marking-Scheme Technique & Essay Structure',
                'Science Practical Verification Workshops',
                'Merit Scholarship & Competition Coaching',
                'Exam Calmness & Time-Management Mentoring',
            ],
            'outcomes'    => [
                ['title' => 'Zero Last-Minute Panic', 'desc' => 'Syllabuses finish ahead of schedule, leaving full terms for guided revision.'],
                ['title' => 'Data-Driven Support', 'desc' => 'Weak topic areas identified in weekly mocks receive immediate targeted tutoring.'],
                ['title' => 'Scholarship Pathways', 'desc' => 'High-performing candidates receive mentorship for national merit awards and university scholarships.'],
            ],
        ],
    ];
}

function render_programme_detail(string $slug): void
{
    $catalogue = get_programmes_catalogue();
    $item = $catalogue[$slug] ?? reset($catalogue);

    global $siteName, $pageTitle, $headerTextColor;
    $pageTitle = $item['title'] . ' – ' . $siteName;

    include __DIR__ . '/../includes/header.php';

    render_public_page_hero(
        'Programme ' . $item['number'] . ' · ' . $item['age_band'],
        $item['title'],
        $item['short_desc'],
        [
            ['label' => 'Home', 'url' => '/'],
            ['label' => 'Programmes', 'url' => '/programmes'],
            ['label' => $item['title']],
        ],
        [
            'label'           => 'Apply for this programme',
            'url'             => '/admission/apply',
            'secondary_label' => 'Check eligibility',
            'secondary_url'   => '/eligibility',
        ]
    );
    ?>

    <section class="bg-white">
        <div class="max-w-[1180px] mx-auto px-4 sm:px-6 py-16 sm:py-20 grid grid-cols-1 lg:grid-cols-3 gap-10">
            <div class="lg:col-span-2 space-y-10">
                <div>
                    <div class="text-[11px] tracking-[0.14em] uppercase text-brand-gold-text font-semibold mb-3">Programme Overview</div>
                    <h2 class="font-serif text-[28px] sm:text-[34px] font-semibold text-brand-blue leading-tight mb-4">
                        What students experience in <?php echo htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8'); ?>
                    </h2>
                    <p class="text-[16px] leading-relaxed text-[#5a6678]">
                        <?php echo htmlspecialchars($item['overview'], ENT_QUOTES, 'UTF-8'); ?>
                    </p>
                </div>

                <div>
                    <div class="text-[11px] tracking-[0.14em] uppercase text-brand-gold-text font-semibold mb-3">Core Subjects &amp; Focus Areas</div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <?php foreach ($item['subjects'] as $subject): ?>
                            <div class="flex items-start gap-3 p-4 rounded-[12px] bg-brand-light border border-brand-border">
                                <i class="fas fa-check-circle text-brand-gold-text mt-1 shrink-0"></i>
                                <span class="text-[14.5px] font-medium text-brand-blue"><?php echo htmlspecialchars($subject, ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div>
                    <div class="text-[11px] tracking-[0.14em] uppercase text-brand-gold-text font-semibold mb-3">Key Outcomes</div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <?php foreach ($item['outcomes'] as $outcome): ?>
                            <div class="border border-brand-border rounded-[14px] p-5 bg-white">
                                <div class="font-serif text-[17px] font-semibold text-brand-blue mb-1.5"><?php echo htmlspecialchars($outcome['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <p class="text-[13.5px] leading-relaxed text-[#7a7a7a]"><?php echo htmlspecialchars($outcome['desc'], ENT_QUOTES, 'UTF-8'); ?></p>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <aside class="space-y-5">
                <div class="bg-brand-light border border-brand-border rounded-2xl p-6 space-y-5">
                    <div class="font-serif text-[20px] font-semibold text-brand-blue">Programme At a Glance</div>
                    <div class="space-y-4 text-sm">
                        <div class="pb-3 border-b border-brand-border">
                            <div class="text-[11px] uppercase tracking-wider text-[#7a7a7a] mb-1">Stage / Class</div>
                            <div class="font-semibold text-brand-blue"><?php echo htmlspecialchars($item['age_band'], ENT_QUOTES, 'UTF-8'); ?></div>
                        </div>
                        <div class="pb-3 border-b border-brand-border">
                            <div class="text-[11px] uppercase tracking-wider text-[#7a7a7a] mb-1">Study Schedule</div>
                            <div class="font-semibold text-brand-blue"><?php echo htmlspecialchars($item['schedule'], ENT_QUOTES, 'UTF-8'); ?></div>
                        </div>
                        <div class="pb-3 border-b border-brand-border">
                            <div class="text-[11px] uppercase tracking-wider text-[#7a7a7a] mb-1">Assessment Model</div>
                            <div class="font-semibold text-brand-blue"><?php echo htmlspecialchars($item['assessment'], ENT_QUOTES, 'UTF-8'); ?></div>
                        </div>
                        <div>
                            <div class="text-[11px] uppercase tracking-wider text-[#7a7a7a] mb-1">Class Structure</div>
                            <div class="font-semibold text-brand-blue"><?php echo htmlspecialchars($item['class_size'], ENT_QUOTES, 'UTF-8'); ?></div>
                        </div>
                    </div>
                    <a href="/admission/apply" class="block w-full text-center px-5 py-3 rounded-[9px] bg-brand-blue text-sm font-semibold hover:opacity-90 transition-opacity" style="color: <?php echo $headerTextColor; ?>;">
                        Apply Online Now
                    </a>
                    <a href="/fees" class="block w-full text-center px-5 py-3 rounded-[9px] border border-brand-border bg-white text-brand-blue text-sm font-semibold hover:bg-brand-blue hover:text-white transition-colors">
                        View Fee Schedule
                    </a>
                </div>

                <div class="border border-brand-border rounded-2xl p-6 bg-white">
                    <div class="text-[11px] uppercase tracking-wider text-brand-gold-text font-semibold mb-3">Other Pathways</div>
                    <div class="flex flex-col gap-2">
                        <?php foreach ($catalogue as $otherSlug => $other): ?>
                            <a href="/programmes/<?php echo htmlspecialchars($otherSlug, ENT_QUOTES, 'UTF-8'); ?>"
                               class="flex items-center justify-between px-3.5 py-2.5 rounded-lg text-sm transition-colors <?php echo $otherSlug === $slug ? 'bg-brand-light font-semibold text-brand-blue' : 'text-[#5a6678] hover:bg-brand-light hover:text-brand-blue'; ?>">
                                <span><?php echo htmlspecialchars($other['number'] . ' · ' . $other['title'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <span>→</span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </aside>
        </div>
    </section>

    <?php
    render_public_cta_banner();
    include __DIR__ . '/../includes/footer.php';
}

