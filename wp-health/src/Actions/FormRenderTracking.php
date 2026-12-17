<?php
namespace WPUmbrella\Actions;

use WPUmbrella\Core\Hooks\ExecuteHooksFrontend;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Notes the published page a form shortcode or block is rendered on, so a
 * form shown by a theme template, a custom field or a page builder module has
 * a page once a visitor opens it, before anyone submits it.
 *
 * A page with no form only pays an isset() per shortcode or block rendered;
 * a page with a form writes at most once a day per form (FormRenderPage).
 */
class FormRenderTracking implements ExecuteHooksFrontend
{
    /** @var array [name => [['integration' => string, 'attribute' => string]]] */
    protected $shortcodes = [];

    /** @var array [name => [['integration' => string, 'attribute' => string]]] */
    protected $blocks = [];

    /** @var array [integration:reference => true] The references noted in this request */
    protected $noted = [];

    public function hooks()
    {
        $embeds = wp_umbrella_get_service('FormDefinitionStore')->getRenderEmbeds();
        $this->shortcodes = $embeds['shortcodes'];
        $this->blocks = $embeds['blocks'];

        if (!empty($this->shortcodes)) {
            add_filter('do_shortcode_tag', [$this, 'onShortcode'], 10, 3);
        }

        if (!empty($this->blocks)) {
            add_filter('render_block', [$this, 'onBlock'], 10, 2);
        }
    }

    public function onShortcode($output, $tag = '', $attributes = [])
    {
        if (is_string($tag) && isset($this->shortcodes[$tag]) && is_array($attributes)) {
            $this->noteAll($this->shortcodes[$tag], $attributes);
        }

        return $output;
    }

    public function onBlock($content, $block = [])
    {
        if (is_array($block) && isset($block['blockName']) && is_string($block['blockName']) && isset($this->blocks[$block['blockName']]) && isset($block['attrs']) && is_array($block['attrs'])) {
            $this->noteAll($this->blocks[$block['blockName']], $block['attrs']);
        }

        return $content;
    }

    protected function noteAll(array $embeds, array $attributes)
    {
        foreach ($embeds as $embed) {
            $value = isset($attributes[$embed['attribute']]) ? $attributes[$embed['attribute']] : null;

            if ((is_string($value) && $value !== '') || is_int($value)) {
                $this->note($embed['integration'], (string) $value);
            }
        }
    }

    protected function note($integration, $reference)
    {
        $key = $integration . ':' . $reference;

        if (isset($this->noted[$key])) {
            return;
        }

        $this->noted[$key] = true;
        $postId = $this->currentPage();

        if ($postId !== null) {
            wp_umbrella_get_service('FormRenderPage')->record($integration, $reference, $postId);
        }
    }

    /**
     * @return int|null The published page this request shows, null outside a page view
     */
    protected function currentPage()
    {
        if (!did_action('template_redirect') || wp_doing_ajax() || wp_doing_cron() || (defined('REST_REQUEST') && REST_REQUEST) || is_feed() || is_preview() || !is_singular()) {
            return null;
        }

        $postId = (int) get_queried_object_id();
        $post = $postId > 0 ? get_post($postId) : null;

        if (!is_object($post) || !isset($post->post_status, $post->post_type) || $post->post_status !== 'publish' || !is_post_type_viewable($post->post_type)) {
            return null;
        }

        return $postId;
    }
}
