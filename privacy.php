<?php
$seoTitle = 'Privacy Policy';
$seoDescription = 'How we collect, use, store and protect personal information submitted through this website, including admission applications.';
$seoPath = '/privacy';
$seoIndex = true;
include 'includes/header.php';
render_public_page_hero(
    'Legal',
    'Privacy Policy',
    'How ' . $siteName . ' collects, uses, and protects your personal information.',
    [['label' => 'Home', 'url' => '/'], ['label' => 'Privacy Policy']]
);
?>

<section class="py-20 bg-white">
    <div class="container mx-auto px-6 max-w-4xl">
        <div class="bg-cream rounded-4xl p-10 md:p-14 border border-green-100/50">
            <div class="prose prose-green max-w-none text-slate-600 space-y-6">
                <div>
                    <h2 class="text-2xl font-semibold text-green-900 mb-3">1. Introduction</h2>
                    <p class="leading-relaxed">OGWNPS ("we", "our", "us") is committed to protecting the privacy of our students, parents, staff, and website visitors. This Privacy Policy explains how we collect, use, disclose, and safeguard your information when you visit our website or use our services.</p>
                </div>
                <div>
                    <h2 class="text-2xl font-semibold text-green-900 mb-3">2. Information We Collect</h2>
                    <p class="leading-relaxed">We may collect the following types of information:</p>
                    <ul class="list-disc pl-6 space-y-1 mt-2">
                        <li>Personal identification information (name, email address, phone number, residential address)</li>
                        <li>Student academic records and attendance data</li>
                        <li>Payment and financial transaction information</li>
                        <li>Communication preferences and correspondence</li>
                        <li>Website usage data through cookies and analytics</li>
                    </ul>
                </div>
                <div>
                    <h2 class="text-2xl font-semibold text-green-900 mb-3">3. How We Use Your Information</h2>
                    <p class="leading-relaxed">Your information is used to:</p>
                    <ul class="list-disc pl-6 space-y-1 mt-2">
                        <li>Process admissions and maintain student records</li>
                        <li>Provide academic progress reports and attendance tracking</li>
                        <li>Process fee payments and generate receipts</li>
                        <li>Communicate school announcements and emergency notifications</li>
                        <li>Improve our educational services and digital platforms</li>
                        <li>Comply with legal and regulatory obligations</li>
                    </ul>
                </div>
                <div>
                    <h2 class="text-2xl font-semibold text-green-900 mb-3">4. Data Protection</h2>
                    <p class="leading-relaxed">We implement appropriate technical and organisational measures to protect your personal data against unauthorised access, alteration, disclosure, or destruction. This includes encryption, secure servers, access controls, and regular security audits.</p>
                </div>
                <div>
                    <h2 class="text-2xl font-semibold text-green-900 mb-3">5. Data Sharing</h2>
                    <p class="leading-relaxed">We do not sell, trade, or rent your personal information to third parties. We may share data with trusted service providers who assist in operating our website and services, subject to confidentiality agreements. We may also disclose information when required by law.</p>
                </div>
                <div>
                    <h2 class="text-2xl font-semibold text-green-900 mb-3">6. Your Rights</h2>
                    <p class="leading-relaxed">You have the right to:</p>
                    <ul class="list-disc pl-6 space-y-1 mt-2">
                        <li>Access your personal data held by us</li>
                        <li>Request correction of inaccurate data</li>
                        <li>Request deletion of your data (subject to legal retention requirements)</li>
                        <li>Withdraw consent for data processing where applicable</li>
                        <li>Lodge a complaint with the Nigeria Data Protection Commission (NDPC)</li>
                    </ul>
                </div>
                <div>
                    <h2 class="text-2xl font-semibold text-green-900 mb-3">7. Contact Us</h2>
                    <p class="leading-relaxed">If you have any questions about this Privacy Policy or wish to exercise your data protection rights, please contact our Data Protection Officer:</p>
                    <p class="mt-2"><strong>Email:</strong> privacy@OGWNPS.com<br><strong>Phone:</strong> +234 800 000 0000<br><strong>Address:</strong> Dutse Baupma, Abuja, Nigeria.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
