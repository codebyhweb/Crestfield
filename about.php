<?php
require_once __DIR__ . '/includes/public_sections.php';
require_once __DIR__ . '/includes/site_identity.php';
$pageTitle = 'About Us';
$_id = site_identity();
$seoTitle = 'About ' . $_id['name'] . ' – Heritage, Mission & Proprietors';
$seoDescription = 'Learn the story of ' . $_id['name'] . ': founded ' . ($_id['founded_year'] !== '' ? 'in ' . $_id['founded_year'] : 'by Mr and Mrs Juliana Oviam Ahonsi') . ' in ' . ($_id['address'] !== '' ? $_id['address'] : 'Abuja') . '. Our mission is to develop the total child academically, morally, socially, emotionally, spiritually and physically.';
$seoPath = '/about';
$seoKeywords = ['about ' . $_id['name'], 'school proprietors Abuja', 'school mission and vision', 'Christian school Abuja', 'school history Nigeria'];
$seoFaq = [
    ['q' => 'Who founded ' . $_id['name'] . '?', 'a' => 'The school was founded by proprietors Mr and Mrs Juliana Oviam Ahonsi as a calling dedicated to developing the total child.'],
    ['q' => 'What is the mission of the school?', 'a' => 'To develop the total child to their full potential academically, morally, socially, emotionally, spiritually and physically.'],
    ['q' => 'Where is the campus located?', 'a' => 'The campus is at ' . ($_id['address'] !== '' ? $_id['address'] : 'Abuja, Nigeria') . '.'],
];
include __DIR__ . '/includes/header.php';

render_public_page_hero(
    'About Our School · Est. 8th September 2008',
    'About ' . $siteName,
    'A calling dedicated to developing the total child academically, morally, socially, emotionally, spiritually, and physically.',
    [
        ['label' => 'Home', 'url' => '/'],
        ['label' => 'About Us'],
    ]
);
?>

