<?php

if (!defined('ABSPATH')) {
    exit;
}

$wpUmbrellaRegisterInputClass = 'mt-1.5 h-10 w-full rounded-lg border border-solid border-ds-neutral-100 bg-white px-3 text-sm text-ds-neutral-900 shadow-none placeholder:text-ds-neutral-500 focus:border-ds-primary-500 focus:outline-none focus:ring-2 focus:ring-ds-primary-500/30';
?>
<form id="wp_umbrella_register" class="js-wpu-register-form" action="<?php echo esc_url(admin_url('admin-ajax.php')); ?>">
	<div class="grid gap-4 sm:grid-cols-2">
		<div>
			<label class="block text-sm font-medium text-ds-neutral-900" for="firstname"><?php echo esc_html__('First name', 'wp-health'); ?></label>
			<input id="firstname" type="text" name="firstname" autocomplete="given-name" placeholder="<?php echo esc_attr__('John', 'wp-health'); ?>" class="<?php echo esc_attr($wpUmbrellaRegisterInputClass); ?>" value="">
		</div>
		<div>
			<label class="block text-sm font-medium text-ds-neutral-900" for="lastname"><?php echo esc_html__('Last name', 'wp-health'); ?></label>
			<input id="lastname" type="text" name="lastname" autocomplete="family-name" placeholder="<?php echo esc_attr__('Doe', 'wp-health'); ?>" class="<?php echo esc_attr($wpUmbrellaRegisterInputClass); ?>" value="">
		</div>
		<div class="sm:col-span-2">
			<label class="block text-sm font-medium text-ds-neutral-900" for="email"><?php echo esc_html__('Email', 'wp-health'); ?></label>
			<input id="email" name="email" type="email" autocomplete="email" placeholder="<?php echo esc_attr__('johndoe@domain.com', 'wp-health'); ?>" class="<?php echo esc_attr($wpUmbrellaRegisterInputClass); ?>" value="">
		</div>
		<div class="sm:col-span-2">
			<label class="block text-sm font-medium text-ds-neutral-900" for="password"><?php echo esc_html__('Password', 'wp-health'); ?></label>
			<input id="password" name="password" type="password" autocomplete="new-password" placeholder="<?php echo esc_attr__('Use a password', 'wp-health'); ?>" class="<?php echo esc_attr($wpUmbrellaRegisterInputClass); ?>" value="">
		</div>
	</div>
	<div class="mt-5 flex items-center gap-2 text-sm text-ds-neutral-900">
		<input id="terms" name="terms" type="checkbox" value="terms" class="m-0 h-4 w-4">
		<label for="terms">
			<?php
            echo wp_kses(
                sprintf(
                    /* translators: %s is a link to the WP Umbrella Terms of Service. */
                    __('I agree to %s.', 'wp-health'),
                    '<a href="https://wp-umbrella.com/terms-conditions/" target="_blank" rel="noopener" class="font-semibold text-ds-primary-500 no-underline hover:text-ds-primary-700">' . esc_html__("WP Umbrella's Terms of Service", 'wp-health') . '</a>'
                ),
                ['a' => ['href' => [], 'target' => [], 'class' => [], 'rel' => []]]
            );
?>
		</label>
	</div>
	<button type="submit" data-label="<?php echo esc_attr__('Start my 14-day free trial', 'wp-health'); ?>" data-busy-label="<?php echo esc_attr__('Creating your account', 'wp-health'); ?>" class="wpu-press js-wpu-register-submit mt-5 inline-flex h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-lg border-0 bg-ds-primary-500 px-5 text-sm font-medium text-white hover:bg-ds-primary-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-ds-primary-500/50 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">
		<?php echo esc_html__('Start my 14-day free trial', 'wp-health'); ?>
	</button>
	<p class="m-0 mt-3 flex items-center justify-center gap-1.5 text-sm text-ds-neutral-500">
		<svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M8.5 12l2.5 2.5 4.5-5"/></svg>
		<?php echo esc_html__('No credit card required', 'wp-health'); ?>
	</p>
	<div class="js-wpu-register-error mt-4 hidden" role="alert"></div>

	<input type="hidden" name="action" value="wp_umbrella_register">
	<?php wp_nonce_field('wp_umbrella_register'); ?>
</form>
