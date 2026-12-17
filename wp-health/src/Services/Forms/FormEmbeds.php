<?php
namespace WPUmbrella\Services\Forms;

use WPUmbrella\Actions\FormEmbedsVersion;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Finds the pages showing a form, from the `embeds` of the form definitions:
 * shortcodes, blocks, Elementor widgets and Oxygen Builder elements.
 */
class FormEmbeds
{
    const MAX_EMBED_ROWS = 500;

    const EMBED_BATCH_SIZE = 20;

    const MAX_EMBED_CONTENT_BYTES = 4194304;

    const MAX_EMBED_BATCH_BYTES = 8388608;

    const MAX_PAGES_PER_FORM = 20;

    const CACHE_PREFIX = 'wp_umbrella_form_embeds_';

    const CACHE_TTL = DAY_IN_SECONDS;

    const MIN_PREFIX_LENGTH = 7;

    const ALIAS_PREFIX = 'prefix';

    const OXYGEN_META_KEY = '_ct_builder_shortcodes';

    const OXYGEN_REUSABLE = 'ct_reusable';

    const OXYGEN_TEMPLATE = 'ct_template';

    /**
     * search(), cached under the content version kept by FormEmbedsVersion
     * (posts saved, deleted or changing status, the builder metas it lists,
     * the URLs of the site) and the home URL. A change it does not see (an
     * edit in raw SQL, a meta outside its list) shows after CACHE_TTL.
     *
     * @param array    $definitions The definitions whose forms are listed
     * @param array    $aliases     [integration => ['match' => string, 'values' => [alias => formId]]]
     * @param string[] $needles     When given, only the contents holding one of them are read
     *
     * @return array [integration:formId => [['postId' => int, 'url' => string]]]
     */
    public function find(array $definitions, array $aliases, array $needles = [])
    {
        if (!$this->hasEmbeds($definitions)) {
            return [];
        }

        $cacheKey = self::CACHE_PREFIX . md5(wp_json_encode([WP_UMBRELLA_VERSION, (int) get_option(FormEmbedsVersion::OPTION, 0), home_url(), $definitions, $aliases, $needles]));
        $cached = get_transient($cacheKey);

        if (is_array($cached)) {
            return $cached;
        }

        $embeds = $this->search($definitions, $aliases, $needles);
        set_transient($cacheKey, $embeds, self::CACHE_TTL);

        return $embeds;
    }

