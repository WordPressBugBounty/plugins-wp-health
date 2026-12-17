<?php
namespace WPUmbrella\Services\Forms;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Whether a form still exists and which pages embed it, from the `inventory`
 * and `embeds` of its definition. The forms of a plugin turned off are
 * reported as gone, their pages still found, from its bundled definition
 * when the stored ones no longer have it.
 */
class FormLookup
{
    public function isSupported($integration)
    {
        return $this->findDefinition($integration) !== null;
    }

    /**
     * @return array|null ['formExists' => bool, 'pages' => [['postId' => int, 'url' => string]]]
     */
    public function find($integration, $formId)
    {
        $store = wp_umbrella_get_service('FormDefinitionStore');
        $definition = $this->findDefinition($integration);

        if ($definition === null) {
            return null;
        }

        if ($definition['inventory']['source'] === 'elementor') {
            return $this->findElementor($definition, (string) $formId);
        }

        if (!preg_match('/^\d+$/D', (string) $formId)) {
            return ['formExists' => false, 'pages' => []];
        }

        $formId = (int) $formId;
        $form = wp_umbrella_get_service('FormsInventory')->findForm($definition['inventory'], $formId);
        $alias = $form !== null && $form['alias'] !== '' && isset($definition['inventory']['alias']) ? $form['alias'] : '';
        $aliases = [];
        $needles = [(string) $formId];

        if ($alias !== '') {
            $match = $definition['inventory']['alias']['match'];
            $aliases[$integration] = ['match' => $match, 'values' => [$alias => $formId]];
            $needles[] = $match === FormEmbeds::ALIAS_PREFIX ? substr($alias, 0, FormEmbeds::MIN_PREFIX_LENGTH) : $alias;
        }

        $embeds = wp_umbrella_get_service('FormEmbeds')->search([$definition], $aliases, $needles);
        $key = $integration . ':' . $formId;
        $pages = isset($embeds[$key]) ? $embeds[$key] : wp_umbrella_get_service('FormSubmissionPage')->pages(wp_umbrella_get_service('FormMailStats')->get($integration, $formId));

        if ($pages === []) {
            $rendered = wp_umbrella_get_service('FormRenderPage')->pages($aliases);
            $pages = isset($rendered[$key]) ? $rendered[$key] : [];
        }

        return [
            'formExists' => $form !== null && $store->isActive($definition),
            'pages' => $pages,
        ];
    }

    /**
     * The key `post_id:element_id` stays a string, and the page is the post that holds
     * the widget: the inventory has already read it, no embed search follows.
     */
    protected function findElementor(array $definition, $formId)
    {
        $form = wp_umbrella_get_service('FormsInventory')->findForm($definition['inventory'], $formId);

        return [
            'formExists' => $form !== null && wp_umbrella_get_service('FormDefinitionStore')->isActive($definition),
            'pages' => $form !== null && isset($form['pages']) ? $form['pages'] : [],
        ];
    }

    /**
     * @return bool Whether the form exists, whatever its status, and its plugin is active
     */
    public function exists($integration, $formId)
    {
        $definition = $this->findDefinition($integration);

        if ($definition === null || !wp_umbrella_get_service('FormDefinitionStore')->isActive($definition)) {
            return false;
        }

        $id = $definition['inventory']['source'] === 'elementor' ? (string) $formId : (int) $formId;

        return wp_umbrella_get_service('FormsInventory')->findForm($definition['inventory'], $id) !== null;
    }

    /**
     * Whether an email can be attributed to the form: from the inventory when
     * the definition has one, otherwise from the post the form is saved in.
     * The forms of Divi are looked for in the post of the request path and in
     * the Theme Builder layouts applied to it. An Elementor form the
     * inventory does not find (an older definition without one, a bound, an
     * unpublished post) is still counted when its element id is in the post:
     * a looser check than the test path, which only ever serves the counters.
     *
     * @param int|string $formId As FormSubmissionResolver reads it
     *
     * @return bool
     */
    public function hasForm($integration, $formId)
    {
        if ($integration === 'elementor-pro') {
            return $this->hasElementorForm((string) $formId);
        }

        if ($this->findDefinition($integration) !== null) {
            return $this->exists($integration, $formId);
        }

        if ($integration === 'divi') {
            return $this->hasDiviForm((string) $formId);
        }

        $parts = explode(':', (string) $formId, 2);
        $post = (int) $parts[0] > 0 ? get_post((int) $parts[0]) : null;

        if (!is_object($post)) {
            return false;
        }

        if ($integration === 'kadence-advanced-form') {
            return $post->post_type === 'kadence_form';
        }

        if (!isset($parts[1]) || $parts[1] === '') {
            return false;
        }

        if ($integration === 'kadence') {
            return strpos((string) $post->post_content, '"uniqueID":"' . $parts[1] . '"') !== false;
        }

        return false;
    }

