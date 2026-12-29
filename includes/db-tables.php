<?php
if (!defined('ABSPATH')) {
    exit;
}

function culqi_create_table() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'culqi_merchant_data';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE IF NOT EXISTS $table_name (
        id bigint(20) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        env varchar(255) NOT NULL,
        plugin_status tinyint(1) NOT NULL,
        rsa_pk_culqi text,
        rsa_sk_plugin text,
        payment_methods text,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) $charset_collate;";

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
}

function culqi_delete_table() {
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}culqi_merchant_data");

    wp_cache_delete('culqi_merchant_config', 'culqi');
}