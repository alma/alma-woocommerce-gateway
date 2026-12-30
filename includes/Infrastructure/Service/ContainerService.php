<?php

namespace Alma\Gateway\Infrastructure\Service;

if ( ! defined( 'ABSPATH' ) ) {
	die( 'Not allowed' ); // Exit if accessed directly.
}

use Alma\Client\Application\ClientConfiguration;
use Alma\Client\Application\CurlClient;
use Alma\Client\Application\Endpoint\ConfigurationEndpoint;
use Alma\Client\Application\Endpoint\DataExportEndpoint;
use Alma\Client\Application\Endpoint\EligibilityEndpoint;
use Alma\Client\Application\Endpoint\MerchantEndpoint;
use Alma\Client\Application\Endpoint\OrderEndpoint;
use Alma\Client\Application\Endpoint\PaymentEndpoint;
use Alma\Client\Application\Endpoint\ShareOfCheckoutEndpoint;
use Alma\Client\Application\Endpoint\WebhookEndpoint;
use Alma\Gateway\Application\Helper\EncryptorHelper;
use Alma\Gateway\Application\Helper\ExcludedProductsHelper;
use Alma\Gateway\Application\Helper\IpnHelper;
use Alma\Gateway\Application\Helper\L10nHelper;
use Alma\Gateway\Application\Helper\RequirementsHelper;
use Alma\Gateway\Application\Helper\TemplateHelper;
use Alma\Gateway\Application\Port\WidgetDisplaySettingsRepositoryInterface;
use Alma\Gateway\Application\Provider\EligibilityProvider;
use Alma\Gateway\Application\Provider\FeePlanProvider;
use Alma\Gateway\Application\Provider\PaymentProvider;
use Alma\Gateway\Application\Service\BusinessEventsService;
use Alma\Gateway\Application\Service\CollectCmsDataService;
use Alma\Gateway\Application\Service\ConfigService;
use Alma\Gateway\Application\Service\IpnService;
use Alma\Gateway\Application\Service\OrderStatusService;
use Alma\Gateway\Application\Service\WidgetDisplaySettingsService;
use Alma\Gateway\Infrastructure\Adapter\CartAdapter;
use Alma\Gateway\Infrastructure\Adapter\OrderAdapter;
use Alma\Gateway\Infrastructure\Adapter\ProductAdapter;
use Alma\Gateway\Infrastructure\Controller\AdminController;
use Alma\Gateway\Infrastructure\Gateway\Backend\AlmaGateway;
use Alma\Gateway\Infrastructure\Gateway\Frontend\CreditGateway;
use Alma\Gateway\Infrastructure\Gateway\Frontend\PayLaterGateway;
use Alma\Gateway\Infrastructure\Gateway\Frontend\PayNowGateway;
use Alma\Gateway\Infrastructure\Gateway\Frontend\PnxGateway;
use Alma\Gateway\Infrastructure\Helper\CmsHelper;
use Alma\Gateway\Infrastructure\Helper\ContextHelper;
use Alma\Gateway\Infrastructure\Helper\CoreHelper;
use Alma\Gateway\Infrastructure\Helper\EventHelper;
use Alma\Gateway\Infrastructure\Helper\FormHelper;
use Alma\Gateway\Infrastructure\Helper\NavigationHelper;
use Alma\Gateway\Infrastructure\Helper\SecurityHelper;
use Alma\Gateway\Infrastructure\Helper\SessionHelper;
use Alma\Gateway\Infrastructure\Repository\BusinessEventsRepository;
use Alma\Gateway\Infrastructure\Repository\ConfigRepository;
use Alma\Gateway\Infrastructure\Repository\FeePlanRepository;
use Alma\Gateway\Infrastructure\Repository\GatewayRepository;
use Alma\Gateway\Infrastructure\Repository\OrderRepository;
use Alma\Gateway\Infrastructure\Repository\ProductCategoryRepository;
use Alma\Gateway\Infrastructure\Repository\ProductRepository;
use Alma\Gateway\Infrastructure\Repository\UserRepository;
use Alma\Gateway\Infrastructure\Repository\WidgetDisplaySettingsRepository;
use Alma\Gateway\Plugin;
use Alma\Plugin\Application\Helper\ExcludedProductsHelperInterface;
use Alma\Plugin\Infrastructure\Adapter\CartAdapterInterface;
use Alma\Plugin\Infrastructure\Adapter\OrderAdapterInterface;
use Alma\Plugin\Infrastructure\Adapter\ProductAdapterInterface;
use Alma\Plugin\Infrastructure\Helper\ContextHelperInterface;
use Alma\Plugin\Infrastructure\Helper\EventHelperInterface;
use Alma\Plugin\Infrastructure\Helper\FormHelperInterface;
use Alma\Plugin\Infrastructure\Helper\NavigationHelperInterface;
use Alma\Plugin\Infrastructure\Helper\SecurityHelperInterface;
use Alma\Plugin\Infrastructure\Helper\SessionHelperInterface;
use Alma\Plugin\Infrastructure\Repository\ConfigRepositoryInterface;
use Alma\Plugin\Infrastructure\Repository\GatewayRepositoryInterface;
use Alma\Plugin\Infrastructure\Repository\OrderRepositoryInterface;
use Alma\Plugin\Infrastructure\Repository\ProductCategoryRepositoryInterface;
use Alma\Plugin\Infrastructure\Repository\ProductRepositoryInterface;
use Dice\Dice;
use Psr\Http\Client\ClientInterface;
use Psr\Log\NullLogger;


