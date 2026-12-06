<?php
require_once __DIR__ . '/core/functions.php';
require_once __DIR__ . '/includes/site_identity.php';

$foundedYear = getSetting('school_founded_year', '2008');
$identity    = site_identity();
$siteName    = $identity['name'];
$schoolAddress = $identity['address'];

// Proprietors: editable in Manage -> Settings -> Landing Page.
$proprietors   = trim((string) getSetting('landing_proprietors_name', 'Mr and Mrs Juliana Oviam Ahonsi'));
if ($proprietors === '') { $proprietors = 'Mr and Mrs Juliana Oviam Ahonsi'; }

// Landing Page content (Manage -> Settings -> Landing Page).
$heroTitle1    = trim((string) getSetting('landing_hero_title_1', 'Developing the Total Child'));
$heroTitle2    = trim((string) getSetting('landing_hero_title_2', 'to Their Full Potential.'));
$heroSubtitle  = trim((string) getSetting('landing_hero_subtitle', ''));
$heroCta1      = trim((string) getSetting('landing_hero_cta_1_text', 'Enrol Your Ward'));
$heroCta2      = trim((string) getSetting('landing_hero_cta_2_text', 'Tour Our School'));

// The photo shown in the hero. Changing the setting swaps the image.
$heroImage     = trim((string) getSetting('landing_hero_image', 'pupils_primary_group.jpg'));
if ($heroImage === '') { $heroImage = 'pupils_primary_group.jpg'; }
if (preg_match('#^(https?:)?//#i', $heroImage)) {
    $heroImageUrl = $heroImage;                                   // absolute URL
} elseif (str_starts_with($heroImage, '/')) {
    $heroImageUrl = $heroImage;                                   // site-root path
} elseif (is_file(__DIR__ . '/' . ltrim($heroImage, '/'))) {
    $heroImageUrl = '/' . ltrim($heroImage, '/');                  // uploaded file, e.g. uploads/settings/x.jpg
} else {
    $heroImageUrl = '/assets/img/' . rawurlencode(basename($heroImage));
}

// Hero stats strip.
$landingStats  = [];
for ($i = 1; $i <= 3; $i++) {
    $v = trim((string) getSetting('landing_stat_' . $i . '_value', $i === 1 ? '500+' : ($i === 2 ? '98%' : '40+')));
    $l = trim((string) getSetting('landing_stat_' . $i . '_label', $i === 1 ? 'Students' : ($i === 2 ? 'Pass Rate' : 'Years Legacy')));
    if ($v !== '' || $l !== '') { $landingStats[] = ['value' => $v, 'label' => $l]; }
}

$heroTitleText = trim(preg_replace('/\s+/', ' ', $heroTitle1 . ' ' . $heroTitle2));

// ── SEO / AEO metadata (rendered by includes/seo_head.php via header.php) ──
$seoPath        = '/';
$seoTitle       = $siteName . ' – Nursery, Primary & Secondary School in Abuja';
$seoDescription = $siteName . ' is a nursery, primary and secondary school'
    . ($schoolAddress !== '' ? ' in ' . $schoolAddress : ' in Abuja')
    . '. A calling dedicated to developing the total child academically, morally, socially, emotionally, spiritually and physically. '
    . ($foundedYear !== '' ? 'Founded in ' . $foundedYear . '. ' : '')
    . 'Admissions are open for Nursery, Basic 1–6, JSS 1–3 and SSS 1–3.';
$seoKeywords = [
    'nursery school in Abuja',
    'primary school Abuja',
    'secondary school Abuja',
    'best private school Abuja',
    'WAEC NECO JAMB school Abuja',
    'creche and kindergarten Abuja',
    'school admission Abuja',
];
$seoImage = '/assets/img/pupils_primary_group.jpg';
$seoFaq = [
    [
        'q' => 'What classes does ' . $siteName . ' offer?',
        'a' => 'The school runs Nursery and Kindergarten, Primary (Basic 1–6), Junior Secondary (JSS 1–3) and Senior Secondary (SSS 1–3).',
    ],
    [
        'q' => 'Where is the school located?',
        'a' => $schoolAddress !== '' ? 'The campus is at ' . $schoolAddress . '.' : 'The campus is in Abuja, Nigeria.',
    ],
    [
        'q' => 'How do I apply for admission?',
        'a' => 'Complete the online application at /admission/apply, submit the required details, then use /admission/status to track the application.',
    ],
    [
        'q' => 'What examinations do senior students prepare for?',
        'a' => 'Senior Secondary students are prepared for BECE, WAEC, NECO and JAMB, with a zero-tolerance policy on examination malpractice.',
    ],
    [
        'q' => 'Does the school have a student and parent portal?',
        'a' => 'Yes. Students sign in at /student/auth/login (first-time users claim an account at /student/claim) and parents sign in at /parent/auth/login.',
    ],
];

