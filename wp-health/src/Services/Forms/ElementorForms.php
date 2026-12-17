<?php
namespace WPUmbrella\Services\Forms;

use WPUmbrella\Actions\FormEmbedsVersion;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The form widgets of Elementor Pro, read from the `_elementor_data` of the posts:
 * listed for the inventory, found by their key `post_id:element_id` for the lookups.
 * Read-only and bounded: the posts, the bytes (the size of each value is checked in
 * SQL before it is fetched), the memory a decode may take, the depth, the elements,
 * the forms per post and the templates are all capped, and a value that does not
 * decode is skipped, never evaluated. One instance holds the byte budget and the
 * templates of one request.
 */
class ElementorForms
{
    const DATA_KEY = '_elementor_data';

    /** As the definition validators read it: the only widget type and title setting of the Elementor inventory. */
    const WIDGET_TYPE = 'form';

    const TITLE_SETTING = 'form_name';

    /** The instance of a global widget: its `templateID` names the template that holds the widget itself. */
    const GLOBAL_WIDGET_TYPE = 'global';

    /** Elementor's own post type for headers, footers, popups, loop items and global widgets: a template has no page. */
    const TEMPLATE_POST_TYPE = 'elementor_library';

    const ELEMENT_ID_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/D';

    /** The largest `_elementor_data` value read, in bytes, checked before it is fetched and decoded. */
    const MAX_DATA_BYTES = 2097152;

    /** The most one instance reads, in bytes of `_elementor_data`: the posts, their templates and the fingerprints. */
    const MAX_SCAN_BYTES = 33554432;

    const MAX_POSTS = 500;

    const MAX_FORMS_PER_POST = 20;

    /** The distinct global widget templates one instance reads. */
    const MAX_TEMPLATES = 50;

    /** json_decode() depth: an element is an object holding a list, so two levels per level of nesting. */
    const MAX_JSON_DEPTH = 64;

    const MAX_NESTING = 24;

    const MAX_NODES = 5000;

    /**
     * What json_decode() may take per byte of a value: a value is decoded only when that much
     * memory is left. A real Elementor page decodes to about 7 times its JSON size (measured
     * in the review of 2026-11-24); 15 is about twice that, for pages denser in small elements.
     * At 60, the worst case of a crafted value of empty objects (a 2 MB value reaches ~110 MB),
     * a 128 MB limit skipped every page over ~1.3 MB, real forms with it. Such a crafted value
     * needs a user who can edit the post, and costs this one request.
     */
    const DECODE_MEMORY_FACTOR = 15;

    /** What Elementor shows, and does not save, for a form without a name. */
    const DEFAULT_TITLE = 'New Form';

    const CACHE_PREFIX = 'wp_umbrella_elementor_forms_';

    protected $bytes = 0;

    protected $complete = true;

    /** @var array [templateId => array|false|null] as readTemplate() returns it */
    protected $templates = [];

    /** @var array|null [templateId => true] the templates of the last scan that hold a form, null outside a scan */
    protected $formTemplates = null;

    /**
     * The widgets of the published posts, keyed `post_id:element_id`. A global widget is
     * listed under its own key in the post that uses it, with the settings of its template.
     *
     * @return array|null [['id', 'title', 'alias', 'pages', 'notifications']], null when the posts cannot be listed
     */
    public function scan(array $inventory)
    {
        $this->complete = true;
        $this->formTemplates = null;

        if (!$this->isWidgetType($inventory)) {
            return null;
        }

        $cacheKey = self::CACHE_PREFIX . md5(wp_json_encode([WP_UMBRELLA_VERSION, (int) get_option(FormEmbedsVersion::OPTION, 0), home_url(), $inventory]));
        $cached = get_transient($cacheKey);

        if (is_array($cached) && isset($cached['rows'], $cached['complete'], $cached['bytes']) && is_array($cached['rows'])) {
            $this->complete = (bool) $cached['complete'];
            $this->bytes += (int) $cached['bytes'];

            return $cached['rows'];
        }

        $bytes = $this->bytes;
        $rows = $this->scanPosts($inventory);

        if ($rows !== null) {
            set_transient($cacheKey, ['rows' => $rows, 'complete' => $this->complete, 'bytes' => $this->bytes - $bytes], FormEmbeds::CACHE_TTL);
        }

        return $rows;
    }

