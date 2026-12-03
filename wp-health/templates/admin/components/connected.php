<?php

if (!defined('ABSPATH')) {
    exit;
}

$wl = isset($data['white_label']) && is_array($data['white_label']) ? $data['white_label'] : [];
$wlData = isset($wl['data']) && is_array($wl['data']) ? $wl['data'] : [];
$isBranded = $whiteLabel->isBranded();
$allowTracking = !empty($data['allow_tracking']);
$allowOneClick = !empty($data['allow_one_click_access']);
$needsReconnect = $wpUmbrellaState === 'needs_reconnect';

$wpuIsOurUrl = function ($url) {
    $host = wp_parse_url((string) $url, PHP_URL_HOST);
    return is_string($host) && preg_match('/(^|\.)wp-umbrella\.com$/i', $host);
};

$agencyName = 'WP Umbrella';
if ($isBranded) {
    $author = isset($wl['plugin_author']) ? trim((string) $wl['plugin_author']) : '';
    $agencyName = $author !== '' && $author !== 'Liven Studio' && $author !== 'WP Umbrella' ? $author : $whiteLabel->getPluginName();
}

$wpuConfirmTracking = [
    'on-title' => __('Turn on error monitoring?', 'wp-health'),
    /* translators: %s is the name of the agency that maintains the site. */
    'on-text' => sprintf(__('PHP errors raised on this site will be reported to %s, so problems can be spotted and fixed before your visitors notice them.', 'wp-health'), $agencyName),
    'on-label' => __('Turn on', 'wp-health'),
    'off-title' => __('Turn off error monitoring?', 'wp-health'),
    /* translators: %s is the name of the agency that maintains the site. */
    'off-text' => sprintf(__('%s will no longer be told about PHP errors on this site, so a problem may go unnoticed until someone reports it.', 'wp-health'), $agencyName),
    'off-label' => __('Turn off', 'wp-health'),
];

$wpuConfirmOneClick = [
    'on-title' => __('Turn on 1-Click access?', 'wp-health'),
    /* translators: %s is the name of the agency that maintains the site. */
    'on-text' => sprintf(__('%s will be able to open this WordPress admin from their dashboard in one click, without typing a password.', 'wp-health'), $agencyName),
    'on-label' => __('Turn on', 'wp-health'),
    'off-title' => __('Turn off 1-Click access?', 'wp-health'),
    /* translators: %s is the name of the agency that maintains the site. */
    'off-text' => sprintf(__('%s will need a username and password to log into this WordPress admin.', 'wp-health'), $agencyName),
    'off-label' => __('Turn off', 'wp-health'),
];

$wpuConfirmAttributes = function ($texts) {
    $attributes = '';
    foreach ($texts as $key => $value) {
        $attributes .= sprintf(' data-confirm-%s="%s"', $key, esc_attr($value));
    }

    return trim($attributes);
};

$logoUrl = '';
if (!$isBranded) {
    $logoUrl = WP_UMBRELLA_DIRURL . 'app/images/logo-wp-umbrella.svg';
} elseif (!empty($wl['logo']) && !$wpuIsOurUrl($wl['logo'])) {
    $logoUrl = (string) $wl['logo'];
}

$catchphrase = !empty($wlData['catchphrase']) ? $wlData['catchphrase'] : (!empty($wl['catchphrase']) ? $wl['catchphrase'] : '');
$catchphrase2 = !empty($wlData['catchphrase_2']) ? $wlData['catchphrase_2'] : (!empty($wl['catchphrase_2']) ? $wl['catchphrase_2'] : '');

$brandColor = !empty($wlData['brand_color']) ? sanitize_hex_color($wlData['brand_color']) : '';
$supportUrl = '';
if (!empty($wlData['support_url'])) {
    $supportUrl = esc_url((string) $wlData['support_url'], ['https']);
}

$emailSupport = !empty($wl['email_support']) ? sanitize_email($wl['email_support']) : '';
$authorUrl = !empty($wl['plugin_author_url']) ? esc_url((string) $wl['plugin_author_url'], ['http', 'https']) : '';
if ($isBranded && $authorUrl !== '' && $wpuIsOurUrl($authorUrl)) {
    $authorUrl = '';
}
$authorHost = $authorUrl !== '' ? (string) wp_parse_url($authorUrl, PHP_URL_HOST) : '';

