<?php
require_once __DIR__ . '/includes/public_sections.php';
require_once __DIR__ . '/includes/site_identity.php';
$pageTitle = 'Academics';
$_id = site_identity();
$seoTitle = 'Academics at ' . $_id['name'] . ' – Nursery, Primary & Secondary Curriculum';
$seoDescription = 'Curriculum overview for Nursery and Kindergarten, Primary (Basic 1–6), Junior Secondary (JSS 1–3) and Senior Secondary (SSS 1–3), including BECE, WAEC, NECO and JAMB preparation.';
$seoPath = '/academics';
$seoKeywords = ['nursery curriculum Abuja', 'primary school subjects Nigeria', 'JSS SSS curriculum', 'WAEC preparation school', 'NECO JAMB school Abuja', 'Common Entrance preparation'];
$seoFaq = [
    ['q' => 'What age groups does the school teach?', 'a' => 'Nursery and Kindergarten take children from about age 2, Primary covers Basic 1–6, and Secondary covers JSS 1–3 and SSS 1–3.'],
    ['q' => 'Which examinations do students sit?', 'a' => 'Primary pupils prepare for Primary Common Entrance; secondary students prepare for BECE, WAEC, NECO and JAMB.'],
    ['q' => 'What subjects are taught in secondary school?', 'a' => 'Science, Arts and Commercial disciplines are offered, alongside English, Mathematics, civic and moral instruction.'],
];
include __DIR__ . '/includes/header.php';

render_public_page_hero(
    'Academic Programs · From Foundation to Secondary',
    'Academics at ' . $siteName,
    'Structured, disciplined, and godly education nurturing the total child through Nursery, Primary, and Secondary school.',
    [
        ['label' => 'Home', 'url' => '/'],
        ['label' => 'Academics'],
    ]
);
?>

