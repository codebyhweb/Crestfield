<?php
/**
 * includes/footer.php — public site footer.
 *
 * Every value here comes from `system_settings` through includes/site_identity.php
 * so nothing in this block can drift from what was saved in Manage → Settings.
 */
if (!function_exists('site_identity')) {
    require_once __DIR__ . '/../core/functions.php';
    require_once __DIR__ . '/site_identity.php';
}

$identity = site_identity();

$siteName       = $identity['name'];
$primaryColor   = $identity['primary'];
$secondaryColor = $identity['secondary'];
$schoolMotto    = $identity['motto'];
$schoolAddress  = $identity['address'];
$foundedYear    = $identity['founded_year'];
$logoSrc        = $identity['logo_src'];
$initials       = $identity['initials'];
$phoneLinks     = site_phone_links();
$emailLinks     = site_email_links();

$footerBgIsLight = isLightColor($primaryColor);
$footerFg        = $footerBgIsLight ? '#0f172a' : '#ffffff';
$footerMuted     = $footerBgIsLight ? '#475569' : 'rgba(255,255,255,0.72)';
$footerVeryMuted = $footerBgIsLight ? '#64748b' : 'rgba(255,255,255,0.48)';
$footerGold      = $footerBgIsLight ? adjustBrightness($secondaryColor, -30) : $secondaryColor;
$footerBorder    = $footerBgIsLight ? 'rgba(15,23,42,0.1)' : 'rgba(255,255,255,0.1)';
?>

