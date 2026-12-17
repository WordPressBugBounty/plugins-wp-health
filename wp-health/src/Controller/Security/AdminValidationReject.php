<?php
namespace WPUmbrella\Controller\Security;

if (!defined('ABSPATH')) {
    exit;
}

class AdminValidationReject extends AbstractAdminValidationDecision
{
    protected function decide($validation, $userId)
    {
        return $validation->reject($userId);
    }
}
