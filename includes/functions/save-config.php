<?php
if (!defined('ABSPATH')) {
    exit;
}
add_action('wp_ajax_culqi_save_config', 'culqi_save_config');

function culqi_save_config()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'No permission.'], 403);
    }

    $logger = Culqi_Logger::get_instance();
    $logger->debug('Config', 'Config save initiated');

    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (empty($nonce) || !wp_verify_nonce($nonce, 'culqi_save_config')) {
        $logger->warning('Config', 'Nonce verification failed');
        wp_send_json_error(['message' => 'Nonce verification failed.'], 403);
    }
    global $wpdb;
    $table_name = $wpdb->prefix . 'culqi_merchant_data';

    $raw_plugin_status = isset($_POST['pluginStatus']) ? sanitize_text_field(wp_unslash($_POST['pluginStatus'])) : '';
    $plugin_status = ($raw_plugin_status === 'true' || $raw_plugin_status === '1');
    $env = isset($_POST['env']) ? sanitize_text_field(wp_unslash($_POST['env'])) : '';
    $rsa_pk_culqi = isset($_POST['rsa_pk_culqi']) ? sanitize_textarea_field(wp_unslash($_POST['rsa_pk_culqi'])) : null;
    $rsa_sk_plugin = isset($_POST['rsa_sk_plugin']) ? sanitize_textarea_field(wp_unslash($_POST['rsa_sk_plugin'])) : null;

    $payment_methods = null;
    if (isset($_POST['payment_methods'])) {
        $sanitized_pm = map_deep(wp_unslash($_POST['payment_methods']), 'sanitize_text_field');
        if (is_array($sanitized_pm)) {
            $payment_methods = wp_json_encode($sanitized_pm);
        } else {
            $payment_methods = (string) $sanitized_pm;
        }
    }

    if (empty($env) || !preg_match('/^pk_(test|live)_[A-Za-z0-9._-]{4,128}$/', $env)) {
        $logger->warning('Config', 'Missing or invalid env/public key, config not saved');
        wp_send_json_error(['message' => 'Invalid env/public key.'], 400);
    }

    if (!empty($rsa_pk_culqi)) {
        $pub_key = openssl_pkey_get_public($rsa_pk_culqi);
        if ($pub_key === false) {
            $logger->warning('Config', 'Invalid RSA public key provided');
            wp_send_json_error(['message' => 'Invalid RSA public key.'], 400);
        }
        if (PHP_VERSION_ID < 80000) {
            openssl_free_key($pub_key);
        }
    }

    if (!empty($rsa_sk_plugin)) {
        $priv_key = openssl_pkey_get_private($rsa_sk_plugin);
        if ($priv_key === false) {
            $logger->warning('Config', 'Invalid RSA private key provided');
            wp_send_json_error(['message' => 'Invalid RSA private key.'], 400);
        }
        if (PHP_VERSION_ID < 80000) {
            openssl_free_key($priv_key);
        }
    }

    $existing_config = culqi_get_config();

    if (empty($rsa_pk_culqi) && !empty($existing_config->rsa_pk_culqi)) {
        $rsa_pk_culqi = $existing_config->rsa_pk_culqi;
    }
    if (empty($rsa_sk_plugin) && !empty($existing_config->rsa_sk_plugin)) {
        $rsa_sk_plugin = $existing_config->rsa_sk_plugin;
    }
    if (empty($payment_methods) && !empty($existing_config->payment_methods)) {
        $payment_methods = $existing_config->payment_methods;
    }

    $data = [
        'plugin_status' => (int) $plugin_status,
        'env' => $env,
        'rsa_pk_culqi' => $rsa_pk_culqi,
        'rsa_sk_plugin' => $rsa_sk_plugin,
        'payment_methods' => $payment_methods,
        'created_at' => current_time('mysql'),
    ];

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query('START TRANSACTION');

    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $deleted = $wpdb->query("DELETE FROM {$wpdb->prefix}culqi_merchant_data");

    if ($deleted === false) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query('ROLLBACK');
        $logger->error('Config', 'Failed to delete previous config record', [
            'env' => $env,
            'error' => $wpdb->last_error,
            'table' => $table_name,
        ]);
        wp_send_json_error(['message' => 'Failed to save config.'], 500);
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
    $inserted = $wpdb->insert(
        $table_name,
        $data,
        ['%d', '%s', '%s', '%s', '%s', '%s']
    );

    if ($inserted === false) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query('ROLLBACK');
        $logger->error('Config', 'Failed to insert config record', [
            'env' => $env,
            'error' => $wpdb->last_error,
            'table' => $table_name,
        ]);
        wp_send_json_error(['message' => 'Failed to save config.'], 500);
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $committed = $wpdb->query('COMMIT');

    if ($committed === false) {
        $logger->error('Config', 'Failed to commit config record', [
            'env' => $env,
            'error' => $wpdb->last_error,
            'table' => $table_name,
        ]);
        wp_send_json_error(['message' => 'Failed to save config.'], 500);
    }

    wp_cache_delete('culqi_merchant_config', 'culqi');

    $logger->info('Config', 'Config record saved', [
        'env' => $env,
        'fields' => array_keys($data),
        'table' => $table_name,
    ]);

    $available_gateways = get_option('woocommerce_gateway_order') ? get_option('woocommerce_gateway_order') : [];
    if ($plugin_status) {
        if (!in_array('culqi', $available_gateways)) {
            $available_gateways[] = 'culqi';
        }
    } else {
        if (($key = array_search('culqi', $available_gateways)) !== false) {
            unset($available_gateways[$key]);
        }
    }

    $culqi_settings = get_option('woocommerce_culqi_settings', []);
    if (!is_array($culqi_settings)) {
        $culqi_settings = [];
    }
    $culqi_settings['enabled'] = $plugin_status ? 'yes' : 'no';

    update_option('woocommerce_culqi_settings', $culqi_settings);

    $logger->info('Config', 'Plugin status changed', [
        'enabled' => $plugin_status
    ]);

    $logger->info('Config', 'WooCommerce settings updated', [
        'culqi_enabled' => $plugin_status ? 'yes' : 'no'
    ]);

    wp_send_json_success(['message' => 'Payment gateway updated.']);
}

add_action('wp_ajax_culqi_check_admin_session', function() {
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (empty($nonce) || !wp_verify_nonce($nonce, 'culqi_check_admin_session')) {
        wp_send_json_error(['active' => false], 403);
    }

    if (is_user_logged_in() && current_user_can('manage_options')) {
        wp_send_json_success(['active' => true]);
    } else {
        wp_send_json_error(['active' => false], 403);
    }
});
