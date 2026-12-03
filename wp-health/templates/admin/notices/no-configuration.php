<?php

if (!defined('ABSPATH')) {
    exit;
}

$wpUmbrellaNoticeText = sprintf(
    // translators: 1 HTML Tag, 2 HTML Tag
    esc_html__('WP Umbrella is installed but not configured yet. %s Go to the settings.%s It only takes 1 minute! ', 'wp-health'),
    '<a href="' . esc_url(wp_umbrella_get_service('SettingsPage')->getUrl()) . '">',
    '</a>'
);

?>
<div class="error settings-error notice is-dismissible">
	<p>
		<?php
            echo wp_kses(wp_umbrella_get_service('WhiteLabel')->brand($wpUmbrellaNoticeText), ['a' => ['href' => []]]);
?>
	</p>
</div>
