<?php
namespace WPUmbrella\Services\Forms;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The published page a form was submitted from: the referer of the request,
 * or the request itself for a form posted to its own page. It finds the page
 * of a form however the page shows it (theme template, widget, PHP call),
 * where the scan of the contents (FormEmbeds) sees only the post content and
 * the post meta.
 */
class FormSubmissionPage
{
    /** A page seen at a submission older than this is no longer claimed. */
    const MAX_AGE = 7776000;

    /**
     * @param array $server The $_SERVER of the submission
     *
     * @return array|null ['postId' => int, 'url' => string]
     */
    public function resolve(array $server)
    {
        $candidates = [];

        if (isset($server['HTTP_REFERER']) && is_string($server['HTTP_REFERER'])) {
            $candidates[] = $server['HTTP_REFERER'];
        }

        if (isset($server['REQUEST_URI']) && is_string($server['REQUEST_URI']) && strpos($server['REQUEST_URI'], '/') === 0) {
            $candidates[] = $this->origin() . $server['REQUEST_URI'];
        }

        foreach ($candidates as $url) {
            $page = $this->toPage($url);

            if ($page !== null) {
                return $page;
            }
        }

        return null;
    }

    /**
     * The page recorded at the last submission of a form, while it is recent
     * and its post still published: the page of a form no content embeds.
     *
     * @param array|null $mail The counters of the form (FormMailStats::get)
     *
     * @return array [] or [['postId' => int, 'url' => string]]
     */
    public function pages($mail)
    {
        $page = isset($mail['submissionPage']) ? $mail['submissionPage'] : null;

        if (!is_array($page) || !isset($page['postId'], $page['at']) || !is_int($page['postId']) || !is_string($page['at'])) {
            return [];
        }

        $at = strtotime($page['at']);

        if ($at === false || time() - $at > self::MAX_AGE || !$this->isPublished($page['postId'])) {
            return [];
        }

        return [['postId' => $page['postId'], 'url' => get_permalink($page['postId'])]];
    }

    protected function toPage($url)
    {
        $host = wp_parse_url($url, PHP_URL_HOST);
        $path = wp_parse_url($url, PHP_URL_PATH);
        $query = wp_parse_url($url, PHP_URL_QUERY);

        if (!is_string($host) || strcasecmp($host, (string) wp_parse_url(home_url(), PHP_URL_HOST)) !== 0) {
            return null;
        }

        // The query keeps the page of plain permalinks (?page_id=12): WordPress reads it, then ignores the rest.
        $postId = (int) url_to_postid($this->origin() . (is_string($path) ? $path : '/') . (is_string($query) && $query !== '' ? '?' . $query : ''));

        if ($postId < 1 || !$this->isPublished($postId)) {
            return null;
        }

        return ['postId' => $postId, 'url' => get_permalink($postId)];
    }

    protected function isPublished($postId)
    {
        $post = get_post($postId);

        return is_object($post)
            && isset($post->post_status, $post->post_type)
            && $post->post_status === 'publish'
            && is_post_type_viewable($post->post_type);
    }

    protected function origin()
    {
        return (string) preg_replace('#^(https?://[^/]+).*$#i', '$1', home_url());
    }
}
