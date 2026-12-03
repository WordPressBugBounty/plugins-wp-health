<?php

if (!class_exists('UmbrellaSchemaOnlyTables', false)):
    /**
     * Tables dumped without their rows. Names are compared case-insensitively:
     * MySQL on Linux creates `wp_wfhits` whatever case the plugin declared.
     */
    class UmbrellaSchemaOnlyTables
    {
        const SUFFIXES = [
            'wysija_user_history',
            '_wsd_plugin_alerts',
            '_wsd_plugin_live_traffic',
            'adrotate_tracker',
            'aiowps_events',
            'ak_404_log',
            'bad_behavior',
            'cn_track_post',
            'nginxchampuru',
            'popover_ip_cache',
            'redirection_404',
            'spynot_systems_log',
            'statify',
            'statistics_useronline',
            'tcb_api_error_log',
            'useronline',
            'wbz404_logs',
            'wfhits',
            'wfleechers',
            'who_is_online',
            'simple_history',
            'simple_history_contexts',
            'wfhoover',
            'et_bloom_stats',
            'itsec_log',
            'itsec_logs',
            'itsec_temp',
            'cpd_counter',
            'session',
            'wpaas_activity_log',
            'umbrella_log',
            'woocommerce_log',
            'fsmpt_email_logs',
            'email_log',
            'amelia_notifications_log',
            'bookly_log',
            'actionscheduler_actions',
            'actionscheduler_logs',
            'wffilemods',
            'wfknownfilelist',
            'eum_logs',
            'pp_activity_logs',
            'wpmailsmtp_emails_log',
            'wfblockediplog',
        ];

        /**
         * @param string $tableName
         * @param string $prefix
         * @return bool
         */
        public static function isSchemaOnly($tableName, $prefix)
        {
            $prefix = strtolower((string) $prefix);
            $tableName = strtolower((string) $tableName);

            foreach (self::SUFFIXES as $suffix) {
                if ($tableName === $prefix . $suffix) {
                    return true;
                }
            }

            return false;
        }

        /**
         * @param array $tables Listing from UmbrellaDatabaseFunction::getListTables()
         * @param string $prefix
         * @return array
         */
        public static function apply($tables, $prefix)
        {
            foreach ($tables as $index => $table) {
                $tables[$index]['noData'] = !empty($table['noData']) || self::isSchemaOnly($table['name'], $prefix);
            }

            return $tables;
        }
    }
endif;
