<?php
namespace WPUmbrella\Thirds\Cache;

defined('ABSPATH') or exit('Cheatin&#8217; uh?');

use WPUmbrella\Core\Collections\CacheCollectionItem;

class Divi implements CacheCollectionItem
{
    public static function isAvailable()
    {
        return class_exists('ET_Core_PageResource')
            && (method_exists('ET_Core_PageResource', 'do_remove_static_resources')
                || method_exists('ET_Core_PageResource', 'remove_static_resources'));
    }

    public function clear()
    {
        try {
            // Static CSS files in wp-content/et-cache, rebuilt by Divi on the next page view.
            if (!method_exists('ET_Core_PageResource', 'do_remove_static_resources')) {
                \ET_Core_PageResource::remove_static_resources('all', 'all', true);
                return;
            }

            if (method_exists('ET_Core_PageResource', 'can_write_to_filesystem') && !\ET_Core_PageResource::can_write_to_filesystem()) {
                return;
            }

            if (!\ET_Core_PageResource::$data_utils) {
                \ET_Core_PageResource::startup();
            }

            \ET_Core_PageResource::do_remove_static_resources('all', 'all', true);
        } catch (\Throwable $e) {
        }
    }
}
