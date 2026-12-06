<?php
/**
 * /signin — public sign-in hub.
 *
 * A single, direct entry point for every portal so the landing page can carry
 * one obvious "Sign In" button instead of guessing which portal a visitor
 * wants. Each card links straight to that portal's own login screen.
 */
require_once __DIR__ . '/includes/public_sections.php';
require_once __DIR__ . '/includes/site_identity.php';

$pageTitle = 'Sign In';
$_id = site_identity();
$seoTitle = 'Sign In · ' . $_id['name'];
$seoDescription = 'Sign in to the ' . $_id['name'] . ' student or parent portal.';
$seoPath = '/signin';
$seo_index = true;
include __DIR__ . '/includes/header.php';

render_public_page_hero(
    'Portal Access',
    'Sign In',
    'Sign in to your student or parent portal to view results, timetable, assignments and fees.',
    [
        ['label' => 'Home', 'url' => '/'],
        ['label' => 'Sign In'],
    ]
);

$portals = [
    [
        'title' => 'Student Portal',
        'desc'  => 'Results, timetable, assignments, materials and fees.',
        'url'   => '/student/auth/login',
        'icon'  => 'fa-graduation-cap',
        'note'  => '<a href="/student/claim" class="font-semibold text-brand-blue hover:underline">First time? Claim your account &rarr;</a>',
    ],
    [
        'title' => 'Parent Portal',
        'desc'  => 'Your child\'s progress, attendance and school fees.',
        'url'   => '/parent/auth/login',
        'icon'  => 'fa-people-roof',
        'note'  => '',
    ],
];
?>

<section class="py-14 sm:py-20 bg-white">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
            <?php foreach ($portals as $p): ?>
                <a href="<?php echo htmlspecialchars($p['url'], ENT_QUOTES, 'UTF-8'); ?>"
                   class="group flex items-start gap-4 p-6 rounded-2xl bg-white border border-brand-border hover:border-brand-blue hover:shadow-lg transition-all no-underline">
                    <span class="w-12 h-12 rounded-xl bg-green-50 text-[#006808] flex items-center justify-center shrink-0 text-lg">
                        <i class="fas <?php echo htmlspecialchars($p['icon'], ENT_QUOTES, 'UTF-8'); ?>"></i>
                    </span>
                    <span class="min-w-0">
                        <span class="flex items-center gap-2">
                            <span class="font-serif text-lg font-bold text-brand-blue"><?php echo htmlspecialchars($p['title'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <i class="fas fa-arrow-right text-xs text-brand-gold-text opacity-0 group-hover:opacity-100 transition-opacity"></i>
                        </span>
                        <span class="block text-sm text-[#5a6678] mt-1 leading-relaxed"><?php echo htmlspecialchars($p['desc'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php if (!empty($p['note'])): ?>
                            <span class="block text-xs mt-2"><?php echo $p['note']; ?></span>
                        <?php endif; ?>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="mt-10 text-center">
            <p class="text-sm text-[#5a6678]">
                Not enrolled yet?
                <a href="/admission/apply" class="font-semibold text-brand-blue hover:underline">Apply for admission</a>
                or
                <a href="/admission/status" class="font-semibold text-brand-blue hover:underline">track an application</a>.
            </p>
        </div>
    </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
