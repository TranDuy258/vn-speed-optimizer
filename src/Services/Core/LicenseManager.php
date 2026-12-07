<?php

namespace VNSPO\Services\Core;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Compatibility account store.
 *
 * The WordPress.org build does not validate paid licenses or lock local
 * optimization features. This class only preserves the historical option shape
 * so older installs do not fatal when legacy UI or saved settings reference it.
 */
class LicenseManager
{
    private $option_name = 'vnspo_license';

    public function __construct()
    {
        \add_action('admin_init', array($this, 'register_license_settings'));
    }

    public function register_license_settings()
    {
        \register_setting('vnspo_options_group', $this->option_name, array($this, 'sanitize_license'));
    }

    public function sanitize_license($input)
    {
        $key = '';
        if (is_array($input) && isset($input['key'])) {
            $key = \sanitize_text_field($input['key']);
        }

        return array(
            'key'    => $key,
            'status' => $key !== '' ? 'connected' : 'inactive',
            'type'   => 'account',
        );
    }

    public static function is_pro()
    {
        return true;
    }

    public static function get_license_data()
    {
        return \get_option(
            'vnspo_license',
            array(
                'key'    => '',
                'status' => 'inactive',
                'type'   => 'account',
            )
        );
    }
}