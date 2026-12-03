<?php

if (!defined('ABSPATH')) {
    exit;
}

$wpuBranded = $whiteLabel->isBranded();
$wpuSupportEmail = $whiteLabel->getSupportEmail();
$wpuText = function ($text) use ($whiteLabel) {
    return $whiteLabel->brand($text);
};
$wpuLinkTags = [
    'a' => ['href' => [], 'target' => [], 'rel' => [], 'class' => []],
];
$wpuLinkClass = 'font-medium underline';
$wpuMailOpen = $wpuSupportEmail !== '' ? '<a class="' . $wpuLinkClass . '" href="' . esc_url('mailto:' . $wpuSupportEmail) . '">' : '';
$wpuMailClose = $wpuSupportEmail !== '' ? '</a>' : '';

$wpuI18n = [
    'close' => __('Close', 'wp-health'),
    'cancel' => __('Cancel', 'wp-health'),
    'reload_page' => __('Reload the page', 'wp-health'),
    'copied' => __('Copied!', 'wp-health'),
    'saved' => __('Your settings have been updated.', 'wp-health'),
    'save_failed' => __('Your settings could not be saved. Please try again.', 'wp-health'),
    'reconnected' => __('Site reconnected', 'wp-health'),
    'key_updated' => __('Connection updated', 'wp-health'),
    'checking' => __('Checking your API key…', 'wp-health'),
    'key_valid' => __('Your API key is valid.', 'wp-health'),
    'select_a_workspace' => __('Select a workspace', 'wp-health'),
    'securing_steps' => [
        $wpuText(__('Establishing a secure connection', 'wp-health')),
        $wpuText(__('Pairing your site with WP Umbrella', 'wp-health')),
        __('Generating your encryption keys', 'wp-health'),
        __('Signing and sealing the connection', 'wp-health'),
        __('Finalizing your setup', 'wp-health'),
    ],
    'securing_done' => __('Your site is connected', 'wp-health'),
    'request_failed_title' => __('The request did not go through', 'wp-health'),
    'rights_title' => __('You are not allowed to do this', 'wp-health'),
    'network_title' => __('Ask your network administrator', 'wp-health'),
    'not_authorized' => __('You are not authorized to perform this action.', 'wp-health'),
    'network_admin_required' => $wpuText(__('On a WordPress network, only a network administrator can connect a site to WP Umbrella. Ask yours to enter the API key for this site.', 'wp-health')),
    'register_not_authorized' => __('Your session expired or you are not allowed to do this. Reload the page and try again.', 'wp-health'),
    'register_network_admin_required' => $wpuText(__('On a WordPress network, only a network administrator can connect a site to WP Umbrella. Ask yours to create the account for this site.', 'wp-health')),
    'api_key_invalid' => __('The API key is invalid.', 'wp-health'),
    'api_key_invalid_title' => __('Bad API Key', 'wp-health'),
    'api_key_invalid_support' => wp_kses(
        sprintf(
            /* translators: %1$s is an opening link tag to the support mailbox, %2$s is the closing link tag. */
            __('The API key seems to be invalid. Please check it and try again. If the problem persists, %1$splease contact our support.%2$s', 'wp-health'),
            $wpuMailOpen,
            $wpuMailClose
        ),
        $wpuLinkTags
    ),
    'limit_exceeded_title' => __('Limit excedeed', 'wp-health'),
    'limit_exceeded_free_plan' => __('You have reached the maximum number of sites allowed by your plan. (5 sites for the free plan)', 'wp-health'),
    'limit_exceeded_trial' => __('You have reached the maximum number of sites allowed by your plan. (5 sites during the trial)', 'wp-health'),
    'api_unreachable_title' => $wpuText(__('No answer from WP Umbrella', 'wp-health')),
    'api_unreachable_text' => $wpuText(__('Your site could not get an answer from WP Umbrella in time. Your settings have been kept, so simply try again in a moment. If it keeps happening, contact our support.', 'wp-health')),
    'try_again' => __('Try again', 'wp-health'),
    'certificate_unverified_title' => __('Secure connection could not be verified', 'wp-health'),
    'certificate_unverified_text' => $wpuText(__('Your server could not verify the security certificate of WP Umbrella, so the connection was stopped to keep your site safe. This usually means the list of trusted certificates or the OpenSSL version on your server is out of date. Ask your host to update them, then try again. If it keeps happening, contact our support.', 'wp-health')),
    'unverified_channel_title' => __('Secure connection not verified', 'wp-health'),
    'unverified_channel_text' => $wpuText(__('Your site could not verify the security certificate of WP Umbrella, so it cannot be moved to another project right now. Your settings have been kept. Please contact our support.', 'wp-health')),
    'http_auth_required_title' => __('HTTP Auth credentials needed', 'wp-health'),
    'http_auth_required_text' => __('Your site is protected by HTTP Basic Authentication. Please fill in the HTTP Auth User and Password fields above.', 'wp-health'),
    'http_auth_invalid_title' => __('HTTP Auth credentials invalid', 'wp-health'),
    'http_auth_invalid_text' => __('The HTTP Auth User and Password you entered were rejected by your site. Please check them and try again.', 'wp-health'),
    'unknown_php_error' => __('Unknown PHP error', 'wp-health'),
    'critical_error_title' => __('WordPress critical error detected', 'wp-health'),
    'critical_error_intro' => esc_html($wpuText(__('Your WordPress site is currently throwing a PHP fatal error, which prevents WP Umbrella from connecting. This is not an issue with WP Umbrella itself: any plugin or external tool calling your site\'s REST API would fail the same way.', 'wp-health'))),
    'critical_error_reported' => esc_html__('Error reported by your site:', 'wp-health'),
    'critical_error_how_to' => esc_html__('How to resolve it:', 'wp-health'),
    'critical_error_step_panel' => esc_html__('Open your hosting control panel (cPanel, Plesk, etc.) or connect via FTP/SFTP.', 'wp-health'),
    'critical_error_step_rename' => wp_kses(
        sprintf(
            /* translators: %1$s is an opening HTML tag, %2$s is the matching closing tag. */
            __('Navigate to the file shown above and either fix it or rename it (for example, append %1$s.disabled%2$s to the filename) to disable it.', 'wp-health'),
            '<code>',
            '</code>'
        ),
        ['code' => []]
    ),
    'critical_error_step_reload' => esc_html__('Reload your WordPress admin to confirm the error is gone, then connect this site again.', 'wp-health'),
    'critical_error_footer' => $wpuSupportEmail !== '' ? wp_kses(
        $wpuText(sprintf(
            /* translators: %1$s is an opening link tag to the support mailbox, %2$s is the closing link tag. */
            __('If you do not have access to your site\'s files, please forward this message to your hosting provider or developer. If you need help, our team is available at %1$ssupport@wp-umbrella.com%2$s.', 'wp-health'),
            $wpuMailOpen,
            $wpuMailClose
        )),
        $wpuLinkTags
    ) : '',
    'connection_issue_title' => __('Connection Issue: Action Required', 'wp-health'),
    'connection_issue_intro' => esc_html($wpuText(__('We\'re currently unable to connect to your site. This is often due to the site\'s hosting firewall or security plugin mistakenly blocking WP Umbrella.', 'wp-health'))),
    'connection_issue_resolve' => esc_html__('To Resolve This:', 'wp-health'),
    'connection_issue_whitelist' => wp_kses(
        sprintf(
            /* translators: %1$s is an opening HTML tag, %2$s is the matching closing tag. */
            __('%1$s1. Whitelist Our Server IPs:%2$s Please ensure the following IPs are allowed access by your hosting provider or security settings:', 'wp-health'),
            '<strong>',
            '</strong>'
        ),
        ['strong' => []]
    ),
    'ipv4_label' => esc_html__('IPv4:', 'wp-health'),
    'copy_all_ips_v4' => esc_html__('Copy all IPs v4', 'wp-health'),
    'copy_this_ip' => esc_html__('Copy this IP', 'wp-health'),
    'connection_issue_rest_api' => wp_kses(
        $wpuText(sprintf(
            /* translators: %1$s is an opening HTML tag, %2$s is the matching closing tag. */
            __('%1$s2. Check WordPress REST API Access%2$s: Confirm that access to the WordPress REST API is not being restricted, as this is crucial for communication with WP Umbrella.', 'wp-health'),
            '<strong>',
            '</strong>'
        )),
        ['strong' => []]
    ),
    'connection_issue_guide' => $wpuBranded ? '' : wp_kses(
        sprintf(
            /* translators: %1$s is an opening link tag to the support guide, %2$s is the closing link tag. */
            __('For more details, feel free to check out our guide, "%1$sWe Can\'t Communicate with Your WordPress Site%2$s".', 'wp-health'),
            '<a class="' . $wpuLinkClass . '" href="https://support.wp-umbrella.com/en/articles/6-how-to-resolve-we-can-t-communicate-with-your-wordpress-site-error-in-wp-umbrella" target="_blank" rel="noopener">',
            '</a>'
        ),
        $wpuLinkTags
    ),
    'connection_issue_support' => $wpuSupportEmail !== '' ? esc_html__('If you need extra help, feel free to reach out to our support team at:', 'wp-health') . ' ' . $wpuMailOpen . esc_html($wpuSupportEmail) . $wpuMailClose : '',
    'connected_title' => __('Great, your website is connected!', 'wp-health'),
    'connected_text' => __('Manage it from your dashboard, with all your sites.', 'wp-health'),
    'go_to_dashboard' => __('Go to the Dashboard', 'wp-health'),
    'not_available_title' => __('Registration is not possible!', 'wp-health'),
    'not_available_text' => __('Please check that you do not already have an account.', 'wp-health'),
    'login_for_key' => __('Log in to get my API key', 'wp-health'),
    'use_api_key' => __('Use an API key', 'wp-health'),
    'register_rate_limited' => __('Too many sign-up attempts. Wait a few minutes, then try again.', 'wp-health'),
    'register_disposable_email' => __('This email address cannot be used to create an account. Please use your work or personal email address.', 'wp-health'),
    'register_invalid_base_url' => __('This site\'s address cannot be reached from the internet, so it cannot be added to WP Umbrella. Check the WordPress Address and Site Address in Settings > General.', 'wp-health'),
    'register_error_generic' => $wpuText(__('Something went wrong while creating your account. Please try again. If the problem persists, contact our support at support@wp-umbrella.com.', 'wp-health')),
    'connect_error_title' => __('The connection was not completed', 'wp-health'),
    'connect_access_denied' => __('Connection cancelled. Nothing was changed on this site.', 'wp-health'),
    'connect_invalid_grant' => $wpuText(__('This approval expired. Click Connect with WP Umbrella to try again.', 'wp-health')),
    'connect_invalid_state' => __('This connection link is no longer valid. Start again from this page.', 'wp-health'),
    'connect_limit_excedeed' => __('This workspace has reached its site limit. Upgrade your plan or pick another workspace.', 'wp-health'),
    'connect_trial_expired' => __('This workspace\'s trial has ended. Its owner needs to choose a plan before adding sites.', 'wp-health'),
    'connect_site_mismatch' => __('This approval was given for another address. Start again from this page.', 'wp-health'),
    'connect_access_revoked' => __('You no longer have access to this workspace. Ask its owner to invite you again.', 'wp-health'),
    'connect_rate_limited' => __('Too many attempts. Wait a few minutes, then try again.', 'wp-health'),
    'connect_failed' => __('The connection could not be completed. Try again, or use an API key instead.', 'wp-health'),
    'connect_http_auth_required' => $wpuText(__('This site is protected by a password (HTTP authentication). Enter it so WP Umbrella can reach the site.', 'wp-health')),
    'connect_http_auth_unavailable' => $wpuText(__('WP Umbrella cannot store the HTTP authentication password securely on this site. Use an API key instead.', 'wp-health')),
];

$wpuConfig = [
    'ajaxUrl' => admin_url('admin-ajax.php'),
    'siteHost' => $wpUmbrellaSiteHost,
    'view' => $wpUmbrellaView,
    'i18n' => $wpuI18n,
];
if ($wpUmbrellaView !== 'connected') {
    $wpuConfig['appUrl'] = WP_UMBRELLA_APP_URL;
}
if ($wpUmbrellaView === 'onboarding' && !$wpuBranded && !$wpUmbrellaIsLocal) {
    $wpuConnectErrors = ['access_denied', 'invalid_state', 'not_authorized', 'network_admin_required'];
    $wpuConnectError = isset($_GET['wpu_connect_error']) ? sanitize_key(wp_unslash($_GET['wpu_connect_error'])) : '';
    $wpuConfig['connect'] = [
        'finish' => isset($_GET['wpu_connect']) && $_GET['wpu_connect'] === 'finish',
        'finishNonce' => wp_create_nonce('wp_umbrella_connect_finish'),
        'error' => in_array($wpuConnectError, $wpuConnectErrors, true) ? $wpuConnectError : null,
    ];
}
?>
<script type="text/javascript">
	var wpUmbrellaSettings = <?php echo wp_json_encode($wpuConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
