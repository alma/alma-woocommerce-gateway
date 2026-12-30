<?php

namespace Alma\Gateway\Application\Service;

if ( ! defined( 'ABSPATH' ) ) {
	die( 'Not allowed' ); // Exit if accessed directly.
}

use Alma\Client\Domain\Entity\WidgetInterface;
use Alma\Client\Domain\ValueObject\Environment;
use Alma\Gateway\Application\Exception\Service\WidgetServiceException;
use Alma\Gateway\Application\Helper\ExcludedProductsHelper;
use Alma\Gateway\Infrastructure\Adapter\FeePlanListAdapter;
use Alma\Gateway\Infrastructure\Entity\CartWidget;
use Alma\Gateway\Infrastructure\Entity\ProductWidget;
use Alma\Gateway\Infrastructure\Exception\Repository\FeePlanRepositoryException;
use Alma\Gateway\Infrastructure\Exception\Repository\ProductRepositoryException;
use Alma\Gateway\Infrastructure\Exception\Service\AssetsServiceException;
use Alma\Gateway\Infrastructure\Helper\ContextHelper;
use Alma\Gateway\Infrastructure\Repository\FeePlanRepository;
use Alma\Gateway\Infrastructure\Repository\GatewayRepository;
use Alma\Gateway\Infrastructure\Repository\ProductRepository;
use Alma\Gateway\Infrastructure\Service\AssetsService;
use Alma\Gateway\Plugin;

class WidgetService {

	/** @var ConfigService Service to manage options. */
	private ConfigService $configService;

	/** @var FeePlanRepository Fee Plan Repository */
	private FeePlanRepository $feePlanRepository;

	/** @var GatewayRepository Fee Plan Repository */
	private GatewayRepository $gatewayRepository;

	/** @var ExcludedProductsHelper */
	private ExcludedProductsHelper $excludedProductsHelper;

	/** @var ProductRepository Product Repository */
	private ProductRepository $productRepository;
	private AssetsService $assetsService;
	private WidgetDisplaySettingsService $widgetDisplaySettingsService;

	public function __construct(
		ConfigService $configService,
		FeePlanRepository $feePlanRepository,
		ProductRepository $productRepository,
		GatewayRepository $gatewayRepository,
		ExcludedProductsHelper $excludedProductsHelper,
		AssetsService $assetsService,
		WidgetDisplaySettingsService $widgetDisplaySettingsService
	) {
		$this->configService          = $configService;
		$this->feePlanRepository      = $feePlanRepository;
		$this->productRepository      = $productRepository;
		$this->gatewayRepository      = $gatewayRepository;
		$this->excludedProductsHelper = $excludedProductsHelper;
		$this->assetsService          = $assetsService;
		$this->widgetDisplaySettingsService = $widgetDisplaySettingsService;
	}

	/**
	 * Display the widget based on:
	 * - The current page type
	 * - The widget settings
	 * - The fee plans available
	 * - The excluded categories
	 *
	 * @return void
	 * @throws WidgetServiceException
	 */
	public function runWidget() {

		$environment = $this->configService->getEnvironment();
		$merchantId  = $this->configService->getMerchantId();

		// If merchant ID is not defined yet, do not display the widget
		if ( ! $merchantId ) {
			return;
		}

		try {
			$feePlanListAdapter = $this->feePlanRepository->getAll()->filterEnabled()->orderBy( $this->gatewayRepository->findOrderedAlmaGateways() );

		} catch ( FeePlanRepositoryException $e ) {
			throw new WidgetServiceException( 'Can not get Fee Plans', 0, $e );
		}
		$excludedCategories = $this->configService->getExcludedCategories();
		$language           = ContextHelper::getLanguage();

		if ( ContextHelper::isAdmin() || ContextHelper::isCartPage() ) {
			$this->displayCartWidget( $excludedCategories, $feePlanListAdapter, $environment, $merchantId,
				$language )->display();
		} elseif ( ContextHelper::isProductPage() ) {
			$this->displayProductWidget( $excludedCategories, $feePlanListAdapter, $environment, $merchantId,
				$language )->display();
		}
	}

