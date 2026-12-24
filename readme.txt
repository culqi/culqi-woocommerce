=== Culqi ===
Contributors: culqionline
Tags: culqi, checkout, payment method, woocommerce, peru
Donate link: https://culqi.com/
Requires at least: 5.0
Tested up to: 7.0
Stable tag: 4.1.2
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: culqi
Domain Path: /languages

Accept payments with debit and credit cards, Yape, Cuotéalo BCP, and PagoEfectivo on WooCommerce.

== Description ==
Spanish: https://github.com/culqi/culqi-woocommerce

Sell securely and steadily with our CulqiOnline payment gateway from your online store! We accept all cards, PagoEfectivo, major mobile wallets, and Cuotéalo BCP so your clients have all payment methods available in a single checkout.

= Benefits =

* **Integrate in a few steps:** Enter your CulqiPanel credentials and choose the environment where you will activate the checkout. Test as many times as you need in the integration environment with our test cards.
* **Stability and security:** PCI-DSS certification and double security layer with our antifraud engine and 3DS authentication.
* Personalize your checkout with your business logo and colors.
* Control your sales through CulqiPanel.
* Better shopping experience for your customers with our new checkout version on desktop and mobile.

= Features =

Start your Culqi plugin configuration by activating Culqi Checkout. Select the environment and enter your CulqiPanel credentials. Your keys will be loaded automatically.

Available payment methods:

* Credit and debit cards
* Yape payment button
* Mobile wallets (QR code)
* Mobile or internet banking / Agents (CIP code)
* Cuotéalo BCP (installments)

With this plugin you can:

* Manage charges
* Manage payment orders (PagoEfectivo, Mobile Wallets, Cuotéalo)
* Activate Culqi checkout as a payment method
* Process refunds with one click from WooCommerce orders
* Have an activity log for each WooCommerce order
* Customize your checkout with your brand colors and logo

== Installation ==

1. Go to **Plugins → Add New** in your WordPress dashboard
2. Search for **Culqi** and click Install
3. Activate the plugin
4. Go to **WooCommerce → Settings → Culqi**
5. Activate Culqi Checkout, select your environment (test/live), and enter your CulqiPanel credentials
6. Select the payment methods you want to offer
7. Customize the checkout with your brand colors and logo
8. Save your changes

For help, contact: team.integration@culqi.com or WhatsApp: 996373833

== FAQ ==

= How do I get Culqi keys? =

Register at [https://www.culqi.com/](https://www.culqi.com/) to get your public and private keys.

= Is it compatible with WooCommerce? =

Yes, you can process payments, orders, and refunds using WooCommerce.

= Can I use PagoEfectivo, Mobile Wallets, and Cuotéalo? =

Yes. These require purchase orders, which are generated automatically. You must configure a webhook to receive payment notifications.

= How do I configure the webhook? =

1. Go to CulqiPanel → Events → Webhooks
2. Select the event: `order.status.changed`
3. Set the URL to: `https://yourdomain.com/fullculqi-api/webhooks`

== Screenshots ==

1. Plugin configuration
2. Checkout customization
3. Payment charges
4. Order management
5. Webhook configuration

== Changelog ==

= 4.1.2 =
* Hardened postMessage origin, source, and redirect URL validation in admin and checkout
* Enforced strict HTTPS and allowed Culqi domain validation for gateway and iframe URLs
* Secured Block Checkout payment URL retrieval using Store API payment_details and order_key verification
* Scoped admin scripts to Culqi/WooCommerce settings pages with dedicated nonces per action and config key validation
* Added payment method and status transition guards in the order update webhook
* Masked PII and sensitive URL query parameters in debug logs and fixed error handling edge cases

= 4.1.1 =
* Store name is now displayed in the checkout
* Bug fixes for the new WooCommerce Block Checkout
* Added a fallback to render the checkout when the theme overrides WooCommerce hooks
* Added success_url so customers return to the order received page after payment
* Hardened merchant configuration persistence and access control
* Prevented duplicate requests and duplicate modal markup in classic checkout
* Block Checkout payment URL is now built using the URL API

= 4.1.0 =
* Full compatibility with WooCommerce Block Checkout (Cart/Checkout Blocks)
* Dynamic payment method icons (cards, Yape, PagoEfectivo) in block checkout
* REST API endpoint to retrieve payment URL from order meta for block checkout flow
* iframe payment modal now works on both classic and block checkout
* Confirmed payments now use WooCommerce native payment_complete() flow, with idempotency to avoid duplicate processing and stock reduction
* Improved webhook status validation

= 4.0.1 =
* Add build script with versioned ZIP output
* Add bilingual readme (English/Spanish)
* Add local screenshots for documentation
* Update README with installation options

= 4.0.0 =
* Updated to WooCommerce latest version
* Improved checkout experience

= 1.0.0 =
* Initial release
* Custom Checkout V4
* 3DS support

== Upgrade Notice ==

This plugin requires WooCommerce 2.6.11 or higher.
