<?php
/*
Plugin Name: Culqi
Plugin URI:https://wordpress.org/plugins/culqi-checkout
Description: Culqi acepta pagos con tarjetas de débito y crédito, Yape, Cuotéalo BCP y PagoEfectivo (billeteras móviles, agentes y bodegas).
Version: 4.1.2
Author: Culqi
Author URI: https://culqi.com/
Developer: Culqi Team
Developer URI: https://culqi.com/
License: GPLv2 or later
Text Domain: culqi
Requires at least: 5.0
Tested up to: 7.2
Stable tag: 4.1.2
Requires PHP: 8.0
WC requires at least: 2.6.11
WC tested up to: 11.4.1
*/

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

if (file_exists(plugin_dir_path(__FILE__) . 'constants-dev.php')) {
    require_once plugin_dir_path(__FILE__) . 'constants-dev.php';
}
require_once plugin_dir_path(__FILE__) . 'constants.php';
require_once plugin_dir_path(__FILE__) . 'includes/db-tables.php';
require_once plugin_dir_path(__FILE__) . 'includes/routes.php';
require_once plugin_dir_path(__FILE__) . 'includes/functions/update-plugin-status.php';
require_once plugin_dir_path(__FILE__) . 'includes/functions/gateway-scripts.php';
require_once plugin_dir_path(__FILE__) . 'includes/functions/iframe-modal.php';
require_once plugin_dir_path(__FILE__) . 'includes/functions/get-config.php';
require_once plugin_dir_path(__FILE__) . 'includes/functions/generate-token.php';
require_once plugin_dir_path(__FILE__) . 'includes/functions/get-config-url.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-culqi-logger.php';

// Activation Hook
register_activation_hook(__FILE__, 'culqi_payment_activate');
function culqi_payment_activate() {
    if (!class_exists('WooCommerce')) {
        deactivate_plugins(plugin_basename(__FILE__));
        wp_die('WooCommerce is required to use the Culqi Payment Gateway plugin. Please install and activate WooCommerce.');
    }

    culqi_create_table();
}

// Deactivation Hook
register_deactivation_hook(__FILE__, 'culqi_payment_deactivate');
function culqi_payment_deactivate() {
    culqi_delete_table();
}

add_action('plugins_loaded', 'culqi_gateway_init', 11);

function culqi_gateway_init() {
    if (!class_exists('WC_Payment_Gateway')) {
        return;
    }

    // Gateway clásico (shortcode checkout)
    require_once plugin_dir_path(__FILE__) . 'includes/class-culqi-payment.php';

    // Integración con el Block Checkout
    require_once plugin_dir_path(__FILE__) . 'includes/block-support/class-culqi-integration.php';
    require_once plugin_dir_path(__FILE__) . 'includes/block-support/class-culqi-block.php';

    // Registrar el gateway con WooCommerce
    add_filter('woocommerce_payment_gateways', 'culqi_add_culqi_gateway');

    function culqi_add_culqi_gateway($methods)
    {
        $methods[] = 'WC_Gateway_Culqi';
        return $methods;
    }
}

use Automattic\WooCommerce\Utilities\FeaturesUtil;

add_action('before_woocommerce_init', function () {
    if (class_exists(FeaturesUtil::class)) {
        FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__);
    }

    if (class_exists(FeaturesUtil::class)) {
        // true = compatible con Cart/Checkout Blocks
        FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

// Include admin functions
require_once plugin_dir_path(__FILE__) . 'admin/class-culqi-admin.php';
require_once plugin_dir_path(__FILE__) . 'includes/functions/disable-reduce-stock.php';

// Loader
require_once plugin_dir_path(__FILE__) . 'admin/loader.php';
