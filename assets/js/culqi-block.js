/**
 * Culqi — integración con el WooCommerce Block Checkout.
 *
 * @package Culqi
 */

(function () {
    'use strict';

    const registerPaymentMethod = window.wc.wcBlocksRegistry.registerPaymentMethod;
    const getSetting            = window.wc.wcSettings.getSetting;
    const createElement         = window.wp.element.createElement;
    const useEffect             = window.wp.element.useEffect;
    const decodeEntities        = window.wp.htmlEntities.decodeEntities;

    const settings       = getSetting('culqi_data', {});
    const label          = decodeEntities(settings.title || 'Culqi');
    const description    = decodeEntities(settings.description || '');
    const icons          = settings.icons || [];
    const logoUrl        = settings.logo_url || '';
    const allowedDomains = Array.isArray(settings.allowed_domains) && settings.allowed_domains.length > 0
        ? settings.allowed_domains
        : ['culqi.com'];

    function isValidCulqiUrl(url) {
        if (typeof url !== 'string' || !url.trim()) {
            return false;
        }

        try {
            const parsed = new URL(url);
            if (parsed.protocol !== 'https:' || parsed.username || parsed.password) {
                return false;
            }
            const host = parsed.hostname.toLowerCase();
            return allowedDomains.some(function (domain) {
                const normalized = String(domain || '').toLowerCase();
                return normalized && (host === normalized || host.endsWith('.' + normalized));
            });
        } catch (error) {
            console.warn('[Culqi Block] URL de pasarela inválida:', error);
            return false;
        }
    }

    function getPaymentDetail(paymentDetails, key) {
        if (!paymentDetails) {
            return '';
        }
        if (Array.isArray(paymentDetails)) {
            const entry = paymentDetails.find(function (item) {
                return item && item.key === key;
            });
            return entry && typeof entry.value === 'string' ? entry.value : '';
        }
        if (typeof paymentDetails === 'object' && typeof paymentDetails[key] === 'string') {
            return paymentDetails[key];
        }
        return '';
    }

    function getStoreOrderKey() {
        try {
            const select = window.wp && window.wp.data && window.wp.data.select;
            if (typeof select !== 'function') {
                return '';
            }
            const store = select('wc/store/checkout');
            if (store && typeof store.getOrderKey === 'function') {
                return store.getOrderKey() || '';
            }
        } catch (error) {
            console.warn('[Culqi Block] No se pudo obtener orderKey del store:', error);
            return '';
        }
        return '';
    }

    function abrirModalCulqi(url) {
        if (!isValidCulqiUrl(url)) {
            console.error('[Culqi Block] URL de pago rechazada por origen inválido');
            return;
        }

        // Fallback: crear modal dinámicamente si no existe (theme conflict)
        if (typeof window.culqiEnsureModal === 'function') {
            window.culqiEnsureModal('#');
        }

        const modal  = document.getElementById('order-created-modal');
        const iframe = modal && modal.querySelector('iframe');

        if (!modal || !iframe) {
            console.error('[Culqi Block] Modal #order-created-modal no encontrado. Redirigiendo...');
            window.location.href = url;
            return;
        }

        iframe.src = url;
        modal.style.display = 'flex';
        document.body.classList.add('no-scroll');
    }

    function CulqiLabel(props) {
        const PaymentMethodLabel = props.components.PaymentMethodLabel;

        return createElement(
            'span',
            {
                style: {
                    display:        'flex',
                    alignItems:     'center',
                    justifyContent: 'space-between',
                    width:          '100%',
                },
            },
            createElement(
                'span',
                { style: { display: 'flex', alignItems: 'center', gap: '6px' } },
                logoUrl
                    ? createElement('img', {
                        src:   logoUrl,
                        alt:   'Culqi',
                        style: { height: '22px', verticalAlign: 'middle' },
                      })
                    : null,
                createElement(PaymentMethodLabel, { text: label })
            ),
            icons.length > 0
                ? createElement(
                    'span',
                    { style: { display: 'flex', alignItems: 'center', gap: '4px' } },
                    icons.map(function (icon) {
                        return createElement('img', {
                            key:   icon.id,
                            src:   icon.src,
                            alt:   icon.alt,
                            style: { height: '22px' },
                        });
                    })
                  )
                : null
        );
    }

    function CulqiContent(props) {
        const eventRegistration           = props.eventRegistration;
        const emitResponse                = props.emitResponse;
        const onPaymentSetup              = eventRegistration.onPaymentSetup;
        const onAfterProcessingWithSuccess = eventRegistration.onCheckoutAfterProcessingWithSuccess;

        useEffect(function () {
            const unsubscribe = onPaymentSetup(function () {
                return {
                    type: emitResponse.responseTypes.SUCCESS,
                    meta: {
                        paymentMethodData: {
                            culqi_checkout_type: 'block',
                        },
                    },
                };
            });

            return unsubscribe;
        }, [onPaymentSetup, emitResponse.responseTypes.SUCCESS]);

        useEffect(function () {
            const unsubscribe = onAfterProcessingWithSuccess(function (checkoutResponse) {
                const redirectUrl = checkoutResponse && checkoutResponse.redirectUrl;
                const orderId     = checkoutResponse && checkoutResponse.orderId;
                const paymentDetails =
                    checkoutResponse &&
                    checkoutResponse.processingResponse &&
                    checkoutResponse.processingResponse.paymentDetails;

                // Flujo principal: URL devuelta en la respuesta autenticada de Store API
                const paymentUrlFromDetails = getPaymentDetail(paymentDetails, 'culqi_payment_url');
                if (isValidCulqiUrl(paymentUrlFromDetails)) {
                    abrirModalCulqi(paymentUrlFromDetails);
                    return { type: emitResponse.responseTypes.SUCCESS };
                }

                // Fallback: si hay redirectUrl (puede llegar del Store API)
                if (redirectUrl && redirectUrl !== window.location.href) {
                    if (isValidCulqiUrl(redirectUrl)) {
                        abrirModalCulqi(redirectUrl);
                        return { type: emitResponse.responseTypes.SUCCESS };
                    }
                    console.warn('[Culqi Block] redirect_url inválida:', redirectUrl);
                }

                // Fallback REST autenticado con order_key
                const orderKey =
                    getPaymentDetail(paymentDetails, 'culqi_order_key') ||
                    (checkoutResponse && checkoutResponse.orderKey) ||
                    getStoreOrderKey();

                if (orderId && orderKey) {
                    const paymentUrl = new URL(settings.ajax_url);
                    paymentUrl.searchParams.append('order_id', orderId);
                    paymentUrl.searchParams.append('order_key', orderKey);
                    fetch(paymentUrl.toString())
                        .then(function (r) { return r.json(); })
                        .then(function (data) {
                            if (data && isValidCulqiUrl(data.url)) {
                                abrirModalCulqi(data.url);
                            } else {
                                console.error('[Culqi Block] No se obtuvo URL de pago válida');
                            }
                        })
                        .catch(function (err) {
                            console.error('[Culqi Block] Error al obtener URL de pago:', err);
                        });
                }

                return { type: emitResponse.responseTypes.SUCCESS };
            });

            return unsubscribe;
        }, [onAfterProcessingWithSuccess, emitResponse.responseTypes.SUCCESS]);

        return createElement(
            'div',
            { className: 'wc-culqi-block-content' },
            description
                ? createElement('p', { style: { margin: '8px 0 0', fontSize: '14px' } }, description)
                : null
        );
    }

    // Componente: Edit (preview en el editor de Gutenberg)

    function CulqiEdit() {
        return createElement(
            'div',
            { style: { padding: '8px', fontSize: '13px', color: '#777' } },
            description || 'Culqi — tarjetas, Yape, PagoEfectivo'
        );
    }

    // Registro del método de pago

    registerPaymentMethod({
        name:    'culqi',

        label:   createElement(CulqiLabel, null),

        content: createElement(CulqiContent, null),

        edit:    createElement(CulqiEdit, null),

        ariaLabel: label,

        canMakePayment: function () {
            return true;
        },

        supports: {
            features: settings.supports || ['products'],
        },
    });

})();
