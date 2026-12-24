<?php
/**
 * Registra Culqi_Integration en el PaymentMethodRegistry de WooCommerce Blocks.
 *
 * La clase Culqi_Block anterior tenía lógica duplicada: instanciaba
 * Culqi_Integration dos veces (en register_payment_method y en init_integration)
 * y usaba dos hooks distintos para lo mismo. Este archivo hace solo lo necesario.
 *
 * @package Culqi
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use Culqi\Culqi_Integration;
use Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry;

add_action(
    'woocommerce_blocks_payment_method_type_registration',
    function ( PaymentMethodRegistry $payment_method_registry ) {
        $payment_method_registry->register( new Culqi_Integration() );
    }
);

/**
 * Adjunta la URL de pago validada y el order_key en payment_details
 * de la respuesta autenticada de Store API para Block Checkout.
 */
add_action(
    'woocommerce_rest_checkout_process_payment_with_context',
    function ( $context, $result ) {
        if ( ! is_object( $context ) || ! is_object( $result ) ) {
            return;
        }
        if ( $context->payment_method !== 'culqi' || $result->status !== 'success' ) {
            return;
        }
        if ( ! method_exists( $result, 'set_payment_details' ) ) {
            return;
        }

        $order = $context->order;
        if ( ! $order || ! method_exists( $order, 'get_meta' ) ) {
            return;
        }

        $url = $order->get_meta( '_culqi_payment_url', true );
        if ( ! culqi_is_valid_gateway_url( $url ) ) {
            return;
        }

        $details = is_array( $result->payment_details ) ? $result->payment_details : [];
        $details['culqi_payment_url'] = $url;
        $details['culqi_order_key']   = (string) $order->get_order_key();
        $result->set_payment_details( $details );
    },
    20,
    2
);
