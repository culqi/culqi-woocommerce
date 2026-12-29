<?php
if (!defined('ABSPATH')) {
    exit;
}
function culqi_get_config() {
    $cache_key   = 'culqi_merchant_config';
    $cache_group = 'culqi';

    $existing_config = wp_cache_get($cache_key, $cache_group);
    if ($existing_config !== false) {
        return $existing_config;
    }

    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
    $existing_config = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}culqi_merchant_data ORDER BY id DESC LIMIT 1");
    $result          = $existing_config ?: (object) [];

    wp_cache_set($cache_key, $result, $cache_group);

    return $result;
}