    protected function hasEmbeds(array $definitions)
    {
        foreach ($definitions as $definition) {
            if (!empty($definition['embeds']) && array_filter($definition['embeds']) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * The same as find(), read live from the database.
     */
    public function search(array $definitions, array $aliases, array $needles = [])
    {
        $needles = array_map([$this, 'contains'], $needles);
        $embeds = [];

        foreach ($this->getSources() as $name => $source) {
            $routed = $this->routeDefinitions($definitions, $name);
            list($markers, $patterns) = $this->getPatterns($routed);

            if (!empty($patterns)) {
                $this->collectEmbeds($embeds, $source, $this->likeCondition($source['value'], [$markers, $patterns, $needles]), $routed, $aliases);
            }
        }

        $this->collectOxygenElements($embeds, $definitions, $aliases, $needles);

        return array_map('array_values', $embeds);
    }

    /**
     * Where a published post can hold an embed: its content, and any of its
     * post meta, whatever the key (Elementor data, custom fields, page builder
     * layouts). Both are searched by the same query.
     *
     * @return array [name => ['table' => string, 'join' => string, 'id' => string, 'value' => string]]
     */
    protected function getSources()
    {
        global $wpdb;

        return [
            'postContent' => ['table' => "{$wpdb->posts} p", 'join' => '', 'id' => 'p.ID', 'value' => 'p.post_content'],
            'postMeta' => ['table' => "{$wpdb->postmeta} pm", 'join' => " INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id", 'id' => 'pm.meta_id', 'value' => 'pm.meta_value'],
        ];
    }

    /**
     * @param string $content     A post content or a post meta value
     * @param array  $definitions
     * @param array  $aliases     [integration => ['match' => string, 'values' => [alias => formId]]]
     *
     * @return string[] The integration:formId keys found, each once
     */
    public function extractReferences($content, array $definitions, array $aliases)
    {
        $text = null;
        $blocks = null;
        $elements = null;
        $keys = [];

        foreach ($definitions as $definition) {
            if (empty($definition['embeds'])) {
                continue;
            }

            $embeds = $definition['embeds'];
            $references = [];

            if (!empty($embeds['shortcodes'])) {
                $text = $text === null ? $this->normalizeShortcodes($content) : $text;
                $references = $this->readShortcodes($text, $embeds['shortcodes']);
            }

            if (!empty($embeds['blocks'])) {
                $blocks = $blocks === null ? $this->flattenBlocks(parse_blocks($content)) : $blocks;
                $references = array_merge($references, $this->readBlocks($blocks, $embeds['blocks']));
            }

            if (!empty($embeds['elementorWidgets'])) {
                $elements = $elements === null ? $this->decodeElements($content) : $elements;
                $references = array_merge($references, $this->readElementorWidgets($elements, $embeds['elementorWidgets']));
            }

            if (!empty($embeds['oxygenElements'])) {
                $references = array_merge($references, $this->readOxygenElements($content, $embeds['oxygenElements']));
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
     * @param array $embeds    [integration:formId => [postId => ['postId' => int, 'url' => string]]]
     * @param array $source    One of getSources()
     * @param array $condition ['sql' => string, 'args' => array] The prefilter on the source value
     */
    protected function collectEmbeds(array &$embeds, array $source, array $condition, array $definitions, array $aliases)
    {
        global $wpdb;

        $postIds = [];
        $sizes = [];
        $types = $this->getPageTypes();

        if ($types === []) {
            return;
        }

        $candidates = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT {$source['id']} AS id, p.ID AS postId, LENGTH({$source['value']}) AS size FROM {$source['table']}{$source['join']} WHERE p.post_status = 'publish' AND p.post_type IN (" . implode(',', array_fill(0, count($types), '%s')) . ") AND LENGTH({$source['value']}) <= %d AND {$condition['sql']} LIMIT %d",
            array_merge($types, [self::MAX_EMBED_CONTENT_BYTES], $condition['args'], [self::MAX_EMBED_ROWS])
        ), ARRAY_A);

        foreach ($candidates as $row) {
            $postIds[(int) $row['id']] = (int) $row['postId'];
            $sizes[(int) $row['id']] = isset($row['size']) ? (int) $row['size'] : 0;
        }

        foreach ($this->batch($sizes) as $ids) {
            $rows = (array) $wpdb->get_results("SELECT {$source['id']} AS id, {$source['value']} AS content FROM {$source['table']} WHERE {$source['id']} IN (" . implode(',', $ids) . ')', ARRAY_A);

            foreach ($rows as $row) {
                $id = (int) $row['id'];

                if (isset($postIds[$id])) {
                    $this->addEmbeds($embeds, $postIds[$id], (string) $row['content'], $definitions, $aliases);
                }
            }
        }
    }

    /**
     * Viewable post types, without Oxygen templates: a template is shown inside
     * other pages, its own URL is never the page holding a form.
     */
    protected function getPageTypes()
    {
        return array_values(array_filter(get_post_types(), function ($type) {
            return $this->isPageType($type);
        }));
    }

    protected function isPageType($type)
    {
        return $type !== self::OXYGEN_TEMPLATE && is_post_type_viewable($type);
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
            $this->addEmbed($embeds, $key, $postId);
        }
    }

    protected function addEmbed(array &$embeds, $key, $postId)
    {
        if (isset($embeds[$key][$postId]) || (isset($embeds[$key]) && count($embeds[$key]) >= self::MAX_PAGES_PER_FORM)) {
            return;
        }

        $embeds[$key][$postId] = [
            'postId' => $postId,
            'url' => get_permalink($postId),
        ];
    }

    /**
     * Oxygen Builder keeps a page in the `_ct_builder_shortcodes` meta of any
     * post type. An element found in a reusable part (a `ct_template`, or any
     * post that is not a viewable page) is reported on the published pages whose
     * `ct_reusable` shortcode points to that part.
     *
     * @param array $embeds [integration:formId => [postId => ['postId' => int, 'url' => string]]]
     */
    protected function collectOxygenElements(array &$embeds, array $definitions, array $aliases, array $needles)
    {
        $patterns = [];

        foreach ($definitions as $definition) {
            if (!empty($definition['embeds']['oxygenElements'])) {
                foreach ($definition['embeds']['oxygenElements'] as $embed) {
                    $patterns[] = $this->contains('[' . $embed['element']);
                }
            }
        }

        if ($patterns === []) {
            return;
        }

        $parts = [];
        $rows = $this->readOxygenLayouts($this->likeCondition('layout.meta_value', [array_values(array_unique($patterns)), $needles]));

        foreach ($rows as $row) {
            if ($this->isPageType($row['postType'])) {
                $this->addEmbeds($embeds, $row['postId'], $row['content'], $definitions, $aliases);
                continue;
            }

            $keys = $this->extractReferences($row['content'], $definitions, $aliases);

            if ($keys !== []) {
                $parts[$row['postId']] = $keys;
            }
        }

        $types = $this->getPageTypes();

        if ($parts === [] || $types === []) {
            return;
        }

        $references = [];

        foreach (array_keys($parts) as $partId) {
            foreach ([$partId, '"' . $partId . '"'] as $value) {
                $references[] = $this->contains('"view_id":' . $value);
                $references[] = $this->contains('\\"view_id\\":' . str_replace('"', '\\"', $value));
            }
        }

        $condition = $this->likeCondition('layout.meta_value', [[$this->contains('[' . self::OXYGEN_REUSABLE)], $references]);
        $condition['sql'] = 'p.post_type IN (' . implode(',', array_fill(0, count($types), '%s')) . ') AND ' . $condition['sql'];
        $condition['args'] = array_merge($types, $condition['args']);

        foreach ($this->readOxygenLayouts($condition) as $row) {
            foreach ($this->readOxygenOptions($row['content'], self::OXYGEN_REUSABLE) as $options) {
                $viewId = isset($options['view_id']) ? $options['view_id'] : null;
                $partId = is_int($viewId) || (is_string($viewId) && ctype_digit($viewId)) ? (int) $viewId : null;

                foreach (isset($parts[$partId]) ? $parts[$partId] : [] as $key) {
                    $this->addEmbed($embeds, $key, $row['postId']);
                }
            }
        }
    }

    /**
     * The `_ct_builder_shortcodes` of the published posts matching the condition,
     * read by batches as collectEmbeds() does.
     *
     * @param array $condition ['sql' => string, 'args' => array] On p and layout
     *
     * @return \Generator ['postId' => int, 'postType' => string, 'content' => string]
     */
    protected function readOxygenLayouts(array $condition)
    {
        global $wpdb;

        $posts = [];
        $sizes = [];
        $candidates = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT layout.meta_id AS id, p.ID AS postId, p.post_type AS postType, LENGTH(layout.meta_value) AS size FROM {$wpdb->postmeta} layout INNER JOIN {$wpdb->posts} p ON p.ID = layout.post_id WHERE p.post_status = 'publish' AND layout.meta_key = %s AND LENGTH(layout.meta_value) <= %d AND {$condition['sql']} LIMIT %d",
            array_merge([self::OXYGEN_META_KEY, self::MAX_EMBED_CONTENT_BYTES], $condition['args'], [self::MAX_EMBED_ROWS])
        ), ARRAY_A);

        foreach ($candidates as $row) {
            $posts[(int) $row['id']] = ['postId' => (int) $row['postId'], 'postType' => (string) $row['postType']];
            $sizes[(int) $row['id']] = isset($row['size']) ? (int) $row['size'] : 0;
        }

        foreach ($this->batch($sizes) as $ids) {
            $rows = (array) $wpdb->get_results("SELECT meta_id AS id, meta_value AS content FROM {$wpdb->postmeta} WHERE meta_id IN (" . implode(',', $ids) . ')', ARRAY_A);

            foreach ($rows as $row) {
                if (isset($posts[(int) $row['id']])) {
                    yield $posts[(int) $row['id']] + ['content' => (string) $row['content']];
                }
            }
        }
    }

    /**
     * Keeps, in each embed list, the embeds searched in this source: those whose
     * `in` (schema 3) lists it, or by default shortcodes in both sources, blocks
     * in the content and Elementor widgets in the meta.
     *
     * @param string $source postContent or postMeta
     */
    protected function routeDefinitions(array $definitions, $source)
    {
        $defaults = ['shortcodes' => ['postContent', 'postMeta'], 'blocks' => ['postContent'], 'elementorWidgets' => ['postMeta']];

        foreach ($definitions as $index => $definition) {
            if (empty($definition['embeds'])) {
                continue;
            }

            foreach ($defaults as $kind => $default) {
                $definitions[$index]['embeds'][$kind] = array_values(array_filter($definition['embeds'][$kind], function ($embed) use ($source, $default) {
                    return in_array($source, isset($embed['in']) ? $embed['in'] : $default, true);
                }));
            }
        }

        return $definitions;
    }

    /**
     * @return array [string[] $markers, string[] $patterns] LIKE patterns: one marker
     *               per kind of embed searched, one pattern per embed
     */
    protected function getPatterns(array $definitions)
    {
        global $wpdb;

        $widget = '"widgetType":"';
        $markers = ['shortcodes' => '[', 'blocks' => 'wp:', 'elementorWidgets' => $widget];
        $present = [];
        $patterns = [];

        foreach ($definitions as $definition) {
            if (empty($definition['embeds'])) {
                continue;
            }

            foreach ($definition['embeds']['shortcodes'] as $embed) {
                $present['shortcodes'] = true;

                foreach ($embed['names'] as $name) {
                    $patterns[] = $this->contains('[' . $name);
                }
            }

            foreach ($definition['embeds']['blocks'] as $embed) {
                $present['blocks'] = true;
                $patterns[] = $this->contains('wp:' . $embed['name']);
            }

            foreach ($definition['embeds']['elementorWidgets'] as $embed) {
                $present['elementorWidgets'] = true;

                if (!isset($embed['widgetTypeContains'])) {
                    $patterns[] = $this->contains($widget . $embed['widgetType'] . '"');
                    continue;
                }

                foreach ($embed['widgetTypeContains'] as $fragment) {
                    $patterns[] = '%' . $wpdb->esc_like($widget) . $this->contains($fragment);
                }
            }
        }

        return [array_values(array_map([$this, 'contains'], array_intersect_key($markers, $present))), array_values(array_unique($patterns))];
    }

    protected function contains($text)
    {
        global $wpdb;

        return '%' . $wpdb->esc_like($text) . '%';
    }

    /**
     * @param array $groups string[][] LIKE patterns: one of each group must match
     */
    protected function likeCondition($column, array $groups)
    {
        $sql = [];
        $args = [];

        foreach (array_filter($groups) as $patterns) {
            $sql[] = '(' . implode(' OR ', array_fill(0, count($patterns), $column . ' LIKE %s')) . ')';
            $args = array_merge($args, $patterns);
        }

        return ['sql' => implode(' AND ', $sql), 'args' => $args];
    }

    /**
     * Turns the quotes and spaces of a shortcode stored as HTML or JSON into plain ones.
     */
    protected function normalizeShortcodes($content)
    {
        return str_ireplace(['\u0022', '\u00a0', "\xC2\xA0", '&nbsp;'], ['"', ' ', ' ', ' '], preg_replace('/\\\\+(["\'\/])/', '$1', $content));
    }

    protected function readShortcodes($content, array $shortcodes)
    {
        $references = [];

        foreach ($shortcodes as $shortcode) {
            $names = implode('|', array_map(function ($name) {
                return preg_quote($name, '/');
            }, $shortcode['names']));

            preg_match_all('/\[(?:' . $names . ')\s([^\]]*?)\/?\]/', $content, $matches);

            foreach ($matches[1] as $text) {
                $attributes = shortcode_parse_atts($text);

                if (is_array($attributes) && isset($attributes[$shortcode['attribute']])) {
                    $references[] = $attributes[$shortcode['attribute']];
                }
            }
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

    protected function readOxygenElements($content, array $elements)
    {
        $references = [];

        foreach ($elements as $element) {
            foreach ($this->readOxygenOptions($content, $element['element']) as $options) {
                $value = isset($options['original'][$element['option']]) ? $options['original'][$element['option']] : null;

                if (is_string($value) || is_int($value)) {
                    $references[] = $value;
                }
            }
        }

        return $references;
    }

    /**
     * The decoded `ct_options` of each `[<name> ... ct_options='<json>']`,
     * written with plain or slash-escaped quotes.
     *
     * @return array[]
     */
    protected function readOxygenOptions($content, $name)
    {
        preg_match_all('/\[' . preg_quote($name, '/') . '\s[^\[\]]*?ct_options=\\\\*\'(\{.*?\})\\\\*\'\s*\/?\]/s', $content, $matches);

        $options = [];

        foreach ($matches[1] as $json) {
            $decoded = json_decode($json, true);
            $decoded = is_array($decoded) ? $decoded : json_decode(stripslashes($json), true);

            if (is_array($decoded)) {
                $options[] = $decoded;
            }
        }

        return $options;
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

    /**
     * @param string     $reference The id or alias a shortcode, block or widget names the form by
     * @param array|null $alias     ['match' => string, 'values' => [alias => formId]]
     *
     * @return int|string|null The form id, null when the reference names no form
     */
    public function mapReference($reference, $alias)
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
