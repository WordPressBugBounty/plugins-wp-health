<?php
namespace WPUmbrella\Services\Forms;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * What a test submission of a Contact Form 7 form fills in.
 *
 * Every test entry carries a recognisable marker: the text fields read
 * "WP Umbrella form test", the message fields "WP Umbrella form test <reference>,
 * please ignore" and the email fields hold the inbound test address.
 */
class FormTestFieldPlan
{
    const NAME_MARKER = 'WP Umbrella form test';

    const MAX_FIELDS = 100;

    const REASON_PAYMENT = 'payment';

    const REASON_UNSUPPORTED_FIELD = 'unsupported_field';

    const PAYMENT_TYPES = ['stripe', 'paypal', 'ppcp', 'mollie', 'square', 'payment', 'pay'];

    /** Tags that render something but post no answer of their own. */
    const IGNORED_TYPES = ['submit', 'count', 'response', 'captchac', 'recaptcha', 'turnstile'];

    /**
     * @param \WPCF7_ContactForm $form
     *
     * @return array{fields: array, reason: ?string, reasonDetail: ?string, serverRun: bool, extraPost: array}
     */
    public function build($form, $inboundAddress, $reference)
    {
        $fields = [];
        $names = [];
        $paymentType = null;
        $unsupportedType = null;
        $serverRun = true;
        $extraPost = [];

        foreach ((array) $form->scan_form_tags() as $tag) {
            $name = isset($tag->name) ? (string) $tag->name : '';
            $type = isset($tag->basetype) ? (string) $tag->basetype : '';

            // A payment tag has no name of its own, so it is looked for before the name.
            if (in_array($type, self::PAYMENT_TYPES, true)) {
                $paymentType = $paymentType === null ? $type : $paymentType;
            }

            if ($name === '' || isset($names[$name]) || in_array($type, self::IGNORED_TYPES, true)) {
                continue;
            }

            $names[$name] = true;
            $field = ['name' => $name, 'type' => $type, 'required' => (bool) $tag->is_required()];
            $options = $this->getChoices($tag);

            switch ($type) {
                case 'email':
                    $field['value'] = $inboundAddress;
                    break;
                case 'tel':
                    $field['value'] = '+33100000000';
                    break;
                case 'url':
                    $field['value'] = 'https://example.com';
                    break;
                case 'number':
                case 'range':
                    $field['value'] = $this->getNumber($tag);
                    break;
                case 'date':
                    $field['value'] = $this->getDate($tag);
                    break;
                case 'textarea':
                    $field['value'] = $this->fitLength($tag, self::NAME_MARKER . ' ' . $reference . ', please ignore');
                    break;
                case 'text':
                    $field['value'] = $this->fitLength($tag, self::NAME_MARKER);
                    break;
                case 'select':
                case 'radio':
                    $field['value'] = isset($options[0]) ? $options[0] : '';
                    break;
                case 'checkbox':
                    $field['value'] = [isset($options[0]) ? $options[0] : ''];
                    break;
                case 'acceptance':
                    if ($tag->has_option('invert')) {
                        $field['leaveEmpty'] = true;
                    } else {
                        $field['value'] = '1';
                    }
                    break;
                case 'captchar':
                    // The answer to a CAPTCHA image: checked even without a star, and only a person can read it.
                    $unsupportedType = $unsupportedType === null ? 'captchar' : $unsupportedType;
                    $field['leaveEmpty'] = true;
                    break;
                case 'quiz':
                    $questions = array_values(array_filter((array) $tag->raw_values, 'strlen'));
                    if (count($questions) !== 1) {
                        // The page draws one of several questions at random: no fixed answer fits.
                        $unsupportedType = $unsupportedType === null ? 'quiz' : $unsupportedType;
                        $field['leaveEmpty'] = true;
                        break;
                    }
                    $parts = explode('|', $questions[0], 2);
                    $answer = isset($parts[1]) ? $parts[1] : '';
                    $field['value'] = $answer;
                    $extraPost['_wpcf7_quiz_answer_' . $name] = wp_hash(wpcf7_canonicalize($answer, ['strip_separators' => true]), 'wpcf7_quiz');
                    break;
                case 'file':
                    $accept = $tag->get_option('filetypes', '', true);
                    $field['accept'] = is_string($accept) && $accept !== '' ? $accept : 'pdf';
                    if ($field['required']) {
                        $serverRun = false;
                    }
                    break;
                case 'hidden':
                    break;
                default:
                    if (!in_array($type, self::PAYMENT_TYPES, true) && $field['required'] && $unsupportedType === null) {
                        $unsupportedType = $type;
                    }
                    $field['leaveEmpty'] = true;
            }

            $fields[] = $field;
        }

        if (count($fields) > self::MAX_FIELDS) {
            $fields = array_slice($fields, 0, self::MAX_FIELDS);
        }

        if ($paymentType !== null) {
            $reason = self::REASON_PAYMENT;
            $reasonDetail = $paymentType;
        } elseif ($unsupportedType !== null) {
            $reason = self::REASON_UNSUPPORTED_FIELD;
            $reasonDetail = $unsupportedType;
        } else {
            $reason = null;
            $reasonDetail = null;
        }

        return [
            'fields' => $fields,
            'reason' => $reason,
            'reasonDetail' => $reasonDetail,
            'serverRun' => $serverRun,
            'extraPost' => $extraPost,
        ];
    }

    /**
     * The choices of a select, radio or checkbox, without the empty option and
     * without the label a select may start with.
     */
    protected function getChoices($tag)
    {
        $choices = array_values(array_filter((array) $tag->values, 'strlen'));

        if ($tag->has_option('first_as_label')) {
            array_shift($choices);
        }

        return $choices;
    }

    protected function getNumber($tag)
    {
        $min = $tag->get_option('min', 'signed_num', true);
        $max = $tag->get_option('max', 'signed_num', true);

        if ($min !== false && $min !== '') {
            return (string) $min;
        }

        if ($max !== false && $max !== '' && (float) $max < 1) {
            return (string) $max;
        }

        return '1';
    }

    protected function getDate($tag)
    {
        $today = gmdate('Y-m-d');
        $min = method_exists($tag, 'get_date_option') ? $tag->get_date_option('min') : false;
        $max = method_exists($tag, 'get_date_option') ? $tag->get_date_option('max') : false;

        if ($min && $min > $today) {
            return $min;
        }

        if ($max && $max < $today) {
            return $max;
        }

        return $today;
    }

    /**
     * Respects the minlength and maxlength of a text field.
     */
    protected function fitLength($tag, $value)
    {
        $min = (int) $tag->get_option('minlength', 'int', true);
        $max = (int) $tag->get_option('maxlength', 'int', true);

        while ($min > 0 && strlen($value) < $min) {
            $value .= ' ' . self::NAME_MARKER;
        }

        if ($max > 0 && strlen($value) > $max) {
            $value = substr($value, 0, $max);
        }

        return $value;
    }
}
