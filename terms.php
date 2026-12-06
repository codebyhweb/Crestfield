<?php
$seoTitle = 'Terms of Service';
$seoDescription = 'The terms governing use of this website, admission applications and the parent, student and staff portals.';
$seoPath = '/terms';
$seoIndex = true;
include 'includes/header.php';
render_public_page_hero(
    'Legal',
    'Terms of Service',
    'The terms governing the use of ' . $siteName . '\'s website and public services.',
    [['label' => 'Home', 'url' => '/'], ['label' => 'Terms of Service']]
);
?>

<section class="py-20 bg-white">
    <div class="container mx-auto px-6 max-w-4xl">
        <div class="bg-cream rounded-4xl p-10 md:p-14 border border-green-100/50">
            <div class="prose prose-green max-w-none text-slate-600 space-y-6">
                <div>
                    <h2 class="text-2xl font-semibold text-green-900 mb-3">1. Acceptance of Terms</h2>
                    <p class="leading-relaxed">By accessing and using the OGWNPS website and portals, you agree to comply with and be bound by these Terms of Service. If you do not agree with any part of these terms, you should not use our services.</p>
                </div>
                <div>
                    <h2 class="text-2xl font-semibold text-green-900 mb-3">2. User Accounts</h2>
                    <p class="leading-relaxed">Users are responsible for maintaining the confidentiality of their account credentials. You agree to notify us immediately of any unauthorised use of your account. We reserve the right to suspend or terminate accounts that violate our policies.</p>
                </div>
                <div>
                    <h2 class="text-2xl font-semibold text-green-900 mb-3">3. Acceptable Use</h2>
                    <p class="leading-relaxed">You agree to use our platforms only for lawful purposes and in a manner that does not infringe the rights of others. Prohibited activities include:</p>
                    <ul class="list-disc pl-6 space-y-1 mt-2">
                        <li>Unauthorised access to other user accounts or systems</li>
                        <li>Uploading malicious code or attempting to compromise security</li>
                        <li>Harassment, bullying, or offensive communication</li>
                        <li>Commercial exploitation of school resources without permission</li>
                    </ul>
                </div>
                <div>
                    <h2 class="text-2xl font-semibold text-green-900 mb-3">4. Fee Payment Terms</h2>
                    <p class="leading-relaxed">School fees are payable as per the published fee schedule. Late payments may attract penalties. All fees are non-refundable after the first week of term unless otherwise specified. The school reserves the right to review and adjust fees annually.</p>
                </div>
                <div>
                    <h2 class="text-2xl font-semibold text-green-900 mb-3">5. Intellectual Property</h2>
                    <p class="leading-relaxed">All content on the OGWNPS website — including text, graphics, logos, and software — is the property of OGWNPS and is protected by Nigerian intellectual property laws. Unauthorised reproduction or distribution is prohibited.</p>
                </div>
                <div>
                    <h2 class="text-2xl font-semibold text-green-900 mb-3">6. Limitation of Liability</h2>
                    <p class="leading-relaxed">OGWNPS shall not be liable for any indirect, incidental, or consequential damages arising from the use or inability to use our services, including loss of data or interruption of service.</p>
                </div>
                <div>
                    <h2 class="text-2xl font-semibold text-green-900 mb-3">7. Modifications</h2>
                    <p class="leading-relaxed">We reserve the right to modify these terms at any time. Changes will be communicated via our website and/or email. Continued use of our services after changes constitutes acceptance of the updated terms.</p>
                </div>
                <div>
                    <h2 class="text-2xl font-semibold text-green-900 mb-3">8. Governing Law</h2>
                    <p class="leading-relaxed">These terms shall be governed by and construed in accordance with the laws of the Federal Republic of Nigeria. Any disputes shall be subject to the exclusive jurisdiction of the competent courts of the Federal Capital Territory (FCT), Abuja, Nigeria.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