$company = !empty($wl['view_company_details']) && isset($wl['company_details']) && is_array($wl['company_details']) ? $wl['company_details'] : [];
$phone = !empty($company['phone']) ? (string) $company['phone'] : '';
$addressParts = [];
foreach (['line1', 'line2', 'state'] as $key) {
    if (!empty($company[$key])) {
        $addressParts[] = (string) $company[$key];
    }
}
$cityLine = trim((!empty($company['postal_code']) ? $company['postal_code'] . ' ' : '') . (!empty($company['city']) ? $company['city'] : ''));
if ($cityLine !== '') {
    $addressParts[] = $cityLine;
}
if (!empty($company['country'])) {
    $addressParts[] = (string) $company['country'];
}
$address = implode(', ', $addressParts);

$hasContact = $emailSupport !== '' || $supportUrl !== '' || $phone !== '' || $authorUrl !== '' || $address !== '' || $catchphrase2 !== '';
$hideSiteSettings = !empty($wlData['hide_site_settings']);

$formatDate = function ($timestamp) {
    if (empty($timestamp) || !is_numeric($timestamp)) {
        return '';
    }
    if (function_exists('wp_date')) {
        return wp_date(get_option('date_format'), (int) $timestamp);
    }
    return date_i18n(get_option('date_format'), (int) $timestamp + (int) (get_option('gmt_offset') * HOUR_IN_SECONDS));
};
$lostOn = $formatDate(isset($wpUmbrellaConnection['lost_at']) ? $wpUmbrellaConnection['lost_at'] : null);

$externalIcon = '<svg class="h-3.5 w-3.5 shrink-0 text-ds-neutral-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 7H6C5.46957 7 4.96086 7.21071 4.58579 7.58579C4.21071 7.96086 4 8.46957 4 9V18C4 18.5304 4.21071 19.0391 4.58579 19.4142C4.96086 19.7893 5.46957 20 6 20H15C15.5304 20 16.0391 19.7893 16.4142 19.4142C16.7893 19.0391 17 18.5304 17 18V13"/><path d="M14 4H20V10"/><path d="M10 14L20 4"/></svg>';

