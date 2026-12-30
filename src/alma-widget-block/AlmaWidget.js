import {useEffect} from '@wordpress/element';
import {useSelect} from '@wordpress/data';

/**
 * Alma Widget Component.
 * Displays the Alma payment widget if it can be displayed.
 * Settings (almaSettings) comes from WidgetBlock::get_script_data()
 * @see includes/Infrastructure/Block/Widget/WidgetBlock.php
 *
 * @returns {JSX.Element|null}
 * @constructor
 */
const AlmaWidget = () => {
    const almaSettings = window.wc.wcSettings.getSetting(`alma-widget-block_data`, null);
    if (!almaSettings.can_be_displayed) {
        return null;
    }
    if (almaSettings.is_excluded_categories) {
        let message = almaSettings.excluded_categories_message;
        let logoUrl = almaSettings.url_alma_logo;
        return <div id="alma-widget-excluded" className="alma-widget-excluded">
            <img src={logoUrl} alt="Alma Logo" className="alma-logo-excluded-categories"/>
            {message}
        </div>;
    }
    const {CART_STORE_KEY} = window.wc.wcBlocksData

    const total = useSelect((select) => {
        const cartTotals = select(CART_STORE_KEY)?.getCartTotals();
        if (!cartTotals) return 0;
        return Math.round(parseInt(cartTotals.total_price || 0, 10) * Math.pow(10, 2 - (cartTotals.currency_minor_unit || 0)));
    }, []);

    useEffect(() => {
        if (!total) return;

        const almaWidgetDivId = "alma-widget";

        function addAlmaWidget() {
            const almaSettings = window.wc.wcSettings.getSetting(`alma-widget-block_data`, null);
            if (!almaSettings) return;

            let widget = Alma.Widgets.initialize(
                almaSettings.merchant_id,
                Alma.ApiMode[almaSettings.environment],
            );

            widget.add(Alma.Widgets.PaymentPlans, {
                container: '.' + almaWidgetDivId,
                purchaseAmount: total,
                locale: almaSettings.locale,
                ...almaSettings.display_settings,
                plans: almaSettings.plans.map(plan => ({
                    installmentsCount: plan.installmentsCount,
                    minAmount: plan.minAmount,
                    maxAmount: plan.maxAmount,
                    deferredDays: plan.deferredDays,
                    deferredMonths: plan.deferredMonths
                })),
            });
        }

        if (window.Alma && window.wc) {
            addAlmaWidget();
        }
    }, [total]);

    return <div class="alma-widget"></div>;
};

export default AlmaWidget;
