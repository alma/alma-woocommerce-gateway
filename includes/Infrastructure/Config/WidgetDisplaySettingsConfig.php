<?php

namespace Alma\Gateway\Infrastructure\Config;

if ( ! defined( 'ABSPATH' ) ) {
	die( 'Not allowed' ); // Exit if accessed directly.
}

use Alma\Gateway\Domain\Widget\WidgetDisplaySettings;

class WidgetDisplaySettingsConfig {

	public const PRODUCT_PREFIX = 'widget_product_';
	public const CART_PREFIX    = 'widget_cart_';

	public const CART_SAME_AS_PRODUCT = 'widget_cart_same_as_product';

	public const MONOCHROME           = 'monochrome';
	public const HIDE_BORDER          = 'hide_border';
	public const ANIMATION            = 'animation';
	public const TRANSITION_DELAY     = 'transition_delay';
	public const HIDE_IF_NOT_ELIGIBLE = 'hide_if_not_eligible';
	public const CARDS                = 'cards';

	public const CSS_CLASS_PRODUCT = 'alma-widget-product-display-setting';
	public const CSS_CLASS_CART    = 'alma-widget-cart-display-setting';
	private const TOGGLE_CSS_CLASS = 'wc-alma-toggle-enabled';

	public static function product(): array {
		return self::fields( self::PRODUCT_PREFIX, self::CSS_CLASS_PRODUCT );
	}

	public static function cart(): array {
		return array_merge(
			array(
				self::CART_SAME_AS_PRODUCT => array(
					'title'    => __( 'Cart widget display', 'alma-gateway-for-woocommerce' ),
					'type'     => 'checkbox',
					'label'    => __( 'Use the same configuration as the product widget', 'alma-gateway-for-woocommerce' ),
					'default'  => 'yes',
					'desc_tip' => false,
					'class'    => self::TOGGLE_CSS_CLASS,
				),
			),
			self::fields( self::CART_PREFIX, self::CSS_CLASS_CART )
		);
	}

	private static function fields( string $prefix, string $cssClass ): array {
		$defaults = WidgetDisplaySettings::defaults();

		$fields = array(
			$prefix . self::MONOCHROME           => array(
				'title'   => __( 'Monochrome', 'alma-gateway-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Display the widget in black and white', 'alma-gateway-for-woocommerce' ),
				'default' => self::checkbox( $defaults->isMonochrome() ),
			),
			$prefix . self::HIDE_BORDER          => array(
				'title'   => __( 'Border', 'alma-gateway-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Hide the widget border', 'alma-gateway-for-woocommerce' ),
				'default' => self::checkbox( $defaults->hidesBorder() ),
			),
			$prefix . self::ANIMATION            => array(
				'title'   => __( 'Animation', 'alma-gateway-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Go through the payment plans automatically', 'alma-gateway-for-woocommerce' ),
				'default' => self::checkbox( $defaults->isAnimated() ),
			),
			$prefix . self::TRANSITION_DELAY     => array(
				'title'             => __( 'Animation delay (seconds)', 'alma-gateway-for-woocommerce' ),
				'type'              => 'range',
				'default'           => (string) $defaults->delay(),
				// At its usual 400 px, the range pushes the labels column aside when its row shows up.
				'css'               => 'width: calc(100% - 4em); max-width: 400px;',
				'custom_attributes' => array(
					'min'  => (string) WidgetDisplaySettings::MIN_DELAY,
					'max'  => (string) WidgetDisplaySettings::MAX_DELAY,
					'step' => (string) WidgetDisplaySettings::DELAY_STEP,
				),
			),
			$prefix . self::HIDE_IF_NOT_ELIGIBLE => array(
				'title'   => __( 'Not eligible', 'alma-gateway-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Hide the widget when no payment plan is eligible', 'alma-gateway-for-woocommerce' ),
				'default' => self::checkbox( $defaults->hidesIfNotEligible() ),
			),
			$prefix . self::CARDS                => array(
				'title'   => __( 'Card logos', 'alma-gateway-for-woocommerce' ),
				'type'    => 'card_logos',
				'options' => self::cardLabels(),
				'default' => $defaults->cards(),
			),
		);

		foreach ( $fields as $key => $field ) {
			$fields[ $key ]['class']    = in_array( $field['type'], array( 'checkbox', 'card_logos' ), true ) ? $cssClass . ' ' . self::TOGGLE_CSS_CLASS : $cssClass;
			$fields[ $key ]['desc_tip'] = false;
		}

		return $fields;
	}

	/** @return array<string, string> */
	private static function cardLabels(): array {
		return array(
			'cb'         => 'CB',
			'visa'       => 'Visa',
			'amex'       => 'American Express',
			'mastercard' => 'Mastercard',
		);
	}

	private static function checkbox( bool $checked ): string {
		return $checked ? 'yes' : 'no';
	}
}
