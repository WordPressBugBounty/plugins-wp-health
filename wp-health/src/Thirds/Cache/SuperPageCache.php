<?php
namespace WPUmbrella\Thirds\Cache;

defined('ABSPATH') or exit('Cheatin&#8217; uh?');

use WPUmbrella\Core\Collections\CacheCollectionItem;

class SuperPageCache implements CacheCollectionItem
{
    public static function isAvailable()
    {
        return defined('SWCFPC_BASEFILE');
    }

    public function clear()
    {
        try {
            // Without URLs, the public purge hook empties the whole cache, Cloudflare included.
            do_action('swcfpc_purge_cache');
        } catch (\Throwable $e) {
        }
    }
}
