<?php
if (!defined('ABSPATH')) {
    exit;
}
add_action('wp_enqueue_scripts', 'culqi_payment_enqueue_scripts');

function culqi_payment_enqueue_scripts() {
    wp_enqueue_style( 'culqi-gateway', plugin_dir_url(__FILE__) . '../../assets/css/gateway.css', [], PLUGIN_VERSION );
    if (is_checkout()) {
        wp_enqueue_script(
            'culqi-script',
            plugin_dir_url(__FILE__) . '../../assets/gateway.js',
            [],
            PLUGIN_VERSION,
            true
        );
        wp_localize_script(
            'culqi-script',
            'culqiCheckoutConfig',
            [
                'allowed_domains' => culqi_get_allowed_gateway_domains(),
            ]
        );
    }
}
