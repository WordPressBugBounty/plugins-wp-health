<?php
namespace WPUmbrella\Controller\BackupV4;

if (!defined('ABSPATH')) {
    exit;
}

use WPUmbrella\Core\Models\AbstractController;
use WP_REST_Response;

class UploadModuleV5 extends AbstractController
{
    /**
     * @var UploadModule|null
     */
    protected $legacy = null;

    public function permissionApi($request)
    {
        if ($this->isDeposit()) {
            return true;
        }

        $legacy = $this->legacy();

        return $legacy !== null && $legacy->permissionApi($request);
    }

    public function postApi(\WP_REST_Request $request)
    {
        if (!$this->isDeposit()) {
            return $this->legacy()->postApi($request);
        }

        $handoff = wp_umbrella_get_service('RunnerHandoff');
        $answer = $handoff->handle($handoff->requestFromGlobals());

        $response = new WP_REST_Response(null, $answer['status']);
        $response->set_headers($answer['headers']);

        add_filter('rest_pre_serve_request', function ($served, $result) use ($response, $answer) {
            if ($result !== $response) {
                return $served;
            }

            echo $answer['body'];

            return true;
        }, 10, 2);

        return $response;
    }

    /**
     * The PHP transport (umbrella-application.php) lands here through postPhp. Deposits only
     * come through the REST route, so this is always the v4 upload.
     */
    public function executePost($params)
    {
        $legacy = $this->legacy();

        if ($legacy === null) {
            return $this->returnResponse([
                'success' => false,
                'code' => 'upload_error',
            ]);
        }

        return $legacy->executePost($params);
    }

    /**
     * @return UploadModule|null
     */
    protected function legacy()
    {
        if ($this->legacy === null && class_exists(UploadModule::class)) {
            $this->legacy = new UploadModule($this->options);
        }

        return $this->legacy;
    }

    /**
     * @return bool
     */
    protected function isDeposit()
    {
        $handoff = wp_umbrella_get_service('RunnerHandoff');

        return $handoff !== null && $handoff->isDeposit($handoff->headers());
    }
}