/**
 * This DI Container is a wrapper around Dice
 * It provides a way to define rules for the Dice container
 * and to get services from the container
 *
 * @see https://r.je/dice
 *
 * Class ContainerService
 * Dependency Injection Container
 */
class ContainerService {

	private const PHP_CLIENT_LOGGER = 'PHPClientLogger';

	/** @var Dice */
	private Dice $dice;

	/**
	 * ContainerService constructor.
	 * Init Rules for the DI Container
	 */
	public function __construct() {
		$this->dice = new Dice();

		$this->setDiConfig();
		$this->setApplicationRules();
		$this->setInfrastructureRules();

		CoreHelper::autoReloadOptionsOnOptionSave();
	}

	/**
	 * Returns a fully constructed object based on $name using $args and $share as constructor arguments if supplied
	 *
	 * @param string $name The name of the class to instantiate
	 * @param array  $args An array with any additional arguments to be passed into the constructor upon instantiation
	 * @param array  $share Whether or not this class instance be shared, so that the same instance is passed around each time
	 *
	 * @return object A fully constructed object based on the specified input arguments
	 */
	public function get( string $name, array $args = array(), array $share = array() ): object {

		// error_reporting( error_reporting() & ~E_DEPRECATED ); // phpcs:ignore
		// @formatter:off PHPStorm wants this call to be multiline
		$service = $this->dice->create( $name, $args, $share );
		// @formatter:on
		// error_reporting( error_reporting() ^ E_DEPRECATED ); // phpcs:ignore

		return $service;
	}

	/**
	 * Reload the DI container Options when the Options are updated.
	 */
	public function reloadOptions(): void {
		$this->setApiConfig();
	}

	public function setApiConfig() {

		/** @var ConfigService $configService Mandatory for API services */
		$configService = $this->get( ConfigService::class );
		$this->dice    = $this->dice->addRule(
			ClientConfiguration::class,
			array(
				'constructParams' => array(
					$configService->getActiveApiKey(),
					$configService->getEnvironment()
				),
				'shared'          => true,
				'call'            => [
					[ 'addUserAgentComponent', CmsHelper::getCmsVersion() ],
					[ 'addUserAgentComponent', CmsHelper::getShopVersion() ],
					[ 'addUserAgentComponent', [ 'Alma for WooCommerce', Plugin::ALMA_GATEWAY_PLUGIN_VERSION ] ]
				]
			)
		);

		$phpClientLogger = new NullLogger();
		if ( $configService->isDebug() ) {
			$phpClientLogger = $this->get( self::PHP_CLIENT_LOGGER );
		}
		$this->dice = $this->dice->addRule(
			CurlClient::class,
			array(
				'constructParams' => array(
					$this->get( ClientConfiguration::class ),
					$phpClientLogger
				),
				'shared'          => true
			)
		);
	}