<!-- ===== THE FOUNDING STORY & HERITAGE ===== -->
<section id="history" class="py-16 sm:py-20 bg-white">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-14 items-center">
            <div class="lg:col-span-7">
                <span class="text-[11px] font-bold tracking-[0.18em] uppercase text-brand-gold-text bg-amber-50 px-3 py-1.5 rounded-full border border-amber-200/60 inline-block mb-3">
                    Our Heritage &amp; Foundation
                </span>
                <h2 class="font-serif text-[clamp(26px,3vw,38px)] font-bold text-brand-blue leading-tight mb-5">
                    Founded on 8th September 2008 by Mr and Mrs Juliana Oviam Ahonsi
                </h2>
                <div class="space-y-4 text-[15.5px] leading-relaxed text-[#5a6678]">
                    <p>
                        <strong>Oviajul God's Wisdom School</strong> was founded on <span class="text-brand-blue font-semibold">8th September 2008</span> in Dutse Baupma, Abuja, by proprietors <strong>Mr and Mrs Juliana Oviam Ahonsi</strong>.
                    </p>
                    <p>
                        What started as a calling rather than a mere commercial business has progressively grown from nursery and primary education into a thriving secondary school. The school was established to provide sound, disciplined, and godly education to every child in our community regardless of background.
                    </p>
                    <p>
                        Over the years, the institution has stood out for steadfast moral rectitude, all-round curriculum teaching, and loving mentorship that prepares learners for lifelong uprightness and leadership.
                    </p>
                </div>

                <div class="mt-8 grid grid-cols-3 gap-4 pt-6 border-t border-brand-border">
                    <div>
                        <div class="font-serif text-2xl sm:text-3xl font-bold text-[#006808]">2008</div>
                        <div class="text-[11px] text-[#5a6678] uppercase tracking-wider font-semibold">Founded</div>
                    </div>
                    <div>
                        <div class="font-serif text-2xl sm:text-3xl font-bold text-brand-darkgold">Nursery &rarr; Sec</div>
                        <div class="text-[11px] text-[#5a6678] uppercase tracking-wider font-semibold">Academic Range</div>
                    </div>
                    <div>
                        <div class="font-serif text-2xl sm:text-3xl font-bold text-brand-blue">Dutse Baupma</div>
                        <div class="text-[11px] text-[#5a6678] uppercase tracking-wider font-semibold">Abuja, Nigeria</div>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-5 space-y-4">
                <div class="relative rounded-2xl overflow-hidden border border-brand-border shadow-md">
                    <img src="/assets/img/school_campus_building.jpg" alt="Oviajul God's Wisdom School Campus" class="w-full h-64 object-cover">
                    <div class="absolute bottom-0 inset-x-0 bg-gradient-to-t from-black/80 via-black/40 to-transparent p-4 text-white">
                        <p class="text-xs font-semibold">School Campus &amp; Administrative Block</p>
                        <p class="text-[11px] text-white/80">Dutse Baupma, Abuja</p>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div class="rounded-xl overflow-hidden border border-brand-border shadow-sm">
                        <img src="/assets/img/pupils_primary_group.jpg" alt="Primary Pupils" class="w-full h-32 object-cover">
                    </div>
                    <div class="rounded-xl overflow-hidden border border-brand-border shadow-sm">
                        <img src="/assets/img/students_classroom_study.jpg" alt="Secondary Students" class="w-full h-32 object-cover">
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ===== CORE PURPOSE: THE TOTAL CHILD ===== -->
<section class="py-16 sm:py-20 bg-brand-light border-y border-brand-border">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6">
        <div class="text-center max-w-3xl mx-auto mb-14">
            <span class="text-[11px] font-bold tracking-[0.18em] uppercase text-brand-gold-text bg-white px-3 py-1.5 rounded-full border border-amber-200/60 inline-block mb-3">
                Our Foundational Aim
            </span>
            <h2 class="font-serif text-[clamp(26px,3vw,38px)] font-bold text-brand-blue leading-tight mb-4">
                Developing the Total Child to Full Potential
            </h2>
            <p class="text-[15.5px] leading-relaxed text-[#5a6678]">
                The school aims to develop the total child to their full potential across six fundamental dimensions:
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            <div class="bg-white rounded-2xl p-6 border border-brand-border shadow-sm">
                <div class="w-12 h-12 rounded-xl bg-blue-50 text-brand-blue flex items-center justify-center text-xl mb-4">
                    <i class="fas fa-graduation-cap"></i>
                </div>
                <h3 class="font-serif text-lg font-bold text-brand-blue mb-2">1. Academically</h3>
                <p class="text-sm leading-relaxed text-[#5a6678]">
                    Teaching multiple subjects thoroughly to make every child fit all-round educationally.
                </p>
            </div>

            <div class="bg-white rounded-2xl p-6 border border-brand-border shadow-sm">
                <div class="w-12 h-12 rounded-xl bg-green-50 text-[#006808] flex items-center justify-center text-xl mb-4">
                    <i class="fas fa-shield-alt"></i>
                </div>
                <h3 class="font-serif text-lg font-bold text-brand-blue mb-2">2. Morally</h3>
                <p class="text-sm leading-relaxed text-[#5a6678]">
                    Inculcating integrity and character to withstand gross materialism, moral decadence, and examination malpractice.
                </p>
            </div>

            <div class="bg-white rounded-2xl p-6 border border-brand-border shadow-sm">
                <div class="w-12 h-12 rounded-xl bg-amber-50 text-brand-darkgold flex items-center justify-center text-xl mb-4">
                    <i class="fas fa-praying-hands"></i>
                </div>
                <h3 class="font-serif text-lg font-bold text-brand-blue mb-2">3. Spiritually</h3>
                <p class="text-sm leading-relaxed text-[#5a6678]">
                    Teaching children uprightness and guiding them in a loving, reverent relationship with their Maker-God.
                </p>
            </div>

            <div class="bg-white rounded-2xl p-6 border border-brand-border shadow-sm">
                <div class="w-12 h-12 rounded-xl bg-purple-50 text-purple-700 flex items-center justify-center text-xl mb-4">
                    <i class="fas fa-users"></i>
                </div>
                <h3 class="font-serif text-lg font-bold text-brand-blue mb-2">4. Socially</h3>
                <p class="text-sm leading-relaxed text-[#5a6678]">
                    Cultivating teamwork, mutual respect, good communication, and positive community engagement.
                </p>
            </div>

            <div class="bg-white rounded-2xl p-6 border border-brand-border shadow-sm">
                <div class="w-12 h-12 rounded-xl bg-rose-50 text-rose-700 flex items-center justify-center text-xl mb-4">
                    <i class="fas fa-heart"></i>
                </div>
                <h3 class="font-serif text-lg font-bold text-brand-blue mb-2">5. Emotionally</h3>
                <p class="text-sm leading-relaxed text-[#5a6678]">
                    Nurturing positive self-esteem, confidence, emotional balance, and resilience in a supportive learning atmosphere.
                </p>
            </div>

            <div class="bg-white rounded-2xl p-6 border border-brand-border shadow-sm">
                <div class="w-12 h-12 rounded-xl bg-teal-50 text-teal-700 flex items-center justify-center text-xl mb-4">
                    <i class="fas fa-running"></i>
                </div>
                <h3 class="font-serif text-lg font-bold text-brand-blue mb-2">6. Physically</h3>
                <p class="text-sm leading-relaxed text-[#5a6678]">
                    Promoting health, physical vitality, good habits, and sportsmanship through healthy activities.
                </p>
            </div>
        </div>
    </div>