<!-- ===== ACADEMIC OVERVIEW ===== -->
<section class="py-16 sm:py-20 bg-white">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6">
        <div class="max-w-3xl mx-auto text-center mb-16">
            <span class="text-[11px] font-bold tracking-[0.18em] uppercase text-brand-gold-text bg-amber-50 px-3 py-1.5 rounded-full border border-amber-200/60 inline-block mb-3">
                Curriculum &amp; Learning
            </span>
            <h2 class="font-serif text-[clamp(26px,3vw,38px)] font-bold text-brand-blue leading-tight mb-4">
                Progressive Education Designed for Every Child
            </h2>
            <p class="text-[15.5px] leading-relaxed text-[#5a6678]">
                From early childhood foundations in our nursery classes to intensive preparation for national examinations in secondary school, our curriculum focuses on thorough mastery, disciplined study habits, and strong moral grounding.
            </p>
        </div>

        <!-- 3 MAIN ACADEMIC TIERS -->
        <div class="space-y-16">
            <!-- 1. Nursery & Early Years -->
            <div id="nursery" class="border border-brand-border rounded-3xl p-8 sm:p-12 bg-brand-light">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
                    <div class="lg:col-span-7">
                        <span class="text-[11px] font-bold tracking-widest uppercase text-amber-700 bg-amber-100 px-3 py-1 rounded-full inline-block mb-3">
                            Foundation Stage
                        </span>
                        <h3 class="font-serif text-2xl sm:text-3xl font-bold text-brand-blue mb-3">
                            Nursery &amp; Pre-Primary Education
                        </h3>
                        <p class="text-sm font-semibold text-brand-darkgold mb-4">Creche, Kindergarten &amp; Nursery 1–2</p>
                        <p class="text-[15px] leading-relaxed text-[#5a6678] mb-6">
                            Our early childhood section provides a warm, safe, and stimulating environment where young learners develop curiosity, love for learning, and foundational socialization skills.
                        </p>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm text-[#5a6678]">
                            <div class="flex items-center gap-2"><i class="fas fa-check text-[#006808] text-xs"></i> Phonics &amp; Early Reading</div>
                            <div class="flex items-center gap-2"><i class="fas fa-check text-[#006808] text-xs"></i> Number Concepts &amp; Counting</div>
                            <div class="flex items-center gap-2"><i class="fas fa-check text-[#006808] text-xs"></i> Fine &amp; Gross Motor Skills</div>
                            <div class="flex items-center gap-2"><i class="fas fa-check text-[#006808] text-xs"></i> Creative Play &amp; Rhymes</div>
                            <div class="flex items-center gap-2"><i class="fas fa-check text-[#006808] text-xs"></i> Moral Stories &amp; Courtesy</div>
                            <div class="flex items-center gap-2"><i class="fas fa-check text-[#006808] text-xs"></i> Health Habits &amp; Hygiene</div>
                        </div>
                    </div>
                    <div class="lg:col-span-5">
                        <div class="rounded-2xl overflow-hidden border border-brand-border shadow-sm">
                            <img src="/assets/img/pupils_primary_smiling.jpg" alt="Early learners" class="w-full h-64 object-cover">
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. Primary School -->
            <div id="primary" class="border border-brand-border rounded-3xl p-8 sm:p-12 bg-white shadow-sm">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
                    <div class="lg:col-span-5 order-2 lg:order-1">
                        <div class="rounded-2xl overflow-hidden border border-brand-border shadow-sm">
                            <img src="/assets/img/pupils_primary_group.jpg" alt="Primary pupils" class="w-full h-64 object-cover">
                        </div>
                    </div>
                    <div class="lg:col-span-7 order-1 lg:order-2">
                        <span class="text-[11px] font-bold tracking-widest uppercase text-[#006808] bg-green-50 px-3 py-1 rounded-full inline-block mb-3">
                            Basic Education
                        </span>
                        <h3 class="font-serif text-2xl sm:text-3xl font-bold text-brand-blue mb-3">
                            Primary School Education
                        </h3>
                        <p class="text-sm font-semibold text-brand-darkgold mb-4">Basic 1 to Basic 6</p>
                        <p class="text-[15px] leading-relaxed text-[#5a6678] mb-6">
                            Building strong mastery in literacy, numeracy, scientific inquiry, and civic responsibility. In accordance with our mission, we teach many subjects to ensure every child is fit all-round educationally.
                        </p>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm text-[#5a6678]">
                            <div class="flex items-center gap-2"><i class="fas fa-check text-[#006808] text-xs"></i> English Language &amp; Verbal Reasoning</div>
                            <div class="flex items-center gap-2"><i class="fas fa-check text-[#006808] text-xs"></i> Mathematics &amp; Quantitative</div>
                            <div class="flex items-center gap-2"><i class="fas fa-check text-[#006808] text-xs"></i> Basic Science &amp; Technology</div>
                            <div class="flex items-center gap-2"><i class="fas fa-check text-[#006808] text-xs"></i> Social Studies &amp; Civic Education</div>
                            <div class="flex items-center gap-2"><i class="fas fa-check text-[#006808] text-xs"></i> Computer Studies &amp; ICT</div>
                            <div class="flex items-center gap-2"><i class="fas fa-check text-[#006808] text-xs"></i> Christian Religious Studies (CRS)</div>
                            <div class="flex items-center gap-2"><i class="fas fa-check text-[#006808] text-xs"></i> Agricultural Science &amp; Home Econs</div>
                            <div class="flex items-center gap-2"><i class="fas fa-check text-[#006808] text-xs"></i> Creative &amp; Cultural Arts</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. Secondary School -->
            <div id="secondary" class="border border-brand-border rounded-3xl p-8 sm:p-12 bg-brand-light">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
                    <div class="lg:col-span-7">
                        <span class="text-[11px] font-bold tracking-widest uppercase text-brand-blue bg-blue-50 px-3 py-1 rounded-full inline-block mb-3">
                            Secondary Division
                        </span>
                        <h3 class="font-serif text-2xl sm:text-3xl font-bold text-brand-blue mb-3">
                            Secondary School Education
                        </h3>
                        <p class="text-sm font-semibold text-brand-darkgold mb-4">Junior Secondary (JSS 1–3) &amp; Senior Secondary (SSS 1–3)</p>
                        <p class="text-[15px] leading-relaxed text-[#5a6678] mb-6">
                            Rigorous preparation for BECE, WAEC, NECO, and JAMB. We emphasize academic integrity and absolute abhorrence of examination malpractice, grooming independent, confident scholars.
                        </p>

                        <div class="space-y-4">
                            <div class="p-4 rounded-xl bg-white border border-brand-border">
                                <h4 class="font-bold text-sm text-brand-blue mb-1">Junior Secondary (JSS 1 – JSS 3)</h4>
                                <p class="text-xs text-[#5a6678] leading-relaxed">
                                    Comprehensive syllabus covering English, Mathematics, Basic Science, Social Studies, Business Studies, Civic Education, CRS, PHE, and Basic Technology leading up to the BECE examination.
                                </p>
                            </div>

                            <div class="p-4 rounded-xl bg-white border border-brand-border">
                                <h4 class="font-bold text-sm text-brand-blue mb-1">Senior Secondary (SSS 1 – SSS 3)</h4>
                                <p class="text-xs text-[#5a6678] leading-relaxed mb-2">
                                    Focused streams preparing learners for tertiary education:
                                </p>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 text-[11px] text-[#5a6678]">
                                    <div class="bg-gray-50 p-2 rounded border border-gray-100">
                                        <strong class="text-brand-blue block">Science:</strong> Physics, Chemistry, Biology, Further Maths.
                                    </div>
                                    <div class="bg-gray-50 p-2 rounded border border-gray-100">
                                        <strong class="text-brand-blue block">Arts:</strong> Literature, Government, CRS, History.
                                    </div>
                                    <div class="bg-gray-50 p-2 rounded border border-gray-100">
                                        <strong class="text-brand-blue block">Commercial:</strong> Accounting, Commerce, Economics.
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="lg:col-span-5">
                        <div class="rounded-2xl overflow-hidden border border-brand-border shadow-sm mb-4">
                            <img src="/assets/img/students_classroom_study.jpg" alt="Secondary students in class" class="w-full h-48 object-cover">
                        </div>
                        <div class="rounded-2xl overflow-hidden border border-brand-border shadow-sm">
                            <img src="/assets/img/teacher_classroom_lesson.jpg" alt="Teacher delivering lesson" class="w-full h-48 object-cover">
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ===== MORAL CULTURE SECTION ===== -->
<section class="py-16 bg-white border-t border-brand-border">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6">
        <div class="max-w-3xl mx-auto border border-amber-200 rounded-3xl p-8 sm:p-10 bg-amber-50/50 text-center">
            <div class="w-12 h-12 rounded-xl bg-white text-brand-darkgold flex items-center justify-center mx-auto mb-4 text-xl shadow-sm">
                <i class="fas fa-shield-alt"></i>
            </div>
            <h3 class="font-serif text-2xl font-bold text-brand-blue mb-3">Our Academic Philosophy</h3>
            <p class="text-sm text-[#5a6678] leading-relaxed max-w-xl mx-auto mb-6">
                We believe that education without moral fortitude is incomplete. We train every child to be honest, diligent, and self-reliant, rejecting examination malpractice and building genuine academic excellence.
            </p>
            <a href="/admission/apply" class="inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-brand-gold text-brand-blue text-xs font-bold uppercase tracking-wider shadow-sm hover:brightness-105 transition-all">
                Enroll Your Child Today <i class="fas fa-arrow-right text-[10px]"></i>
            </a>
        </div>
    </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
