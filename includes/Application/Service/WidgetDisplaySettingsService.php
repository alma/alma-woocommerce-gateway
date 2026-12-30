<?php

namespace Alma\Gateway\Application\Service;

if ( ! defined( 'ABSPATH' ) ) {
	die( 'Not allowed' ); // Exit if accessed directly.
}

use Alma\Gateway\Application\Port\WidgetDisplaySettingsRepositoryInterface;
use Alma\Gateway\Domain\Widget\WidgetDisplaySettings;

class WidgetDisplaySettingsService {

	private WidgetDisplaySettingsRepositoryInterface $repository;

	public function __construct( WidgetDisplaySettingsRepositoryInterface $repository ) {
		$this->repository = $repository;
	}

	public function productSettings(): WidgetDisplaySettings {
		return $this->repository->load()->productSettings();
	}

	public function cartSettings(): WidgetDisplaySettings {
		return $this->repository->load()->cartSettings();
	}

	/**
	 * @return array{widget_product_settings: array<string, mixed>, widget_cart_same_as_product: bool, widget_cart_settings: array<string, mixed>}
	 */
	public function cmsFeatures(): array {
		$configuration = $this->repository->load();

		return array(
			'widget_product_settings'     => $configuration->productSettings()->toCmsFeatures(),
			'widget_cart_same_as_product' => $configuration->isCartSameAsProduct(),
			'widget_cart_settings'        => $configuration->cartSettings()->toCmsFeatures(),
		);
	}
}