</section>

<!-- ===== OUR 5 MISSION STATEMENTS ===== -->
<section id="mission" class="py-16 sm:py-20 bg-white">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6">
        <div class="border-2 border-dashed border-amber-300 rounded-3xl p-8 sm:p-12 bg-amber-50/40 mb-14 text-center">
            <span class="text-xs uppercase tracking-widest font-bold text-brand-darkgold">Our Mission</span>
            <blockquote class="font-serif text-[clamp(20px,2.5vw,28px)] text-brand-blue font-semibold mt-2 mb-3">
                &ldquo;Oviajul God's Wisdom School is a calling and not a business venture only.&rdquo;
            </blockquote>
            <p class="text-sm text-[#5a6678] max-w-2xl mx-auto">
                These five mission statements guide our vision, teachers, and daily operations:
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            <div class="p-6 rounded-2xl border border-brand-border bg-white shadow-sm flex gap-4">
                <div class="w-10 h-10 rounded-xl bg-amber-100 text-brand-darkgold font-serif font-bold text-lg flex items-center justify-center shrink-0">1</div>
                <div>
                    <h4 class="font-serif font-bold text-brand-blue text-base mb-1">Standing Against Modern Vices</h4>
                    <p class="text-xs text-[#5a6678] leading-relaxed">To build up the child who will stand against the vices of this modern society: such as gross materialism, moral decadence, and examination malpractice.</p>
                </div>
            </div>

            <div class="p-6 rounded-2xl border border-brand-border bg-white shadow-sm flex gap-4">
                <div class="w-10 h-10 rounded-xl bg-amber-100 text-brand-darkgold font-serif font-bold text-lg flex items-center justify-center shrink-0">2</div>
                <div>
                    <h4 class="font-serif font-bold text-brand-blue text-base mb-1">Uprightness &amp; Relationship with God</h4>
                    <p class="text-xs text-[#5a6678] leading-relaxed">To teach children to be upright in social, moral, and good relationship with their Maker-God.</p>
                </div>
            </div>

            <div class="p-6 rounded-2xl border border-brand-border bg-white shadow-sm flex gap-4">
                <div class="w-10 h-10 rounded-xl bg-amber-100 text-brand-darkgold font-serif font-bold text-lg flex items-center justify-center shrink-0">3</div>
                <div>
                    <h4 class="font-serif font-bold text-brand-blue text-base mb-1">All-Round Academic Fitness</h4>
                    <p class="text-xs text-[#5a6678] leading-relaxed">To teach many subjects to children to make them fit all round educationally.</p>
                </div>
            </div>

            <div class="p-6 rounded-2xl border border-brand-border bg-white shadow-sm flex gap-4">
                <div class="w-10 h-10 rounded-xl bg-amber-100 text-brand-darkgold font-serif font-bold text-lg flex items-center justify-center shrink-0">4</div>
                <div>
                    <h4 class="font-serif font-bold text-brand-blue text-base mb-1">Quality Community Service</h4>
                    <p class="text-xs text-[#5a6678] leading-relaxed">To provide quality education services to the community.</p>
                </div>
            </div>

            <div class="p-6 rounded-2xl border border-brand-border bg-white shadow-sm flex gap-4 md:col-span-2 lg:col-span-2">
                <div class="w-10 h-10 rounded-xl bg-amber-100 text-brand-darkgold font-serif font-bold text-lg flex items-center justify-center shrink-0">5</div>
                <div>
                    <h4 class="font-serif font-bold text-brand-blue text-base mb-1">Training the Child of a Common Man</h4>
                    <p class="text-xs text-[#5a6678] leading-relaxed">To train the child of a common man who cannot afford much — ensuring sound, quality, and dignified education is accessible to everyone.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ===== PROPRIETORSHIP & LEADERSHIP ===== -->
