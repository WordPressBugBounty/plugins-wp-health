<?php
namespace WPUmbrella\Services\Forms;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The published page a form shortcode or block was last rendered on, kept by
 * the reference the page used (an id, or an alias such as the hash of a
 * Contact Form 7 shortcode). It finds the page of a form shown by a theme
 * template, a custom field or a page builder module as soon as a visitor
 * opens it, where FormSubmissionPage waits for a submission.
 */
class FormRenderPage
{
    const OPTION = 'wp_umbrella_form_render_pages';

    /** A page seen longer ago than this is no longer claimed. */
    const MAX_AGE = FormSubmissionPage::MAX_AGE;

    /**
     * A form is written at most once per this delay, whatever the page: a form
     * shown on every page (a footer) would otherwise write on each view.
     */
    const REFRESH_AGE = DAY_IN_SECONDS;

    const MAX_KEYS = FormsInventory::MAX_FORMS;

    /**
     * @param string     $integration
     * @param string|int $reference   The attribute of the shortcode or block, as written
     * @param int        $postId      The published page being shown
     */
    public function record($integration, $reference, $postId)
    {
        $pages = $this->all();
        $key = $integration . ':' . $reference;
        $now = time();

        if (isset($pages[$key]) && $now - $pages[$key]['at'] < self::REFRESH_AGE) {
            return;
        }

        unset($pages[$key]);
        $pages[$key] = ['postId' => (int) $postId, 'at' => $now];

        $pages = array_filter($pages, function ($page) use ($now) {
            return $now - $page['at'] <= self::MAX_AGE;
        });

        if (count($pages) > self::MAX_KEYS) {
            $pages = array_slice($pages, -self::MAX_KEYS, null, true);
        }

        update_option(self::OPTION, $pages, false);
    }

    /**
     * The pages recorded for the forms of the integrations, while recent and
     * still published.
     *
     * @param array $aliases [integration => ['match' => string, 'values' => [alias => formId]]]
     *
     * @return array [integration:formId => [['postId' => int, 'url' => string]]]
     */
    public function pages(array $aliases)
    {
        $embeds = wp_umbrella_get_service('FormEmbeds');
        $now = time();
        $found = [];

        foreach ($this->all() as $key => $page) {
            $separator = strpos($key, ':');

            if ($separator === false || $now - $page['at'] > self::MAX_AGE || !$this->isPublished($page['postId'])) {
                continue;
            }

            $integration = substr($key, 0, $separator);
            $formId = $embeds->mapReference(substr($key, $separator + 1), isset($aliases[$integration]) ? $aliases[$integration] : null);

            if ($formId !== null && !isset($found[$integration . ':' . $formId])) {
                $found[$integration . ':' . $formId] = [['postId' => $page['postId'], 'url' => get_permalink($page['postId'])]];
            }
        }

        return $found;
    }

    protected function all()
    {
        $pages = get_option(self::OPTION, []);

        if (!is_array($pages)) {
            return [];
        }

        return array_filter($pages, function ($page) {
            return is_array($page) && isset($page['postId'], $page['at']) && is_int($page['postId']) && is_int($page['at']);
        });
    }

    protected function isPublished($postId)
    {
        $post = get_post($postId);

        return is_object($post)
            && isset($post->post_status, $post->post_type)
            && $post->post_status === 'publish'
            && is_post_type_viewable($post->post_type);
    }
}
