<?php
require_once __DIR__ . '/includes/public_sections.php';
require_once __DIR__ . '/includes/site_identity.php';
$pageTitle = 'Contact Us';
$_id = site_identity();
$_phones = site_phone_links();
$seoTitle = 'Contact ' . $_id['name'] . ' – Address, Phone & Enquiries';
$seoDescription = 'Contact ' . $_id['name'] . ($_id['address'] !== '' ? ' at ' . $_id['address'] : '') . '. '
    . ($_phones ? 'Call ' . implode(' or ', array_map(static fn($p) => $p['display'], $_phones)) . '. ' : '')
    . 'Enquire about admissions, campus visits and academic matters.';
$seoPath = '/contact';
$seoKeywords = ['contact school Abuja', 'school address ' . ($_id['address'] !== '' ? $_id['address'] : 'Abuja'), 'school phone number Abuja', 'campus visit booking'];
include __DIR__ . '/includes/header.php';

render_public_page_hero(
    'Contact & Campus Location',
    'Get in Touch with Us',
    'We are here to assist with admissions, campus visits, and academic inquiries in 14 Harmony Avenue, Lagos.',
    [
        ['label' => 'Home', 'url' => '/'],
        ['label' => 'Contact Us'],
    ]
);
?>

<section class="py-16 sm:py-20 bg-white">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-14">
            <!-- Left: Contact Details (5 Cols) -->
            <div class="lg:col-span-5 space-y-6">
                <div>
                    <span class="text-[11px] font-bold tracking-widest uppercase text-brand-gold-text bg-amber-50 px-3 py-1.5 rounded-full border border-amber-200/60 inline-block mb-3">
                        Campus Office
                    </span>
                    <h2 class="font-serif text-2xl sm:text-3xl font-bold text-brand-blue mb-3">
                        We Would Love to Hear from You
                    </h2>
                    <p class="text-[15px] leading-relaxed text-[#5a6678]">
                        Whether you are a parent seeking admission for your child, an alumnus, or an educational partner, our administrative desk is ready to assist you.
                    </p>
                </div>

                <div class="space-y-4">
                    <div class="p-5 rounded-2xl border border-brand-border bg-white shadow-sm flex items-start gap-4">
                        <div class="w-11 h-11 rounded-xl bg-amber-50 text-brand-darkgold flex items-center justify-center shrink-0 text-lg">
                            <i class="fas fa-map-marker-alt"></i>
                        </div>
                        <div>
                            <div class="font-bold text-sm text-brand-blue mb-1">Campus Address</div>
                            <p class="text-xs text-[#5a6678] leading-relaxed m-0">
                                <?php echo htmlspecialchars($schoolAddress, ENT_QUOTES, 'UTF-8'); ?>
                            </p>
                        </div>
                    </div>

                    <div class="p-5 rounded-2xl border border-brand-border bg-white shadow-sm flex items-start gap-4">
                        <div class="w-11 h-11 rounded-xl bg-green-50 text-[#006808] flex items-center justify-center shrink-0 text-lg">
                            <i class="fas fa-phone-alt"></i>
                        </div>
                        <div>
                            <div class="font-bold text-sm text-brand-blue mb-1">Phone Line</div>
                            <p class="text-xs text-[#5a6678] m-0">
                                <a href="tel:<?php echo htmlspecialchars(preg_replace('/\s+/', '', $schoolPhone), ENT_QUOTES, 'UTF-8'); ?>" class="hover:underline text-brand-blue font-semibold">
                                    <?php echo htmlspecialchars($schoolPhone, ENT_QUOTES, 'UTF-8'); ?>
                                </a>
                            </p>
                            <p class="text-[11px] text-[#9aa3b0] mt-0.5">Calls &amp; Enquiries</p>
                        </div>
                    </div>

                    <div class="p-5 rounded-2xl border border-brand-border bg-white shadow-sm flex items-start gap-4">
                        <div class="w-11 h-11 rounded-xl bg-blue-50 text-brand-blue flex items-center justify-center shrink-0 text-lg">
                            <i class="fas fa-envelope"></i>
                        </div>
                        <div>
                            <div class="font-bold text-sm text-brand-blue mb-1">Email Desk</div>
                            <p class="text-xs text-[#5a6678] m-0">
                                <a href="mailto:<?php echo htmlspecialchars($schoolEmail, ENT_QUOTES, 'UTF-8'); ?>" class="hover:underline text-brand-blue font-semibold">
                                    <?php echo htmlspecialchars($schoolEmail, ENT_QUOTES, 'UTF-8'); ?>
                                </a>
                            </p>
                        </div>
                    </div>

                    <div class="p-5 rounded-2xl border border-brand-border bg-white shadow-sm flex items-start gap-4">
                        <div class="w-11 h-11 rounded-xl bg-purple-50 text-purple-700 flex items-center justify-center shrink-0 text-lg">
                            <i class="fas fa-clock"></i>
                        </div>
                        <div>
                            <div class="font-bold text-sm text-brand-blue mb-1">Office Hours</div>
                            <p class="text-xs text-[#5a6678] m-0">Monday – Friday: 7:30 AM – 3:30 PM</p>
                            <p class="text-[11px] text-[#9aa3b0] mt-0.5">Closed on Weekends &amp; Public Holidays</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right: Contact / Inquiry Form (7 Cols) -->
            <div class="lg:col-span-7">
                <div class="bg-brand-light rounded-3xl p-8 sm:p-10 border border-brand-border shadow-sm">
                    <h3 class="font-serif text-2xl font-bold text-brand-blue mb-2">Send Us an Inquiry</h3>
                    <p class="text-xs text-[#5a6678] mb-6">Have a question regarding admissions, academics, or fees? Fill out the short form below.</p>
                    
                    <form method="POST" action="/contact" class="space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-[#5a6678] mb-1.5">Parent / Guardian Name</label>
                                <input type="text" name="name" required placeholder="Your full name"
                                       class="w-full bg-white border border-brand-border rounded-xl px-4 py-3 text-sm text-[#3a4250] focus:outline-none focus:border-brand-darkgold">
                            </div>
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-[#5a6678] mb-1.5">Phone Number</label>
                                <input type="tel" name="phone" required placeholder="e.g. 08012345678"
                                       class="w-full bg-white border border-brand-border rounded-xl px-4 py-3 text-sm text-[#3a4250] focus:outline-none focus:border-brand-darkgold">
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#5a6678] mb-1.5">Inquiry Type</label>
                            <select name="inquiry_type" class="w-full bg-white border border-brand-border rounded-xl px-4 py-3 text-sm text-[#3a4250] focus:outline-none focus:border-brand-darkgold">
                                <option value="Admissions">Admissions &amp; Enrolment</option>
                                <option value="School Fees">School Fees &amp; Bursary</option>
                                <option value="Academics">Academics &amp; Curriculum</option>
                                <option value="General">General Inquiry</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-[#5a6678] mb-1.5">Your Message</label>
                            <textarea name="message" rows="4" required placeholder="Write your message or inquiry here..."
                                      class="w-full bg-white border border-brand-border rounded-xl px-4 py-3 text-sm text-[#3a4250] focus:outline-none focus:border-brand-darkgold resize-none"></textarea>
                        </div>

                        <button type="button" onclick="alert('Thank you! Your inquiry has been received. Our administration will contact you.');"
                                class="w-full py-3.5 px-6 rounded-xl bg-brand-gold text-brand-blue font-bold text-sm shadow-sm hover:brightness-105 transition-all">
                            Submit Inquiry
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