    /**
     * @param string $formId `post_id:element_id`, as Elementor Pro posts it
     */
    protected function hasElementorForm($formId)
    {
        if ($this->exists('elementor-pro', $formId)) {
            return true;
        }

        $parts = explode(':', $formId, 2);
        $post = (int) $parts[0] > 0 ? get_post((int) $parts[0]) : null;

        if (!is_object($post) || !isset($parts[1]) || $parts[1] === '') {
            return false;
        }

        return strpos((string) get_post_meta($post->ID, ElementorForms::DATA_KEY, true), '"id":"' . $parts[1] . '"') !== false;
    }

    /**
     * A Divi form is known when the page of the request, or a Theme Builder
     * layout applied to it, holds a contact form with this key. The key is
     * the index of the module among the contact forms rendered (Divi 4), the
     * `uniqueId` stored in the block of the module (Divi 5), or, for a Divi 5
     * module saved without one, an md5 of its position that only the
     * rendering knows: such a key is accepted when a module without a stored
     * `uniqueId` exists. Any other key is not a form.
     *
     * @param string $formId `<request path>#<key of the form on the page>`
     */
    protected function hasDiviForm($formId)
    {
        $separator = strrpos($formId, '#');
        $key = $separator === false ? '' : substr($formId, $separator + 1);

        if ($key === '' || !preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $key)) {
            return false;
        }

        $origin = preg_replace('#^(https?://[^/]+).*$#i', '$1', home_url());
        $postId = url_to_postid($origin . substr($formId, 0, $separator));
        $post = $postId > 0 ? get_post($postId) : null;

        if (!is_object($post)) {
            return false;
        }

        $contents = array_merge([(string) $post->post_content], $this->themeBuilderContents($postId));

        if (ctype_digit($key)) {
            $count = 0;

            foreach ($contents as $content) {
                $count += (int) preg_match_all('/\[et_pb_contact_form[\s\]]/', $content);
            }

            return $count > (int) $key;
        }

        foreach ($contents as $content) {
            if ($this->hasDiviBlock($content, $key)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return bool Whether a Divi 5 contact form block of the content has this `uniqueId`
     */
    protected function hasDiviBlock($content, $key)
    {
        if (!preg_match_all('/<!--\s*wp:divi\/contact-form\s+(\{.*?\})\s*\/?-->/s', $content, $matches)) {
            return false;
        }

        $generated = (bool) preg_match('/^[0-9a-f]{32}$/D', $key);

        foreach ($matches[1] as $json) {
            $attributes = json_decode($json, true);
            $uniqueId = is_array($attributes) && isset($attributes['module']['advanced']['uniqueId']['desktop']['value'])
                ? $attributes['module']['advanced']['uniqueId']['desktop']['value']
                : '';

            if ($uniqueId === $key || ($generated && $uniqueId === '')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return string[] The content of the header, body and footer layouts of the Theme Builder template applied to the post
     */
    protected function themeBuilderContents($postId)
    {
        if (!function_exists('et_theme_builder_get_template_layouts') || !class_exists('ET_Theme_Builder_Request')) {
            return [];
        }

        try {
            $layouts = et_theme_builder_get_template_layouts(\ET_Theme_Builder_Request::from_post($postId), false);
        } catch (\Throwable $exception) {
            return [];
        }

        $contents = [];

        foreach (['et_header_layout', 'et_body_layout', 'et_footer_layout'] as $type) {
            $layout = is_array($layouts) && isset($layouts[$type]) ? $layouts[$type] : null;

            if (!is_array($layout) || empty($layout['enabled']) || empty($layout['id'])) {
                continue;
            }

            $post = get_post((int) $layout['id']);

            if (is_object($post) && isset($post->post_content)) {
                $contents[] = (string) $post->post_content;
            }
        }

        return $contents;
    }

    /**
     * Elementor Pro is read through the definition selected for its installed version
     * only: the inventory of a newer bundled one may not match what this version saves.
     *
     * @return array|null The definition listing the forms of the integration
     */
    protected function findDefinition($integration)
    {
        $store = wp_umbrella_get_service('FormDefinitionStore');
        $definitions = $integration === 'elementor-pro' ? $store->getDefinitions() : array_merge($store->getDefinitions(), $store->getBundledDefinitions());

        foreach ($definitions as $definition) {
            if ($definition['integration'] === $integration && !empty($definition['inventory'])) {
                return $definition;
            }
        }

        return null;
    }
}
