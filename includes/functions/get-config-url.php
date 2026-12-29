<?php
if (!defined('ABSPATH')) {
    exit;
}

function culqi_get_config_url(): string
{
    $culqi_token = culqi_generate_token(true);
    return add_query_arg(
        [
            'platform'  => rawurlencode(PLATFORM),
            'shop'      => rawurlencode(get_site_url()),
            'shop_name' => urlencode(get_bloginfo('name')),
            'token'     => urlencode((string) $culqi_token),
        ],
        CULQI_CONFIG_URL
    );
}

function culqi_get_config_url_ajax()
{
    check_ajax_referer('culqi_get_config_url', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error('No permission', 403);
    }

    wp_send_json_success(['url' => culqi_get_config_url()]);
}
