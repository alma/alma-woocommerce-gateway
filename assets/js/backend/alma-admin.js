/* global woocommerce_admin */
(function ($) {
    $(function () {
        // Toggle fee plans on/off.
        $('.wc_gateways').on(
            'click',
            '.wc-alma-toggle-fee-plan-enabled',
            function () {
                const click = $(this),
                    row = click.closest('tr'),
                    toggle = row.find('.woocommerce-input-toggle'),
                    hiddenInput = row.find('input[type="hidden"]');

                // Loading state
                toggle.addClass('woocommerce-input-toggle--loading');

                // What's the current state?
                const isEnabled = hiddenInput.val();
                const newValue = isEnabled === '1' ? '0' : '1';

                // Toggle state
                if ('1' === newValue) {
                    toggle.removeClass(
                        'woocommerce-input-toggle--enabled, woocommerce-input-toggle--disabled'
                    );
                    toggle.addClass(
                        'woocommerce-input-toggle--enabled'
                    );
                    toggle.removeClass(
                        'woocommerce-input-toggle--loading'
                    );
                } else {
                    toggle.removeClass(
                        'woocommerce-input-toggle--enabled, woocommerce-input-toggle--disabled'
                    );
                    toggle.addClass(
                        'woocommerce-input-toggle--disabled'
                    );
                    toggle.removeClass(
                        'woocommerce-input-toggle--loading'
                    );
                }
                hiddenInput.val(newValue);
                $(".woocommerce-save-button").removeAttr("disabled");

                return false;
            }
        );
    });

})(jQuery);

jQuery(document).ready(function ($) {
    // Transform checkboxes with class 'wc-alma-toggle-enabled' into toggles
    $('.wc-alma-toggle-enabled').each(function () {
        const $checkbox = $(this);
        const isChecked = $checkbox.is(':checked');

        // Create toggle wrapper
        const $label = $checkbox.closest('label');
        $checkbox.hide();

        // Create toggle element
        const toggleClass = isChecked
            ? 'woocommerce-input-toggle woocommerce-input-toggle--enabled'
            : 'woocommerce-input-toggle woocommerce-input-toggle--disabled';

        const $toggle = $('<span class="' + toggleClass + '"></span>');

        // Insert toggle before label text
        $label.prepend($toggle);

        // The checkbox can also change from its label or from another script.
        $checkbox.on('change', function () {
            const checked = $checkbox.is(':checked');
            $toggle
                .toggleClass('woocommerce-input-toggle--enabled', checked)
                .toggleClass('woocommerce-input-toggle--disabled', !checked);
        });

        $toggle.on('click', function (e) {
            e.preventDefault();
            $checkbox.prop('checked', !$checkbox.is(':checked'));
            // A native event, so that listeners added outside jQuery hear it too.
            $checkbox[0].dispatchEvent(new Event('change', { bubbles: true }));
        });
    });
});

add_button_show_pwd('woocommerce_alma_config_gateway_live_api_key');
add_button_show_pwd('woocommerce_alma_config_gateway_test_api_key');

function add_button_show_pwd(button_name) {
    var button = jQuery('#' + button_name);
    button.after('<button type="button" class="button button-secondary wp-hide-pw hide-if-no-js" data-toggle="0" aria-label="Show password" onclick="toggle_pwd_field(\'' + button_name + '\')"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></button>')

}

function toggle_pwd_field(field) {
    var pass_id = jQuery('input[name="' + field + '"]').attr("id");
    var x = document.getElementById(pass_id);
    if (x.type === "password") {
        x.type = "text";
    } else {
        x.type = "password";
    }
}

jQuery(function ($) {
    const fieldPrefix = '#woocommerce_alma_config_gateway_';
    const $sameAsProduct = $(fieldPrefix + 'widget_cart_same_as_product');

    $('input[type="range"].alma-widget-product-display-setting, input[type="range"].alma-widget-cart-display-setting').each(function () {
        const $range = $(this);
        const $value = $('<output class="alma-widget-range-value"></output>').text($range.val());
        $range.after($value);
        $range.on('input change', function () {
            $value.text($range.val());
        });
    });

    function copyProductSettingsToCart() {
        $('.alma-widget-product-display-setting').each(function () {
            const $product = $(this);
            const $cart = $('#' + this.id.replace('widget_product_', 'widget_cart_'));
            if ($product.is(':checkbox')) {
                $cart.prop('checked', $product.is(':checked'));
                $cart[0].dispatchEvent(new Event('change', { bubbles: true }));
            } else {
                $cart.val($product.val()).trigger('change');
            }
        });
    }

    function toggleRows() {
        const cartApart = $sameAsProduct.length > 0 && !$sameAsProduct.is(':checked');
        $('.alma-widget-cart-display-setting').closest('tr').toggle(cartApart);
        ['product', 'cart'].forEach(function (widget) {
            const $animation = $(fieldPrefix + 'widget_' + widget + '_animation');
            const shown = $animation.is(':checked') && (widget === 'product' || cartApart);
            $(fieldPrefix + 'widget_' + widget + '_transition_delay').closest('tr').toggle(shown);
        });
    }

    $sameAsProduct.on('change', function () {
        if (!$sameAsProduct.is(':checked')) {
            copyProductSettingsToCart();
        }
        toggleRows();
    });
    $(fieldPrefix + 'widget_product_animation, ' + fieldPrefix + 'widget_cart_animation').on('change', toggleRows);

    toggleRows();
});
