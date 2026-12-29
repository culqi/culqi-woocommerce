<?php

if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', 'culqi_custom_plugin_add_submenu');

function culqi_custom_plugin_add_submenu()
{
    add_submenu_page(
        'woocommerce',
        'Culqi',
        'Culqi',
        'manage_options',
        'culqi-settings',
        'culqi_settings_page_callback'
    );
}

function culqi_settings_page_callback()
{
    include plugin_dir_path(__FILE__) . 'settings-page.php';
}
