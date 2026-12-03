<?php
namespace WPUmbrella\Actions\Api;

use WPUmbrella\Core\Hooks\ExecuteHooks;
use WPUmbrella\Services\Api\ApiEndpoints;

if (!defined('ABSPATH')) {
    exit;
}

class WorkerUserAgent implements ExecuteHooks
{
    public function hooks()
    {
        add_filter('http_request_args', [$this, 'apply'], 10, 2);
    }

    /**
     * @param array $args
     * @param string $url
     * @return array
     */
    public function apply($args, $url)
    {
        if (!is_array($args)) {
            return $args;
        }

        $match = $this->endpoints()->match($url);

        if ($match === null || $match['channel'] !== ApiEndpoints::CHANNEL_API) {
            return $args;
        }

        $args['user-agent'] = wp_umbrella_worker_user_agent();

        return $args;
    }

    /**
     * @return ApiEndpoints
     */
    protected function endpoints()
    {
        $endpoints = wp_umbrella_get_service('ApiEndpoints');

        return $endpoints instanceof ApiEndpoints ? $endpoints : new ApiEndpoints();
    }
}
