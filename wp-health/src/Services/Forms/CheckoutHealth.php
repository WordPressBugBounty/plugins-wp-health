<?php
namespace WPUmbrella\Services\Forms;

if (!defined('ABSPATH')) {
    exit;
}

class CheckoutHealth
{
    const DAYS = 14;

    const FAILED_STATUS = 'wc-failed';

    const NOT_PLACED_STATUSES = ['wc-pending', 'wc-failed', 'wc-cancelled', 'wc-checkout-draft'];

    public function get()
    {
        if (!$this->isWooCommerceActive()) {
            return null;
        }

        $now = time();

        return [
            'page' => $this->getPage(),
            'gateways' => $this->getGateways(),
            'failedOrders24h' => $this->countFailedOrders($now),
            'dailyOrders' => $this->getDailyOrders($now),
        ];
    }

    protected function isWooCommerceActive()
    {
        return class_exists('WooCommerce') && function_exists('WC');
    }

    public function getPage()
    {
        $id = (int) wc_get_page_id('checkout');

        if ($id <= 0) {
            return [
                'id' => null,
                'url' => null,
                'status' => null,
                'usesBlocks' => false,
            ];
        }

        $post = get_post($id);
        $url = get_permalink($id);

        return [
            'id' => $id,
            'url' => is_string($url) && $url !== '' ? $url : null,
            'status' => $post ? (string) $post->post_status : null,
            'usesBlocks' => $post ? (bool) has_block('woocommerce/checkout', $post) : false,
        ];
    }

    public function getGateways()
    {
        $gateways = [];

        foreach (WC()->payment_gateways()->payment_gateways() as $gateway) {
            $gateways[] = [
                'id' => (string) $gateway->id,
                'title' => $this->getTitle($gateway),
                'enabled' => 'yes' === $gateway->enabled,
                'testMode' => $this->detectTestMode($gateway),
            ];
        }

        return $gateways;
    }

    protected function getTitle($gateway)
    {
        $title = isset($gateway->title) && is_string($gateway->title) && $gateway->title !== '' ? $gateway->title : $gateway->get_title();

        return wp_strip_all_tags((string) $title);
    }

    protected function detectTestMode($gateway)
    {
        $id = (string) $gateway->id;

        if ($gateway instanceof \WC_Stripe_Payment_Gateway || $gateway instanceof \WC_Stripe_UPE_Payment_Method) {
            $settings = get_option('woocommerce_stripe_settings', []);

            return is_array($settings) && isset($settings['testmode']) && 'yes' === $settings['testmode'];
        }

        if (strpos($id, 'ppcp-') === 0) {
            return $this->detectPayPalSandbox();
        }

        if ($id === 'woocommerce_payments' || strpos($id, 'woocommerce_payments_') === 0) {
            if (!class_exists('WC_Payments') || !method_exists('WC_Payments', 'mode')) {
                return null;
            }

            $mode = \WC_Payments::mode();

            return is_object($mode) && method_exists($mode, 'is_test') ? (bool) $mode->is_test() : null;
        }

        if (strpos($id, 'mollie_wc_gateway_') === 0) {
            $testMode = get_option('mollie-payments-for-woocommerce_test_mode_enabled');

            return is_string($testMode) && trim($testMode) === 'yes';
        }

        return $this->detectGenericTestMode($gateway);
    }

    protected function detectGenericTestMode($gateway)
    {
        if (method_exists($gateway, 'is_test_environment')) {
            return (bool) $gateway->is_test_environment();
        }

        $settings = get_option('woocommerce_' . $gateway->id . '_settings');

        if (!is_array($settings)) {
            return null;
        }

        foreach (['testmode', 'sandbox'] as $key) {
            if (isset($settings[$key]) && in_array($settings[$key], ['yes', 'no'], true)) {
                return 'yes' === $settings[$key];
            }
        }

        $environments = ['sandbox' => true, 'test' => true, 'live' => false, 'production' => false];

        if (isset($settings['environment']) && is_string($settings['environment']) && isset($environments[$settings['environment']])) {
            return $environments[$settings['environment']];
        }

        return null;
    }

