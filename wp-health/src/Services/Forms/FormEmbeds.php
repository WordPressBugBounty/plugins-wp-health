<?php
namespace WPUmbrella\Services\Forms;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Finds the pages showing a form, from the `embeds` of the form definitions:
 * shortcodes, blocks and Elementor widgets.
 */
class FormEmbeds
{
    const MAX_EMBED_ROWS = 500;

    const EMBED_BATCH_SIZE = 20;

    const MAX_EMBED_CONTENT_BYTES = 4194304;

    const MAX_EMBED_BATCH_BYTES = 8388608;

    const MAX_PAGES_PER_FORM = 20;

    const MIN_PREFIX_LENGTH = 7;

    const ALIAS_PREFIX = 'prefix';

    /**
     * @param array    $definitions The definitions whose forms are listed
     * @param array    $aliases     [integration => ['match' => string, 'values' => [alias => formId]]]
     * @param string[] $needles     When given, only the contents holding one of them are read
     *
     * @return array [integration:formId => [['postId' => int, 'url' => string]]]
     */
    public function find(array $definitions, array $aliases, array $needles = [])
    {
        global $wpdb;

        $patterns = $this->getPatterns($definitions);
        $embeds = [];

        if (!empty($patterns['content'])) {
            $condition = $this->likeCondition('p.post_content', $patterns['content'], $needles);
            $this->collectEmbeds(
                $embeds,
                "SELECT p.ID AS id, p.ID AS postId, p.post_type AS postType, LENGTH(p.post_content) AS size FROM {$wpdb->posts} p WHERE p.post_status = 'publish' AND LENGTH(p.post_content) <= %d AND {$condition['sql']} LIMIT %d",
                $condition['args'],
                "SELECT p.ID AS id, p.post_content AS content FROM {$wpdb->posts} p WHERE p.ID IN",
                $definitions,
                $aliases
            );
        }

        if (!empty($patterns['elementor'])) {
            $condition = $this->likeCondition('pm.meta_value', $patterns['elementor'], $needles);
            $this->collectEmbeds(
                $embeds,
                "SELECT pm.meta_id AS id, p.ID AS postId, p.post_type AS postType, LENGTH(pm.meta_value) AS size FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_elementor_data' AND p.post_status = 'publish' AND LENGTH(pm.meta_value) <= %d AND {$condition['sql']} LIMIT %d",
                $condition['args'],
                "SELECT pm.meta_id AS id, pm.meta_value AS content FROM {$wpdb->postmeta} pm WHERE pm.meta_id IN",
                $definitions,
                $aliases
            );
        }

        return array_map('array_values', $embeds);
    }

