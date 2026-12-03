<?php

if (!defined('ABSPATH')) {
    exit;
}

$wpUmbrellaConnectInputClass = 'w-full rounded-lg border border-solid border-ds-neutral-100 bg-white px-3 text-sm text-ds-neutral-900 shadow-none placeholder:text-ds-neutral-500 focus:border-ds-primary-500 focus:outline-none focus:ring-2 focus:ring-ds-primary-500/30 disabled:cursor-not-allowed disabled:bg-ds-neutral-50';
?>
<form class="js-wpu-connect-form mt-6" action="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" novalidate>
	<div class="js-wpu-connect-http-auth mb-5 hidden">
		<p class="m-0 text-sm text-ds-neutral-700"><?php echo esc_html__('This site is protected by a password (HTTP authentication). Enter it so WP Umbrella can reach the site.', 'wp-health'); ?></p>
		<div class="mt-3 grid gap-3 sm:grid-cols-2">
			<div>
				<label for="connect_http_auth_user" class="block text-sm font-medium text-ds-neutral-900"><?php echo esc_html__('HTTP Auth User', 'wp-health'); ?></label>
				<input id="connect_http_auth_user" name="http_auth_user" type="text" autocomplete="off" class="<?php echo esc_attr($wpUmbrellaConnectInputClass); ?> mt-1.5 h-10" value="">
			</div>
			<div>
				<label for="connect_http_auth_password" class="block text-sm font-medium text-ds-neutral-900"><?php echo esc_html__('HTTP Auth Password', 'wp-health'); ?></label>
				<input id="connect_http_auth_password" name="http_auth_password" type="password" autocomplete="off" class="<?php echo esc_attr($wpUmbrellaConnectInputClass); ?> mt-1.5 h-10" value="">
			</div>
		</div>
		<p class="js-wpu-connect-http-msg m-0 mt-1.5 hidden text-sm" role="alert"></p>
	</div>

	<button type="submit" data-label="<?php echo esc_attr__('Connect with WP Umbrella', 'wp-health'); ?>" data-busy-label="<?php echo esc_attr__('Opening WP Umbrella', 'wp-health'); ?>" class="wpu-press js-wpu-connect-submit inline-flex h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-lg border-0 bg-ds-primary-500 px-5 text-sm font-medium text-white hover:bg-ds-primary-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-ds-primary-500/50 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">
		<?php echo esc_html__('Connect with WP Umbrella', 'wp-health'); ?>
	</button>

	<div class="js-wpu-connect-error mt-4 hidden" role="alert"></div>

	<div class="mt-4 text-center">
		<button type="button" class="js-wpu-connect-use-key cursor-pointer border-0 bg-transparent p-0 text-sm text-ds-neutral-700 underline underline-offset-2 hover:text-ds-neutral-900" aria-expanded="false">
			<?php echo esc_html__('Use an API key instead', 'wp-health'); ?>
		</button>
	</div>

	<?php wp_nonce_field('wp_umbrella_connect_start', 'nonce_wp_umbrella_connect_start'); ?>
</form>