    /**
     * The scan itself, behind the cache of scan(): its result, whether it is complete
     * and the bytes it read are kept under the content version of FormEmbedsVersion,
     * which moves when `_elementor_data` is written or a post it may read changes status.
     *
     * @return array|null
     */
    protected function scanPosts(array $inventory)
    {
        global $wpdb;

        $templateIds = $this->listFormTemplates();

        if ($templateIds === null) {
            return null;
        }

        $this->formTemplates = array_fill_keys($templateIds, true);
        $likes = ['%' . $wpdb->esc_like('"widgetType":"' . self::WIDGET_TYPE . '"') . '%'];

        // The posts that place one of those templates, matched on the whole value: `"templateID":5`
        // alone would also take the posts of template 50 or 512.
        foreach ($templateIds as $templateId) {
            foreach (['"templateID":' . $templateId . ',', '"templateID":' . $templateId . '}', '"templateID":"' . $templateId . '"'] as $needle) {
                $likes[] = '%' . $wpdb->esc_like($needle) . '%';
            }
        }

        $posts = $wpdb->get_results($wpdb->prepare(
            "SELECT p.ID AS postId, p.post_type AS postType, LENGTH(pm.meta_value) AS size FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_status = %s AND p.post_type <> %s WHERE pm.meta_key = %s AND (" . implode(' OR ', array_fill(0, count($likes), 'pm.meta_value LIKE %s')) . ') ORDER BY p.ID ASC LIMIT %d',
            array_merge(['publish', 'revision', self::DATA_KEY], $likes, [self::MAX_POSTS])
        ), ARRAY_A);

        if (!is_array($posts) || !empty($wpdb->last_error)) {
            return null;
        }

        if (count($posts) >= self::MAX_POSTS) {
            $this->complete = false;
        }

        $rows = [];

        foreach ($posts as $post) {
            $postId = isset($post['postId']) ? (int) $post['postId'] : 0;
            $size = isset($post['size']) ? (int) $post['size'] : 0;

            if ($postId < 1 || $size < 1) {
                continue;
            }

            if ($size > self::MAX_DATA_BYTES) {
                $this->complete = false;
                continue;
            }

            if ($this->bytes + $size > self::MAX_SCAN_BYTES) {
                $this->complete = false;
                break;
            }

            $this->bytes += $size;
            $widgets = $this->readForms($postId);

            if ($widgets === null) {
                $this->complete = false;
                continue;
            }

            $pages = $this->getPages($postId, isset($post['postType']) ? (string) $post['postType'] : '');

            foreach ($widgets as $widget) {
                if (count($rows) >= FormsInventory::MAX_FORMS) {
                    $this->complete = false;
                    break 2;
                }

                $rows[] = [
                    'id' => $postId . ':' . $widget['id'],
                    'title' => $this->getTitle($widget['settings']),
                    'alias' => '',
                    'pages' => $pages,
                    'notifications' => isset($inventory['notifications']) ? $this->countActions($widget['settings'], $inventory['notifications']) : null,
                ];
            }
        }

        return $rows;
    }

