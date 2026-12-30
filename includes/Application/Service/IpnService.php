<?php

namespace Alma\Gateway\Application\Service;

if ( ! defined( 'ABSPATH' ) ) {
	die( 'Not allowed' ); // Exit if accessed directly.
}

use Alma\Gateway\Application\Exception\Helper\IpnHelperException;
use Alma\Gateway\Application\Exception\Provider\PaymentProviderException;
use Alma\Gateway\Application\Exception\Service\FraudServiceException;
use Alma\Gateway\Application\Exception\Service\IpnServiceException;
use Alma\Client\Domain\Entity\Payment;
use Alma\Gateway\Application\Helper\IpnHelper;
use Alma\Gateway\Application\Provider\PaymentProvider;
use Alma\Gateway\Domain\Exception\AlmaException;
use Alma\Gateway\Domain\Payment\OrderCompletionDecision;
use Alma\Gateway\Infrastructure\Exception\Repository\OrderRepositoryException;
use Alma\Gateway\Infrastructure\Adapter\OrderAdapter;
use Alma\Gateway\Infrastructure\Helper\ContextHelper;
use Alma\Gateway\Infrastructure\Helper\ParameterHelper;
use Alma\Gateway\Infrastructure\Helper\ShopNotificationHelper;
use Alma\Gateway\Infrastructure\Repository\OrderRepository;
use Alma\Gateway\Infrastructure\Service\LoggerService;
use Alma\Gateway\Plugin;
use Alma\Plugin\Infrastructure\Helper\NavigationHelperInterface;
use Psr\Log\LoggerInterface;

/**
 * Class IpnService
 * @package Alma\Gateway\Application\Service
 *
 * To test IPN call a url like https://domain.ext/wc-api/alma_ipn_callback/?pid=payment_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
 */
class IpnService {
	public const IPN_CALLBACK = 'alma_ipn_callback';
	public const CUSTOMER_RETURN = 'alma_customer_return';

	/** Order meta: the id of the payment held for the merchant's review. */
	private const HELD_PAYMENT_ID_META = '_alma_held_payment_id';

	/** @var ConfigService */
	private ConfigService $configService;

	/** @var IpnHelper */
	private IpnHelper $ipnHelper;

	/** @var PaymentProvider */
	private PaymentProvider $paymentService;

	/** @var NavigationHelperInterface */
	private NavigationHelperInterface $navigationHelper;

	/** @var FraudService */
	private FraudService $fraudService;

	/** @var LoggerInterface */
	private LoggerInterface $loggerService;

	public function __construct(
		ConfigService $configService,
		FraudService $fraudService,
		PaymentProvider $paymentService,
		NavigationHelperInterface $navigationHelper,
		IpnHelper $ipnHelper,
		LoggerService $loggerService
	) {
		$this->configService    = $configService;
		$this->fraudService     = $fraudService;
		$this->paymentService   = $paymentService;
		$this->navigationHelper = $navigationHelper;
		$this->ipnHelper        = $ipnHelper;
		$this->loggerService    = $loggerService;
	}

	/**
	 * Handle the customer return.
	 *
	 * @return void
	 *
	 * @todo check nonce
	 */
	public function handleCustomerReturn(): void {
		$this->sendCollectDataUrlOnlyForLiveMode();
		$paymentId = $this->readPaymentId();

		if ( null === $paymentId ) {
			$this->navigationHelper->redirectToCart( __( 'Payment validation error: no ID provided.<br>Please try again or contact us if the problem persists.',
				'alma-gateway-for-woocommerce' ) );

			return;
		}

		$order = null;
		try {
			list( $order, $payment ) = $this->resolveOrder( $paymentId );
			$this->completeCustomerReturn( $order, $payment, $paymentId );
		} catch ( OrderRepositoryException | PaymentProviderException $e ) {
			$this->loggerService->debug( 'Payment validation error: can not find the order of payment {payment_id} ({error})',
				array( 'payment_id' => $paymentId, 'error' => $e->getMessage() ) );
			$this->notifyValidationError();
		} finally {
			if ( null === $order ) {
				$this->navigationHelper->redirectToCart();
			} else {
				/** @todo The good way is redirect to $gateway->get_return_url() */
				$this->navigationHelper->redirectAfterPayment( $order );
			}
		}
	}