<!-- Footer -->
<footer style="background-color: <?php echo htmlspecialchars($primaryColor, ENT_QUOTES, 'UTF-8'); ?>; color: <?php echo $footerFg; ?>;">
    <div class="max-w-[1180px] mx-auto px-4 sm:px-6 pt-12 sm:pt-16">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-8 pb-12">
            <div class="min-w-[220px]">
                <div class="flex items-center gap-3 mb-4">
                    <div class="w-10 h-10 rounded-full border-[1.5px] border-brand-gold bg-white flex items-center justify-center overflow-hidden shrink-0">
                        <?php if ($logoSrc !== ''): ?>
                            <img src="<?php echo htmlspecialchars($logoSrc, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8'); ?>" class="w-[85%] h-[85%] object-contain">
                        <?php else: ?>
                            <span class="text-sm font-bold text-brand-blue"><?php echo htmlspecialchars($initials, ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php endif; ?>
                    </div>
                    <div>
                        <div class="font-serif text-base font-semibold"><?php echo htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8'); ?></div>
                        <?php if ($foundedYear !== ''): ?>
                            <div class="text-[10px] tracking-widest uppercase" style="color: <?php echo $footerVeryMuted; ?>;">Est. <?php echo htmlspecialchars($foundedYear, ENT_QUOTES, 'UTF-8'); ?></div>
                        <?php endif; ?>
                    </div>
                </div>
                <p class="text-[13.5px] leading-relaxed max-w-[280px]" style="color: <?php echo $footerMuted; ?>;">
                    A calling dedicated to developing the total child academically, morally, socially, emotionally, spiritually, and physically.
                </p>
                <?php if ($schoolMotto !== ''): ?>
                <div class="mt-4 text-xs italic" style="color: <?php echo $footerGold; ?>;">
                    &ldquo;<?php echo htmlspecialchars($schoolMotto, ENT_QUOTES, 'UTF-8'); ?>&rdquo;
                </div>
                <?php endif; ?>
            </div>

            <div>
                <div class="text-[11px] sm:text-xs tracking-widest uppercase font-semibold mb-4" style="color: <?php echo $footerGold; ?>;">Academics</div>
                <div class="flex flex-col gap-2.5">
                    <a href="/academics#nursery" class="text-[13.5px] hover:underline transition-colors" style="color: <?php echo $footerMuted; ?>;">Nursery &amp; Kindergarten</a>
                    <a href="/academics#primary" class="text-[13.5px] hover:underline transition-colors" style="color: <?php echo $footerMuted; ?>;">Primary School (Basic 1&ndash;6)</a>
                    <a href="/academics#secondary" class="text-[13.5px] hover:underline transition-colors" style="color: <?php echo $footerMuted; ?>;">Junior Secondary (JSS 1&ndash;3)</a>
                    <a href="/academics#secondary" class="text-[13.5px] hover:underline transition-colors" style="color: <?php echo $footerMuted; ?>;">Senior Secondary (SSS 1&ndash;3)</a>
                </div>
            </div>

            <div>
                <div class="text-[11px] sm:text-xs tracking-widest uppercase font-semibold mb-4" style="color: <?php echo $footerGold; ?>;">Quick Links</div>
                <div class="flex flex-col gap-2.5">
                    <a href="/about" class="text-[13.5px] hover:underline transition-colors" style="color: <?php echo $footerMuted; ?>;">About Our School</a>
                    <a href="/about#mission" class="text-[13.5px] hover:underline transition-colors" style="color: <?php echo $footerMuted; ?>;">Our Mission Statements</a>
                    <a href="/about#history" class="text-[13.5px] hover:underline transition-colors" style="color: <?php echo $footerMuted; ?>;">Our Heritage<?php echo $foundedYear !== '' ? ' (Est. ' . htmlspecialchars($foundedYear, ENT_QUOTES, 'UTF-8') . ')' : ''; ?></a>
                    <a href="/gallery" class="text-[13.5px] hover:underline transition-colors" style="color: <?php echo $footerMuted; ?>;">Photo Gallery</a>
                    <a href="/contact" class="text-[13.5px] hover:underline transition-colors" style="color: <?php echo $footerMuted; ?>;">Contact Campus</a>
                    <a href="/student/auth/login" class="text-[13.5px] font-semibold hover:underline transition-colors" style="color: <?php echo $footerGold; ?>;">Student &amp; Parent Portal Login</a>
                </div>
            </div>

            <div>
                <div class="text-[11px] sm:text-xs tracking-widest uppercase font-semibold mb-4" style="color: <?php echo $footerGold; ?>;">Contact</div>
                <div class="flex flex-col gap-3">
                    <?php if ($schoolAddress !== ''): ?>
                    <div class="text-[13px] leading-relaxed" style="color: <?php echo $footerMuted; ?>;">
                        <i class="fas fa-map-marker-alt w-4" style="color: <?php echo $footerGold; ?>;"></i>
                        <?php echo htmlspecialchars($schoolAddress, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                    <?php endif; ?>

                    <?php foreach ($phoneLinks as $phone): ?>
                        <?php if ($phone['tel'] !== ''): ?>
                        <a href="tel:<?php echo htmlspecialchars($phone['tel'], ENT_QUOTES, 'UTF-8'); ?>" class="text-[13px] hover:underline transition-colors" style="color: <?php echo $footerMuted; ?>;">
                            <i class="fas fa-phone w-4" style="color: <?php echo $footerGold; ?>;"></i> <?php echo htmlspecialchars($phone['display'], ENT_QUOTES, 'UTF-8'); ?>
                        </a>
                        <?php else: ?>
                        <div class="text-[13px]" style="color: <?php echo $footerMuted; ?>;">
                            <i class="fas fa-phone w-4" style="color: <?php echo $footerGold; ?>;"></i> <?php echo htmlspecialchars($phone['display'], ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                        <?php endif; ?>
                    <?php endforeach; ?>

                    <?php foreach ($emailLinks as $email): ?>
                    <a href="mailto:<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>" class="text-[13px] hover:underline transition-colors break-all" style="color: <?php echo $footerMuted; ?>;">
                        <i class="fas fa-envelope w-4" style="color: <?php echo $footerGold; ?>;"></i> <?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>
                    </a>
                    <?php endforeach; ?>

                    <div class="flex gap-3 pt-1 text-[12px] flex-wrap" style="color: <?php echo $footerVeryMuted; ?>;">
                        <a href="/privacy" class="hover:underline" style="color: <?php echo $footerMuted; ?>;">Privacy Policy</a>
                        <span>·</span>
                        <a href="/terms" class="hover:underline" style="color: <?php echo $footerMuted; ?>;">Terms of Service</a>
                        <span>·</span>
                        <a href="/sitemap.xml" class="hover:underline" style="color: <?php echo $footerMuted; ?>;">Sitemap</a>
                    </div>
                </div>
            </div>
        </div>

        <div class="py-5 flex flex-col md:flex-row items-center justify-between gap-3" style="border-top: 1px solid <?php echo $footerBorder; ?>;">
            <span class="text-[12.5px] text-center md:text-left" style="color: <?php echo $footerVeryMuted; ?>;">
                &copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8'); ?> &middot; All rights reserved
            </span>
            <span class="text-[12.5px] text-center md:text-right" style="color: <?php echo $footerVeryMuted; ?>;">
                <?php echo htmlspecialchars($schoolMotto, ENT_QUOTES, 'UTF-8'); ?>
            </span>
        </div>
    </div>
</footer>

<script>
const menuBtn = document.getElementById('menuBtn');
const closeBtn = document.getElementById('closeBtn');
const sidebar = document.getElementById('mobileSidebar');
const overlay = document.getElementById('sidebarOverlay');
function openSidebar() {
    if (!sidebar || !overlay || !menuBtn) return;
    sidebar.classList.add('open');
    overlay.classList.add('active');
    menuBtn.classList.add('open');
    document.body.classList.add('no-scroll');
}
function closeSidebar() {
    if (!sidebar || !overlay || !menuBtn) return;
    sidebar.classList.remove('open');
    overlay.classList.remove('active');
    menuBtn.classList.remove('open');
    document.body.classList.remove('no-scroll');
}
if (menuBtn) menuBtn.addEventListener('click', openSidebar);
if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
if (overlay) overlay.addEventListener('click', closeSidebar);
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeSidebar(); });
window.addEventListener('resize', () => { if (window.innerWidth >= 1024) closeSidebar(); });

if (window.lucide) {
    lucide.createIcons();
}
</script>
<script src="/assets/js/actions.js"></script>
</body>
</html>