	/**
	 * Display Cart Widget if page is cart page and widget is enabled.
	 *
	 * @return void
	 * @throws WidgetServiceException
	 */
	public function displayCartWidget( array $excludedCategories, FeePlanListAdapter $feePlanListAdapter, Environment $environment, string $merchantId, string $language ): WidgetInterface {

		// Display widget if widget is enabled and there are no excluded categories.
		$cartAdapter           = ContextHelper::getCart();
		$hasExcludedCategories = ! $this->excludedProductsHelper->canDisplayOnCartPage( $cartAdapter,
			$excludedCategories );
		$displayWidget         = $this->shouldDisplayWidget(
			$this->configService->getWidgetCartEnabled(),
			$hasExcludedCategories,
			$feePlanListAdapter
		);
		$price                 = $cartAdapter->getCartTotal();

		// Configure the widget
		/** @var CartWidget $widget */
		$widget = ( Plugin::get_container()->get( CartWidget::class ) )
			->withDisplaySettings( $this->widgetDisplaySettingsService->cartSettings() )
			->configure(
				$feePlanListAdapter,
				$environment,
				$merchantId,
				$price,
				$displayWidget,
				$language,
				$hasExcludedCategories
			);

		// Load widget assets
		try {
			$this->assetsService->registerWidgetAssets( $widget->getConfiguration() );
		} catch ( AssetsServiceException $e ) {
			throw new WidgetServiceException( 'Can not load assets', 0, $e );
		}

		return $widget;
	}

	/**
	 * Display Product Widget if page is product page and widget is enabled.
	 *
	 * @return void
	 * @throws WidgetServiceException
	 */
	public function displayProductWidget( array $excludedCategories, FeePlanListAdapter $feePlanListAdapter, Environment $environment, string $merchantId, string $language ): WidgetInterface {

		// Get the product
		try {
			$product = $this->productRepository->getById( ContextHelper::getCurrentProductId() );
		} catch ( ProductRepositoryException $e ) {
			throw new WidgetServiceException( 'Can not find Product', 0, $e );
		}

		// Display widget if widget is enabled and there are no excluded categories.
		$hasExcludedCategories = ! $this->excludedProductsHelper->canDisplayOnProductPage( $product,
			$excludedCategories );
		$displayWidget         = $this->shouldDisplayWidget(
			$this->configService->getWidgetProductEnabled(),
			$hasExcludedCategories,
			$feePlanListAdapter
		);
		$price                 = $product->getPrice();

		// Configure the widget
		/** @var ProductWidget $widget */
		$widget = ( Plugin::get_container()->get( ProductWidget::class ) )
			->withDisplaySettings( $this->widgetDisplaySettingsService->productSettings() )
			->configure(
				$feePlanListAdapter,
				$environment,
				$merchantId,
				$price,
				$displayWidget,
				$language,
				$hasExcludedCategories
			);

		// Load widget assets
		try {
			$this->assetsService->registerWidgetAssets( $widget->getConfiguration() );
		} catch ( AssetsServiceException $e ) {
			throw new WidgetServiceException( 'Can not register Widget', 0, $e );
		}

		return $widget;
	}

	/**
	 * Check if the widget should be displayed based on the settings and excluded categories.
	 *
	 * @param bool               $widgetEnabled Whether the widget is enabled in settings.
	 * @param bool               $excludedCategoriesStatus Whether there are excluded categories.
	 * @param FeePlanListAdapter $feePlanList The list of fee plans.
	 *
	 * @return bool True if the widget should be displayed, false otherwise.
	 */
	private function shouldDisplayWidget( bool $widgetEnabled, bool $excludedCategoriesStatus, FeePlanListAdapter $feePlanList ): bool {
		return $widgetEnabled && ! $excludedCategoriesStatus && count( $feePlanList ) > 0;
	}
}
