(function () {
    'use strict';

    const FIELD_PREFIX = 'woocommerce_alma_config_gateway_widget_';
    const TARGETS = ['product', 'cart'];
    const SETTINGS_DEBOUNCE_MS = 150;
    const PINNED_PREVIEW_GAP_PX = 16;

    let previewConfig = null;
    let widgetsController = null;
    const lastRenderKeys = {};
    const renderTimers = {};

    function readPreviewConfig() {
        const configScriptTag = document.getElementById('alma-widget-preview-config');
        if (!configScriptTag) {
            return null;
        }
        try {
            return JSON.parse(configScriptTag.textContent || 'null');
        } catch (e) {
            return null;
        }
    }

    function previewBlock(target) {
        return document.querySelector('[data-alma-preview="' + target + '"]');
    }

    function settingField(target, setting) {
        return document.getElementById(FIELD_PREFIX + target + '_' + setting);
    }

    function isChecked(target, setting) {
        const checkbox = settingField(target, setting);
        return checkbox !== null && checkbox.checked;
    }

    function widgetOptions(target) {
        const delay = settingField(target, 'transition_delay');
        const options = {
            monochrome: isChecked(target, 'monochrome'),
            hideBorder: isChecked(target, 'hide_border'),
            transitionDelay: isChecked(target, 'animation') && delay !== null
                ? Math.round(parseFloat(delay.value) * 1000)
                : -1,
            hideIfNotEligible: isChecked(target, 'hide_if_not_eligible'),
        };
        const cards = Array.prototype.map.call(
            document.querySelectorAll('input[name="' + FIELD_PREFIX + target + '_cards[]"]:checked'),
            function (cardCheckbox) {
                return cardCheckbox.value;
            }
        );
        if (cards.length > 0) {
            options.cards = cards;
        }
        return options;
    }

    function formatAmount(amountCents) {
        const amount = amountCents / 100;
        try {
            return amount.toLocaleString(previewConfig.locale || undefined, {
                style: 'currency',
                currency: previewConfig.currency,
                maximumFractionDigits: 0,
            });
        } catch (e) {
            return amount + ' ' + previewConfig.currency;
        }
    }

    function refreshAmountOutput(amountRange) {
        const amountOutput = amountRange.parentElement.querySelector('[data-alma-preview-amount-output]');
        if (amountOutput) {
            amountOutput.textContent = formatAmount(parseInt(amountRange.value, 10));
        }
    }

    function render(target) {
        const block = previewBlock(target);
        if (!block || block.hidden || widgetsController === null) {
            return;
        }
        const options = widgetOptions(target);
        const amountRange = block.querySelector('[data-alma-preview-amount]');
        const purchaseAmount = parseInt(amountRange.value, 10);
        const renderKey = purchaseAmount + '|' + JSON.stringify(options);
        if (lastRenderKeys[target] === renderKey) {
            return;
        }
        widgetsController.add(Alma.Widgets.PaymentPlans, Object.assign({
            container: '#alma-widget-preview-' + target,
            purchaseAmount: purchaseAmount,
            plans: previewConfig.plans,
            locale: previewConfig.locale,
        }, options));
        lastRenderKeys[target] = renderKey;
    }

    function scheduleRender(target) {
        window.clearTimeout(renderTimers[target]);
        renderTimers[target] = window.setTimeout(function () {
            render(target);
        }, SETTINGS_DEBOUNCE_MS);
    }

    function targetOfSettingsField(field) {
        if (!field.id && !field.name) {
            return null;
        }
        const match = (field.id || field.name).match(/^woocommerce_alma_config_gateway_widget_(product|cart)_/);
        return match ? match[1] : null;
    }

    function onSettingsEdited(event) {
        if (event.target.matches('[data-alma-preview-amount]')) {
            return;
        }
        const target = targetOfSettingsField(event.target);
        if (target === 'product') {
            scheduleRender('product');
            // While the cart uses the product settings, its fields follow the product ones.
            scheduleRender('cart');
        } else if (target !== null) {
            scheduleRender(target);
        }
    }

    function onSameAsProductChanged(event) {
        if (event.target.id !== FIELD_PREFIX + 'cart_same_as_product') {
            return;
        }
        const cartPreview = previewBlock('cart');
        if (!cartPreview) {
            return;
        }
        cartPreview.hidden = event.target.checked;
        delete lastRenderKeys.cart;
        if (event.target.checked) {
            document.getElementById('alma-widget-preview-cart').innerHTML = '';
        } else {
            scheduleRender('cart');
        }
    }

    function onAmountMoved(event) {
        if (event.target.matches('[data-alma-preview-amount]')) {
            refreshAmountOutput(event.target);
        }
    }

    function onAmountReleased(event) {
        if (!event.target.matches('[data-alma-preview-amount]')) {
            return;
        }
        render(event.target.closest('[data-alma-preview]').getAttribute('data-alma-preview'));
    }

    // The WordPress admin bar is fixed at the top: a pinned preview must sit below it.
    function pinPreviewsBelowAdminBar() {
        const adminBar = document.getElementById('wpadminbar');
        const adminBarHeight = adminBar && getComputedStyle(adminBar).position === 'fixed' ? adminBar.offsetHeight : 0;
        document.querySelectorAll('[data-alma-preview]').forEach(function (preview) {
            preview.style.top = adminBarHeight + PINNED_PREVIEW_GAP_PX + 'px';
        });
    }

    function start() {
        previewConfig = readPreviewConfig();
        if (previewConfig === null || typeof Alma === 'undefined' || !Alma.Widgets) {
            return;
        }
        widgetsController = Alma.Widgets.initialize(
            previewConfig.merchantId,
            previewConfig.mode === 'live' ? Alma.ApiMode.LIVE : Alma.ApiMode.TEST
        );
        document.querySelectorAll('[data-alma-preview-amount]').forEach(refreshAmountOutput);

        document.addEventListener('input', onSettingsEdited);
        document.addEventListener('change', onSettingsEdited);
        document.addEventListener('change', onSameAsProductChanged);
        document.addEventListener('input', onAmountMoved);
        document.addEventListener('change', onAmountReleased);

        pinPreviewsBelowAdminBar();
        window.addEventListener('resize', pinPreviewsBelowAdminBar);

        TARGETS.forEach(render);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
