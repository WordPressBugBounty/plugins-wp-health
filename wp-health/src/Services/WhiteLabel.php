<?php
namespace WPUmbrella\Services;

use WPUmbrella\Helpers\DataTemporary;

class WhiteLabel
{
    const SNAPSHOT_OPTION = 'wp_umbrella_white_label_snapshot';

    protected $key = 'wp_umbrella_white_label_data_cache';

    public function getDefaultData()
    {
        return [
            'hide_plugin' => false,
            'plugin_name' => __('WP Umbrella', 'wp-health'),
            'plugin_description' => __('WP Umbrella is the ultimate all-in-one solution to manage, maintain and monitor one, or multiple WordPress websites.', 'wp-health'),
            'plugin_author' => 'WP Umbrella',
            'plugin_author_url' => 'https://wp-umbrella.com/',
            'logo' => 'https://wp-umbrella.com/wp-content/themes/wp-umbrella/public/images/logo-full.svg',
            'catchphrase' => __('Helping Agencies and Freelancers with their WordPress Maintenance Business 🚀', 'wp-health'),
            'catchphrase_2' => __('Now go to WP Umbrella’s application to make the most of our features (automatic backups, uptime monitoring, safe update, php error monitoring, maintenance report, etc).  You can white label the plugin at any moment!', 'wp-health'),
            'view_company_details' => false,
            'view_api_box' => true,
            'email_support' => ''
        ];
    }

    public function hideMenu($withCache = true)
    {
        if (wp_umbrella_get_service('ConnectionState')->getStored()['lost_at'] !== null) {
            return false;
        }

        return $this->hidesPlugin($withCache);
    }

    public function hidesPlugin($withCache = true)
    {
        $data = $this->getData($withCache);
        return apply_filters('wp_umbrella_white_label_hide_menu', $data['hide_plugin']);
    }

    public function setData($data, $duration = null)
    {
        if ($duration === null) {
            $duration = MINUTE_IN_SECONDS * 60;
        }

        set_transient($this->key, $data, apply_filters($this->key . '_duration', $duration));
    }

    public function forget()
    {
        delete_transient($this->key);
        DataTemporary::setDataByKey($this->key, null);
    }

    public function getData($withCache = true)
    {
        $withCache = apply_filters($this->key . '_active', $withCache);

        if ($withCache) {
            $data = DataTemporary::getDataByKey($this->key);
            if ($data !== null) {
                return apply_filters('wp_umbrella_white_label_data', $data);
            }

            $cacheData = get_transient($this->key);
            if ($cacheData) {
                $this->seedSnapshot($cacheData);
                DataTemporary::setDataByKey($this->key, $cacheData);
                return apply_filters('wp_umbrella_white_label_data', $cacheData);
            }
        }

        $owner = wp_umbrella_get_service('Owner')->getOwnerImplicitApiKey();

        // An account with no white label answers with the key and no value,
        // which is an answer. A call that failed carries no key at all.
        $answered = is_array($owner) && array_key_exists('white_label', $owner);

        if ($answered) {
            $this->storeSnapshot($owner['white_label']);
            $data = !empty($owner['white_label']) ? $owner['white_label'] : $this->getDefaultData();
        } else {
            $data = $this->getSnapshotData();
        }

        // A call that never answered is retried sooner, so a change made in
        // the meantime shows up without waiting for the usual hour.
        $this->setData($data, $answered ? null : MINUTE_IN_SECONDS * 5);
        DataTemporary::setDataByKey($this->key, $data);

        if ($answered) {
            wp_umbrella_get_service('SettingsPage')->remember($data);
        }

        return apply_filters('wp_umbrella_white_label_data', $data);
    }

    /**
     * The last white label the API answered with. An account without white
     * label is stored too, as an empty value, so the snapshot tells "never
     * answered" apart from "answered with nothing".
     *
     * @param mixed $whiteLabel
     */
    protected function storeSnapshot($whiteLabel)
    {
        $snapshot = [
            'white_label' => is_array($whiteLabel) && !empty($whiteLabel) ? $whiteLabel : null,
        ];

        if (get_option(self::SNAPSHOT_OPTION, null) === $snapshot) {
            return;
        }

        update_option(self::SNAPSHOT_OPTION, $snapshot, false);
    }

    /**
     * A site updated from a version without snapshot only has the cached
     * settings: they become the snapshot, unless they are the defaults.
     *
     * @param mixed $data
     */
    protected function seedSnapshot($data)
    {
        if (!is_array($data) || $data == $this->getDefaultData()) {
            return;
        }

        if (get_option(self::SNAPSHOT_OPTION, null) !== null) {
            return;
        }

        $this->storeSnapshot($data);
    }

    /**
     * Settings to use while the API does not answer: the last ones it sent,
     * the defaults only for a site that never got an answer.
     *
     * @return array
     */
    public function getSnapshotData()
    {
        $snapshot = get_option(self::SNAPSHOT_OPTION, null);

        if (is_array($snapshot) && is_array($snapshot['white_label'] ?? null) && !empty($snapshot['white_label'])) {
            return $snapshot['white_label'];
        }

        return $this->getDefaultData();
    }

    /**
     * The agency changed the name or hid the plugin: our own name, links and
     * support address must not show anywhere.
     */
    public function isBranded()
    {
        $data = $this->getData();

        return !empty($data['hide_plugin']) || $this->getPluginName() !== 'WP Umbrella';
    }

    public function getPluginName()
    {
        $data = $this->getData();

        return empty($data['plugin_name']) ? 'WP Umbrella' : (string) $data['plugin_name'];
    }

    /**
     * Swaps our name and support address for the agency ones in a sentence
     * that is already translated. The source strings stay untouched, so every
     * translation keeps applying, and a site without white label reads exactly
     * the same text as before. With no agency address, the agency name takes
     * the place of ours.
     *
     * @param string $text
     */
    public function brand($text)
    {
        if (!is_string($text) || !$this->isBranded()) {
            return $text;
        }

        $name = $this->getPluginName();
        $email = $this->getSupportEmail();

        return str_replace(
            ['support@wp-umbrella.com', 'WP Umbrella'],
            [empty($email) ? $name : $email, $name],
            $text
        );
    }

    /**
     * Emails of the users the agency lets open the settings page, lowercased.
     * Empty when the agency set no list.
     *
     * @return string[]
     */
    public function getSettingsAccessEmails()
    {
        $data = $this->getData();
        $emails = isset($data['data']['settings_access_emails']) && is_array($data['data']['settings_access_emails']) ? $data['data']['settings_access_emails'] : [];

        $normalized = [];
        foreach ($emails as $email) {
            if (!is_string($email)) {
                continue;
            }

            $email = strtolower(trim($email));
            if ($email !== '') {
                $normalized[] = $email;
            }
        }

        return array_values(array_unique($normalized));
    }

    /**
     * An administrator, and on the agency list when it set one.
     */
    public function currentUserCanManageSettings()
    {
        if (!current_user_can('manage_options')) {
            return false;
        }

        $user = wp_get_current_user();
        $emails = $this->getSettingsAccessEmails();
        $allowed = empty($emails) || in_array(strtolower(trim((string) $user->user_email)), $emails, true);

        return (bool) apply_filters('wp_umbrella_can_manage_settings', $allowed, $user);
    }

    /**
     * Empty when the agency set no address of its own: ours must not stand in
     * for it.
     */
    public function getSupportEmail()
    {
        if (!$this->isBranded()) {
            return 'support@wp-umbrella.com';
        }

        $data = $this->getData();

        return empty($data['email_support']) ? '' : (string) $data['email_support'];
    }
}
