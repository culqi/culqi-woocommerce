<?php
if (!defined('ABSPATH')) {
    exit;
}

add_action('rest_api_init', 'culqi_register_custom_route');
function culqi_register_custom_route() {
    $namespace = 'culqi-api';

    register_rest_route($namespace, '/update-order/', [
        'methods' => 'POST',
        'callback' => 'culqi_update_order',
        'permission_callback' => '__return_true',
    ]);
}

require_once plugin_dir_path(__FILE__) . 'functions/save-config.php';
require_once plugin_dir_path(__FILE__) . 'functions/update-order.php';

add_action('wp_ajax_culqi_get_config_url', 'culqi_get_config_url_ajax');

/**
 * Devuelve los dominios base permitidos para URLs del checkout/iframe de Culqi,
 * derivados dinámicamente de las constantes CULQI_API_URL y CULQI_CONFIG_URL
 * (soportando constants.php en producción y constants-dev.php en QA/dev).
 *
 * @return string[]
 */
function culqi_get_allowed_gateway_domains(): array {
    $domains = [];
    $configured_urls = [CULQI_API_URL, CULQI_CONFIG_URL];

    foreach ($configured_urls as $configured_url) {
        $host = wp_parse_url($configured_url, PHP_URL_HOST);
        if (!is_string($host) || empty($host)) {
            continue;
        }
        $host = strtolower($host);

        if ($host === 'culqi.com' || substr($host, -strlen('.culqi.com')) === '.culqi.com') {
            $domains['culqi.com'] = 'culqi.com';
        } elseif ($host === 'nonprodculqi.com' || substr($host, -strlen('.nonprodculqi.com')) === '.nonprodculqi.com') {
            $domains['nonprodculqi.com'] = 'nonprodculqi.com';
        } else {
            $domains[$host] = $host;
        }
    }

    if (empty($domains)) {
        $domains['culqi.com'] = 'culqi.com';
    }

    return array_values($domains);
}

/**
 * Valida que una URL del gateway/iframe use HTTPS, no tenga credenciales
 * y pertenezca a uno de los dominios permitidos derivados de las constantes.
 *
 * @param mixed $url
 * @return bool
 */
function culqi_is_valid_gateway_url($url): bool {
    if (!is_string($url) || empty($url) || preg_match('/[\x00-\x1F\x7F]/', $url)) {
        return false;
    }

    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }

    $parts = wp_parse_url($url);
    if (
        !is_array($parts) ||
        empty($parts['scheme']) ||
        strtolower($parts['scheme']) !== 'https' ||
        empty($parts['host']) ||
        !empty($parts['user']) ||
        !empty($parts['pass'])
    ) {
        return false;
    }

    $host = strtolower($parts['host']);
    foreach (culqi_get_allowed_gateway_domains() as $allowed_domain) {
        if ($host === $allowed_domain || substr($host, -strlen('.' . $allowed_domain)) === '.' . $allowed_domain) {
            return true;
        }
    }

    return false;
}

// Endpoint para recuperar la URL de pago desde el Block Checkout
function culqi_register_payment_url_endpoint() {
    register_rest_route('culqi-api', '/get-payment-url/', [
        'methods'             => 'GET',
        'callback'            => 'culqi_get_payment_url',
        'permission_callback' => '__return_true',
        'args'                => [
            'order_id'  => [
                'required'          => true,
                'sanitize_callback' => 'absint',
            ],
            'order_key' => [
                'required'          => true,
                'sanitize_callback' => 'sanitize_text_field',
            ],
        ],
    ]);
}
add_action('rest_api_init', 'culqi_register_payment_url_endpoint');

function culqi_get_payment_url($request) {
    $order_id  = absint($request->get_param('order_id'));
    $order_key = sanitize_text_field((string) $request->get_param('order_key'));

    $generic_error = new WP_Error('invalid_request', 'Invalid payment URL request', array('status' => 403));

    if ($order_id <= 0 || empty($order_key)) {
        return $generic_error;
    }

    $order = wc_get_order($order_id);
    if (!$order || $order->get_payment_method() !== 'culqi') {
        return $generic_error;
    }

    $expected_key = (string) $order->get_order_key();
    if (empty($expected_key) || !hash_equals($expected_key, $order_key)) {
        return $generic_error;
    }

    if ($order->get_status() !== 'pending') {
        return $generic_error;
    }

    $url = $order->get_meta('_culqi_payment_url', true);
    if (!culqi_is_valid_gateway_url($url)) {
        return $generic_error;
    }

    return rest_ensure_response(array('url' => $url));
}
