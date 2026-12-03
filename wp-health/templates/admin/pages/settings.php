<?php

if (!defined('ABSPATH')) {
    exit;
}

if (isset($_GET['support']) && $_GET['support'] === '1') {
    require_once __DIR__ . '/_support.php';
    return;
}

$data = wp_umbrella_get_service('GetSettingsData')->getData();
$whiteLabel = wp_umbrella_get_service('WhiteLabel');

$wpUmbrellaHasCredentials = !(empty($data['api_key']) && empty($data['secret_token']) && empty($data['public_key']));
$wpUmbrellaConnection = isset($data['connection']) && is_array($data['connection']) ? $data['connection'] : [];
$wpUmbrellaState = isset($wpUmbrellaConnection['state']) ? $wpUmbrellaConnection['state'] : null;
if (!in_array($wpUmbrellaState, ['not_connected', 'connected', 'unreachable', 'needs_reconnect'], true)) {
    $wpUmbrellaState = $wpUmbrellaHasCredentials ? 'connected' : 'not_connected';
}

$wpUmbrellaLocal = isset($data['local']) && is_array($data['local']) ? $data['local'] : [];
$wpUmbrellaIsLocal = !empty($wpUmbrellaLocal['is_local']);
$wpUmbrellaLocalOverride = !empty($wpUmbrellaLocal['override']);
$wpUmbrellaSiteHost = !empty($wpUmbrellaLocal['host']) ? (string) $wpUmbrellaLocal['host'] : (string) wp_parse_url(home_url(), PHP_URL_HOST);

if ($wpUmbrellaState === 'not_connected') {
    $wpUmbrellaView = $wpUmbrellaIsLocal && !$wpUmbrellaLocalOverride ? 'local' : 'onboarding';
} else {
    $wpUmbrellaView = 'connected';
}

?>

<div id="wrap-wphealth">
	<div class="wrap">
		<h1 class="screen-reader-text"><?php echo esc_html($whiteLabel->getPluginName()) . ' - ' . esc_html__('Settings', 'wp-health'); ?></h1>
		<div class="module-wp-health">
			<?php
            if ($wpUmbrellaView === 'connected') {
                include_once __DIR__ . '/../components/connected.php';
            } else {
                include_once __DIR__ . '/../components/no-configuration.php';
            }

            include_once __DIR__ . '/../components/forms/ajax-response.php';
            include_once __DIR__ . '/../components/dialog.php';
            include_once __DIR__ . '/../components/settings-config.php';
?>
		</div>
	</div>
</div>