$wpuInitial = function_exists('mb_substr') ? mb_substr($agencyName, 0, 1) : substr($agencyName, 0, 1);
$wpUmbrellaKeyFormContext = $needsReconnect ? 'reconnect' : 'change';
?>
<div class="wpu-fill bg-ds-neutral-50"<?php echo $brandColor ? ' style="--brand: ' . esc_attr($brandColor) . ';"' : ''; ?>>
	<div class="max-w-6xl px-5 py-6 sm:px-6">

		<header class="flex flex-wrap items-center gap-4">
			<?php if ($logoUrl !== ''): ?>
				<img src="<?php echo esc_url($logoUrl); ?>" alt="<?php echo esc_attr($agencyName); ?>" class="h-12 w-auto max-w-[200px] shrink-0 object-contain" />
			<?php else: ?>
				<span class="wpu-brand-bg grid h-12 w-12 shrink-0 place-items-center rounded-lg text-lg font-semibold text-white" aria-hidden="true"><?php echo esc_html($wpuInitial); ?></span>
			<?php endif; ?>
			<div class="min-w-0 flex-1">
				<h1 class="<?php echo $isBranded ? '' : 'sr-only '; ?>m-0 p-0 text-xl font-semibold leading-tight text-[rgb(0,19,61)]"><?php echo esc_html($agencyName); ?></h1>
				<?php if ($catchphrase !== ''): ?>
					<p class="m-0 truncate text-xs text-ds-neutral-500"><?php echo esc_html($catchphrase); ?></p>
				<?php endif; ?>
			</div>
			<?php if ($needsReconnect): ?>
				<span class="inline-flex items-center gap-1.5 rounded-md bg-ds-alert-50 px-2.5 py-1 text-sm font-medium text-ds-alert-900"><span class="h-1.5 w-1.5 rounded-full bg-ds-alert-500" aria-hidden="true"></span><?php echo esc_html__('Connection lost', 'wp-health'); ?></span>
			<?php else: ?>
				<span class="inline-flex items-center gap-1.5 rounded-md bg-ds-success-50 px-2.5 py-1 text-sm font-medium text-ds-success-700"><svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg><?php echo esc_html__('Connected', 'wp-health'); ?></span>
			<?php endif; ?>
		</header>

		<div class="mt-8 flex flex-col gap-6">
			<?php if ($needsReconnect): ?>
				<section class="rounded-xl border border-solid border-ds-alert-300 bg-white p-5">
					<h2 class="m-0 text-sm font-semibold text-ds-neutral-900"><?php echo esc_html__('This site needs to be reconnected', 'wp-health'); ?></h2>
					<p class="m-0 mt-0.5 text-xs text-ds-neutral-500">
						<?php
                            if ($lostOn !== '') {
                                /* translators: %s is a date. */
                                echo esc_html(sprintf(__('Lost on %s.', 'wp-health'), $lostOn)) . ' ';
                            }
			    echo esc_html__('Backups, updates and monitoring are paused until the site is reconnected.', 'wp-health');
			    ?>
					</p>
					<?php if ($isBranded): ?>
						<p class="m-0 mt-2 text-xs text-ds-neutral-700">
							<?php /* translators: %s is the name of the agency that maintains the site. */ echo esc_html(sprintf(__('Paste the API key to reconnect it. If you do not have it, contact %s.', 'wp-health'), $agencyName)); ?>
						</p>
					<?php endif; ?>
					<?php include __DIR__ . '/forms/validate-api-key.php'; ?>
				</section>
			<?php endif; ?>

			<?php if ($hasContact || !$hideSiteSettings): ?>
				<div class="grid gap-6 lg:grid-cols-2">
				<?php if ($hasContact): ?>
					<section class="rounded-xl border border-solid border-ds-neutral-100 bg-white px-5 pb-2 pt-5">
						<h2 class="m-0 text-sm font-semibold text-ds-neutral-900"><?php echo esc_html__('Need a change on your site?', 'wp-health'); ?></h2>
						<?php if ($catchphrase2 !== ''): ?>
							<p class="m-0 mt-0.5 text-xs text-ds-neutral-500"><?php echo esc_html($catchphrase2); ?></p>
						<?php endif; ?>
						<ul class="m-0 mt-2 list-none divide-y divide-ds-neutral-100 p-0">
							<?php if ($emailSupport !== ''): ?>
								<li class="m-0 flex items-center gap-3 py-2.5 text-sm">
									<svg class="h-4 w-4 shrink-0 text-ds-neutral-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 7a2 2 0 0 1 2 -2h14a2 2 0 0 1 2 2v10a2 2 0 0 1 -2 2h-14a2 2 0 0 1 -2 -2v-10z"/><path d="M3 7l9 6l9 -6"/></svg>
									<a href="<?php echo esc_url('mailto:' . $emailSupport); ?>" class="wpu-brand-ink min-w-0 truncate font-medium no-underline hover:underline"><?php echo esc_html($emailSupport); ?></a>
								</li>
							<?php endif; ?>
							<?php if ($supportUrl !== ''): ?>
								<li class="m-0 flex items-center gap-3 py-2.5 text-sm">
									<svg class="h-4 w-4 shrink-0 text-ds-neutral-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 12m-4 0a4 4 0 1 0 8 0a4 4 0 1 0 -8 0"/><path d="M12 12m-9 0a9 9 0 1 0 18 0a9 9 0 1 0 -18 0"/><path d="M15 15l3.35 3.35"/><path d="M9 15l-3.35 3.35"/><path d="M5.65 5.65l3.35 3.35"/><path d="M18.35 5.65l-3.35 3.35"/></svg>
									<a href="<?php echo esc_url($supportUrl); ?>" target="_blank" rel="noopener" class="wpu-brand-ink inline-flex min-w-0 items-center gap-1.5 font-medium no-underline hover:underline"><span class="truncate"><?php echo esc_html__('Support page', 'wp-health'); ?></span><?php echo $externalIcon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?></a>
								</li>
							<?php endif; ?>
							<?php if ($phone !== ''): ?>
								<li class="m-0 flex items-center gap-3 py-2.5 text-sm">
									<svg class="h-4 w-4 shrink-0 text-ds-neutral-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h4l2 5l-2.5 1.5a11 11 0 0 0 5 5l1.5 -2.5l5 2v4a2 2 0 0 1 -2 2a16 16 0 0 1 -15 -15a2 2 0 0 1 2 -2"/></svg>
									<a href="<?php echo esc_url('tel:' . preg_replace('/[^0-9+]/', '', $phone)); ?>" class="tabular-nums text-ds-neutral-900 no-underline hover:underline"><?php echo esc_html($phone); ?></a>
								</li>
							<?php endif; ?>
							<?php if ($authorUrl !== ''): ?>
								<li class="m-0 flex items-center gap-3 py-2.5 text-sm">
									<svg class="h-4 w-4 shrink-0 text-ds-neutral-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 18 0a9 9 0 0 0 -18 0"/><path d="M3.6 9h16.8"/><path d="M3.6 15h16.8"/><path d="M11.5 3a17 17 0 0 0 0 18"/><path d="M12.5 3a17 17 0 0 1 0 18"/></svg>
									<a href="<?php echo esc_url($authorUrl); ?>" target="_blank" rel="noopener" class="inline-flex min-w-0 items-center gap-1.5 text-ds-neutral-900 no-underline hover:underline"><span class="truncate"><?php echo esc_html($authorHost); ?></span><?php echo $externalIcon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?></a>
								</li>
							<?php endif; ?>
						</ul>
						<?php if ($address !== ''): ?>
							<p class="m-0 pb-3 pl-7 text-xs text-ds-neutral-500"><?php echo esc_html($address); ?></p>
						<?php endif; ?>
					</section>
				<?php endif; ?>

					<?php if (!$hideSiteSettings): ?>
					<section class="rounded-xl border border-solid border-ds-neutral-100 bg-white">
						<h2 class="m-0 px-5 pt-5 text-sm font-semibold text-ds-neutral-900"><?php echo esc_html__('Site settings', 'wp-health'); ?></h2>
						<div class="divide-y divide-ds-neutral-100 px-5">
							<div class="flex items-center gap-6 py-4">
								<div class="flex-1">
									<p id="wpu-label-tracking" class="m-0 text-sm font-medium text-ds-neutral-900"><?php echo esc_html__('Error monitoring', 'wp-health'); ?></p>
									<p class="m-0 mt-0.5 text-xs text-ds-neutral-500"><?php /* translators: %s is the name of the agency that maintains the site. */ echo esc_html(sprintf(__('PHP errors are reported to %s', 'wp-health'), $agencyName)); ?></p>
									<?php if (!$isBranded): ?>
										<a target="_blank" rel="noopener" class="mt-1 inline-flex items-center gap-1 text-xs text-ds-neutral-700 underline underline-offset-2 hover:text-ds-neutral-900" href="https://support.wp-umbrella.com/en/articles/16-php-error-monitoring-in-wp-umbrella-data-collection-overview"><?php esc_html_e('What information will we collect?', 'wp-health'); ?></a>
									<?php endif; ?>
								</div>
								<span class="js-wpu-switch-status wpu-switch-status text-xs font-medium text-ds-success-700" aria-hidden="true"><?php echo esc_html__('Saved', 'wp-health'); ?></span>
								<button type="button" class="js-wpu-switch wpu-switch relative inline-flex h-5 w-9 shrink-0 cursor-pointer rounded-full border-0 bg-ds-neutral-100 p-0 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-ds-primary-500/50 focus-visible:ring-offset-2" role="switch" aria-checked="<?php echo $allowTracking ? 'true' : 'false'; ?>" aria-labelledby="wpu-label-tracking" data-on-action="wp_health_allow_tracking" data-off-action="wp_health_disallow_tracking" <?php echo $wpuConfirmAttributes($wpuConfirmTracking); ?>>
									<span class="pointer-events-none absolute left-0.5 top-0.5 h-4 w-4 rounded-full border border-solid border-ds-neutral-300 bg-white"></span>
								</button>
							</div>
							<div class="flex items-center gap-6 py-4">
								<div class="flex-1">
									<p id="wpu-label-one-click" class="m-0 text-sm font-medium text-ds-neutral-900"><?php echo esc_html__('1-Click access', 'wp-health'); ?></p>
									<p class="m-0 mt-0.5 text-xs text-ds-neutral-500"><?php /* translators: %s is the name of the agency that maintains the site. */ echo esc_html(sprintf(__('%s can log into this admin without a password', 'wp-health'), $agencyName)); ?></p>
									<?php if (!$isBranded): ?>
										<a target="_blank" rel="noopener" class="mt-1 inline-flex items-center gap-1 text-xs text-ds-neutral-700 underline underline-offset-2 hover:text-ds-neutral-900" href="https://support.wp-umbrella.com/en/articles/23-understanding-wp-umbrella-1-click-access"><?php esc_html_e('What is the 1-Click Admin Access?', 'wp-health'); ?></a>
									<?php endif; ?>
								</div>
								<span class="js-wpu-switch-status wpu-switch-status text-xs font-medium text-ds-success-700" aria-hidden="true"><?php echo esc_html__('Saved', 'wp-health'); ?></span>
								<button type="button" class="js-wpu-switch wpu-switch relative inline-flex h-5 w-9 shrink-0 cursor-pointer rounded-full border-0 bg-ds-neutral-100 p-0 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-ds-primary-500/50 focus-visible:ring-offset-2" role="switch" aria-checked="<?php echo $allowOneClick ? 'true' : 'false'; ?>" aria-labelledby="wpu-label-one-click" data-on-action="wp_umbrella_allow_one_click_access" data-off-action="wp_umbrella_disallow_one_click_access" <?php echo $wpuConfirmAttributes($wpuConfirmOneClick); ?>>
									<span class="pointer-events-none absolute left-0.5 top-0.5 h-4 w-4 rounded-full border border-solid border-ds-neutral-300 bg-white"></span>
								</button>
							</div>
							<details class="group py-4">
								<summary class="flex cursor-pointer list-none items-center gap-6 rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-ds-primary-500/50 [&::-webkit-details-marker]:hidden">
									<div class="flex-1">
										<p class="m-0 text-sm font-medium text-ds-neutral-900"><?php echo esc_html__('Connection', 'wp-health'); ?></p>
										<?php if ($needsReconnect): ?>
											<p class="m-0 mt-0.5 text-xs text-ds-alert-900"><?php echo $lostOn !== '' ? /* translators: %s is a date. */ esc_html(sprintf(__('Lost on %s', 'wp-health'), $lostOn)) : esc_html__('Connection lost', 'wp-health'); ?></p>
										<?php elseif ($wpUmbrellaState === 'unreachable'): ?>
											<p class="m-0 mt-0.5 text-xs text-ds-neutral-500"><?php echo esc_html__('Last check failed, retrying automatically', 'wp-health'); ?></p>
										<?php else: ?>
											<p class="m-0 mt-0.5 text-xs text-ds-neutral-500"><?php echo esc_html__('Connected with an API key', 'wp-health'); ?></p>
										<?php endif; ?>
									</div>
									<svg class="h-4 w-4 text-ds-neutral-500 transition-transform group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
								</summary>
								<div class="js-wpu-key-masked mt-4 flex gap-3">
									<input type="password" value="<?php echo esc_attr(str_repeat('x', 24)); ?>" aria-label="<?php echo esc_attr__('API key', 'wp-health'); ?>" class="h-9 min-w-0 flex-1 rounded-lg border border-solid border-ds-neutral-100 bg-ds-neutral-50 px-3 text-sm shadow-none" readonly tabindex="-1" />
									<?php if (!$needsReconnect): ?>
										<button type="button" class="js-wpu-change-key inline-flex cursor-pointer items-center justify-center rounded-lg border border-solid border-ds-neutral-100 bg-white px-3.5 py-2 text-sm font-medium text-ds-neutral-900 hover:bg-ds-neutral-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-ds-primary-500/50" aria-controls="wpu-change-key" aria-expanded="false"><?php echo esc_html__('Change key', 'wp-health'); ?></button>
									<?php endif; ?>
								</div>
								<?php if (!$needsReconnect): ?>
									<div id="wpu-change-key" class="js-wpu-change-key-form hidden">
										<?php include __DIR__ . '/forms/validate-api-key.php'; ?>
									</div>
								<?php endif; ?>
							</details>
						</div>
					</section>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
</div>

<?php wp_nonce_field('wp_health_allow_tracking', 'wp_health_allow_tracking'); ?>
<?php wp_nonce_field('wp_health_disallow_tracking', 'wp_health_disallow_tracking'); ?>
<?php wp_nonce_field('wp_umbrella_allow_one_click_access', 'wp_umbrella_allow_one_click_access'); ?>
<?php wp_nonce_field('wp_umbrella_disallow_one_click_access', 'wp_umbrella_disallow_one_click_access'); ?>
