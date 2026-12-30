<?php

namespace Alma\Gateway\Domain\Widget;

if ( ! defined( 'ABSPATH' ) ) {
	die( 'Not allowed' ); // Exit if accessed directly.
}

final class WidgetDisplayConfiguration {

	private WidgetDisplaySettings $productSettings;
	private bool $cartSameAsProduct;
	private WidgetDisplaySettings $cartSettings;

	public function __construct(
		WidgetDisplaySettings $productSettings,
		bool $cartSameAsProduct,
		WidgetDisplaySettings $cartSettings
	) {
		$this->productSettings   = $productSettings;
		$this->cartSameAsProduct = $cartSameAsProduct;
		$this->cartSettings      = $cartSameAsProduct ? $productSettings : $cartSettings;
	}

	public static function defaults(): self {
		return new self( WidgetDisplaySettings::defaults(), true, WidgetDisplaySettings::defaults() );
	}

	public function productSettings(): WidgetDisplaySettings {
		return $this->productSettings;
	}

	public function isCartSameAsProduct(): bool {
		return $this->cartSameAsProduct;
	}

	public function cartSettings(): WidgetDisplaySettings {
		return $this->cartSettings;
	}
}
