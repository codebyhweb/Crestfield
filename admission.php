<?php
require_once __DIR__ . '/includes/public_sections.php';
require_once __DIR__ . '/includes/site_identity.php';
$pageTitle = 'Admissions';
$_id = site_identity();
$seoTitle = 'Admissions at ' . $_id['name'] . ' – Apply Online';
$seoDescription = 'Admission requirements, fees and the online application process for Nursery, Primary (Basic 1–6), Junior Secondary (JSS 1–3) and Senior Secondary (SSS 1–3) places.';
$seoPath = '/admission';
$seoKeywords = ['school admission Abuja', 'nursery admission Abuja', 'primary school admission Nigeria', 'JSS1 admission Abuja', 'SS1 admission Abuja', 'school fees Abuja'];
$seoFaq = [
    ['q' => 'How do I apply for a place?', 'a' => 'Complete the online application at /admission/apply and keep the application number to check your status at /admission/status.'],
    ['q' => 'Which classes can my child be admitted into?', 'a' => 'Admissions are open for Nursery and Kindergarten, Basic 1–6, JSS 1–3 and SSS 1–3, subject to available spaces.'],
    ['q' => 'How do I check my application status?', 'a' => 'Open /admission/status and enter the application number you received after submitting the form.'],
];
include __DIR__ . '/includes/header.php';

render_public_page_hero(
    'Admissions & Enrolment',
    'Admissions at ' . $siteName,
    'Simple, transparent admission process for Nursery, Primary, and Secondary sections in 14 Harmony Avenue, Lagos.',
    [
        ['label' => 'Home', 'url' => '/'],
        ['label' => 'Admissions'],
    ]
);
?>

