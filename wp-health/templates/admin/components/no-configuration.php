<?php

if (!defined('ABSPATH')) {
    exit;
}

$wpUmbrellaImages = WP_UMBRELLA_DIRURL . 'app/images/';
$wpUmbrellaExternalIcon = '<svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 7H6C5.46957 7 4.96086 7.21071 4.58579 7.58579C4.21071 7.96086 4 8.46957 4 9V18C4 18.5304 4.21071 19.0391 4.58579 19.4142C4.96086 19.7893 5.46957 20 6 20H15C15.5304 20 16.0391 19.7893 16.4142 19.4142C16.7893 19.0391 17 18.5304 17 18V13"/><path d="M14 4H20V10"/><path d="M10 14L20 4"/></svg>';

$wpUmbrellaSlides = [
    [
        'tab' => __('Sites', 'wp-health'),
        'caption' => __('Performance, updates and vulnerabilities for every site.', 'wp-health'),
        'image' => 'onboarding/dashboard-main-table.webp',
        'alt' => __('Sites list with performance, updates, vulnerabilities and PHP errors per site', 'wp-health'),
    ],
    [
        'tab' => __('Security', 'wp-health'),
        'caption' => __('Blocked attacks, malware and vulnerabilities for every site.', 'wp-health'),
        'image' => 'onboarding/security-overview.webp',
        'alt' => __('Attacks blocked over 30 days, then sites with protection score, vulnerabilities, malware and blocked attacks', 'wp-health'),
    ],
    [
        'tab' => __('Updates', 'wp-health'),
        'caption' => __('Safe updates with visual regression tests, one by one or in bulk.', 'wp-health'),
        'image' => 'onboarding/update-modal.webp',
        'alt' => __('Safe update options before updating a plugin', 'wp-health'),
    ],
    [
        'tab' => __('Backups', 'wp-health'),
        'caption' => __('Daily backups you can browse and restore in one click.', 'wp-health'),
        'image' => 'onboarding/dashboard-backup.webp',
        'alt' => __('Backup timeline with success rate and restore options', 'wp-health'),
    ],
    [
        'tab' => __('Uptime', 'wp-health'),
        'caption' => __('Uptime checks, SSL expiry and a clear incident timeline.', 'wp-health'),
        'image' => 'onboarding/dashboard-monitoring.webp',
        'alt' => __('Uptime monitoring with incident timeline', 'wp-health'),
    ],
    [
        'tab' => __('Reports', 'wp-health'),
        'caption' => __('Maintenance reports in your colors, by email or PDF.', 'wp-health'),
        'image' => 'onboarding/dashboard-report.webp',
        'alt' => __('Maintenance report builder with custom colors', 'wp-health'),
    ],
];
?>
<div class="wpu-fill flex flex-col lg:flex-row">

	<div class="js-wpu-id-side relative flex w-full flex-col bg-white lg:basis-1/2">
		<div class="js-wpu-securing wpu-sec-overlay hidden" role="status" aria-live="polite">
			<div class="wpu-sec-emblem">
				<span class="wpu-sec-glow"></span>
				<span class="wpu-sec-ring wpu-sec-ring-outer"></span>
				<span class="wpu-sec-ring wpu-sec-ring-inner"></span>
				<svg class="wpu-sec-shield" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
					<path d="M12 3l7 3v5c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>
					<path d="M9.2 12.2l1.9 1.9 3.7-3.9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
			</div>
			<div class="wpu-sec-title"><?php echo esc_html__('Securing your site', 'wp-health'); ?></div>
			<div class="wpu-sec-step js-wpu-securing-step"><?php echo esc_html__('Establishing a secure connection', 'wp-health'); ?></div>
			<div class="wpu-sec-track">
				<div class="wpu-sec-fill js-wpu-securing-fill"><span class="wpu-sec-shimmer"></span></div>
			</div>
		</div>

		<header class="flex h-16 items-center gap-3 px-6 sm:px-10 lg:px-14">
			<img src="<?php echo esc_url($wpUmbrellaImages . 'logo-wp-umbrella.svg'); ?>" alt="WP Umbrella" class="h-7 w-auto" />
		</header>

		<div class="mx-auto my-auto w-full max-w-lg px-6 py-10 sm:px-10">
			<?php if ($wpUmbrellaView === 'local'): ?>
				<div>
					<div class="flex items-center gap-3">
						<span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[hsl(38_92%_50%/.12)] text-[hsl(32_81%_29%)]"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 16l-4 4"/><path d="M7 12l5 5l-1.5 1.5a3.536 3.536 0 1 1 -5 -5l1.5 -1.5z"/><path d="M17 12l-5 -5l1.5 -1.5a3.536 3.536 0 1 1 5 5l-1.5 1.5z"/><path d="M3 21l2.5 -2.5"/><path d="M18.5 5.5l2.5 -2.5"/><path d="M10 11l-2 2"/><path d="M13 14l-2 2"/><path d="M16 16l4 4"/></svg></span>
						<h2 class="m-0 text-2xl font-semibold tracking-tight text-[rgb(0,19,61)] [text-wrap:balance]"><?php echo esc_html__("This site can't be connected yet", 'wp-health'); ?></h2>
					</div>
					<p class="mt-3 text-sm text-ds-neutral-700">
						<?php
                        echo wp_kses(
                            sprintf(
                                /* translators: %s is the address of this site, for example mysite.local. */
                                __('WP Umbrella reaches your sites over the internet. %s only runs on your computer.', 'wp-health'),
                                '<span class="font-medium text-ds-neutral-900">' . esc_html($wpUmbrellaSiteHost) . '</span>'
                            ),
                            ['span' => ['class' => []]]
                        );
			    ?>
					</p>

					<ol class="m-0 mt-8 list-none space-y-5 p-0">
						<li class="m-0 flex gap-3">
							<span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-ds-primary-50 text-xs font-medium text-ds-primary-700" aria-hidden="true">1</span>
							<div class="min-w-0 pt-0.5">
								<p class="m-0 text-sm font-medium text-ds-neutral-900"><?php echo esc_html__('Put the site online', 'wp-health'); ?></p>
								<p class="m-0 mt-0.5 text-sm text-ds-neutral-500"><?php echo esc_html__('Staging or production, with this plugin installed.', 'wp-health'); ?></p>
							</div>
						</li>
						<li class="m-0 flex gap-3">
							<span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-ds-primary-50 text-xs font-medium text-ds-primary-700" aria-hidden="true">2</span>
							<div class="min-w-0 pt-0.5">
								<p class="m-0 text-sm font-medium text-ds-neutral-900"><?php echo esc_html__('Connect it from there', 'wp-health'); ?></p>
								<p class="m-0 mt-0.5 text-sm text-ds-neutral-500"><?php echo esc_html__('Open this page on the online site and paste your API key.', 'wp-health'); ?></p>
							</div>
						</li>
					</ol>

					<div class="mt-8 flex flex-wrap items-center gap-x-4 gap-y-3 border-0 border-t border-solid border-ds-neutral-100 pt-6">
						<a href="<?php echo esc_url(WP_UMBRELLA_APP_URL . '/register'); ?>" target="_blank" rel="noopener" class="wpu-press inline-flex h-10 items-center gap-2 rounded-lg bg-ds-primary-500 px-4 text-sm font-medium text-white no-underline hover:bg-ds-primary-700 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-ds-primary-500/50 focus-visible:ring-offset-2">
							<?php echo esc_html__('Start my 14-day free trial', 'wp-health'); ?>
							<?php echo $wpUmbrellaExternalIcon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</a>
						<a href="<?php echo esc_url(WP_UMBRELLA_APP_URL); ?>" target="_blank" rel="noopener" class="text-sm font-medium text-ds-primary-500 no-underline hover:text-ds-primary-700"><?php echo esc_html__('I already have an account', 'wp-health'); ?></a>
					</div>

					<div class="mt-6">
						<button type="button" class="js-wpu-local-override cursor-pointer border-0 bg-transparent p-0 text-sm text-ds-neutral-700 underline underline-offset-2 hover:text-ds-neutral-900 disabled:cursor-wait disabled:opacity-60">
							<?php echo esc_html__('This site is not local', 'wp-health'); ?>
						</button>
						<p class="js-wpu-local-message m-0 mt-1.5 min-h-5 text-sm text-ds-destructive-700" role="alert"></p>
						<?php wp_nonce_field('wp_umbrella_local_override', 'wp_umbrella_local_override'); ?>
					</div>
				</div>
			<?php else: ?>
				<div>
					<h2 class="m-0 text-2xl font-semibold tracking-tight text-[rgb(0,19,61)]"><?php echo esc_html__('Connect this site', 'wp-health'); ?></h2>

					<?php
			        $wpUmbrellaShowConnect = !$whiteLabel->isBranded() && !$wpUmbrellaIsLocal;
			    if ($wpUmbrellaShowConnect) {
			        include __DIR__ . '/forms/connect-with-umbrella.php';
			    }
			    ?>

					<div class="js-wpu-key-panel<?php echo $wpUmbrellaShowConnect ? ' hidden' : ''; ?>">
						<?php
			        $wpUmbrellaKeyFormContext = 'onboarding';
			    include __DIR__ . '/forms/validate-api-key.php';
			    ?>
					</div>

					<div class="my-8 flex items-center gap-6">
						<span class="h-px flex-1 bg-ds-neutral-100"></span>
						<span class="shrink-0 text-sm font-medium uppercase text-ds-neutral-700"><?php echo esc_html__('or create an account', 'wp-health'); ?></span>
						<span class="h-px flex-1 bg-ds-neutral-100"></span>
					</div>

					<?php include_once __DIR__ . '/forms/register.php'; ?>

					<?php if ($wpUmbrellaIsLocal && $wpUmbrellaLocalOverride): ?>
						<div class="mt-8 text-center">
							<button type="button" class="js-wpu-local-reset cursor-pointer border-0 bg-transparent p-0 text-sm text-ds-neutral-700 underline underline-offset-2 hover:text-ds-neutral-900 disabled:cursor-wait disabled:opacity-60">
								<?php echo esc_html__('Back to local mode', 'wp-health'); ?>
							</button>
							<p class="js-wpu-local-message m-0 mt-1.5 min-h-5 text-sm text-ds-destructive-700" role="alert"></p>
							<?php wp_nonce_field('wp_umbrella_local_override_reset', 'wp_umbrella_local_override_reset'); ?>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>

	<div class="wpu-auth-panel relative flex w-full flex-col overflow-hidden lg:basis-1/2">
		<img src="<?php echo esc_url($wpUmbrellaImages . 'onboarding/umbrella-auth-bg.webp'); ?>" alt="" aria-hidden="true" class="pointer-events-none absolute -left-[16%] top-1/4 hidden lg:block" />

		<nav class="relative flex h-16 items-center justify-end gap-6 px-6 text-sm font-medium sm:px-10 lg:px-14">
			<a href="https://wp-umbrella.com/change-log/" target="_blank" rel="noopener" class="text-ds-neutral-700 no-underline hover:text-ds-primary-500"><?php esc_html_e('Changelog', 'wp-health'); ?></a>
			<a href="https://support.wp-umbrella.com" target="_blank" rel="noopener" class="text-ds-neutral-700 no-underline hover:text-ds-primary-500"><?php esc_html_e('Documentation', 'wp-health'); ?></a>
		</nav>

		<div class="relative my-auto flex w-full flex-col gap-8 py-10 pl-6 sm:pl-10 lg:pl-14">
			<div class="max-w-lg pr-6">
				<h1 class="m-0 p-0 text-4xl font-semibold leading-tight text-[rgb(0,19,61)]">
					<?php
                    echo wp_kses(
                        sprintf(
                            /* translators: %1$s and %2$s wrap the highlighted end of the sentence. */
                            __('Every site you maintain, %1$son one screen%2$s', 'wp-health'),
                            '<span class="text-ds-primary-500">',
                            '</span>'
                        ),
                        ['span' => ['class' => []]]
                    );
