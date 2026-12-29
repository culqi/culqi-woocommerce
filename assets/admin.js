jQuery(document).ready(function($) {
    jQuery('tr[data-gateway_id="culqi"] .wc-payment-gateway-method-toggle-enabled').click(function(e) {
        e.preventDefault();
        var isEnabled = 'no';
        const toggleClassList = $(this).find('.woocommerce-input-toggle').attr('class').split(/\s+/);
        $.each(toggleClassList, function(index, item) {
            if (item === 'woocommerce-input-toggle--disabled') {
                isEnabled = 'yes';
            }
        });
        setTimeout(function() {
            $.ajax({
                url: culqiGatewayAjax.ajax_url,
                type: 'POST',
                data: {
                    action: 'culqi_gateway_toggle',
                    enabled: isEnabled,
                    nonce: culqiGatewayAjax.toggle_nonce,
                },
                success: function(response) {
                },
                error: function(xhr, status, error) {
                    console.error('AJAX Error: ' + status + error);
                }
            });
        }, 500)

    });

    function getAllowedConfigOrigin(configIframe) {
        const rawOrigin =
            (typeof culqiGatewayAjax !== 'undefined' && culqiGatewayAjax.allowed_origin) ||
            (configIframe && configIframe.dataset ? configIframe.dataset.allowedOrigin : '');

        if (!rawOrigin) {
            return null;
        }

        try {
            return new URL(rawOrigin).origin;
        } catch (error) {
            console.warn('[Culqi Admin] Origen de configuración inválido:', error);
            return null;
        }
    }

    window.addEventListener('message', function(event) {
        const configIframe = document.querySelector(".iframe-container iframe");
        const allowedOrigin = getAllowedConfigOrigin(configIframe);
        if (!configIframe || !configIframe.contentWindow || !allowedOrigin) {
            return;
        }
        if (event.origin !== allowedOrigin || event.source !== configIframe.contentWindow) {
            return;
        }
        if (!event.data || typeof event.data !== 'object' || Array.isArray(event.data)) {
            return;
        }

        if (event.data.action === 'checkPluginSession') {
            $.ajax({
                url: culqiGatewayAjax.ajax_url,
                type: 'POST',
                data: {
                    action: 'culqi_check_admin_session',
                    nonce: culqiGatewayAjax.session_nonce,
                },
                success: function(response) {
                    if (!response.success || !response.data.active) {
                        location.reload();
                    }
                },
                error: function() {
                    console.error('Session check failed');
                    location.reload();
                }
            });
        }
        if (event.data.action === 'saveConfig') {
            const data = event.data.data;
            if (!data || typeof data !== 'object' || Array.isArray(data)) {
                return;
            }
            $.ajax({
                url: culqiGatewayAjax.ajax_url,
                type: 'POST',
                data: {
                    action: 'culqi_save_config',
                    pluginStatus: data.pluginStatus,
                    env: data.publicKey,
                    rsa_pk_culqi: data.rsaPkCulqi,
                    rsa_sk_plugin: data.rsaSkPlugin,
                    payment_methods: data.paymentMethods,
                    nonce: culqiGatewayAjax.save_config_nonce,
                },
                success: function(response) {
                },
                error: function(xhr, status, error) {
                    console.error('AJAX Error: ' + status + error);
                }
            });
        }
        if (event.data.action === "reload") {
            jQuery.ajax({
                url: culqiGatewayAjax.ajax_url,
                type: "POST",
                data: {
                    action: "culqi_get_config_url",
                    nonce: culqiGatewayAjax.config_url_nonce,
                },
                success: function (response) {
                    if (response.success && response.data && response.data.url) {
                        try {
                            const nextUrl = new URL(response.data.url);
                            if (nextUrl.origin === allowedOrigin) {
                                configIframe.src = nextUrl.href;
                                return;
                            }
                        } catch (error) {
                            console.warn('[Culqi Admin] URL de recarga inválida:', error);
                        }
                    }
                    location.reload();
                },
                error: function () {
                    location.reload();
                },
            });
        }
    }, false);
});

