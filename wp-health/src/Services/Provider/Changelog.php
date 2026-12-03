<?php
namespace WPUmbrella\Services\Provider;

/**
 * Reads and trims the changelog an information API (plugins_api(), themes_api())
 * returns for an extension.
 */
class Changelog
{
    const MAX_LENGTH = 30000;

    /**
     * plugins_api() and themes_api() are filtered by every third-party
     * updater on the site, so "sections" comes back as an array, as an
     * object, or not at all. Reading it with an array offset fatals in PHP 8
     * when an updater hands us an object, and isset() does not protect
     * against that.
     *
     * @param mixed $informations
     * @return string|null
     */
    public function fromInformation($informations)
    {
        if (!is_object($informations) || !isset($informations->sections)) {
            return null;
        }

        $sections = $informations->sections;

        if (is_object($sections)) {
            $sections = get_object_vars($sections);
        }

        if (!is_array($sections)) {
            return null;
        }

        if (empty($sections['changelog']) || !is_string($sections['changelog'])) {
            return null;
        }

        return $sections['changelog'];
    }

    /**
     * Keep the most recent releases and drop the tail of the history, cutting
     * on a version heading so the markup stays whole. A reader comparing what
     * they run against what they would install never needs the rest.
     *
     * @param string $changelog
     * @return array{changelog: string, truncated: bool}
     */
    public function truncate($changelog)
    {
        if (!is_string($changelog) || strlen($changelog) <= self::MAX_LENGTH) {
            return [
                'changelog' => is_string($changelog) ? $changelog : '',
                'truncated' => false,
            ];
        }

        $blocks = preg_split('/(?=<h[1-4][\s>])/i', $changelog);

        if (is_array($blocks) && count($blocks) > 1) {
            $kept = '';

            foreach ($blocks as $block) {
                if ($kept !== '' && strlen($kept) + strlen($block) > self::MAX_LENGTH) {
                    break;
                }

                $kept .= $block;
            }

            if ($kept !== '' && strlen($kept) < strlen($changelog)) {
                return [
                    'changelog' => $kept,
                    'truncated' => true,
                ];
            }
        }

        // No version heading to cut on, or a first release longer than the cap.
        // Fall back to a hard cut moved back to the last tag boundary, so the
        // markup is never split in the middle of a tag.
        $cut = substr($changelog, 0, self::MAX_LENGTH);
        $lastTag = strrpos($cut, '<');

        if ($lastTag !== false && $lastTag > 0) {
            $cut = substr($cut, 0, $lastTag);
        }

        return [
            'changelog' => $cut,
            'truncated' => true,
        ];
    }
}