    /**
     * The global widget templates that may hold a form, found before the posts: a global
     * widget is any saved widget (a heading, a button), and listing every post that places
     * one would let those fill the post cap ahead of the forms. Prefiltered on the form
     * widget type; readTemplate() still checks that the form is the first element. At most
     * MAX_TEMPLATES, by id, past which the scan is partial.
     *
     * @return int[]|null null when the templates cannot be listed
     */
    protected function listFormTemplates()
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT p.ID AS templateId FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = %s WHERE pm.meta_key = %s AND pm.meta_value LIKE %s ORDER BY p.ID ASC LIMIT %d",
            self::TEMPLATE_POST_TYPE,
            self::DATA_KEY,
            '%' . $wpdb->esc_like('"widgetType":"' . self::WIDGET_TYPE . '"') . '%',
            self::MAX_TEMPLATES + 1
        ), ARRAY_A);

        if (!is_array($rows) || !empty($wpdb->last_error)) {
            return null;
        }

        if (count($rows) > self::MAX_TEMPLATES) {
            $this->complete = false;
            $rows = array_slice($rows, 0, self::MAX_TEMPLATES);
        }

        $ids = [];

        foreach ($rows as $row) {
            $id = isset($row['templateId']) ? (int) $row['templateId'] : 0;

            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Whether the last scan read every post it listed, whole: a bound reached, a read
     * or a decode that failed make it partial, and a partial list must not be taken
     * for the forms of the site (FormMailStats::prune).
     */
    public function isComplete()
    {
        return $this->complete;
    }

    /**
     * @return int The bytes of `_elementor_data` this instance has read
     */
    public function getBytesRead()
    {
        return $this->bytes;
    }

    /**
     * @return array|null ['alias' => string, 'pages' => array], null when the form is not in a published post
     */
    public function findForm(array $inventory, $formId)
    {
        $found = $this->findWidget($inventory, $formId);

        if ($found === null) {
            return null;
        }

        return ['alias' => '', 'pages' => $this->getPages((int) $formId, $found['postType'])];
    }

    /**
     * @return int|null The email actions of the form, null when it is not found or they are not a list
     */
    public function countNotifications(array $inventory, array $read, $formId)
    {
        $found = $this->findWidget($inventory, $formId);

        return $found === null ? null : $this->countActions($found['widget']['settings'], $read);
    }

    /**
     * The widget behind a key, only in a published post that is not a revision: a key
     * found here is a form the test path may mint a token for. A global widget is
     * found when its template is.
     *
     * @return array|null ['widget' => ['id' => string, 'settings' => array], 'postType' => string]
     */
    public function findWidget(array $inventory, $formId)
    {
        global $wpdb;

        if (!$this->isWidgetType($inventory) || !is_string($formId) || !preg_match(FormsInventory::ELEMENTOR_KEY_PATTERN, $formId)) {
            return null;
        }

        list($postId, $elementId) = explode(':', $formId, 2);
        $post = $wpdb->get_row($wpdb->prepare(
            "SELECT p.post_type AS postType, p.post_status AS status FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID WHERE p.ID = %d AND p.post_status = %s AND p.post_type <> %s AND pm.meta_key = %s LIMIT 1",
            (int) $postId,
            'publish',
            'revision',
            self::DATA_KEY
        ), ARRAY_A);

        if (!is_array($post) || !isset($post['status'], $post['postType']) || $post['status'] !== 'publish' || $post['postType'] === 'revision') {
            return null;
        }

        $elements = $this->readElements((int) $postId);

        if ($elements === null) {
            return null;
        }

        $state = ['nodes' => 0, 'found' => [], 'truncated' => false];
        $this->collect($elements, 1, $state);

        foreach ($state['found'] as $widget) {
            if ($widget['id'] !== $elementId) {
                continue;
            }

            $settings = isset($widget['templateId']) ? $this->readTemplate($widget['templateId']) : $widget['settings'];

            return is_array($settings) ? ['widget' => ['id' => $widget['id'], 'settings' => $settings], 'postType' => (string) $post['postType']] : null;
        }

        return null;
    }

    /**
     * @param int[] $postIds
     *
     * @return array|null [postId => true] the posts that exist and are not published, null when they cannot be read
     */
    public function findUnpublished(array $postIds)
    {
        global $wpdb;

        if (empty($postIds)) {
            return [];
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT ID AS postId FROM {$wpdb->posts} WHERE ID IN (" . implode(', ', array_fill(0, count($postIds), '%d')) . ') AND post_status <> %s',
            array_merge(array_map('intval', $postIds), ['publish'])
        ), ARRAY_A);

        if (!is_array($rows) || !empty($wpdb->last_error)) {
            return null;
        }

        $unpublished = [];

        foreach ($rows as $row) {
            if (isset($row['postId'])) {
                $unpublished[(int) $row['postId']] = true;
            }
        }

        return $unpublished;
    }

    /**
     * Stored definitions are not validated again on each read (`FormDefinitionStore::fromStored`
     * only decodes them), so the closed list of the validator is enforced here too: the source
     * reads `postmeta`, and any setting other than `form_name` could be an integration credential.
     */
    public function isWidgetType(array $inventory)
    {
        return isset($inventory['widgetType'], $inventory['title'])
            && $inventory['widgetType'] === self::WIDGET_TYPE
            && $inventory['title'] === self::TITLE_SETTING;
    }

    /**
     * The actions of the widget the definition counts. Elementor's editor does not
     * save a setting equal to its default, so an absent setting reads as `whenAbsent`.
     *
     * @return int|null null when the setting is not a list
     */
    public function countActions(array $settings, array $read)
    {
        if (array_key_exists($read['setting'], $settings)) {
            $actions = $settings[$read['setting']];
        } else {
            $actions = isset($read['whenAbsent']) ? $read['whenAbsent'] : [];
        }

        if (!is_array($actions)) {
            return null;
        }

        $names = array_filter($actions, 'is_string');

        return count(array_unique(array_intersect($names, $read['actions'])));
    }

    /**
     * The forms of one post in document order, a global widget with the settings of its
     * template. A global widget whose template the scan did not list as holding a form is
     * not one, and its template is not read. A post read in part (a bound of the tree, a
     * template that cannot be read) makes the scan partial.
     *
     * @return array|null [['id' => string, 'settings' => array]], null when the post cannot be read
     */
    protected function readForms($postId)
    {
        $elements = $this->readElements($postId, false);

        if ($elements === null) {
            return null;
        }

        $state = ['nodes' => 0, 'found' => [], 'truncated' => false];
        $this->collect($elements, 1, $state);
        $forms = [];

        foreach ($state['found'] as $widget) {
            if (!isset($widget['templateId'])) {
                $forms[] = $widget;
                continue;
            }

            if ($this->formTemplates !== null && !isset($this->formTemplates[$widget['templateId']])) {
                continue;
            }

            $settings = $this->readTemplate($widget['templateId']);

            if ($settings === null) {
                $state['truncated'] = true;
            } elseif ($settings !== false) {
                $forms[] = ['id' => $widget['id'], 'settings' => $settings];
            }
        }

        if ($state['truncated']) {
            $this->complete = false;
        }

        return $forms;
    }

    /**
     * @param bool $count Whether the bytes read are added to the budget: the scan adds the size it listed before the read
     *
     * @return array|null The decoded elements of one post, null when the value cannot be read or decoded within the bounds
     */
    protected function readElements($postId, $count = true)
    {
        global $wpdb;

        $value = $wpdb->get_var($wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s AND LENGTH(meta_value) <= %d LIMIT 1",
            (int) $postId,
            self::DATA_KEY,
            self::MAX_DATA_BYTES
        ));

        if (!is_string($value) || $value === '' || strlen($value) > self::MAX_DATA_BYTES) {
            return null;
        }

        if ($count) {
            $this->bytes += strlen($value);
        }

        return $this->decode($value);
    }

    /**
     * The form of a global widget is the first element of its template, as Elementor Pro
     * reads it (`$template->get_elements_data()[0]` in the forms AJAX handler). The value
     * is only fetched when it fits the size cap and what is left of the byte budget.
     *
     * @return array|false|null The settings of the form, false when the template holds no form, null when it cannot be read within the bounds
     */
    protected function readTemplate($templateId)
    {
        global $wpdb;

        if (array_key_exists($templateId, $this->templates)) {
            return $this->templates[$templateId];
        }

        if (count($this->templates) >= self::MAX_TEMPLATES) {
            return null;
        }

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT LENGTH(pm.meta_value) AS templateSize, IF(LENGTH(pm.meta_value) <= %d, pm.meta_value, NULL) AS templateData FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = %s WHERE pm.post_id = %d AND pm.meta_key = %s LIMIT 1",
            max(0, min(self::MAX_DATA_BYTES, self::MAX_SCAN_BYTES - $this->bytes)),
            self::TEMPLATE_POST_TYPE,
            (int) $templateId,
            self::DATA_KEY
        ), ARRAY_A);

        if (!empty($wpdb->last_error)) {
            return $this->templates[$templateId] = null;
        }

        if (!is_array($row) || empty($row['templateSize'])) {
            return $this->templates[$templateId] = false;
        }

        $value = isset($row['templateData']) ? $row['templateData'] : null;

        if (!is_string($value) || $value === '' || strlen($value) > self::MAX_DATA_BYTES) {
            return $this->templates[$templateId] = null;
        }

        $this->bytes += strlen($value);
        $elements = $this->decode($value);

        if ($elements === null) {
            return $this->templates[$templateId] = null;
        }

        $first = isset($elements[0]) && is_array($elements[0]) ? $elements[0] : [];
        $isForm = isset($first['widgetType']) && $first['widgetType'] === self::WIDGET_TYPE;

        return $this->templates[$templateId] = $isForm ? (isset($first['settings']) && is_array($first['settings']) ? $first['settings'] : []) : false;
    }

    /**
     * @return array|null null when the value is not a JSON list, too deep, or when the memory left could not hold its decoding
     */
    protected function decode($value)
    {
        if (!$this->hasDecodeHeadroom(strlen($value))) {
            return null;
        }

        $elements = json_decode($value, true, self::MAX_JSON_DEPTH);

        return is_array($elements) ? $elements : null;
    }

    /**
     * A fatal "memory exhausted" cannot be caught and would end the whole request,
     * the other integrations' forms with it: a value is skipped instead.
     */
    protected function hasDecodeHeadroom($bytes)
    {
        $limit = $this->getMemoryLimit();

        return $limit < 0 || $bytes * self::DECODE_MEMORY_FACTOR <= $limit - $this->getMemoryUsage();
    }

    protected function getMemoryUsage()
    {
        return memory_get_usage();
    }

    /**
     * @return int The memory_limit in bytes, -1 when unlimited
     */
    protected function getMemoryLimit()
    {
        $value = strtolower(trim((string) ini_get('memory_limit')));

        if ($value === '' || (int) $value < 0) {
            return -1;
        }

        $units = ['k' => 1024, 'm' => 1048576, 'g' => 1073741824];
        $unit = substr($value, -1);

        return (int) $value * (isset($units[$unit]) ? $units[$unit] : 1);
    }

    /**
     * The form widgets and the global widget instances of a tree, in document order. A
     * bound reached with elements left unread marks the tree as truncated.
     */
    protected function collect(array $elements, $depth, array &$state)
    {
        foreach ($elements as $element) {
            if (!is_array($element)) {
                continue;
            }

            $state['nodes']++;

            if ($state['nodes'] > self::MAX_NODES) {
                $state['truncated'] = true;

                return;
            }

            $widget = $this->toWidget($element);

            if ($widget !== null) {
                if (count($state['found']) >= self::MAX_FORMS_PER_POST) {
                    $state['truncated'] = true;

                    return;
                }

                $state['found'][] = $widget;
            }

            if (empty($element['elements']) || !is_array($element['elements'])) {
                continue;
            }

            if ($depth >= self::MAX_NESTING) {
                $state['truncated'] = true;
                continue;
            }

            $this->collect($element['elements'], $depth + 1, $state);
        }
    }

    /**
     * @return array|null ['id' => string, 'settings' => array] for a form widget, ['id' => string, 'templateId' => int] for a global widget
     */
    protected function toWidget(array $element)
    {
        if (!isset($element['widgetType'], $element['id']) || !is_string($element['id']) || !preg_match(self::ELEMENT_ID_PATTERN, $element['id'])) {
            return null;
        }

        if ($element['widgetType'] === self::WIDGET_TYPE) {
            return [
                'id' => $element['id'],
                'settings' => isset($element['settings']) && is_array($element['settings']) ? $element['settings'] : [],
            ];
        }

        $templateId = isset($element['templateID']) ? $element['templateID'] : null;

        if ($element['widgetType'] !== self::GLOBAL_WIDGET_TYPE || !(is_int($templateId) || is_string($templateId)) || !preg_match('/^\d{1,10}$/D', (string) $templateId) || (int) $templateId < 1) {
            return null;
        }

        return ['id' => $element['id'], 'templateId' => (int) $templateId];
    }

    /**
     * A template (header, footer, popup, loop item, global widget) is a public post
     * type but is not a page: no page is claimed for its forms.
     */
    protected function getPages($postId, $postType)
    {
        if ($postType === self::TEMPLATE_POST_TYPE || !is_post_type_viewable($postType)) {
            return [];
        }

        return [['postId' => (int) $postId, 'url' => get_permalink($postId)]];
    }

    protected function getTitle(array $settings)
    {
        $title = isset($settings[self::TITLE_SETTING]) && is_string($settings[self::TITLE_SETTING]) ? trim($settings[self::TITLE_SETTING]) : '';

        return mb_substr($title === '' ? self::DEFAULT_TITLE : $title, 0, FormsInventory::MAX_TITLE_LENGTH);
    }
}
