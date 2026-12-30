<?php

namespace Alma\Gateway\Infrastructure\Service;

if ( ! defined( 'ABSPATH' ) ) {
	die( 'Not allowed' ); // Exit if accessed directly.
}

use Alma\Gateway\Application\Service\ConfigService;
use Alma\Gateway\Domain\Exception\WidgetPreviewRangeException;
use Alma\Gateway\Domain\Widget\WidgetPreviewRange;
use Alma\Gateway\Infrastructure\Adapter\FeePlanAdapter;
use Alma\Gateway\Infrastructure\Adapter\FeePlanListAdapter;
use Alma\Gateway\Infrastructure\Exception\Repository\FeePlanRepositoryException;
use Alma\Gateway\Infrastructure\Repository\FeePlanRepository;
use Alma\Gateway\Infrastructure\Repository\GatewayRepository;

class WidgetPreviewService {

	private ConfigService $configService;
	private FeePlanRepository $feePlanRepository;
	private GatewayRepository $gatewayRepository;

	public function __construct(
		ConfigService $configService,
		FeePlanRepository $feePlanRepository,
		GatewayRepository $gatewayRepository
	) {
		$this->configService     = $configService;
		$this->feePlanRepository = $feePlanRepository;
		$this->gatewayRepository = $gatewayRepository;
	}

	/**
	 * The plans are the saved ones: a plan enabled in the form but not saved yet is not previewed.
	 *
	 * @return array{merchantId: string, mode: string, locale: string, currency: string, plans: list<array<string, int>>, range: array{min: int, max: int, start: int, step: int}}|null
	 */
	public function build(): ?array {
		$merchantId = $this->configService->getMerchantId();
		if ( empty( $merchantId ) ) {
			return null;
		}

		try {
			/** @var FeePlanListAdapter $enabledFeePlans */
			$enabledFeePlans = $this->feePlanRepository->getAll()->filterEnabled();
			/** @var FeePlanListAdapter $feePlans */
			$feePlans = $enabledFeePlans->orderBy( $this->gatewayRepository->findOrderedAlmaGateways() );
		} catch ( FeePlanRepositoryException $e ) {
			return null;
		}

		$plans = array_values(
			array_map(
				function ( FeePlanAdapter $plan ) {
					return $plan->toWidgetPlan();
				},
				$feePlans->getArrayCopy()
			)
		);

		try {
			$range = WidgetPreviewRange::fromPlans( $plans );
		} catch ( WidgetPreviewRangeException $e ) {
			return null;
		}

		return array(
			'merchantId' => $merchantId,
			'mode'       => $this->configService->getEnvironment()->getMode(),
			'locale'     => str_replace( '_', '-', get_user_locale() ),
			'currency'   => get_woocommerce_currency(),
			'plans'      => $plans,
			'range'      => $range->toArray(),
		);
	}
}
