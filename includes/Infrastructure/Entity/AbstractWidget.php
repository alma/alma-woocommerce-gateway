<?php

namespace Alma\Gateway\Infrastructure\Entity;

if ( ! defined( 'ABSPATH' ) ) {
	die( 'Not allowed' ); // Exit if accessed directly.
}

use Alma\Client\Domain\Entity\WidgetInterface;
use Alma\Client\Domain\ValueObject\Environment;
use Alma\Gateway\Domain\Widget\WidgetDisplaySettings;
use Alma\Gateway\Infrastructure\Adapter\FeePlanAdapter;
use Alma\Gateway\Infrastructure\Adapter\FeePlanListAdapter;
use Alma\Plugin\Infrastructure\Adapter\FeePlanListAdapterInterface;

abstract class AbstractWidget implements WidgetInterface {

	/** @var string class used by merchant's shortcode to display widget */
	const WIDGET_CLASS = 'alma-widget';

	/** @var string Default class to display widget */
	const WIDGET_DEFAULT_CLASS = 'alma-default-widget';

	protected Environment $environment;
	protected string $merchantId;
	protected int $price;
	protected bool $displayWidget;
	protected string $language;
	protected FeePlanListAdapter $feePlanListAdapter;
	protected bool $hasExcludedCategories;
	protected WidgetDisplaySettings $displaySettings;

	public function withDisplaySettings( WidgetDisplaySettings $displaySettings ): self {
		$this->displaySettings = $displaySettings;

		return $this;
	}

	public function configure(
		FeePlanListAdapterInterface $feePlanListAdapter,
		Environment $environment,
		string $merchantId,
		int $price,
		bool $displayWidget,
		string $language,
		bool $hasExcludedCategories
	): WidgetInterface {
		$this->feePlanListAdapter    = $feePlanListAdapter;
		$this->environment           = $environment;
		$this->merchantId            = $merchantId;
		$this->price                 = $price;
		$this->displayWidget         = $displayWidget;
		$this->language              = $language;
		$this->hasExcludedCategories = $hasExcludedCategories;

		return $this;
	}

	/**
	 * Create the configuration array for the Alma widget JS implementation.
	 *
	 * @return void
	 * @see assets/js/frontend/alma-frontend-widget-implementation.js
	 */
	public function getConfiguration(): array {
		return array(
			'environment'             => $this->environment->getMode(),
			'widget_selector'         => sprintf( '.%s', self::WIDGET_CLASS ),
			'widget_default_selector' => sprintf( '.%s', self::WIDGET_DEFAULT_CLASS ),
			'merchant_id'             => $this->merchantId,
			'price'                   => $this->price,
			'language'                => $this->language,
			'fee_plan_list'           => array_map(
				function ( FeePlanAdapter $plan ) {
					return $plan->toWidgetPlan();
				},
				$this->feePlanListAdapter->getArrayCopy()
			),
			'display_settings'        => ( $this->displaySettings ?? WidgetDisplaySettings::defaults() )->toWidgetOptions(),
		);
	}
}
