<?php
if (!defined('ABSPATH')) {
    exit;
}
add_action('admin_enqueue_scripts', 'culqi_gateway_admin_scripts');

function culqi_gateway_admin_scripts($hook = '') {
    if (!current_user_can('manage_options')) {
        return;
    }

    $allowed_hooks = ['woocommerce_page_culqi-settings', 'woocommerce_page_wc-settings'];
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $current_page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    if (!in_array($hook, $allowed_hooks, true) && !in_array($current_page, ['culqi-settings', 'wc-settings'], true)) {
        return;
    }

    wp_enqueue_script('culqi-script', plugin_dir_url(__FILE__) . '../../assets/admin.js', ['jquery'], PLUGIN_VERSION, true);

    wp_localize_script('culqi-script', 'culqiGatewayAjax', [
        'ajax_url'          => admin_url('admin-ajax.php'),
        'allowed_origin'    => CULQI_CONFIG_URL,
        'toggle_nonce'      => wp_create_nonce('culqi_gateway_toggle'),
        'save_config_nonce' => wp_create_nonce('culqi_save_config'),
        'config_url_nonce'  => wp_create_nonce('culqi_get_config_url'),
        'session_nonce'     => wp_create_nonce('culqi_check_admin_session'),
    ]);
}

/**
 * Sincroniza plugin_status en wp_culqi_merchant_data si existe configuración
 * y el valor cambió respecto al almacenado.
 *
 * @param bool $enabled
 * @return string 'updated'|'unchanged'|'not_found'|'error'
 */
function culqi_sync_plugin_status(bool $enabled): string
{
    global $wpdb;

    $plugin_status = $enabled ? 1 : 0;
    $existing_user = culqi_get_config();

    if (!isset($existing_user->id)) {
        return 'not_found';
    }

    if (isset($existing_user->plugin_status) && (int) $existing_user->plugin_status === $plugin_status) {
        return 'unchanged';
    }

    $table_name = esc_sql($wpdb->prefix . 'culqi_merchant_data');

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $updated = $wpdb->update(
        $table_name,
        [
            'plugin_status' => $plugin_status,
            'updated_at'    => current_time('mysql'),
        ],
        ['id' => (int) $existing_user->id],
        ['%d', '%s'],
        ['%d']
    );

    if ($updated === false) {
        $logger = Culqi_Logger::get_instance();
        $logger->error('Config', 'Failed to update plugin status', [
            'id'    => (int) $existing_user->id,
            'error' => $wpdb->last_error,
        ]);
        return 'error';
    }

    wp_cache_delete('culqi_merchant_config', 'culqi');

    return 'updated';
}

function culqi_sync_plugin_status_from_option($old_value, $value)
{
    if (!is_array($value) || !isset($value['enabled'])) {
        return;
    }

    culqi_sync_plugin_status($value['enabled'] === 'yes');
}
add_action('update_option_woocommerce_culqi_settings', 'culqi_sync_plugin_status_from_option', 10, 2);
add_action('add_option_woocommerce_culqi_settings', function ($option, $value) {
    culqi_sync_plugin_status_from_option([], $value);
}, 10, 2);

add_action('wp_ajax_culqi_gateway_toggle', 'culqi_gateway_toggle_action');

function culqi_gateway_toggle_action()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'No permission.'], 403);
    }

    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (empty($nonce) || !wp_verify_nonce($nonce, 'culqi_gateway_toggle')) {
        wp_send_json_error(['message' => 'Nonce verification failed.'], 403);
    }

    $enabled = isset($_POST['enabled']) ? sanitize_text_field(wp_unslash($_POST['enabled'])) : 'no';
    $result  = culqi_sync_plugin_status($enabled === 'yes');

    if ($result === 'not_found') {
        wp_send_json_error(['message' => 'Config not found.'], 404);
    }

    if ($result === 'error') {
        wp_send_json_error(['message' => 'Failed to update plugin status.'], 500);
    }

    wp_send_json_success(['message' => 'Toggle state updated to ' . $enabled]);
}
