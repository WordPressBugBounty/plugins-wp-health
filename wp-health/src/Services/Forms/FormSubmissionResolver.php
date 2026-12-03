<?php
namespace WPUmbrella\Services\Forms;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Finds which form a request submits, from the submission rules of the form definitions.
 */
class FormSubmissionResolver
{
    const MAX_ID_LENGTH = 120;

    const DEFAULT_SEPARATOR = ':';

    const KEY_SUFFIX_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/D';

    /**
     * @param array  $post
     * @param string $requestPath
     *
     * @return array|null ['integration' => string, 'formId' => int|string]
     */
    public function resolve($post, $requestPath)
    {
        $match = $this->match($post, $requestPath);

        return $match === null ? null : ['integration' => $match['integration'], 'formId' => $match['formId']];
    }

    /**
     * Same as resolve(), with the definition that matched.
     *
     * @return array|null ['integration' => string, 'formId' => int|string, 'definition' => array]
     */
    public function match($post, $requestPath)
    {
        if (!is_array($post) || empty($post)) {
            return null;
        }

        foreach (wp_umbrella_get_service('FormDefinitionStore')->getDefinitions() as $definition) {
            if (empty($definition['submission'])) {
                continue;
            }

            $formId = $this->resolveFormId($definition['submission'], $post, $requestPath);

            if ($formId === null) {
                continue;
            }

            return [
                'integration' => $definition['integration'],
                'formId' => $formId,
                'definition' => $definition,
            ];
        }

        return null;
    }

    /**
     * A string the submission carries at a `testMode.token` locator: a field,
     * optionally decoded as JSON or as a query string, then a path inside it.
     *
     * @return string|null
     */
    public function readLocator($post, $locator)
    {
        if (!is_array($post) || !is_array($locator) || !isset($locator['field']) || !is_string($locator['field'])) {
            return null;
        }

        $value = $this->readPath($post, $locator['field']);
        $decode = isset($locator['decode']) ? $locator['decode'] : null;

        if ($decode === 'json') {
            $value = $this->decodeJson($value);
        } elseif ($decode === 'query') {
            $value = $this->decodeQuery($value);
        } elseif ($decode !== null) {
            return null;
        }

        if (isset($locator['path']) && is_string($locator['path'])) {
            $value = is_array($value) ? $this->readPath($value, $locator['path']) : null;
        }

        return is_string($value) ? $value : null;
    }

    protected function resolveFormId(array $submission, array $post, $requestPath)
    {
        $context = [
            'post' => $post,
            'requestPath' => $requestPath,
            'keySuffix' => null,
        ];

        foreach ($submission['when'] as $condition) {
            if (isset($condition['keyStartsWith'])) {
                $context['keySuffix'] = $this->findKeySuffix($post, $condition['keyStartsWith']);

                if ($context['keySuffix'] === null) {
                    return null;
                }

                continue;
            }

            if (!$this->matchesCondition($condition, $post)) {
                return null;
            }
        }

        $parts = [];

        foreach ($submission['id'] as $part) {
            $value = $this->readPart($part, $context);

            if ($value === null) {
                return null;
            }

            $parts[] = $value;
        }

        if (count($parts) === 1) {
            return $parts[0];
        }

        return implode(isset($submission['separator']) ? $submission['separator'] : self::DEFAULT_SEPARATOR, $parts);
    }

    protected function matchesCondition(array $condition, array $post)
    {
        $value = $this->readPath($post, $condition['field']);

        if (isset($condition['exists'])) {
            return is_scalar($value);
        }

        if (!is_string($value)) {
            return false;
        }

        if (isset($condition['equals'])) {
            return $value === $condition['equals'];
        }

        return strpos($value, $condition['startsWith']) === 0;
    }

    protected function findKeySuffix(array $post, $prefix)
    {
        foreach (array_keys($post) as $key) {
            if (is_string($key) && strpos($key, $prefix) === 0 && preg_match(self::KEY_SUFFIX_PATTERN, substr($key, strlen($prefix)))) {
                return substr($key, strlen($prefix));
            }
        }

        return null;
    }

    protected function readPart(array $part, array $context)
    {
        if (isset($part['from'])) {
            $value = $part['from'] === 'requestPath' ? $this->cleanPath($context['requestPath']) : $context['keySuffix'];
        } else {
            $value = $this->readPath($context['post'], $part['field']);
        }

        if (isset($part['decode'])) {
            $value = $this->decodeJson($value);
        }

        if (isset($part['path'])) {
            $value = is_array($value) ? $this->readPath($value, $part['path']) : null;
        }

        if (!is_scalar($value)) {
            if (!isset($part['default'])) {
                return null;
            }

            $value = $part['default'];
        }

        $value = (string) $value;

        if (isset($part['before']) && strpos($value, $part['before']) !== false) {
            $value = substr($value, 0, strpos($value, $part['before']));
        }

        return $this->cast($value, $part['cast']);
    }

    protected function cast($value, $cast)
    {
        if ($cast === 'int') {
            return preg_match('/^\d+$/D', $value) ? (int) $value : null;
        }

        if ($cast === 'clean') {
            return $this->cleanId($value);
        }

        return substr($value, 0, self::MAX_ID_LENGTH);
    }

    protected function readPath($data, $path)
    {
        foreach (explode('.', $path) as $segment) {
            if (!is_array($data) || !array_key_exists($segment, $data)) {
                return null;
            }

            $data = $data[$segment];
        }

        return $data;
    }

    protected function decodeJson($value)
    {
        if (!is_string($value)) {
            return null;
        }

        $decoded = json_decode($value, true);

        if ($decoded === null) {
            $decoded = json_decode(stripslashes($value), true);
        }

        return $decoded;
    }

    protected function decodeQuery($value)
    {
        if (!is_string($value) || strlen($value) > 65536) {
            return null;
        }

        parse_str($value, $decoded);

        return is_array($decoded) ? $decoded : null;
    }

    protected function cleanId($value)
    {
        return substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $value), 0, self::MAX_ID_LENGTH);
    }

    protected function cleanPath($requestPath)
    {
        $path = parse_url((string) $requestPath, PHP_URL_PATH);

        if (!is_string($path) || $path === '') {
            $path = '/';
        }

        return substr(preg_replace('/[^A-Za-z0-9_\-\/.%]/', '', $path), 0, self::MAX_ID_LENGTH);
    }
}
