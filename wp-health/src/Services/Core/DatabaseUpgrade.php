<?php
namespace WPUmbrella\Services\Core;

use WPUmbrella\Helpers\Opcache;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Runs the WordPress database upgrade that follows a core update.
 *
 * WordPress sends it as a separate request at the end of the update. On some
 * hosts that request runs on a PHP process still holding the previous
 * version.php in OPcache, sees no new database version and does nothing, which
 * leaves wp-admin asking for the upgrade by hand.
 *
 * The upgrade only runs when the version loaded in this request matches the
 * files on disk: otherwise this process holds the previous WordPress, and the
 * caller is told to try again.
 */
class DatabaseUpgrade
{
    const NAME_SERVICE = 'CoreDatabaseUpgrade';

    public function upgrade()
    {
        $provider = wp_umbrella_get_service('WordPressProvider');
        $expected = $provider->getDatabaseVersionOnDisk();
        $response = [
            'wordpress_version' => $provider->getWordPressVersion(),
        ];

        if ($expected === null) {
            return array_merge($response, [
                'status' => 'error',
                'code' => 'database_version_unreadable',
            ]);
        }

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        // Read past the object cache, as wp_upgrade() does.
        if ((int) __get_option('db_version') >= $expected) {
            return array_merge($response, [
                'status' => 'success',
                'code' => 'up_to_date',
            ]);
        }

        global $wp_db_version;

        if ((int) $wp_db_version !== $expected) {
            Opcache::invalidate(ABSPATH . WPINC . '/version.php');

            return array_merge($response, [
                'status' => 'error',
                'code' => 'runtime_stale',
            ]);
        }

        wp_upgrade();

        return array_merge($response, [
            'status' => 'success',
            'code' => 'upgraded',
        ]);
    }
}
