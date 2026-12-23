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
                    nonce: culqiGatewayAjax.nonce,
                },
                success: function(response) {
                },
                error: function(xhr, status, error) {
                    console.error('AJAX Error: ' + status + error);
                }
            });
        }, 500)

    });
    //
    window.addEventListener('message', function(event) {
        const configIframe = document.querySelector(".iframe-container iframe");
        if (!configIframe || !configIframe.contentWindow || !configIframe.dataset.allowedOrigin) {
            return;
        }
        if (event.origin !== new URL(configIframe.dataset.allowedOrigin).origin ||
            event.source !== configIframe.contentWindow) {
            return;
        }
        if (!event.data || typeof event.data !== 'object' || Array.isArray(event.data)) {
            return;
        }

        if (event.data.action === 'checkPluginSession') {
            jQuery(document).ready(function($) {
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'check_admin_session',
                        _wpnonce: wpApiSettings.nonce // Security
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
                    nonce: culqiGatewayAjax.nonce,
                },
                success: function(response) {
                },
                error: function(xhr, status, error) {
                    console.error('AJAX Error: ' + status + error);
                }
            });
        }
        //if (event.origin !== 'http://localhost:5173') return;
        if (event.data.action === "reload") {
            var iframe = document.querySelector(".iframe-container iframe");
            jQuery.ajax({
                url: culqiGatewayAjax.ajax_url,
                type: "POST",
                data: {
                    action: "culqi_get_config_url",
                    nonce: culqiGatewayAjax.nonce,
                },
                success: function (response) {
                    if (response.success && response.data.url) {
                        iframe.src = response.data.url;
                    } else {
                        location.reload();
                    }
                },
                error: function () {
                    location.reload();
                },
            });
        }
    }, false);
});

