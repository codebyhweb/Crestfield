<?php
require_once __DIR__ . '/includes/public_sections.php';
require_once __DIR__ . '/includes/site_identity.php';
$pageTitle = 'Photo Gallery';
$_id = site_identity();
$seoTitle = 'Photo Gallery – ' . $_id['name'];
$seoDescription = 'Photos from classrooms, pupils, assembly devotions, staff and the campus at ' . $_id['name'] . '.';
$seoPath = '/gallery';
$seoKeywords = ['school photos Abuja', 'school campus pictures', 'pupils classroom Abuja', 'school gallery Nigeria'];
include __DIR__ . '/includes/header.php';

render_public_page_hero(
    'School Moments & Campus Life',
    'Photo Gallery',
    'A genuine look at our classrooms, pupils, students, assembly devotions, and campus in 14 Harmony Avenue, Lagos.',
    [
        ['label' => 'Home', 'url' => '/'],
        ['label' => 'Gallery'],
    ]
);

$photos = [
    [
        'src' => '/assets/img/pupils_primary_group.jpg',
        'title' => 'Primary School Pupils',
        'caption' => 'Pupils gathered together in their school uniforms, reflecting discipline and community bond.',
        'tag' => 'Primary'
    ],
    [
        'src' => '/assets/img/students_classroom_study.jpg',
        'title' => 'Secondary Classroom Study Session',
        'caption' => 'Students deeply focused on coursework and writing exercises during class.',
        'tag' => 'Secondary'
    ],
    [
        'src' => '/assets/img/pupils_primary_smiling.jpg',
        'title' => 'Joyful Primary Learners',
        'caption' => 'Smiling young learners enjoying a supportive and friendly learning atmosphere.',
        'tag' => 'Primary'
    ],
    [
        'src' => '/assets/img/school_campus_building.jpg',
        'title' => 'Campus & Administrative Block',
        'caption' => 'The main school premises and administrative facility in 14 Harmony Avenue, Lagos.',
        'tag' => 'Campus'
    ],
    [
        'src' => '/assets/img/teacher_classroom_lesson.jpg',
        'title' => 'Dedicated Classroom Instruction',
        'caption' => 'Teacher actively delivering an engaging subject lesson to secondary students.',
        'tag' => 'Classroom'
    ],
    [
        'src' => '/assets/img/pupils_primary_assembly.jpg',
        'title' => 'Morning Devotion & Assembly',
        'caption' => 'Pupils gathered for assembly, songs, prayers, and morning moral exhortations.',
        'tag' => 'Assembly'
    ],
    [
        'src' => '/assets/img/students_secondary_group.jpg',
        'title' => 'Senior Secondary Students',
        'caption' => 'Secondary learners preparing for excellence in life and national examinations.',
        'tag' => 'Secondary'
    ],
];
?>

<section class="py-16 sm:py-20 bg-white">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6">
        <div class="max-w-3xl mx-auto text-center mb-12">
            <span class="text-[11px] font-bold tracking-[0.18em] uppercase text-brand-gold-text bg-amber-50 px-3 py-1.5 rounded-full border border-amber-200/60 inline-block mb-3">
                Authentic Moments
            </span>
            <h2 class="font-serif text-[clamp(26px,3vw,38px)] font-bold text-brand-blue leading-tight mb-4">
                Life at Crestfield College
            </h2>
            <p class="text-[15.5px] leading-relaxed text-[#5a6678]">
                Capturing real moments of devotion, classroom engagement, fellowship, and academic determination.
            </p>
        </div>

        <!-- Gallery Grid -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
            <?php foreach ($photos as $photo): ?>
                <div class="border border-brand-border rounded-2xl overflow-hidden bg-white shadow-sm hover:shadow-md transition-shadow group flex flex-col">
                    <div class="relative overflow-hidden aspect-[4/3] bg-gray-100">
                        <img src="<?php echo htmlspecialchars($photo['src'], ENT_QUOTES, 'UTF-8'); ?>"
                             alt="<?php echo htmlspecialchars($photo['title'], ENT_QUOTES, 'UTF-8'); ?>"
                             class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                        <span class="absolute top-3 left-3 bg-black/60 backdrop-blur-sm text-white text-[10px] font-bold uppercase tracking-wider px-2.5 py-1 rounded-full">
                            <?php echo htmlspecialchars($photo['tag'], ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    </div>
                    <div class="p-5 flex-1 flex flex-col justify-between">
                        <div>
                            <h3 class="font-serif text-lg font-bold text-brand-blue mb-1">
                                <?php echo htmlspecialchars($photo['title'], ENT_QUOTES, 'UTF-8'); ?>
                            </h3>
                            <p class="text-xs text-[#5a6678] leading-relaxed">
                                <?php echo htmlspecialchars($photo['caption'], ENT_QUOTES, 'UTF-8'); ?>
                            </p>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="mt-16 text-center">
            <a href="/admission/apply" class="inline-flex items-center gap-2 px-8 py-3.5 rounded-xl bg-brand-gold text-brand-blue font-bold text-sm shadow-sm hover:brightness-105 transition-all">
                <span>Enroll at Our School</span>
                <i class="fas fa-arrow-right text-xs"></i>
            </a>
        </div>
    </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
