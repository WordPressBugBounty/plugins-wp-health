<?php
namespace WPUmbrella\Helpers;

if (!defined('ABSPATH')) {
    exit;
}

abstract class CacheCompatibility
{
    public static function getCacheCompatibilities()
    {
        return apply_filters('wp_umbrella_cache_compatibilities', [
            "\WPUmbrella\Thirds\Cache\NitroPack",
            "\WPUmbrella\Thirds\Cache\WPRocket",
            "\WPUmbrella\Thirds\Cache\Kinsta",
            "\WPUmbrella\Thirds\Cache\Flywheel",
            "\WPUmbrella\Thirds\Cache\WPEngine",
            "\WPUmbrella\Thirds\Cache\WPServer",
            "\WPUmbrella\Thirds\Cache\Breeze",
            "\WPUmbrella\Thirds\Cache\GlobalNginx",
            "\WPUmbrella\Thirds\Cache\LiteSpeed",
            "\WPUmbrella\Thirds\Cache\WPFastestCache",
            "\WPUmbrella\Thirds\Cache\WPSuperCache",
            "\WPUmbrella\Thirds\Cache\StackCache",
            "\WPUmbrella\Thirds\Cache\SiteGround",
            "\WPUmbrella\Thirds\Cache\RedisObjectCache",
            "\WPUmbrella\Thirds\Cache\FlyingPress",
            "\WPUmbrella\Thirds\Cache\W3TotalCache",
            "\WPUmbrella\Thirds\Cache\WPOptimize",
            "\WPUmbrella\Thirds\Cache\Hummingbird",
            "\WPUmbrella\Thirds\Cache\CacheEnabler",
            "\WPUmbrella\Thirds\Cache\Autoptimize",
            "\WPUmbrella\Thirds\Cache\Raidboxes",
            '\WPUmbrella\Thirds\Cache\XCloud',
            "\WPUmbrella\Thirds\Cache\SuperPageCache",
            "\WPUmbrella\Thirds\Cache\Divi",
        ]);
    }
}