<section class="py-16 sm:py-20 bg-white">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-14">
            <!-- Left Column: Procedure & Information (8 Cols) -->
            <div class="lg:col-span-8 space-y-12">
                <!-- Introduction banner -->
                <div class="border border-brand-border rounded-2xl p-6 sm:p-8 bg-brand-light">
                    <span class="text-[11px] font-bold tracking-widest uppercase text-brand-darkgold bg-white px-3 py-1 rounded-full border border-amber-200 inline-block mb-3">
                        Equal Opportunity
                    </span>
                    <h2 class="font-serif text-2xl sm:text-3xl font-bold text-brand-blue mb-3">
                        Quality Education Within Your Reach
                    </h2>
                    <p class="text-[15px] leading-relaxed text-[#5a6678]">
                        In line with our core mission &mdash; <em>&ldquo;To train the child of a common man who cannot afford much&rdquo;</em> &mdash; we maintain an inclusive and supportive admissions policy. Every child is given equal opportunity to learn, grow, and achieve greatness.
                    </p>
                </div>

                <!-- Step-by-Step Procedure -->
                <div>
                    <h3 class="font-serif text-2xl font-bold text-brand-blue mb-6">
                        Admission Procedure (Step-by-Step)
                    </h3>
                    <div class="space-y-4">
                        <div class="flex gap-4 p-5 rounded-2xl border border-brand-border bg-white shadow-sm">
                            <div class="w-10 h-10 rounded-xl bg-amber-50 text-brand-darkgold font-serif font-bold text-lg flex items-center justify-center shrink-0">1</div>
                            <div>
                                <h4 class="font-bold text-base text-brand-blue mb-1">Submit Application</h4>
                                <p class="text-sm text-[#5a6678] leading-relaxed">
                                    Fill out the online application form or visit the school administrative office in Harmony Avenue to obtain an enrolment package.
                                </p>
                            </div>
                        </div>

                        <div class="flex gap-4 p-5 rounded-2xl border border-brand-border bg-white shadow-sm">
                            <div class="w-10 h-10 rounded-xl bg-blue-50 text-brand-blue font-serif font-bold text-lg flex items-center justify-center shrink-0">2</div>
                            <div>
                                <h4 class="font-bold text-base text-brand-blue mb-1">Entrance Evaluation / Placement</h4>
                                <p class="text-sm text-[#5a6678] leading-relaxed">
                                    Prospective pupils and students undergo an age-appropriate assessment in English and Mathematics to determine the best class placement.
                                </p>
                            </div>
                        </div>

                        <div class="flex gap-4 p-5 rounded-2xl border border-brand-border bg-white shadow-sm">
                            <div class="w-10 h-10 rounded-xl bg-green-50 text-[#006808] font-serif font-bold text-lg flex items-center justify-center shrink-0">3</div>
                            <div>
                                <h4 class="font-bold text-base text-brand-blue mb-1">Offer of Admission</h4>
                                <p class="text-sm text-[#5a6678] leading-relaxed">
                                    Successful applicants receive a formal letter of admission along with the fee schedule, booklist, and uniform guidelines.
                                </p>
                            </div>
                        </div>

                        <div class="flex gap-4 p-5 rounded-2xl border border-brand-border bg-white shadow-sm">
                            <div class="w-10 h-10 rounded-xl bg-purple-50 text-purple-700 font-serif font-bold text-lg flex items-center justify-center shrink-0">4</div>
                            <div>
                                <h4 class="font-bold text-base text-brand-blue mb-1">Acceptance &amp; Resumption</h4>
                                <p class="text-sm text-[#5a6678] leading-relaxed">
                                    Upon payment of fees at the bursary, the student receives learning materials, uniforms, and is formally integrated into their assigned class.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Entry Requirements -->
                <div id="eligibility">
                    <h3 class="font-serif text-2xl font-bold text-brand-blue mb-6">
                        Required Documents
                    </h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="p-4 rounded-xl border border-brand-border bg-white flex items-start gap-3">
                            <i class="fas fa-certificate text-brand-darkgold mt-1"></i>
                            <div>
                                <div class="font-semibold text-sm text-brand-blue">Birth Certificate</div>
                                <div class="text-xs text-[#5a6678]">National Population Commission or age declaration</div>
                            </div>
                        </div>
                        <div class="p-4 rounded-xl border border-brand-border bg-white flex items-start gap-3">
                            <i class="fas fa-portrait text-brand-darkgold mt-1"></i>
                            <div>
                                <div class="font-semibold text-sm text-brand-blue">Passport Photographs</div>
                                <div class="text-xs text-[#5a6678]">2 recent passport-size photos of the applicant</div>
                            </div>
                        </div>
                        <div class="p-4 rounded-xl border border-brand-border bg-white flex items-start gap-3">
                            <i class="fas fa-file-alt text-brand-darkgold mt-1"></i>
                            <div>
                                <div class="font-semibold text-sm text-brand-blue">Previous Academic Report</div>
                                <div class="text-xs text-[#5a6678]">Latest report card or transfer certificate (if transferring)</div>
                            </div>
                        </div>
                        <div class="p-4 rounded-xl border border-brand-border bg-white flex items-start gap-3">
                            <i class="fas fa-id-card text-brand-darkgold mt-1"></i>
                            <div>
                                <div class="font-semibold text-sm text-brand-blue">Parent / Guardian ID</div>
                                <div class="text-xs text-[#5a6678]">Valid phone number and identity for emergency contact</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Fees Guidelines -->
                <div id="fees" class="border border-brand-border rounded-2xl p-6 sm:p-8 bg-white shadow-sm">
                    <h3 class="font-serif text-2xl font-bold text-brand-blue mb-3">
                        School Fees &amp; Bursary Information
                    </h3>
                    <p class="text-sm leading-relaxed text-[#5a6678] mb-4">
                        Our fee structure is carefully planned to remain modest, transparent, and manageable for families in the community.
                    </p>
                    <ul class="space-y-2 text-sm text-[#5a6678] list-disc list-inside mb-6">
                        <li>Fees are payable per term (First, Second, and Third term).</li>
                        <li>All fee payments are receipted through the school bursary.</li>
                        <li>Flexible payment arrangements are available upon discussion with the school management.</li>
                    </ul>
                    <div class="flex items-center gap-3 text-xs font-semibold text-[#006808] bg-green-50 p-3 rounded-lg border border-green-200">
                        <i class="fas fa-info-circle"></i>
                        <span>Contact the Bursary directly at the campus for the detailed class-by-class fee breakdown.</span>
                    </div>
                </div>

                <!-- Frequently Asked Questions -->
                <div id="faq" class="border border-brand-border rounded-2xl p-6 sm:p-8 bg-brand-light">
                    <h3 class="font-serif text-2xl font-bold text-brand-blue mb-4">
                        Frequently Asked Questions
                    </h3>
                    <div class="space-y-3">
                        <details class="bg-white rounded-xl border border-brand-border p-4 cursor-pointer">
                            <summary class="font-bold text-sm text-brand-blue flex items-center justify-between">
                                <span>When do admissions open?</span>
                                <i class="fas fa-chevron-down text-xs text-brand-darkgold"></i>
                            </summary>
                            <p class="text-xs text-[#5a6678] mt-2.5 leading-relaxed">
                                Admissions are ongoing throughout the academic session for Nursery, Primary, and Secondary (JSS 1–3 and SSS 1–2).
                            </p>
                        </details>

                        <details class="bg-white rounded-xl border border-brand-border p-4 cursor-pointer">
                            <summary class="font-bold text-sm text-brand-blue flex items-center justify-between">
                                <span>Can I pay fees per term?</span>
                                <i class="fas fa-chevron-down text-xs text-brand-darkgold"></i>
                            </summary>
                            <p class="text-xs text-[#5a6678] mt-2.5 leading-relaxed">
                                Yes. School fees are structured termly (three terms per academic session) to make payments convenient for parents and guardians.
                            </p>
                        </details>

                        <details class="bg-white rounded-xl border border-brand-border p-4 cursor-pointer">
                            <summary class="font-bold text-sm text-brand-blue flex items-center justify-between">
                                <span>Are textbooks and uniforms provided at the school?</span>
                                <i class="fas fa-chevron-down text-xs text-brand-darkgold"></i>
                            </summary>
                            <p class="text-xs text-[#5a6678] mt-2.5 leading-relaxed">
                                Yes. Official uniforms, sportswear, customized notebooks, and textbook packages can be obtained directly from the school store upon admission.
                            </p>
                        </details>
                    </div>
                </div>
            </div>

            <!-- Right Column: Quick Action Cards (4 Cols) -->
            <div class="lg:col-span-4 space-y-6">
                <!-- Apply Now Box -->
                <div class="border border-brand-border rounded-3xl p-6 sm:p-8 bg-brand-blue text-white text-center shadow-lg">
                    <div class="w-14 h-14 rounded-2xl bg-white/10 text-brand-gold flex items-center justify-center mx-auto mb-4 text-2xl">
                        <i class="fas fa-user-plus"></i>
                    </div>
                    <h3 class="font-serif text-xl font-bold text-white mb-2">Ready to Apply?</h3>
                    <p class="text-xs text-white/75 leading-relaxed mb-6">
                        Start your online admission application now. Takes only a few minutes to submit.
                    </p>
                    <a href="/admission/apply" class="block w-full py-3 px-4 rounded-xl bg-brand-gold text-brand-blue font-bold text-sm hover:brightness-105 transition-all">
                        Complete Online Form
                    </a>
                </div>

                <!-- Check Status Box -->
                <div class="border border-brand-border rounded-3xl p-6 sm:p-8 bg-white text-center shadow-sm">
                    <div class="w-14 h-14 rounded-2xl bg-amber-50 text-brand-darkgold flex items-center justify-center mx-auto mb-4 text-2xl">
                        <i class="fas fa-search"></i>
                    </div>
                    <h3 class="font-serif text-xl font-bold text-brand-blue mb-2">Already Applied?</h3>
                    <p class="text-xs text-[#5a6678] leading-relaxed mb-6">
                        Track the status of your submitted application using your Application Number.
                    </p>
                    <a href="/admission/status" class="block w-full py-3 px-4 rounded-xl border-2 border-brand-blue text-brand-blue font-bold text-sm hover:bg-brand-blue hover:text-white transition-all">
                        Check Application Status
                    </a>
                </div>

                <!-- Help & Contact Box -->
                <div class="border border-brand-border rounded-3xl p-6 sm:p-8 bg-brand-light">
                    <h4 class="font-serif text-base font-bold text-brand-blue mb-3">Admission Inquiries</h4>
                    <p class="text-xs text-[#5a6678] leading-relaxed mb-4">
                        Visit us at 14 Harmony Avenue, Lagos, or speak directly with our admissions desk:
                    </p>
                    <div class="space-y-3 text-xs text-[#5a6678]">
                        <div class="flex items-center gap-2">
                            <i class="fas fa-phone text-brand-darkgold"></i>
                            <span><?php echo htmlspecialchars($schoolPhone, ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <div class="flex items-center gap-2">
                            <i class="fas fa-envelope text-brand-darkgold"></i>
                            <span><?php echo htmlspecialchars($schoolEmail, ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <div class="flex items-center gap-2">
                            <i class="fas fa-clock text-brand-darkgold"></i>
                            <span>Monday – Friday: 7:30 AM – 3:30 PM</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
