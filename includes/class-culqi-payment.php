<?php

if (!defined('ABSPATH')) {
    exit;
}

class WC_Gateway_Culqi extends WC_Payment_Gateway
{
    protected $culqi_logo, $payment_methods;
    private $logger_module = 'PAYMENT GATEWAY';
    private $logger;

    public function __construct()
    {
        $this->logger = Culqi_Logger::get_instance();
        $this->id = 'culqi';
        $this->icon = PLUGIN_CULQI_URL . 'assets/images/cards.svg';
		$this->culqi_logo = PLUGIN_CULQI_URL . 'assets/images/culqi-logo.svg';
        $this->has_fields = true;
        $this->method_title = 'Culqi Payment';
        $this->payment_methods = 'Medios de pago';
        $this->method_description = 'Acepta pagos con tarjetas de débito y crédito, Yape, Cuotéalo BCP y PagoEfectivo (billeteras móviles, agentes y bodegas).';
        $this->init_form_fields();
        $this->init_settings();
        $this->title = $this->get_option('title');
        $this->description = $this->get_description();
        add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
        // Add block support

        add_filter('woocommerce_blocks_payment_gateway_support', array($this, 'add_blocks_support'));
    }

    public function add_blocks_support($gateways)
    {
        $gateways[] = $this->id;
        return $gateways;
    }

    public function init_form_fields()
    {
        $this->form_fields = array(
            'enabled' => array(
                'title' => 'Enable/Disable',
                'label' => 'Enable Culqi Payment Gateway',
                'type' => 'checkbox',
                'default' => 'no',
            ),
            'title' => array(
                'title' => 'Title',
                'type' => 'text',
                'default' => 'Culqi Payment',
            ),
            'description' => array(
                'title' => 'Description',
                'type' => 'textarea',
                'default' => 'Pay securely using your Culqi account.',
            ),
            'debug_mode' => array(
                'title' => __('Debug Mode', 'culqi'),
                'type' => 'checkbox',
                'label' => __('Enable debug mode for detailed logging', 'culqi'),
                'default' => 'no',
                'description' => __('Only enable during development.', 'culqi'),
            ),
        );
    }

