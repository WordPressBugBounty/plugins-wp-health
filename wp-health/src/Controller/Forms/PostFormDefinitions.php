<?php
namespace WPUmbrella\Controller\Forms;

use WPUmbrella\Core\Models\AbstractController;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Receives the form definitions selected for this site, validates each one
 * and stores the whole set.
 */
class PostFormDefinitions extends AbstractController
{
    const MAX_BODY_BYTES = 65536;

    const MAX_DEFINITIONS = 50;

    public function executePost($params)
    {
        try {
            $entries = isset($params['definitions']) ? $params['definitions'] : null;

            if ($this->getDefinitionsSize($entries) > self::MAX_BODY_BYTES || (is_array($entries) && count($entries) > self::MAX_DEFINITIONS)) {
                return $this->returnResponse([
                    'success' => false,
                    'code' => 'payload_too_large',
                    'message' => 'At most 50 definitions and 64 KB are accepted',
                ], 413);
            }

            if (!$this->isEntryList($entries)) {
                return $this->returnResponse([
                    'success' => false,
                    'code' => 'missing_parameters',
                    'message' => 'definitions must be a list of { id, definition } strings',
                ], 400);
            }

            return $this->returnResponse([
                'success' => true,
                'definitions' => wp_umbrella_get_service('FormDefinitionStore')->save($entries),
            ]);
        } catch (\Exception $e) {
            return $this->returnResponse([
                'success' => false,
                'code' => 'unknown_error',
                'message' => $e->getMessage(),
            ]);
        }
    }

    protected function isEntryList($entries)
    {
        if (!is_array($entries) || array_values($entries) !== $entries) {
            return false;
        }

        foreach ($entries as $entry) {
            if (!is_array($entry) || !isset($entry['id'], $entry['definition']) || !is_string($entry['id']) || !is_string($entry['definition'])) {
                return false;
            }
        }

        return true;
    }

    protected function getDefinitionsSize($entries)
    {
        $size = 0;

        if (is_array($entries)) {
            array_walk_recursive($entries, function ($value) use (&$size) {
                $size += is_string($value) ? strlen($value) : 0;
            });
        }

        return $size;
    }
}
