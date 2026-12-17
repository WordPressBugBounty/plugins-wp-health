<?php
namespace WPUmbrella\Actions;

use WPUmbrella\Core\Hooks\ExecuteHooks;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Version of the site content the cached form embeds and Elementor forms were
 * found in. It moves when a published viewable post (page, post, product...),
 * Oxygen or Elementor template is saved, deleted, published or unpublished,
 * when a builder meta that can hold an embed is written on any post type, and
 * when the URLs of the site change.
 * Orders, revisions, form entries, drafts and other content the search does
 * not read do not move it. It is written once, at the end of the request.
 */
class FormEmbedsVersion implements ExecuteHooks
{
    const OPTION = 'wp_umbrella_form_embeds_version';

    const OXYGEN_TEMPLATE = 'ct_template';

    const ELEMENTOR_TEMPLATE = 'elementor_library';

    const META_KEYS = [
        '_elementor_data',
        '_ct_builder_shortcodes',
        '_ct_builder_json',
        '_bricks_page_content_2',
        '_bricks_page_header_2',
        '_bricks_page_footer_2',
        '_fl_builder_data',
        'panels_data',
        '_themify_builder_settings_json',
        '_cornerstone_data',
        '_hash',
        'forminator_form_meta',
    ];

    protected $changed = false;

    public function hooks()
    {
        add_action('save_post', [$this, 'onPostChange'], 10, 2);
        add_action('deleted_post', [$this, 'onPostChange'], 10, 2);
        add_action('transition_post_status', [$this, 'onStatusChange'], 10, 3);

        foreach (['update_option_home', 'update_option_siteurl', 'update_option_permalink_structure'] as $hook) {
            add_action($hook, [$this, 'markChanged'], 10, 0);
        }

        foreach (['added_post_meta', 'updated_post_meta', 'deleted_post_meta'] as $hook) {
            add_action($hook, [$this, 'onMetaChange'], 10, 3);
        }
    }

    public function onPostChange($postId, $post = null)
    {
        if (!is_object($post) || ($post->post_status === 'publish' && $this->isSearched($post))) {
            $this->markChanged();
        }
    }

    public function onStatusChange($newStatus, $oldStatus, $post = null)
    {
        if (!is_object($post) || (in_array('publish', [$newStatus, $oldStatus], true) && $this->isSearched($post))) {
            $this->markChanged();
        }
    }

    protected function isSearched($post)
    {
        return in_array($post->post_type, [self::OXYGEN_TEMPLATE, self::ELEMENTOR_TEMPLATE], true) || is_post_type_viewable($post->post_type);
    }

    public function onMetaChange($metaId, $postId, $metaKey)
    {
        if (in_array($metaKey, self::META_KEYS, true)) {
            $this->markChanged();
        }
    }

    public function markChanged()
    {
        if ($this->changed) {
            return;
        }

        $this->changed = true;
        add_action('shutdown', [$this, 'save'], 10, 0);
    }

    public function save()
    {
        update_option(self::OPTION, (int) get_option(self::OPTION, 0) + 1, false);
    }
}