	public function setDiConfig(): void {

		// Endpoints
		$this->dice = $this->dice->addRule(
			'*',
			array(
				'substitutions' => array(
					// Client
					ClientInterface::class                    => CurlClient::class,

					// Adapters
					CartAdapterInterface::class               => CartAdapter::class,
					OrderAdapterInterface::class              => OrderAdapter::class,
					ProductAdapterInterface::class            => ProductAdapter::class,

					// Helpers
					ContextHelperInterface::class             => ContextHelper::class,
					EventHelperInterface::class               => EventHelper::class,
					ExcludedProductsHelperInterface::class    => ExcludedProductsHelper::class,
					FormHelperInterface::class                => FormHelper::class,
					NavigationHelperInterface::class          => NavigationHelper::class,
					SecurityHelperInterface::class            => SecurityHelper::class,
					SessionHelperInterface::class             => SessionHelper::class,

					// Repositories
					ConfigRepositoryInterface::class          => ConfigRepository::class,
					GatewayRepositoryInterface::class         => GatewayRepository::class,
					OrderRepositoryInterface::class           => OrderRepository::class,
					ProductRepositoryInterface::class         => ProductRepository::class,
					ProductCategoryRepositoryInterface::class => ProductCategoryRepository::class,
					WidgetDisplaySettingsRepositoryInterface::class => WidgetDisplaySettingsRepository::class,
				),
			),
		);
	}

	/**
	 * Set Application Layer Rules
	 */
	private function setApplicationRules(): void {
		// Business Layer
		$this->dice = $this->dice->addRules(
			array(
				AdminController::class       => array( 'shared' => true ),
				BusinessEventsService::class => array( 'shared' => true ),
				CollectCmsDataService::class => array( 'shared' => true ),
				ConfigService::class         => array( 'shared' => true ),
				GatewayService::class        => array( 'shared' => true ),
				LoggerService::class         => array( 'shared' => true ),
				IpnService::class            => array( 'shared' => true ),
				OrderStatusService::class    => array( 'shared' => true ),
				WidgetDisplaySettingsService::class => array( 'shared' => true ),
			)
		);

		// API Layer
		$this->dice = $this->dice->addRules(
			array(
				EligibilityProvider::class => array( 'shared' => true ),
				FeePlanProvider::class     => array( 'shared' => true ),
				PaymentProvider::class     => array( 'shared' => true ),
			)
		);

		// Endpoints
		$this->dice = $this->dice->addRules(
			array(
				ConfigurationEndpoint::class   => array( 'shared' => true ),
				DataExportEndpoint::class      => array( 'shared' => true ),
				EligibilityEndpoint::class     => array( 'shared' => true ),
				MerchantEndpoint::class        => array( 'shared' => true ),
				OrderEndpoint::class           => array( 'shared' => true ),
				PaymentEndpoint::class         => array( 'shared' => true ),
				ShareOfCheckoutEndpoint::class => array( 'shared' => true ),
				WebhookEndpoint::class         => array( 'shared' => true ),
			)
		);

		// Helpers
		$this->dice = $this->dice->addRules(
			array(
				AssetsService::class      => array( 'shared' => true ),
				EncryptorHelper::class    => array( 'shared' => true ),
				L10nHelper::class         => array( 'shared' => true ),
				RequirementsHelper::class => array( 'shared' => true ),
				TemplateHelper::class     => array( 'shared' => true ),
				IpnHelper::class          => array( 'shared' => true ),
			)
		);
	}

	/**
	 * Set Infrastructure Layer Rules
	 */
	private function setInfrastructureRules() {

		// WooCommerce Layer
		$this->dice = $this->dice->addRules(
			array(
				AlmaGateway::class               => array( 'shared' => true ),
				BusinessEventsRepository::class  => array( 'shared' => true ),
				ConfigRepository::class          => array( 'shared' => true ),
				FeePlanRepository::class         => array( 'shared' => true ),
				GatewayRepository::class         => array( 'shared' => true ),
				OrderRepository::class           => array( 'shared' => true ),
				ProductCategoryRepository::class => array( 'shared' => true ),
				ProductRepository::class         => array( 'shared' => true ),
				UserRepository::class            => array( 'shared' => true ),
				CreditGateway::class             => array( 'shared' => true ),
				EventHelper::class               => array( 'shared' => true ),
				PayLaterGateway::class           => array( 'shared' => true ),
				PayNowGateway::class             => array( 'shared' => true ),
				PnxGateway::class                => array( 'shared' => true ),
				// Generic Logger for WooCommerce
				LoggerService::class             => array( 'shared' => true ),
				// Specific Logger for the PHP Client
				self::PHP_CLIENT_LOGGER          => array(
					'constructParams' => [
						'php-client', // The source name
					],
					'instanceOf'      => LoggerService::class,
					'shared'          => true
				),
			)
		);
	}
}
