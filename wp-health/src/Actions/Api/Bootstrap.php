<?php
namespace WPUmbrella\Actions\Api;

use WPUmbrella\Core\Kernel;
use WPUmbrella\Core\Hooks\ExecuteHooks;
use WPUmbrella\Helpers\Controller;
use WPUmbrella\Core\Controllers;

class Bootstrap implements ExecuteHooks
{
    public function hooks()
    {
        add_action('rest_api_init', [$this, 'register']);
    }

    /**
     * A REST request for another namespace (a WooCommerce cart or checkout call)
     * cannot reach our routes, so it does not pay for building them. The index
     * and batch requests still get them.
     *
     * @return bool
     */
    protected function servesAnotherNamespace()
    {
        if (!$this->isRestRequest() || !isset($GLOBALS['wp']->query_vars['rest_route'])) {
            return false;
        }

        $route = $GLOBALS['wp']->query_vars['rest_route'];
        if (!is_string($route)) {
            return false;
        }

        $route = '/' . ltrim(strtolower($route), '/');

        return $route !== '/'
            && strpos($route, '/wp-umbrella') !== 0
            && strpos($route, '/batch/') !== 0;
    }

    protected function isRestRequest()
    {
        return defined('REST_REQUEST') && REST_REQUEST;
    }

    public function register()
    {
        if ($this->servesAnotherNamespace()) {
            return;
        }

        $controllers = Controllers::getControllers();

        foreach ($controllers as $key => $item) {
            if (!isset($item['route']) || empty($item['route'])) {
                continue;
            }

            foreach ($item['methods'] as $key => $data) {
                // A controller file emptied or truncated on disk must cost its own
                // route, not every REST request the site serves.
                if (!class_exists($data['class'])) {
                    continue;
                }

                $options = isset($data['options']) ? $data['options'] : [];
                $options['from'] = Controller::API;
                $options['route'] = $item['route'];
                $options['method'] = $data['method'];
                $options['version'] = isset($item['version']) ? $item['version'] : 'v1';

                $controller = new $data['class']($options);

                $controller->execute();
            }
        }
    }
}
