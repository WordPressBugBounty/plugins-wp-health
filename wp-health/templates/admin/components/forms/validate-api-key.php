<?php

if (!defined('ABSPATH')) {
    exit;
}

$wpUmbrellaKeyFormContext = isset($wpUmbrellaKeyFormContext) ? $wpUmbrellaKeyFormContext : 'onboarding';
$wpUmbrellaIsOnboarding = $wpUmbrellaKeyFormContext === 'onboarding';
$wpUmbrellaInputClass = 'w-full rounded-lg border border-solid border-ds-neutral-100 bg-white px-3 text-sm text-ds-neutral-900 shadow-none placeholder:text-ds-neutral-500 focus:border-ds-primary-500 focus:outline-none focus:ring-2 focus:ring-ds-primary-500/30 disabled:cursor-not-allowed disabled:bg-ds-neutral-50';

$wpUmbrellaSubmitLabel = __('Connect this site', 'wp-health');
$wpUmbrellaBusyLabel = __('Connecting', 'wp-health');
if ($wpUmbrellaKeyFormContext === 'reconnect') {
    $wpUmbrellaSubmitLabel = __('Reconnect', 'wp-health');
    $wpUmbrellaBusyLabel = __('Reconnecting', 'wp-health');
} elseif ($wpUmbrellaKeyFormContext === 'change') {
    $wpUmbrellaSubmitLabel = __('Save', 'wp-health');
    $wpUmbrellaBusyLabel = __('Saving', 'wp-health');
}
?>
<form id="wp_umbrella_valid_api_key" class="js-wpu-key-form <?php echo $wpUmbrellaIsOnboarding ? 'mt-6' : 'mt-4'; ?>" data-context="<?php echo esc_attr($wpUmbrellaKeyFormContext); ?>" action="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" novalidate>
	<div class="js-wpu-http-auth mb-5<?php echo empty($data['has_htpasswd']) ? ' hidden' : ''; ?>">
		<p class="m-0 text-sm text-ds-neutral-700">
			<?php /* translators: %1$s is the .htpasswd file name, in bold. */ echo wp_kses(sprintf(__('We have detected the %1$s file on your site. If this is the case, you will need to specify the credentials so that we can communicate with your site.', 'wp-health'), '<strong>.htpasswd</strong>'), ['strong' => []]); ?>
		</p>
		<div class="mt-3 grid gap-3 sm:grid-cols-2">
			<div>
				<label for="http_auth_user" class="block text-sm font-medium text-ds-neutral-900"><?php echo esc_html__('HTTP Auth User', 'wp-health'); ?></label>
				<input id="http_auth_user" name="http_auth_user" type="text" autocomplete="off" class="<?php echo esc_attr($wpUmbrellaInputClass); ?> mt-1.5 h-10" value="">
			</div>
			<div>
				<label for="http_auth_password" class="block text-sm font-medium text-ds-neutral-900"><?php echo esc_html__('HTTP Auth Password', 'wp-health'); ?></label>
				<input id="http_auth_password" name="http_auth_password" type="password" autocomplete="off" class="<?php echo esc_attr($wpUmbrellaInputClass); ?> mt-1.5 h-10" value="">
			</div>
		</div>
		<p class="js-wpu-http-msg m-0 mt-1.5 hidden text-sm" role="alert"></p>
	</div>

	<div class="flex items-baseline justify-between gap-4">
		<label for="apiKey" class="text-sm font-medium text-ds-neutral-900"><?php echo esc_html__('API key', 'wp-health'); ?></label>
		<?php if (!$whiteLabel->isBranded()): ?>
			<a href="https://support.wp-umbrella.com/en/articles/2-where-can-i-find-my-api-key-on-wp-umbrella" target="_blank" rel="noopener" class="text-sm text-ds-primary-500 no-underline hover:text-ds-primary-700"><?php echo esc_html__('Where is my key?', 'wp-health'); ?></a>
		<?php endif; ?>
	</div>
	<div class="relative mt-1.5">
		<svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ds-neutral-500" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><circle cx="7.5" cy="15.5" r="4.5"/><path d="M10.7 12.3L20 3M17 6l3 3M14 9l2 2"/></svg>
		<input id="apiKey" name="apiKey" type="<?php echo $wpUmbrellaIsOnboarding ? 'text' : 'password'; ?>" autocomplete="off" spellcheck="false" placeholder="<?php echo esc_attr__('Paste your API key', 'wp-health'); ?>" aria-describedby="wpu-key-message" class="<?php echo esc_attr($wpUmbrellaInputClass); ?> h-11 pl-10 pr-9" value="">
		<span class="js-wpu-key-status pointer-events-none absolute right-3 top-1/2 flex -translate-y-1/2" aria-hidden="true"></span>
	</div>
	<p id="wpu-key-message" class="js-wpu-key-message m-0 mt-1.5 min-h-5 text-sm" aria-live="polite"></p>

	<div class="js-wpu-workspace wpu-workspace" inert>
		<div>
			<label for="workspaces" class="block text-sm font-medium text-ds-neutral-900"><?php echo esc_html__('Workspace', 'wp-health'); ?></label>
			<select id="workspaces" name="workspaces" class="<?php echo esc_attr($wpUmbrellaInputClass); ?> mt-1.5 h-11 max-w-none pr-8">
				<option value="-1"><?php echo esc_html__('Select a workspace', 'wp-health'); ?></option>
			</select>
			<p class="js-wpu-ws-message m-0 mt-1.5 hidden text-sm text-ds-destructive-700" role="alert"><?php echo esc_html__('Please, select a workspace', 'wp-health'); ?></p>
		</div>
	</div>

	<button type="submit" disabled data-label="<?php echo esc_attr($wpUmbrellaSubmitLabel); ?>" data-busy-label="<?php echo esc_attr($wpUmbrellaBusyLabel); ?>" class="wpu-press js-wpu-key-submit mt-4 inline-flex h-11 cursor-pointer items-center justify-center gap-2 rounded-lg border-0 px-5 text-sm font-medium text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-ds-primary-500/50 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 <?php echo $wpUmbrellaIsOnboarding ? 'w-full bg-ds-primary-500 hover:bg-ds-primary-700' : 'wpu-brand-bg hover:brightness-95'; ?>">
		<?php echo esc_html($wpUmbrellaSubmitLabel); ?>
	</button>

	<div class="js-wpu-conn-error mt-4 hidden" role="alert"></div>

	<?php wp_nonce_field('wp_umbrella_valid_api_key', 'nonce_wp_umbrella_valid_api_key'); ?>
	<?php wp_nonce_field('wp_umbrella_check_api_key', 'nonce_wp_umbrella_check_api_key'); ?>
</form>