?>
				</h1>
				<p class="m-0 mt-4 text-lg text-ds-neutral-900"><?php echo esc_html__('Updates, backups, uptime, security and reports for all your clients.', 'wp-health'); ?></p>
			</div>

			<div class="js-wpu-slider wpu-slider">
				<div class="flex flex-wrap items-center gap-3 pr-6">
					<div class="flex flex-wrap gap-1" role="tablist" aria-label="<?php echo esc_attr__('Product screens', 'wp-health'); ?>">
						<?php foreach ($wpUmbrellaSlides as $wpUmbrellaIndex => $wpUmbrellaSlide): ?>
							<button type="button" role="tab" id="wpu-slide-tab-<?php echo (int) $wpUmbrellaIndex; ?>" class="js-wpu-slide-tab cursor-pointer rounded-md border-0 bg-transparent px-2 py-1.5 text-sm font-medium text-ds-neutral-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-ds-primary-500/50" data-caption="<?php echo esc_attr($wpUmbrellaSlide['caption']); ?>" aria-controls="wpu-slide-<?php echo (int) $wpUmbrellaIndex; ?>" aria-selected="<?php echo $wpUmbrellaIndex === 0 ? 'true' : 'false'; ?>">
								<?php echo esc_html($wpUmbrellaSlide['tab']); ?>
							</button>
						<?php endforeach; ?>
					</div>
					<div class="ml-auto flex shrink-0 items-center gap-2">
						<span class="js-wpu-slide-count text-sm tabular-nums text-ds-neutral-500">1 / <?php echo count($wpUmbrellaSlides); ?></span>
						<button type="button" class="js-wpu-slide-prev grid h-8 w-8 cursor-pointer place-items-center rounded-full border border-solid border-ds-primary-300 bg-white p-0 text-ds-primary-700 hover:bg-ds-primary-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-ds-primary-500/50" aria-label="<?php echo esc_attr__('Previous screen', 'wp-health'); ?>"><svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg></button>
						<button type="button" class="js-wpu-slide-next grid h-8 w-8 cursor-pointer place-items-center rounded-full border border-solid border-ds-primary-300 bg-white p-0 text-ds-primary-700 hover:bg-ds-primary-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-ds-primary-500/50" aria-label="<?php echo esc_attr__('Next screen', 'wp-health'); ?>"><svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg></button>
					</div>
				</div>
				<p class="js-wpu-slide-caption m-0 mt-3 min-h-[1.5rem] pr-6 text-base text-ds-neutral-700" aria-live="polite"><?php echo esc_html($wpUmbrellaSlides[0]['caption']); ?></p>
				<div class="mr-6 mt-4 overflow-hidden rounded-xl border border-solid border-ds-primary-300/60 bg-white p-3 sm:mr-10 lg:mr-14">
					<div class="relative aspect-[1.9]">
						<?php foreach ($wpUmbrellaSlides as $wpUmbrellaIndex => $wpUmbrellaSlide): ?>
							<img id="wpu-slide-<?php echo (int) $wpUmbrellaIndex; ?>" role="tabpanel" aria-labelledby="wpu-slide-tab-<?php echo (int) $wpUmbrellaIndex; ?>" src="<?php echo esc_url($wpUmbrellaImages . $wpUmbrellaSlide['image']); ?>" alt="<?php echo esc_attr($wpUmbrellaSlide['alt']); ?>" loading="<?php echo $wpUmbrellaIndex === 0 ? 'eager' : 'lazy'; ?>" class="js-wpu-slide absolute inset-0 h-full w-full object-contain object-left-top transition-opacity duration-500<?php echo $wpUmbrellaIndex === 0 ? '' : ' opacity-0'; ?>" />
						<?php endforeach; ?>
					</div>
				</div>
				<div class="mr-6 mt-3 flex gap-1.5 sm:mr-10 lg:mr-14" aria-hidden="true">
					<?php foreach ($wpUmbrellaSlides as $wpUmbrellaSlide): ?>
						<span class="js-wpu-slide-seg wpu-slide-seg h-1 flex-1 overflow-hidden rounded-full bg-ds-primary-300/40"><span class="wpu-slide-fill block h-full w-0 rounded-full bg-ds-primary-500"></span></span>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="flex flex-wrap items-center gap-8 pr-6">
				<div class="flex flex-wrap items-center gap-8">
					<div>
						<p class="m-0 text-lg font-semibold text-ds-neutral-900">4.9 <span class="text-ds-primary-500" aria-hidden="true">★★★★★</span></p>
						<p class="m-0 text-sm font-medium text-ds-primary-900"><?php echo esc_html__('G2 reviews', 'wp-health'); ?></p>
					</div>
					<div class="h-10 w-px bg-ds-primary-300/60"></div>
					<div>
						<p class="m-0 text-lg font-semibold text-ds-neutral-900">4.8 <span class="text-ds-primary-500" aria-hidden="true">★★★★★</span></p>
						<p class="m-0 text-sm font-medium text-ds-primary-900"><?php echo esc_html__('WordPress repository', 'wp-health'); ?></p>
					</div>
				</div>
				<a href="https://wp-umbrella.com/features/" target="_blank" rel="noopener" class="group inline-flex items-center gap-1.5 text-sm font-semibold text-ds-primary-500 no-underline hover:text-ds-primary-700">
					<?php echo esc_html__('See all features', 'wp-health'); ?>
					<svg class="wpu-nudge h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
				</a>
			</div>
		</div>
	</div>
</div>