    /**
     * @param string $content     A post content or an `_elementor_data` value
     * @param array  $definitions
     * @param array  $aliases     [integration => ['match' => string, 'values' => [alias => formId]]]
     *
     * @return string[] The integration:formId keys found, each once
     */
    public function extractReferences($content, array $definitions, array $aliases)
    {
        $blocks = null;
        $elements = null;
        $keys = [];

        foreach ($definitions as $definition) {
            if (empty($definition['embeds'])) {
                continue;
            }

            $embeds = $definition['embeds'];
            $references = $this->readShortcodes($content, $embeds['shortcodes']);

            if (!empty($embeds['blocks'])) {
                $blocks = $blocks === null ? $this->flattenBlocks(parse_blocks($content)) : $blocks;
                $references = array_merge($references, $this->readBlocks($blocks, $embeds['blocks']));
            }

            if (!empty($embeds['elementorWidgets'])) {
                $elements = $elements === null ? $this->decodeElements($content) : $elements;
                $references = array_merge($references, $this->readElementorWidgets($elements, $embeds['elementorWidgets']));
            }

            $alias = isset($aliases[$definition['integration']]) ? $aliases[$definition['integration']] : null;

            foreach ($references as $reference) {
                $formId = $this->mapReference((string) $reference, $alias);

                if ($formId !== null) {
                    $keys[] = $definition['integration'] . ':' . $formId;
                }
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * Lists the matching rows first, then reads their contents a few at a time,
     * each batch holding at most EMBED_BATCH_SIZE rows and MAX_EMBED_BATCH_BYTES.
     *
     * @param array  $embeds       [integration:formId => [postId => ['postId' => int, 'url' => string]]]
     * @param string $candidateSql Selects id, postId, postType and size; takes the size cap, the condition arguments and the row limit
     * @param array  $args         The condition arguments
     * @param string $contentSql   Selects id and content, completed by the list of ids
     */
    protected function collectEmbeds(array &$embeds, $candidateSql, array $args, $contentSql, array $definitions, array $aliases)
    {
        global $wpdb;

        $postIds = [];
        $sizes = [];
        $candidates = (array) $wpdb->get_results($wpdb->prepare(
            $candidateSql,
            array_merge([self::MAX_EMBED_CONTENT_BYTES], $args, [self::MAX_EMBED_ROWS])
        ), ARRAY_A);

        foreach ($candidates as $row) {
            if (is_post_type_viewable($row['postType'])) {
                $postIds[(int) $row['id']] = (int) $row['postId'];
                $sizes[(int) $row['id']] = isset($row['size']) ? (int) $row['size'] : 0;
            }
        }

        foreach ($this->batch($sizes) as $ids) {
            $rows = (array) $wpdb->get_results($contentSql . ' (' . implode(',', $ids) . ')', ARRAY_A);

            foreach ($rows as $row) {
                $id = (int) $row['id'];

                if (isset($postIds[$id])) {
                    $this->addEmbeds($embeds, $postIds[$id], (string) $row['content'], $definitions, $aliases);
                }
            }
        }
    }

    /**
     * @param array $sizes [id => content size in bytes]
     *
     * @return int[][] The ids, in batches
     */
    protected function batch(array $sizes)
    {
        $batches = [];
        $batch = [];
        $bytes = 0;

        foreach ($sizes as $id => $size) {
            if (!empty($batch) && (count($batch) >= self::EMBED_BATCH_SIZE || $bytes + $size > self::MAX_EMBED_BATCH_BYTES)) {
                $batches[] = $batch;
                $batch = [];
                $bytes = 0;
            }

            $batch[] = $id;
            $bytes += $size;
        }

        if (!empty($batch)) {
            $batches[] = $batch;
        }

        return $batches;
    }

    protected function addEmbeds(array &$embeds, $postId, $content, array $definitions, array $aliases)
    {
        foreach ($this->extractReferences($content, $definitions, $aliases) as $key) {
            if (isset($embeds[$key][$postId]) || (isset($embeds[$key]) && count($embeds[$key]) >= self::MAX_PAGES_PER_FORM)) {
                continue;
            }

            $embeds[$key][$postId] = [
                'postId' => $postId,
                'url' => get_permalink($postId),
            ];
        }
    }

    /**
     * @return array ['content' => string[], 'elementor' => string[]] What a post content and an `_elementor_data` value can hold
     */
    protected function getPatterns(array $definitions)
    {
        $content = [];
        $elementor = [];

        foreach ($definitions as $definition) {
            if (empty($definition['embeds'])) {
                continue;
            }

            foreach ($definition['embeds']['shortcodes'] as $shortcode) {
                foreach ($shortcode['names'] as $name) {
                    $content[] = '[' . $name;
                    $elementor[] = '[' . $name;
                }
            }

            foreach ($definition['embeds']['blocks'] as $block) {
                $content[] = 'wp:' . $block['name'];
            }

            foreach ($definition['embeds']['elementorWidgets'] as $widget) {
                $fragments = isset($widget['widgetTypeContains']) ? $widget['widgetTypeContains'] : ['"widgetType":"' . $widget['widgetType'] . '"'];
                $elementor = array_merge($elementor, $fragments);
            }
        }

        return [
            'content' => array_values(array_unique($content)),
            'elementor' => array_values(array_unique($elementor)),
        ];
    }

    protected function likeCondition($column, array $patterns, array $needles)
    {
        global $wpdb;

        $sql = '(' . implode(' OR ', array_fill(0, count($patterns), $column . ' LIKE %s')) . ')';
        $args = [];

        foreach ($patterns as $pattern) {
            $args[] = '%' . $wpdb->esc_like($pattern) . '%';
        }

        if (!empty($needles)) {
            $sql .= ' AND (' . implode(' OR ', array_fill(0, count($needles), $column . ' LIKE %s')) . ')';

            foreach ($needles as $needle) {
                $args[] = '%' . $wpdb->esc_like($needle) . '%';
            }
        }

        return ['sql' => $sql, 'args' => $args];
    }

    protected function readShortcodes($content, array $shortcodes)
    {
        $references = [];

        foreach ($shortcodes as $shortcode) {
            $names = implode('|', array_map(function ($name) {
                return preg_quote($name, '/');
            }, $shortcode['names']));
            $pattern = '/\[(?:' . $names . ')\s[^\]]*?\b' . preg_quote($shortcode['attribute'], '/') . '=\\\\?["\']?([0-9A-Za-z_-]+)/';

            preg_match_all($pattern, $content, $matches);
            $references = array_merge($references, $matches[1]);
        }

        return $references;
    }

    protected function flattenBlocks($blocks)
    {
        $flat = [];

        foreach ((array) $blocks as $block) {
            if (!is_array($block)) {
                continue;
            }

            $flat[] = $block;

            if (!empty($block['innerBlocks'])) {
                $flat = array_merge($flat, $this->flattenBlocks($block['innerBlocks']));
            }
        }

        return $flat;
    }

    protected function readBlocks(array $blocks, array $embeds)
    {
        $references = [];

        foreach ($blocks as $block) {
            foreach ($embeds as $embed) {
                if (!isset($block['blockName'], $block['attrs'][$embed['attribute']]) || $block['blockName'] !== $embed['name']) {
                    continue;
                }

                $value = $block['attrs'][$embed['attribute']];

                if (is_string($value) || is_int($value)) {
                    $references[] = $value;
                }
            }
        }

        return $references;
    }

    protected function decodeElements($content)
    {
        $elements = json_decode($content, true);

        return is_array($elements) ? $elements : [];
    }

    protected function readElementorWidgets(array $elements, array $widgets)
    {
        $references = [];

        foreach ($elements as $element) {
            if (!is_array($element)) {
                continue;
            }

            foreach ($widgets as $widget) {
                $references = array_merge($references, $this->readElementorWidget($element, $widget));
            }

            if (isset($element['elements']) && is_array($element['elements'])) {
                $references = array_merge($references, $this->readElementorWidgets($element['elements'], $widgets));
            }
        }

        return $references;
    }

    protected function readElementorWidget(array $element, array $widget)
    {
        if (!isset($element['widgetType'], $element['settings']) || !is_string($element['widgetType']) || !is_array($element['settings'])) {
            return [];
        }

        if (!isset($widget['widgetTypeContains'])) {
            $value = isset($element['settings'][$widget['setting']]) ? $element['settings'][$widget['setting']] : null;

            return $element['widgetType'] === $widget['widgetType'] && (is_string($value) || is_int($value)) ? [$value] : [];
        }

        if (!$this->containsOne($element['widgetType'], $widget['widgetTypeContains'])) {
            return [];
        }

        $references = [];

        foreach ($element['settings'] as $setting => $value) {
            if (is_string($setting) && (is_string($value) || is_int($value)) && $this->containsOne($setting, $widget['settingContains'])) {
                $references[] = $value;
            }
        }

        return $references;
    }

    protected function containsOne($value, array $fragments)
    {
        foreach ($fragments as $fragment) {
            if (stripos($value, $fragment) !== false) {
                return true;
            }
        }

        return false;
    }

    protected function mapReference($reference, $alias)
    {
        if ($alias !== null && $alias['match'] === self::ALIAS_PREFIX && strlen($reference) >= self::MIN_PREFIX_LENGTH) {
            foreach ($alias['values'] as $value => $formId) {
                if (strpos((string) $value, $reference) === 0) {
                    return $formId;
                }
            }
        }

        if ($alias !== null && $alias['match'] !== self::ALIAS_PREFIX && isset($alias['values'][$reference])) {
            return $alias['values'][$reference];
        }

        return preg_match('/^\d+$/D', $reference) ? (int) $reference : null;
    }
}
