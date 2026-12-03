<?php
namespace WPUmbrella\Services\Forms\Adapters;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * What only the Contact Form 7 API knows about a listed form: its config
 * errors, its fingerprint and the integrations hooked on its submissions.
 */
class ContactForm7
{
    const INTEGRATION = 'contact-form-7';

    protected $contactForms = null;

    protected $hookedIntegrations = null;

    /**
     * @return array The fields shown after the title
     */
    public function describe(array $form)
    {
        if (!class_exists('WPCF7_ContactForm')) {
            return [];
        }

        $contactForm = $this->getContactForm($form['id']);

        return [
            'configErrors' => $contactForm === null ? null : $this->countConfigErrors($contactForm),
        ];
    }

    /**
     * @return array The form with its fingerprint and hooked integrations, once its pages are known
     */
    public function complete(array $form)
    {
        $contactForm = class_exists('WPCF7_ContactForm') ? $this->getContactForm($form['id']) : null;

        if ($contactForm === null) {
            return $form;
        }

        if ($this->hookedIntegrations === null) {
            $this->hookedIntegrations = $this->getHookedIntegrations();
        }

        $form['hookedIntegrations'] = $this->hookedIntegrations;
        $form['fingerprint'] = $this->getFingerprint($contactForm, $form['pages']);

        return $form;
    }

    protected function getContactForm($id)
    {
        if ($this->contactForms === null) {
            $this->contactForms = [];

            foreach (\WPCF7_ContactForm::find(['post_status' => 'publish']) as $contactForm) {
                if (method_exists($contactForm, 'id')) {
                    $this->contactForms[(int) $contactForm->id()] = $contactForm;
                }
            }
        }

        return isset($this->contactForms[$id]) ? $this->contactForms[$id] : null;
    }

    /**
     * What a form depends on, so that a change makes the last journey stale. A
     * failure here must not hide the forms: the fingerprint is then absent.
     */
    protected function getFingerprint($contactForm, array $pages)
    {
        try {
            $pageIds = array_map(function ($page) {
                return (int) $page['postId'];
            }, $pages);

            return wp_umbrella_get_service('FormFingerprint')->build($contactForm, $pageIds);
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function getHookedIntegrations()
    {
        try {
            return wp_umbrella_get_service('FormTestIntegrations')->getHookedIntegrations();
        } catch (\Throwable $e) {
            return [];
        }
    }

    protected function countConfigErrors($contactForm)
    {
        if (!class_exists('WPCF7_ConfigValidator')) {
            return null;
        }

        $validator = new \WPCF7_ConfigValidator($contactForm);
        $validator->validate();

        return method_exists($validator, 'count_errors') ? (int) $validator->count_errors() : null;
    }
}
