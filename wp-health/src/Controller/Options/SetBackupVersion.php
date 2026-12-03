<?php
namespace WPUmbrella\Controller\Options;

use WPUmbrella\Core\Models\AbstractController;

class SetBackupVersion extends AbstractController
{
    const VERSIONS = ['v4'];

    /**
     * We use GET method to set the backup version of the plugin because
     * too many hosts block POST or PUT requests unnecessarily.
     */
    public function executeGet($params)
    {
        $version = isset($params['version']) ? $params['version'] : 'v4';

        if (!in_array($version, self::VERSIONS, true)) {
            return $this->returnResponse(['code' => 'invalid_version'], 400);
        }

        update_option('wp_umbrella_backup_version', $version);

        return $this->returnResponse(['success' => true]);
    }
}