	/**
	 * Handle IPN callback.
	 *
	 * @return void
	 * @todo check nonce
	 */
	public function handleIpnCallback(): void {
		$this->sendCollectDataUrlOnlyForLiveMode();
		$paymentId = $this->readPaymentId();

		if ( null === $paymentId ) {
			$this->ipnHelper->parameterError();

			return;
		}

		if ( ! array_key_exists( 'HTTP_X_ALMA_SIGNATURE', $_SERVER ) ) {
			$this->ipnHelper->signatureNotExistError();
		}
		try {
			$this->ipnHelper->validateIpnSignature(
				$paymentId,
				$this->configService->getActiveApiKey(),
				$_SERVER['HTTP_X_ALMA_SIGNATURE']
			);
		} catch ( IpnHelperException $e ) {
			$this->loggerService->debug( 'IPN callback signature validation failed for payment {payment_id} ({error})',
				array( 'payment_id' => $paymentId, 'error' => $e->getMessage() ) );
			$this->ipnHelper->unauthorizedError( $e->getMessage() );
		}

		// The signature vouches for the payment id, so the replay guard of the customer return is not repeated.
		try {
			list( $order, $payment ) = $this->resolveOrder( $paymentId );
			$this->applyDecision( $order, $payment, $paymentId );
		} catch ( OrderRepositoryException | PaymentProviderException $e ) {
			$this->loggerService->error( 'Payment validation error: can not find the order of payment {payment_id} ({error})',
				array( 'payment_id' => $paymentId, 'error' => $e->getMessage() ) );
			$this->ipnHelper->parameterError( 'Payment validation error' );
		} catch ( FraudServiceException $e ) {
			$this->logNotCompleted( $order, $paymentId, $e );
			$this->ipnHelper->potentialFraudError( $e->getMessage() );
		} catch ( IpnServiceException $e ) {
			$this->logNotCompleted( $order, $paymentId, $e );
			$this->ipnHelper->paymentCompleteError();
		}

		$this->ipnHelper->success();
	}

	/** Null when the id is missing, or is not made of the characters an Alma payment id uses. */
	private function readPaymentId(): ?string {
		$paymentId = (string) ParameterHelper::checkAndCleanParam( $_GET['pid'] ?? '' );

		return 1 === preg_match( '/^[A-Za-z0-9_]+$/', $paymentId ) ? $paymentId : null;
	}

	/**
	 * @return array{OrderAdapter, Payment}
	 * @throws PaymentProviderException
	 * @throws OrderRepositoryException
	 */
	private function resolveOrder( string $paymentId ): array {
		$payment = $this->paymentService->fetchPayment( $paymentId );
		/** @var OrderRepository $orderRepository */
		$orderRepository = Plugin::get_container()->get( OrderRepository::class );
		$order           = $orderRepository->getById(
			$payment->getCustomData()['order_id'],
			$payment->getCustomData()['order_key'],
			$paymentId
		);

		return array( $order, $payment );
	}

	private function completeCustomerReturn( OrderAdapter $order, Payment $payment, string $paymentId ): void {
		if ( ! $this->isOrderReferencedByPayment( $order, $payment ) ) {
			$this->loggerService->debug( 'Payment validation error: payment id mismatch for payment {payment_id}',
				array( 'payment_id' => $paymentId ) );
			$this->notifyValidationError();

			return;
		}

		try {
			$decision = $this->applyDecision( $order, $payment, $paymentId );
		} catch ( FraudServiceException $e ) {
			$this->logNotCompleted( $order, $paymentId, $e );

			return;
		} catch ( IpnServiceException $e ) {
			$this->logNotCompleted( $order, $paymentId, $e );
			$this->navigationHelper->redirectToCart( __( 'Payment validation error: order not found.<br>Please try again or contact us if the problem persists.',
				'alma-gateway-for-woocommerce' ) );

			return;
		}

		switch ( $decision ) {
			case OrderCompletionDecision::COMPLETE:
				ContextHelper::getCart()->emptyCart();
				ShopNotificationHelper::notifySuccess( __( 'Payment validation done',
					'alma-gateway-for-woocommerce' ) );
				break;

			case OrderCompletionDecision::HOLD_FOR_REVIEW:
			case OrderCompletionDecision::ALREADY_HELD:
				ShopNotificationHelper::notifyInfo(
					__( 'Your payment was received and is being reviewed.<br>We will contact you shortly.',
						'alma-gateway-for-woocommerce' ) );
				break;

			case OrderCompletionDecision::REFUSE:
				$this->notifyValidationError();
				break;
		}
	}