<section id="leadership" class="py-16 sm:py-20 bg-brand-light border-y border-brand-border">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6">
        <div class="max-w-3xl mx-auto text-center mb-12">
            <span class="text-[11px] font-bold tracking-[0.18em] uppercase text-brand-gold-text bg-white px-3 py-1.5 rounded-full border border-amber-200/60 inline-block mb-3">
                School Leadership
            </span>
            <h2 class="font-serif text-[clamp(26px,3vw,38px)] font-bold text-brand-blue leading-tight mb-4">
                Proprietor &amp; Management
            </h2>
            <p class="text-[15.5px] leading-relaxed text-[#5a6678]">
                Guided by seasoned educators dedicated to selfless community service and disciplined mentorship.
            </p>
        </div>

        <div class="max-w-2xl mx-auto bg-white rounded-3xl border border-brand-border p-8 sm:p-10 shadow-sm text-center">
            <div class="w-20 h-20 rounded-2xl bg-amber-50 text-brand-darkgold flex items-center justify-center mx-auto mb-5 text-3xl">
                <i class="fas fa-user-tie"></i>
            </div>
            <span class="text-[11px] font-bold uppercase tracking-wider text-brand-darkgold bg-amber-50 px-3 py-1 rounded-full">Proprietors</span>
            <h3 class="font-serif text-2xl font-bold text-brand-blue mt-3 mb-2">Mr and Mrs Juliana Oviam Ahonsi</h3>
            <p class="text-xs uppercase tracking-widest text-[#5a6678] mb-4">Founders &amp; Proprietors</p>
            <p class="text-sm leading-relaxed text-[#5a6678] max-w-lg mx-auto">
                Founding Oviajul God's Wisdom School in 2008 as a calling, Mr and Mrs Juliana Oviam Ahonsi have guided hundreds of children through foundational literacy, moral excellence, and academic distinction across Nursery, Primary, and Secondary education.
            </p>
        </div>
    </div>
</section>

<!-- ===== SCHOOL ANTHEM & MOTTO ===== -->
<section id="anthem" class="py-16 sm:py-20 bg-white">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6">
        <div class="max-w-2xl mx-auto text-center">
            <div class="w-16 h-16 rounded-full border-2 border-brand-gold bg-white flex items-center justify-center mx-auto mb-6 overflow-hidden">
                <img src="/assets/img/logo.png" alt="OGWNPS Crest" class="w-[85%] h-[85%] object-contain">
            </div>
            <span class="text-xs uppercase tracking-widest font-bold text-brand-darkgold block mb-2">School Motto</span>
            <h3 class="font-serif text-2xl sm:text-3xl font-bold text-brand-blue mb-8">
                &ldquo;God gives wisdom we impact lives together&rdquo;
            </h3>

            <div class="border border-brand-border rounded-3xl p-8 bg-brand-light text-center space-y-4 shadow-sm">
                <div class="w-10 h-10 rounded-xl bg-white text-[#006808] flex items-center justify-center mx-auto text-lg shadow-sm">
                    <i class="fas fa-music"></i>
                </div>
                <h4 class="font-serif text-xl font-bold text-brand-blue">The School Anthem</h4>
                <div class="space-y-4 text-sm text-[#5a6678] italic leading-relaxed max-w-md mx-auto pt-2">
                    <p>&ldquo;OGWNPS, OGWNPS, great and grand,<br>Citadel of learning in our land.<br>With knowledge, wisdom, and upright ways,<br>We lift your banner high always.&rdquo;</p>
                    <p>&ldquo;Our teachers guide us, strong and true,<br>To build a future, bright and new.<br>In unity and brotherhood,<br>We strive for truth and all that's good.&rdquo;</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ===== CTA ===== -->
<section class="py-16 bg-brand-light border-t border-brand-border">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6 text-center">
        <h2 class="font-serif text-[clamp(24px,3vw,34px)] font-bold text-brand-blue mb-4">
            Join the Oviajul Family
        </h2>
        <p class="text-[15px] text-[#5a6678] max-w-xl mx-auto mb-8">
            Admissions are ongoing across Nursery, Primary, and Secondary sections. Experience quality, godly education designed for every child.
        </p>
        <div class="flex flex-wrap items-center justify-center gap-4">
            <a href="/admission/apply" class="px-7 py-3 rounded-xl bg-brand-gold text-brand-blue text-sm font-bold shadow-sm hover:brightness-105 transition-all">
                Apply for Admission
            </a>
            <a href="/contact" class="px-7 py-3 rounded-xl border border-brand-border bg-white text-brand-blue text-sm font-semibold hover:bg-brand-light transition-all">
                Contact Campus
            </a>
        </div>
    </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