include __DIR__ . '/includes/header.php';
?>

<!-- ─── Hero Section ─────────────────────────────────────────── -->
<section class="relative overflow-hidden text-white" style="background: linear-gradient(150deg, #006808 0%, #005006 100%);">
    <div class="absolute right-[-120px] top-[-120px] w-[380px] h-[380px] rounded-full border border-brand-gold/20 pointer-events-none"></div>
    <div class="absolute left-[-140px] bottom-[-160px] w-[360px] h-[360px] rounded-full bg-white/[0.04] pointer-events-none"></div>

    <div class="relative max-w-[1180px] mx-auto px-4 sm:px-6 py-12 sm:py-16 lg:py-20 grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-12 items-center">
        <!-- Left: Text Intro -->
        <div class="lg:col-span-7">
            <?php if ($heroTitleText !== ''): ?>
            <h1 class="font-serif text-[clamp(32px,5vw,56px)] leading-[1.14] font-semibold mb-5 text-white">
                <?php if ($heroTitle2 !== ''): ?>
                    <?php echo htmlspecialchars($heroTitle1, ENT_QUOTES, 'UTF-8'); ?><br>
                    <span class="text-brand-gold"><?php echo htmlspecialchars($heroTitle2, ENT_QUOTES, 'UTF-8'); ?></span>
                <?php else: ?>
                    <?php echo htmlspecialchars($heroTitle1, ENT_QUOTES, 'UTF-8'); ?>
                <?php endif; ?>
            </h1>
            <?php endif; ?>

            <p class="text-[clamp(15px,1.4vw,18px)] leading-relaxed mb-6 max-w-[560px] text-white/90">
                <?php if ($heroSubtitle !== ''): ?>
                    <?php echo htmlspecialchars($heroSubtitle, ENT_QUOTES, 'UTF-8'); ?>
                <?php else: ?>
                    Founded by <strong><?php echo htmlspecialchars($proprietors, ENT_QUOTES, 'UTF-8'); ?></strong>, <?php echo htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8'); ?> is a true calling dedicated to training children academically, morally, socially, emotionally, spiritually, and physically.
                <?php endif; ?>
            </p>

            <div class="flex flex-wrap items-center gap-3 sm:gap-3.5 mb-7">
                <a href="/admission/apply" class="inline-flex items-center justify-center gap-2 px-6 sm:px-8 py-3.5 rounded-xl bg-brand-gold text-[15px] font-bold text-brand-blue hover:bg-white hover:text-brand-blue transition-all shadow-lg shadow-black/10 no-underline">
                    <i class="fas fa-file-signature text-sm"></i>
                    <?php echo htmlspecialchars($heroCta1 !== '' ? $heroCta1 : 'Enrol Your Ward', ENT_QUOTES, 'UTF-8'); ?>
                </a>
                <a href="/signin" class="inline-flex items-center justify-center gap-2 px-6 sm:px-8 py-3.5 rounded-xl border-2 border-white/45 bg-white/10 text-white text-[15px] font-bold hover:bg-white hover:text-brand-blue transition-all no-underline backdrop-blur-sm">
                    <i class="fas fa-right-to-bracket text-sm"></i>
                    Sign In
                </a>
            </div>

            <div class="flex flex-wrap items-center gap-x-5 gap-y-2 mb-8 text-[13px]">
                <a href="/parent/auth/login" class="text-white/85 hover:text-brand-gold font-medium no-underline transition-colors">
                    <i class="fas fa-people-roof mr-1.5 text-xs"></i>Parent Portal
                </a>
                <a href="/student/claim" class="text-white/85 hover:text-brand-gold font-medium no-underline transition-colors">
                    <i class="fas fa-key mr-1.5 text-xs"></i>First time? Claim account
                </a>
                <a href="/about" class="text-white/85 hover:text-brand-gold font-medium no-underline transition-colors">
                    <i class="fas fa-circle-info mr-1.5 text-xs"></i>Our Story
                </a>
            </div>

            <div class="flex items-center gap-3 text-xs text-white/75 pt-4 border-t border-white/10">
                <span class="w-5 h-5 rounded-full bg-brand-gold/20 text-brand-gold flex items-center justify-center font-bold text-xs">✓</span>
                <span><?php echo htmlspecialchars($schoolMotto, ENT_QUOTES, 'UTF-8'); ?></span>
                <span class="text-brand-gold">·</span>
                <span>Nursery &bull; Primary &bull; Secondary</span>
            </div>
        </div>

        <!-- Right: Real Photo Feature -->
        <div class="lg:col-span-5 relative">
            <div class="relative rounded-2xl overflow-hidden border-2 border-brand-gold/30 shadow-2xl bg-slate-900 group">
                <img src="<?php echo htmlspecialchars($heroImageUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="Pupils of <?php echo htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8'); ?>" class="w-full h-[380px] sm:h-[420px] object-cover object-center group-hover:scale-105 transition-transform duration-500">
                <div class="absolute inset-0 bg-gradient-to-t from-slate-950/90 via-slate-950/25 to-transparent"></div>
                <div class="absolute bottom-0 left-0 right-0 p-6 text-white">
                    <span class="inline-block px-2.5 py-1 rounded-md bg-brand-gold text-brand-blue text-[10.5px] font-bold uppercase tracking-wider mb-2">
                        <?php echo htmlspecialchars($schoolAddress !== '' ? $schoolAddress : 'Abuja, Nigeria', ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                    <h3 class="font-serif text-lg font-bold text-white mb-1">Nursery &bull; Primary &bull; Secondary</h3>
                    <p class="text-xs text-white/80 m-0">Nurturing sound morals, godly character, and academic mastery.</p>
                </div>
            </div>

            <!-- Floating Badge -->
            <div class="absolute -bottom-5 -left-5 bg-white text-brand-blue rounded-xl px-4 py-3 shadow-xl border border-[#E6E8EC] hidden sm:flex items-center gap-3">
                <div class="w-10 h-10 rounded-lg bg-green-50 text-[#006808] flex items-center justify-center font-bold text-lg">
                    <i class="fas fa-graduation-cap"></i>
                </div>
                <div>
                    <div class="font-serif text-base font-bold leading-none">18+ Years</div>
                    <div class="text-[11px] text-[#5a6678] mt-0.5">Educational Impact</div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php if (!empty($landingStats)): ?>
<!-- ─── Landing Page Stats (Manage → Settings → Landing Page) ───────── -->
<section class="bg-white border-b border-brand-border">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6 py-8 grid grid-cols-1 sm:grid-cols-3 gap-6">
        <?php foreach ($landingStats as $stat): ?>
        <div class="text-center">
            <div class="font-serif text-3xl font-bold text-brand-blue leading-none"><?php echo htmlspecialchars($stat['value'], ENT_QUOTES, 'UTF-8'); ?></div>
            <div class="text-xs text-[#5a6678] mt-1.5"><?php echo htmlspecialchars($stat['label'], ENT_QUOTES, 'UTF-8'); ?></div>
        </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<!-- ─── Institutional Quick Facts Strip ─────────────────────────────── -->
<section class="bg-white border-b border-brand-border">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6 py-6 sm:py-8 grid grid-cols-2 lg:grid-cols-4 gap-6">
        <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-xl bg-amber-50 text-brand-darkgold flex items-center justify-center text-lg shrink-0">
                <i class="fas fa-calendar-check"></i>
            </div>
            <div>
                <div class="font-serif text-xl font-bold text-brand-blue leading-none"><?php echo $foundedYear !== '' ? htmlspecialchars('8th Sept ' . $foundedYear, ENT_QUOTES, 'UTF-8') : 'Our Foundation'; ?></div>
                <div class="text-xs text-[#5a6678] mt-1">Foundation Date</div>
            </div>
        </div>

        <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-xl bg-blue-50 text-brand-blue flex items-center justify-center text-lg shrink-0">
                <i class="fas fa-user-tie"></i>
            </div>
            <div>
                <div class="font-serif text-base font-bold text-brand-blue leading-tight"><?php echo htmlspecialchars($proprietors, ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="text-xs text-[#5a6678] mt-0.5">School Proprietors</div>
            </div>
        </div>

        <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-xl bg-green-50 text-[#006808] flex items-center justify-center text-lg shrink-0">
                <i class="fas fa-layer-group"></i>
            </div>
            <div>
                <div class="font-serif text-xl font-bold text-brand-blue leading-none">Nursery &bull; Pri &bull; Sec</div>
                <div class="text-xs text-[#5a6678] mt-1">Full Academic Scope</div>
            </div>
        </div>

        <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-xl bg-rose-50 text-rose-700 flex items-center justify-center text-lg shrink-0">
                <i class="fas fa-map-marker-alt"></i>
            </div>
            <div>
                <div class="font-serif text-lg font-bold text-brand-blue leading-none"><?php echo htmlspecialchars($schoolAddress !== '' ? explode(',', $schoolAddress)[0] : 'Abuja', ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="text-xs text-[#5a6678] mt-1"><?php echo htmlspecialchars(trim(implode(', ', array_slice(explode(',', $schoolAddress !== '' ? $schoolAddress : 'Federal Capital Territory, Abuja'), 1))) ?: 'Abuja, Nigeria', ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
        </div>
    </div>
</section>

<!-- ─── The School Story ────────────────────────────────────────────── -->
<section class="py-16 sm:py-24 bg-white">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-12 items-center">
            <div class="lg:col-span-6 space-y-5">
                <div class="text-[11px] tracking-[0.16em] uppercase text-brand-gold-text font-bold">The School Heritage</div>
                <h2 class="font-serif text-[clamp(26px,3.2vw,40px)] font-bold text-brand-blue leading-tight m-0">
                    Nurturing Godly Principles &amp; Academic Excellence Since <?php echo htmlspecialchars($foundedYear !== '' ? $foundedYear : '2008', ENT_QUOTES, 'UTF-8'); ?>
                </h2>
                
                <p class="text-[15.5px] leading-relaxed text-[#5a6678]">
                    <strong><?php echo htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8'); ?></strong> was founded on <strong>8th September <?php echo htmlspecialchars($foundedYear !== '' ? $foundedYear : '2008', ENT_QUOTES, 'UTF-8'); ?></strong> by proprietors <strong><?php echo htmlspecialchars($proprietors, ENT_QUOTES, 'UTF-8'); ?></strong> in <?php echo htmlspecialchars($schoolAddress !== '' ? $schoolAddress : 'Dutse Baupma, Abuja', ENT_QUOTES, 'UTF-8'); ?>.
                </p>

                <p class="text-[15.5px] leading-relaxed text-[#5a6678]">
                    From humble beginnings, the school has grown progressively through dedication, community trust, and spiritual conviction — advancing from early childhood nursery education to vibrant primary classes, and now fully accredited secondary school education.
                </p>

                <div class="p-5 rounded-2xl bg-[#F4F5F8] border border-[#E6E8EC]">
                    <div class="font-serif text-base font-bold text-brand-blue mb-2 flex items-center gap-2">
                        <i class="fas fa-bullseye text-brand-gold-text"></i> The Whole Child Objective
                    </div>
                    <p class="text-sm leading-relaxed text-[#5a6678] m-0">
                        The school aims to develop the <strong>total child</strong> to their full potential: 
                        <span class="font-semibold text-brand-blue">Academically, Morally, Socially, Emotionally, Spiritually, and Physically</span>.
                    </p>
                </div>

                <div class="pt-2 flex items-center gap-4">
                    <a href="/about" class="inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-brand-blue text-white text-sm font-semibold hover:bg-brand-blue/90 no-underline transition-all">
                        Read Full Profile &rarr;
                    </a>
                    <a href="/admission" class="inline-flex items-center gap-2 px-6 py-3 rounded-xl border border-[#d7dbe2] text-brand-blue text-sm font-semibold hover:bg-gray-50 no-underline transition-all">
                        Admission Details
                    </a>
                </div>
            </div>

            <div class="lg:col-span-6 grid grid-cols-2 gap-4">
                <div class="space-y-4">
                    <div class="rounded-2xl overflow-hidden shadow border border-[#E6E8EC]">
                        <img src="/assets/img/school_campus_building.jpg" alt="OGWNPS Campus Building" class="w-full h-56 sm:h-64 object-cover hover:scale-105 transition-transform duration-500">
                    </div>
                    <div class="p-4 rounded-xl bg-white border border-[#E6E8EC] shadow-sm">
                        <div class="font-serif text-base font-bold text-brand-blue">Modern Campus</div>
                        <p class="text-xs text-[#5a6678] m-0 mt-1">Multi-story classrooms, learning halls &amp; playground in <?php echo htmlspecialchars($schoolAddress !== '' ? explode(',', $schoolAddress)[0] : 'Abuja', ENT_QUOTES, 'UTF-8'); ?>.</p>
                    </div>
                </div>

                <div class="space-y-4 pt-6">
                    <div class="p-4 rounded-xl bg-brand-blue text-white shadow-sm">
                        <div class="font-serif text-base font-bold text-brand-gold">Nursery &bull; Primary &bull; Secondary</div>
                        <p class="text-xs text-white/80 m-0 mt-1">Seamless educational continuum from early years through WAEC/NECO.</p>
                    </div>
                    <div class="rounded-2xl overflow-hidden shadow border border-[#E6E8EC]">
                        <img src="/assets/img/students_classroom_study.jpg" alt="Students Studying" class="w-full h-56 sm:h-64 object-cover hover:scale-105 transition-transform duration-500">
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ─── Mission Statements ("A Calling and Not a Business Venture") ─── -->
<section class="py-16 sm:py-24 bg-brand-light border-y border-brand-border">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6">
        <div class="text-center max-w-3xl mx-auto mb-14">
            <span class="inline-block px-3.5 py-1 rounded-full bg-brand-gold/15 text-brand-darkgold text-xs font-bold uppercase tracking-wider mb-3">
                Our Spiritual &amp; Educational Foundation
            </span>
            <h2 class="font-serif text-[clamp(28px,3.4vw,42px)] font-bold text-brand-blue leading-tight mb-3">
                Our Mission Statements
            </h2>
            <p class="text-base sm:text-lg font-medium text-brand-gold-text italic max-w-2xl mx-auto">
                "<?php echo htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8'); ?> is a calling and not a business venture only."
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            <!-- Statement 1 -->
            <div class="bg-white rounded-2xl p-7 border border-[#E6E8EC] shadow-sm hover:shadow-md transition-shadow relative flex flex-col justify-between">
                <div>
                    <div class="w-12 h-12 rounded-xl bg-rose-50 text-rose-700 flex items-center justify-center font-serif text-xl font-bold mb-4">
                        01
                    </div>
                    <h3 class="font-serif text-lg font-bold text-brand-blue mb-2.5">Standing Against Modern Vices</h3>
                    <p class="text-[14px] leading-relaxed text-[#5a6678] m-0">
                        To build up the child who will stand firmly against the vices of this modern society: such as <strong>gross materialism, moral decadence, and examination malpractice</strong>.
                    </p>
                </div>
                <div class="mt-4 pt-3 border-t border-slate-100 text-xs font-semibold text-rose-700 flex items-center gap-1.5">
                    <i class="fas fa-shield-alt"></i> Moral Fortitude
                </div>
            </div>

            <!-- Statement 2 -->
            <div class="bg-white rounded-2xl p-7 border border-[#E6E8EC] shadow-sm hover:shadow-md transition-shadow relative flex flex-col justify-between">
                <div>
                    <div class="w-12 h-12 rounded-xl bg-amber-50 text-brand-darkgold flex items-center justify-center font-serif text-xl font-bold mb-4">
                        02
                    </div>
                    <h3 class="font-serif text-lg font-bold text-brand-blue mb-2.5">Uprightness &amp; Maker-God</h3>
                    <p class="text-[14px] leading-relaxed text-[#5a6678] m-0">
                        To teach children to be upright socially, morally, and maintain a vibrant, reverent relationship with their <strong>Maker-God</strong>.
                    </p>
                </div>
                <div class="mt-4 pt-3 border-t border-slate-100 text-xs font-semibold text-amber-700 flex items-center gap-1.5">
                    <i class="fas fa-praying-hands"></i> Spiritual Foundation
                </div>
            </div>

            <!-- Statement 3 -->
            <div class="bg-white rounded-2xl p-7 border border-[#E6E8EC] shadow-sm hover:shadow-md transition-shadow relative flex flex-col justify-between">
                <div>
                    <div class="w-12 h-12 rounded-xl bg-blue-50 text-brand-blue flex items-center justify-center font-serif text-xl font-bold mb-4">
                        03
                    </div>
                    <h3 class="font-serif text-lg font-bold text-brand-blue mb-2.5">All-Round Academic Fitness</h3>
                    <p class="text-[14px] leading-relaxed text-[#5a6678] m-0">
                        To teach a rich diversity of subjects to children to make them fit and competitive <strong>all-round educationally</strong>.
                    </p>
                </div>
                <div class="mt-4 pt-3 border-t border-slate-100 text-xs font-semibold text-brand-blue flex items-center gap-1.5">
                    <i class="fas fa-book-reader"></i> Comprehensive Curriculum
                </div>
            </div>

            <!-- Statement 4 -->
            <div class="bg-white rounded-2xl p-7 border border-[#E6E8EC] shadow-sm hover:shadow-md transition-shadow relative flex flex-col justify-between">
                <div>
                    <div class="w-12 h-12 rounded-xl bg-green-50 text-[#006808] flex items-center justify-center font-serif text-xl font-bold mb-4">
                        04
                    </div>
                    <h3 class="font-serif text-lg font-bold text-brand-blue mb-2.5">Quality Community Service</h3>
                    <p class="text-[14px] leading-relaxed text-[#5a6678] m-0">
                        To provide reliable, quality educational services to the immediate <?php echo htmlspecialchars($schoolAddress !== '' ? explode(',', $schoolAddress)[0] : 'Abuja', ENT_QUOTES, 'UTF-8'); ?> community and the wider Federal Capital Territory.
                    </p>
                </div>
                <div class="mt-4 pt-3 border-t border-slate-100 text-xs font-semibold text-[#006808] flex items-center gap-1.5">
                    <i class="fas fa-hand-holding-heart"></i> Community Trust
                </div>
            </div>

            <!-- Statement 5 -->
            <div class="bg-white rounded-2xl p-7 border border-[#E6E8EC] shadow-sm hover:shadow-md transition-shadow relative flex flex-col justify-between md:col-span-2 lg:col-span-2">
                <div>
                    <div class="w-12 h-12 rounded-xl bg-purple-50 text-purple-700 flex items-center justify-center font-serif text-xl font-bold mb-4">
                        05
                    </div>
                    <h3 class="font-serif text-lg font-bold text-brand-blue mb-2.5">Empowering Every Common Man's Child</h3>
                    <p class="text-[15px] leading-relaxed text-[#5a6678] m-0">
                        <strong>To train the child of a common man who cannot afford much</strong> — ensuring that world-class teaching, sound discipline, and godly leadership are accessible to hardworking families without discrimination.
                    </p>
                </div>
                <div class="mt-4 pt-3 border-t border-slate-100 text-xs font-semibold text-purple-700 flex items-center gap-1.5">
                    <i class="fas fa-users"></i> Compassionate &amp; Accessible
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ─── Campus & Student Photo Showcase ─────────────────────────────── -->
<section class="py-16 sm:py-24 bg-white">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6">
        <div class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-12">
            <div>
                <span class="text-[11px] tracking-[0.16em] uppercase text-brand-gold-text font-bold block mb-2">Visual Showcase</span>
                <h2 class="font-serif text-[clamp(26px,3.2vw,38px)] font-bold text-brand-blue leading-tight m-0">
                    Life at <?php echo htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8'); ?>
                </h2>
                <p class="text-sm text-[#5a6678] mt-1 m-0">Real moments from our classrooms, pupils, staff, and campus facility.</p>
            </div>
            <a href="/gallery" class="inline-flex items-center gap-2 text-sm font-bold text-brand-blue hover:text-brand-gold-text transition-colors no-underline">
                View Full Photo Gallery &rarr;
            </a>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
            <!-- Photo 1: Primary pupils -->
            <div class="group rounded-2xl overflow-hidden border border-[#E6E8EC] shadow-sm bg-slate-900 relative">
                <img src="/assets/img/pupils_primary_smiling.jpg" alt="Primary School Pupils" class="w-full h-64 object-cover object-top group-hover:scale-105 transition-transform duration-500">
                <div class="absolute inset-0 bg-gradient-to-t from-slate-950/85 via-transparent to-transparent"></div>
                <div class="absolute bottom-0 left-0 right-0 p-4 text-white">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-brand-gold">Nursery &amp; Primary</div>
                    <div class="text-sm font-semibold">Confident, Disciplined Pupils</div>
                </div>
            </div>

            <!-- Photo 2: Classroom study -->
            <div class="group rounded-2xl overflow-hidden border border-[#E6E8EC] shadow-sm bg-slate-900 relative">
                <img src="/assets/img/students_classroom_study.jpg" alt="Secondary Classroom Study" class="w-full h-64 object-cover group-hover:scale-105 transition-transform duration-500">
                <div class="absolute inset-0 bg-gradient-to-t from-slate-950/85 via-transparent to-transparent"></div>
                <div class="absolute bottom-0 left-0 right-0 p-4 text-white">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-brand-gold">Secondary Academy</div>
                    <div class="text-sm font-semibold">Structured Academic Rigour</div>
                </div>
            </div>

            <!-- Photo 3: Teacher in Classroom -->
            <div class="group rounded-2xl overflow-hidden border border-[#E6E8EC] shadow-sm bg-slate-900 relative">
                <img src="/assets/img/teacher_classroom_lesson.jpg" alt="Teacher Lesson" class="w-full h-64 object-cover group-hover:scale-105 transition-transform duration-500">
                <div class="absolute inset-0 bg-gradient-to-t from-slate-950/85 via-transparent to-transparent"></div>
                <div class="absolute bottom-0 left-0 right-0 p-4 text-white">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-brand-gold">Dedicated Educators</div>
                    <div class="text-sm font-semibold">Interactive Board &amp; Subject Teaching</div>
                </div>
            </div>

            <!-- Photo 4: Campus courtyard -->
            <div class="group rounded-2xl overflow-hidden border border-[#E6E8EC] shadow-sm bg-slate-900 relative">
                <img src="/assets/img/school_campus_building.jpg" alt="School Facility" class="w-full h-64 object-cover object-top group-hover:scale-105 transition-transform duration-500">
                <div class="absolute inset-0 bg-gradient-to-t from-slate-950/85 via-transparent to-transparent"></div>
                <div class="absolute bottom-0 left-0 right-0 p-4 text-white">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-brand-gold">Campus Environment</div>
                    <div class="text-sm font-semibold">Safe, Multi-Story Learning Space</div>
                </div>
            </div>

            <!-- Photo 5: Secondary cohort -->
            <div class="group rounded-2xl overflow-hidden border border-[#E6E8EC] shadow-sm bg-slate-900 relative">
                <img src="/assets/img/students_secondary_group.jpg" alt="Secondary Cohort" class="w-full h-64 object-cover object-top group-hover:scale-105 transition-transform duration-500">
                <div class="absolute inset-0 bg-gradient-to-t from-slate-950/85 via-transparent to-transparent"></div>
                <div class="absolute bottom-0 left-0 right-0 p-4 text-white">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-brand-gold">Senior Learners</div>
                    <div class="text-sm font-semibold">Character, Modesty &amp; Unity</div>
                </div>
            </div>

            <!-- Photo 6: Assembly group -->
            <div class="group rounded-2xl overflow-hidden border border-[#E6E8EC] shadow-sm bg-slate-900 relative">
                <img src="/assets/img/pupils_primary_assembly.jpg" alt="Young Learners Group" class="w-full h-64 object-cover object-top group-hover:scale-105 transition-transform duration-500">
                <div class="absolute inset-0 bg-gradient-to-t from-slate-950/85 via-transparent to-transparent"></div>
                <div class="absolute bottom-0 left-0 right-0 p-4 text-white">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-brand-gold">Primary Cohort</div>
                    <div class="text-sm font-semibold">Bright Smiles, Bright Futures</div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ─── Academic Scope / Three Pillars ─────────────────────────────── -->
<section class="py-16 sm:py-20 bg-brand-light border-b border-brand-border">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6">
        <div class="max-w-2xl mb-10">
            <span class="text-[11px] tracking-[0.14em] uppercase text-brand-gold-text font-bold block mb-2">Our Progressive Structure</span>
            <h2 class="font-serif text-[clamp(26px,3.2vw,38px)] font-bold text-brand-blue leading-tight">
                From Nursery to Primary and Secondary
            </h2>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <!-- Nursery -->
            <div class="bg-white rounded-2xl p-7 border border-[#E6E8EC] shadow-sm">
                <div class="w-10 h-10 rounded-xl bg-amber-50 text-brand-darkgold flex items-center justify-center font-serif text-lg font-bold mb-4">
                    N
                </div>
                <h3 class="font-serif text-xl font-bold text-brand-blue mb-2">Nursery &amp; Kindergarten</h3>
                <p class="text-sm text-[#5a6678] leading-relaxed mb-4">
                    Early sensory, social, and phonetic development where young minds encounter their Maker and build basic literacy and numeracy.
                </p>
                <div class="text-xs font-semibold text-brand-darkgold">Ages 2 &ndash; 5 &bull; Early Years</div>
            </div>

            <!-- Primary -->
            <div class="bg-white rounded-2xl p-7 border border-[#E6E8EC] shadow-sm">
                <div class="w-10 h-10 rounded-xl bg-blue-50 text-brand-blue flex items-center justify-center font-serif text-lg font-bold mb-4">
                    P
                </div>
                <h3 class="font-serif text-xl font-bold text-brand-blue mb-2">Primary School (Basic 1&ndash;6)</h3>
                <p class="text-sm text-[#5a6678] leading-relaxed mb-4">
                    Rigorous all-round foundation in core sciences, humanities, mathematics, moral instruction, and cultural uprightness.
                </p>
                <div class="text-xs font-semibold text-brand-blue">Basic 1&ndash;6 &bull; Primary Common Entrance</div>
            </div>

            <!-- Secondary -->
            <div class="bg-white rounded-2xl p-7 border border-[#E6E8EC] shadow-sm">
                <div class="w-10 h-10 rounded-xl bg-green-50 text-[#006808] flex items-center justify-center font-serif text-lg font-bold mb-4">
                    S
                </div>
                <h3 class="font-serif text-xl font-bold text-brand-blue mb-2">Secondary School (JSS &bull; SSS)</h3>
                <p class="text-sm text-[#5a6678] leading-relaxed mb-4">
                    Advanced Science, Arts, and Commercial disciplines preparing teenagers for BECE, WAEC, NECO, and JAMB with zero examination malpractice tolerance.
                </p>
                <div class="text-xs font-semibold text-[#006808]">JSS 1 &ndash; SSS 3 &bull; WAEC &bull; NECO &bull; JAMB</div>
            </div>
        </div>
    </div>
</section>

<!-- ─── Gold Call to Action Banner ─────────────────────────────────── -->
<section class="bg-brand-gold py-14 sm:py-18">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6 flex flex-col md:flex-row items-center justify-between gap-8 text-brand-blue">
        <div class="max-w-[620px] text-center md:text-left">
            <h2 class="font-serif text-[clamp(26px,3.4vw,40px)] font-bold leading-tight mb-2 text-brand-blue">
                Ready to Give Your Child the Best?
            </h2>
            <p class="text-base leading-relaxed text-brand-blue/90 m-0">
                Admissions are ongoing across Nursery, Primary, JSS, and SSS classes. Secure your ward's place today.
            </p>
        </div>
        <div class="flex gap-3.5 flex-wrap justify-center shrink-0">
            <a href="/admission/apply" class="px-8 py-4 rounded-xl bg-brand-blue text-white text-[15px] font-bold hover:bg-white hover:text-brand-blue transition-all shadow-lg shadow-black/10 no-underline">
                Apply Online Now
            </a>
            <a href="/contact" class="px-8 py-4 rounded-xl border-2 border-brand-blue text-brand-blue text-[15px] font-bold hover:bg-brand-blue hover:text-white transition-all no-underline">
                Contact the School
            </a>
        </div>
    </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
