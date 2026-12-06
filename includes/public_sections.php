<?php
/**
 * Shared UI section helpers for public pages using SQL theme colors & Jost typography.
 */

function render_public_page_hero(string $eyebrow, string $title, string $subtitle, array $breadcrumbs = [], ?array $cta = null): void
{
    global $headerTextColor, $primaryIsLight;
    $crumbMuted   = $primaryIsLight ? '#64748b' : 'rgba(255,255,255,0.62)';
    $crumbSlash   = $primaryIsLight ? '#94a3b8' : 'rgba(255,255,255,0.42)';
    $crumbActive  = $primaryIsLight ? '#0f172a' : 'rgba(255,255,255,0.88)';
    $subtitleClr  = $primaryIsLight ? '#334155' : 'rgba(255,255,255,0.78)';
    ?>
    <section class="relative bg-brand-blue overflow-hidden" style="color: <?php echo $headerTextColor; ?>;">
        <div class="absolute right-[-90px] top-1/2 -translate-y-1/2 w-[360px] h-[360px] rounded-full border border-brand-gold/20 pointer-events-none"></div>

        <div class="relative max-w-[1180px] mx-auto px-4 sm:px-6 py-12 sm:py-16">
            <?php if (!empty($breadcrumbs)): ?>
                <nav class="flex flex-wrap items-center gap-1.5 text-[12.5px] mb-3.5" aria-label="Breadcrumb" style="color: <?php echo $crumbMuted; ?>;">
                    <?php foreach ($breadcrumbs as $i => $crumb): ?>
                        <?php if ($i > 0): ?>
                            <span style="color: <?php echo $crumbSlash; ?>;">/</span>
                        <?php endif; ?>
                        <?php if (!empty($crumb['url'])): ?>
                            <a href="<?php echo htmlspecialchars($crumb['url'], ENT_QUOTES, 'UTF-8'); ?>" class="hover:underline transition-colors" style="color: <?php echo $crumbMuted; ?>;">
                                <?php echo htmlspecialchars($crumb['label'], ENT_QUOTES, 'UTF-8'); ?>
                            </a>
                        <?php else: ?>
                            <span style="color: <?php echo $crumbActive; ?>;"><?php echo htmlspecialchars($crumb['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>

            <h1 class="font-serif text-[clamp(30px,4.2vw,46px)] font-semibold leading-[1.12] max-w-[780px] mb-3" style="color: <?php echo $headerTextColor; ?>;">
                <?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?>
            </h1>

            <p class="text-[15.5px] sm:text-[17px] leading-relaxed max-w-[680px]" style="color: <?php echo $subtitleClr; ?>;">
                <?php echo htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8'); ?>
            </p>
        </div>
    </section>
    <?php
}

function render_public_cta_banner(?string $customTitle = null, ?string $customSub = null): void
{
    global $ctaBannerText, $ctaBannerMuted, $ctaBannerBtnBg, $ctaBannerBtnText, $secondaryIsLight;
    $title   = $customTitle ?? getSetting('landing_cta_title', 'Ready to Give Your Child the Best?');
    $sub     = $customSub ?? getSetting('landing_cta_subtitle', 'Enrol your ward for the academic session. Limited spaces available across Primary, JSS 1, and SS 1 intakes.');
    $btnText = getSetting('landing_cta_btn_text', 'Apply Online Now');
    ?>
    <section class="bg-brand-gold">
        <div class="max-w-[1180px] mx-auto px-4 sm:px-6 py-14 sm:py-20 flex flex-col md:flex-row items-center justify-between gap-8">
            <div class="max-w-[600px] text-center md:text-left">
                <h2 class="font-serif text-[clamp(26px,3.4vw,40px)] font-semibold leading-[1.12] mb-3" style="color: <?php echo $ctaBannerText; ?>;">
                    <?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?>
                </h2>
                <p class="text-[16px] leading-relaxed" style="color: <?php echo $ctaBannerMuted; ?>;">
                    <?php echo htmlspecialchars($sub, ENT_QUOTES, 'UTF-8'); ?>
                </p>
            </div>
            <div class="flex gap-3.5 flex-wrap justify-center">
                <a href="/admission/apply" class="px-8 py-4 rounded-[10px] text-[15px] font-bold hover:opacity-90 transition-opacity" style="background-color: <?php echo $ctaBannerBtnBg; ?>; color: <?php echo $ctaBannerBtnText; ?>;">
                    <?php echo htmlspecialchars($btnText, ENT_QUOTES, 'UTF-8'); ?>
                </a>
                <a href="/contact" class="px-8 py-4 rounded-[10px] border-[1.5px] text-[15px] font-semibold hover:bg-brand-blue hover:text-white transition-colors" style="border-color: <?php echo $secondaryIsLight ? 'rgba(15,23,42,0.35)' : 'rgba(255,255,255,0.45)'; ?>; color: <?php echo $ctaBannerText; ?>;">
                    Contact us
                </a>
            </div>
        </div>
    </section>
    <?php
}
