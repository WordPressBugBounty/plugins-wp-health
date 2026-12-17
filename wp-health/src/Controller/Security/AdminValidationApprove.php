<?php
namespace WPUmbrella\Controller\Security;

if (!defined('ABSPATH')) {
    exit;
}

class AdminValidationApprove extends AbstractAdminValidationDecision
{
    protected function decide($validation, $userId)
    {
        return $validation->approve($userId);
    }
}