    public function process_payment($order_id)
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            $this->logger->error($this->logger_module, 'Order not found when starting payment process', [
                'order_id' => $order_id,
            ]);
            wc_add_notice(__('No se pudo encontrar el pedido.', 'culqi'), 'error');
            return;
        }

        $this->logger->info($this->logger_module, 'Starting payment process', [
            'order_id' => $order_id,
            'amount' => $order->get_total(),
            'currency' => $order->get_currency()
        ]);
        $token = culqi_generate_token();
        if (empty($token)) {
            $this->logger->error($this->logger_module, 'Could not generate payment token', [
                'order_id' => $order_id,
            ]);
            wc_add_notice(__('No se pudo generar el token de pago. Vuelve a guardar la configuración de Culqi.', 'culqi'), 'error');
            return;
        }
        $items = $order->get_items('line_item');
        $products = null;

        if (!empty($items)) {
            $products = array();
            foreach ($items as $item) {
                $quantity = (int) $item->get_quantity();
                $line_total = (float) $item->get_total();
                $unit_price = $quantity > 0 ? $line_total / $quantity : $line_total;

                $products[] = array(
                    "name" => $item->get_name() ?? '',
                    "quantity" => $quantity > 0 ? $quantity : 1,
                    "unit_price" => $unit_price,
                );
            }
        }

        $order_key = $order->get_order_key();
        $shop_domain = get_site_url();
        $api_url = CULQI_API_URL . 'shopify/public/save-order';

        $checkout_url = wc_get_checkout_url();
        $success_url = wc_get_endpoint_url('order-received', $order_id, $checkout_url);
        $success_url = add_query_arg('key', $order_key, $success_url);
        $platform = PLATFORM;
        $platform_version = PLUGIN_VERSION;
        $checkout_version = CHECKOUT_VERSION;
        $culqi_3ds = CULQI_3DS;
        $env = $this->get_env();
        $mechant_theme = wp_get_theme();
        $user_agent = sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'] ?? '')) ?? 'unknown';

        $body = array(
            "id" => $order_id,
            "platform" => $platform,
            "gid" => "gid://woocommerce/PaymentSession/" . $order_id,
            "amount" => number_format($order->get_total(), 2, '.', ''),
            "currency" => $order->get_currency(),
            "proposed_at" => gmdate('Y-m-d\TH:i:s'),
            "kind" => "sale",
            "test" => $env,
            "payment_method" => array(
                "type" => "offsite",
                "data" => array(
                    "cancel_url" => wc_get_checkout_url(),
                    "success_url" => $success_url
                )
            ),
            "customer" => array(
                "billing_address" => array(
                    "given_name" => $order->get_billing_first_name(),
                    "family_name" => $order->get_billing_last_name(),
                    "line1" => $order->get_billing_address_1(),
                    "line2" => $order->get_billing_address_2(),
                    "city" => $order->get_billing_city(),
                    "postal_code" => $order->get_billing_postcode(),
                    "province" => $order->get_billing_state(),
                    "country_code" => $order->get_billing_country()
                ),
                "shipping_address" => array(
                    "given_name" => $order->get_shipping_first_name(),
                    "family_name" => $order->get_shipping_last_name(),
                    "line1" => $order->get_shipping_address_1(),
                    "line2" => $order->get_shipping_address_2(),
                    "city" => $order->get_shipping_city(),
                    "postal_code" => $order->get_shipping_postcode(),
                    "province" => $order->get_shipping_state(),
                    "country_code" => $order->get_shipping_country()
                ),
                "shipping_data" => array(
                    "method" => $order->get_shipping_method() ?: 'No method selected',
                    "total" => $order->get_shipping_total(),
                    "tax" =>$order->get_shipping_tax(),
                ),
                "email" => $order->get_billing_email(),
                "locale" => "en-PE"
            ),
            "cancel_url" => wc_get_checkout_url(),
            "success_url" => $success_url,
            "merchant_locale" => "en-PE",
            "shop_domain" =>  str_replace(['http://', 'https://'], '', $shop_domain),
            "order_key" => $order_key,
            "phone" => $order->get_billing_phone() ?? '',
            "browser" => $user_agent,
            "products" => $products,
            "audit_data" => array(
                "integration_type"=> 'plugin',
                "ip"=>  $this->obtener_ip_real(),
                "user_agent" =>  $user_agent,
                "checkout_version" => $checkout_version,
                "threeds" => $culqi_3ds,
                "plugin_version" => $platform_version,
                "cms" => $platform,
                "cms_version" => WC()->version,
                "wordpress_version" => get_bloginfo( 'version' ),
                "php_version" => phpversion(),
                "name_theme"=> $mechant_theme->get( 'Name' ),
                "version_theme"=> $mechant_theme->get( 'Version' ),
                "url_theme"=> $mechant_theme->get( 'ThemeURI' ),
            ),
        );

        $this->logger->info($this->logger_module, 'Send ' . $api_url);
        $this->logger->info($this->logger_module, 'Body to send ', $body);
        $response = wp_remote_post($api_url, array(
            'method'    => 'POST',
            'body'      => wp_json_encode($body),
            'timeout'   => 45,
            'headers'   => array(
                'Content-Type' => 'application/json',
                'shopify-shop-domain' => $shop_domain,
                'authorization' => 'Bearer '. $token,
            ),
        ));

        if (is_wp_error($response)) {
            $this->logger->error($this->logger_module, 'Gateway connection error', [
                'order_id' => $order_id,
                'code'     => $response->get_error_code(),
                'message'  => $response->get_error_message(),
            ]);
            wc_add_notice(__('Payment error: Could not connect to the payment gateway.', 'culqi'), 'error');
            return;
        }


        $response_body = wp_remote_retrieve_body($response);
        $decoded = json_decode($response_body, true);
        $result = is_array($decoded) ? $decoded : [];

        $this->logger->info($this->logger_module, 'Status: ' . wp_remote_retrieve_response_code( $response ));
        $this->logger->info($this->logger_module, 'Body: ', $result);

        if (isset($result['redirect_url']) && culqi_is_valid_gateway_url($result['redirect_url'])) {
            $gateway_url = $result['redirect_url'];
            $gateway_url = add_query_arg('shop_name', urlencode(get_bloginfo('name')), $gateway_url);
        } else {
            $this->logger->warning($this->logger_module, 'Invalid gateway response - missing or untrusted redirect_url', [
                'order_id' => $order_id
            ]);
            wc_add_notice(__('Payment error: Invalid response from payment gateway.', 'culqi'), 'error');
            return;
        }

        $is_block = isset($_POST['culqi_checkout_type']) // phpcs:ignore WordPress.Security.NonceVerification.Missing
            && sanitize_text_field(wp_unslash($_POST['culqi_checkout_type'])) === 'block'; // phpcs:ignore WordPress.Security.NonceVerification.Missing

        $order->update_status('pending', __('Payment pending, redirecting to gateway.', 'culqi'));
        $order->update_meta_data('_culqi_payment_url', $gateway_url);
        $order->save();

        $this->logger->info($this->logger_module, 'Order status updated to pending', [
            'order_id' => $order_id
        ]);

        if ($is_block) {
            return array(
                'result' => 'success',
                // Sin 'redirect' — WooCommerce Blocks no redirigirá.
                // La URL se pasa via order meta + endpoint REST.
            );
        }

        return array(
            'result'     => 'success',
            'show_modal' => true,
            'redirect'   => $this->formatGatewayUrl($gateway_url)
        );
    }

    public function get_description()
    {
		$config = culqi_get_config();
        $txt = '';
        if(isset($config->payment_methods)) {
            $cleaned = stripslashes($config->payment_methods);
            $payment_methods = json_decode($cleaned, true) ?? explode(',', $config->payment_methods);
            $tarjeta = in_array('tarjeta', $payment_methods);
            $yape =	in_array('yape', $payment_methods);
            $billetera = in_array('billetera', $payment_methods);
            $bancaMovil = in_array('bancaMovil', $payment_methods);
            $agente = in_array('agente', $payment_methods);
            $cuotealo =	in_array('cuotealo', $payment_methods);
            $txtPE = '';
            if($tarjeta) {
                $txt .= 'tarjetas de débito y crédito';
            }
            if($yape) {
                if($tarjeta) {
                    $txt .= ', ';
                }
                $txt .= 'Yape';
            }
            if($billetera || $bancaMovil || $agente || $cuotealo) {
                if($tarjeta || $yape) {
                    $txt .= ', ';
                }
                $txt .= 'Cuotéalo BCP y PagoEfectivo';
                $txtPE = ' (billeteras móviles, agentes y bodegas)';
            }
            $txt = '<strong>'.$txt.'</strong>';
            $txt = $txt. $txtPE;
            $txt .= '.';
        }

		$allowed_html = array(
			'strong' => array(),
		);

        /* translators: %s refers to payment methods. */
        $translated_string = sprintf(__('Acepta pagos con %s', 'culqi'), $txt);

		return wp_kses($translated_string, $allowed_html);
	}

    public function get_icon()
    {
		?>
			<script>
				jQuery('label[for="payment_method_culqi"]').contents().filter(function() {
					return this.nodeType === 3;
				}).first().remove();
			</script>
			<style>
				span.custom-checkbox{
					width: 100%;
				}
				.wc-culqi-container {
					width: 100%;
					align-items: center;
					justify-content: space-between;

					display: inline-grid !important;
					grid-template-columns: auto auto;
    				grid-template-rows: auto;
				}
				.wc-culqi-icon-container {
					grid-row: 1;
					grid-column: 2;
					display: flex;
					justify-content: right;
				}
				.wc-culqi-icon {
    				margin-left: 8px !important;
					height: 1.3em !important;
				}
				.wc-culqi-title {
					float: none !important;
					display: inline-block;
					margin-left: 0 !important;

					grid-row: 1;
    				grid-column: 1;
				}
				div.payment_method_culqi {
					width: 100%;
				}
				div.payment_method_culqi p {
					font-size: 12px;
				}
				li.payment_method_culqi {
					flex-wrap: wrap;
					margin-top: 10px;
				}
				label[for=payment_method_culqi] ,li.payment_method_culqi {
					vertical-align: initial !important;
					width: 100%;
					display: flex !important;
					flex: 1;
				}
				@media only screen and (max-width: 480px) {
					label[for=payment_method_culqi] {
						width: 100%;
					}
				}
			</style>
		<?php
		$config = culqi_get_config();
        $payment_methods = $config->payment_methods ?? [];
        if($payment_methods) {
            $cleaned = stripslashes($config->payment_methods);
            $payment_methods = json_decode($cleaned, true) ?? explode(',', $config->payment_methods);
            $tarjeta = in_array('tarjeta', $payment_methods);
            $yape =	in_array('yape', $payment_methods);
            $billetera = in_array('billetera', $payment_methods);
            $bancaMovil = in_array('bancaMovil', $payment_methods);
            $agente = in_array('agente', $payment_methods);
            $cuotealo =	in_array('cuotealo', $payment_methods);
            $cards_img = PLUGIN_CULQI_URL . 'assets/images/cards.svg';
            $yape_img = PLUGIN_CULQI_URL . 'assets/images/yape.svg';
            $pagoefectivo_img = PLUGIN_CULQI_URL . 'assets/images/pagoefectivo.svg';

		?>

		<div class="wc-culqi-container">
             <?php //phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage ?>
			<img class="wc-culqi-title" src="<?php echo esc_url( $this->culqi_logo ); ?>" alt="<?php echo esc_attr( $this->title ); ?>" />
			<div class="wc-culqi-icon-container">
				<?php if( $tarjeta ) : ?>
                    <?php //phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage ?>
					<img class="wc-culqi-icon" src="<?php echo esc_url( $cards_img ); ?>" alt="<?php echo esc_attr( $this->payment_methods ); ?>" />
				<?php endif; ?>
				<?php if( $yape ) : ?>
                    <?php //phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage ?>
					<img class="wc-culqi-icon" src="<?php echo esc_url( $yape_img ); ?>" alt="<?php echo esc_attr( $this->payment_methods ); ?>" />
				<?php endif; ?>
				<?php if( $billetera || $bancaMovil || $agente || $cuotealo ) : ?>
                    <?php //phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage ?>
					<img class="wc-culqi-icon" src="<?php echo esc_url( $pagoefectivo_img ); ?>" alt="<?php echo esc_attr( $this->payment_methods ); ?>" />
				<?php endif; ?>
			</div>
		</div>

		<?php
        }
    }

    private function get_env()
    {
        $this->logger->debug($this->logger_module, 'Getting environment from config');
        $config = culqi_get_config();
        if(empty($config->env)) {
            $this->logger->warning($this->logger_module, 'Environment not configured, prompt shown to user');
            wc_add_notice(__('Debes guardar tu configuración.', 'culqi'), 'error');
            return false;
        }

        $env = $this->getKeyType($config->env);
        $this->logger->debug($this->logger_module, 'Environment determined', ['env' => $env]);
        return $env;
    }

    private function getKeyType(string $key): string {
        if (strpos($key, 'pk_test') === 0) {
            return TEST;
        } elseif (strpos($key, 'pk_live') === 0) {
            return LIVE;
        }
        return LIVE;
    }

    private function formatGatewayUrl(string $url): string {
        return add_query_arg(
            [
                'culqiPluginVersion' => rawurlencode(PLUGIN_VERSION),
                'culqiClientVersion' => rawurlencode((string) WC()->version),
            ],
            $url
        );
    }

    private function obtener_ip_real(): string
    {
        if (class_exists('WC_Geolocation')) {
            $wc_ip = WC_Geolocation::get_ip_address();
            if (is_string($wc_ip) && filter_var($wc_ip, FILTER_VALIDATE_IP)) {
                return $wc_ip;
            }
        }

        if (!empty($_SERVER['REMOTE_ADDR'])) {
            $remote_ip = trim(sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])));
            if (filter_var($remote_ip, FILTER_VALIDATE_IP)) {
                return $remote_ip;
            }
        }

        return 'unknown';
    }
}