    protected function detectPayPalSandbox()
    {
        $common = get_option('woocommerce-ppcp-data-common');

        if (is_array($common)) {
            return empty($common['merchant_id']) ? null : !empty($common['sandbox_merchant']);
        }

        $legacy = get_option('woocommerce-ppcp-settings');

        if (is_array($legacy) && !empty($legacy['merchant_id']) && array_key_exists('sandbox_on', $legacy)) {
            return !empty($legacy['sandbox_on']);
        }

        return null;
    }

    public function countFailedOrders($now)
    {
        global $wpdb;

        return (int) $wpdb->get_var($this->buildOrdersQuery([self::FAILED_STATUS], gmdate('Y-m-d H:i:s', $now - DAY_IN_SECONDS), false));
    }

    public function getDailyOrders($now)
    {
        global $wpdb;

        $days = $this->getDays($now);
        $statuses = array_values(array_diff(array_keys(wc_get_order_statuses()), self::NOT_PLACED_STATUSES));
        $since = $days[0] . ' 00:00:00';
        $rows = $wpdb->get_results($this->buildOrdersQuery($statuses, $since, true), ARRAY_A);
        $failedRows = $wpdb->get_results($this->buildOrdersQuery([self::FAILED_STATUS], $since, true), ARRAY_A);

        return $this->fillDays($days, is_array($rows) ? $rows : [], is_array($failedRows) ? $failedRows : []);
    }

    public function getDays($now)
    {
        $days = [];

        for ($offset = self::DAYS - 1; $offset >= 0; $offset--) {
            $days[] = gmdate('Y-m-d', $now - $offset * DAY_IN_SECONDS);
        }

        return $days;
    }

    public function fillDays($days, $rows, $failedRows = [])
    {
        $counts = $this->countByDay($days, $rows);
        $failedCounts = $this->countByDay($days, $failedRows);

        $dailyOrders = [];

        foreach ($counts as $day => $orders) {
            $dailyOrders[] = [
                'day' => $day,
                'orders' => $orders,
                'failed' => $failedCounts[$day],
            ];
        }

        return $dailyOrders;
    }

    protected function countByDay($days, $rows)
    {
        $counts = array_fill_keys($days, 0);

        foreach ($rows as $row) {
            if (isset($row['day'], $counts[$row['day']])) {
                $counts[$row['day']] += (int) $row['orders'];
            }
        }

        return $counts;
    }

    public function buildOrdersQuery($statuses, $since, $groupByDay)
    {
        global $wpdb;

        $source = $this->getOrderSource();
        $select = $groupByDay ? "DATE({$source['date']}) AS day, COUNT(*) AS orders" : 'COUNT(*)';
        $placeholders = implode(', ', array_fill(0, count($statuses), '%s'));
        $args = array_merge($statuses, [$since]);

        $sql = "SELECT {$select} FROM {$source['table']} WHERE {$source['type']} = 'shop_order' AND {$source['status']} IN ({$placeholders}) AND {$source['date']} >= %s";

        if ($source['localDate'] !== null) {
            $sql .= " AND {$source['localDate']} >= %s";
            $args[] = gmdate('Y-m-d H:i:s', strtotime($since . ' UTC') - DAY_IN_SECONDS);
        }

        if ($groupByDay) {
            $sql .= ' GROUP BY day';
        }

        return $wpdb->prepare($sql, $args);
    }

    protected function getOrderSource()
    {
        global $wpdb;

        if ($this->usesOrdersTable()) {
            return [
                'table' => $wpdb->prefix . 'wc_orders',
                'type' => 'type',
                'status' => 'status',
                'date' => 'date_created_gmt',
                'localDate' => null,
            ];
        }

        return [
            'table' => $wpdb->posts,
            'type' => 'post_type',
            'status' => 'post_status',
            'date' => 'post_date_gmt',
            'localDate' => 'post_date',
        ];
    }

    protected function usesOrdersTable()
    {
        return class_exists('\Automattic\WooCommerce\Utilities\OrderUtil')
            && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
    }
}