	/**
	 * Applies to the order what its state and the payment allow, and returns the decision that was applied.
	 *
	 * @throws FraudServiceException The payment failed the fraud checks.
	 * @throws IpnServiceException WooCommerce could not mark the order as paid.
	 */
	private function applyDecision( OrderAdapter $order, Payment $payment, string $paymentId ): string {
		$decision = OrderCompletionDecision::decide(
			$order->getStatus(),
			$order->isPaid(),
			$paymentId === $order->getMeta( self::HELD_PAYMENT_ID_META )
		);

		// Not the manage*() checks: they would fail the order, and a cancelled one must stay as it is.
		if ( OrderCompletionDecision::HOLD_FOR_REVIEW === $decision
			&& ! ( $this->fraudService->isPaymentStateValid( $payment ) && $this->fraudService->doesAmountMatch( $order, $payment ) )
		) {
			$decision = OrderCompletionDecision::REFUSE;
		}

		switch ( $decision ) {
			case OrderCompletionDecision::COMPLETE:
				$this->fraudService->manageMismatch( $order, $payment );
				$this->fraudService->managePotentialFraud( $order, $payment );
				if ( ! $order->paymentComplete( $paymentId ) ) {
					throw new IpnServiceException( 'Unable to complete the payment' );
				}
				break;

			case OrderCompletionDecision::HOLD_FOR_REVIEW:
				// Before updateStatus(), which saves the order and this meta with it.
				$order->update_meta_data( self::HELD_PAYMENT_ID_META, $paymentId );
				$order->updateStatus( 'on-hold',
					__( 'Alma payment received after the order was cancelled. Review it before fulfilment.',
						'alma-gateway-for-woocommerce' ) );
				break;

			case OrderCompletionDecision::REFUSE:
				$this->loggerService->warning( 'Payment validation refused: order status {order_status} is not eligible for completion (payment {payment_id})',
					array( 'payment_id' => $paymentId, 'order_status' => $order->getStatus() ) );
				break;
		}

		return $decision;
	}

	private function logNotCompleted( OrderAdapter $order, string $paymentId, AlmaException $e ): void {
		$this->loggerService->error( 'Payment validation error: payment {payment_id} did not complete order {order_id} ({error})',
			array( 'payment_id' => $paymentId, 'order_id' => $order->getId(), 'error' => $e->getMessage() ) );
	}

	private function notifyValidationError(): void {
		ShopNotificationHelper::notifyError( __( 'Payment validation error<br>Please try again or contact us if the problem persists.',
			'alma-gateway-for-woocommerce' ) );
	}

	private function isOrderReferencedByPayment( OrderAdapter $order, Payment $payment ): bool {
		foreach ( $payment->getOrders() as $almaOrder ) {
			if ( hash_equals( $order->getMerchantReference(), (string) $almaOrder->getMerchantReference() ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Send the collect data url on live mode
	 * @return void
	 */
	public function sendCollectDataUrlOnlyForLiveMode(): void {
		/** @var ConfigService $configService */
		$configService = Plugin::get_container()->get( ConfigService::class );
		if ( ! $configService->isLive() ) {
			return;
		}

		/** @var CollectCmsDataService $collectCmsDataService */
		$collectCmsDataService = Plugin::get_container()->get( CollectCmsDataService::class );
		$collectCmsDataService->sendCollectDataUrl();
	}
}
