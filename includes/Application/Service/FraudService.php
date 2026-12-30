<?php

namespace Alma\Gateway\Application\Service;

if ( ! defined( 'ABSPATH' ) ) {
	die( 'Not allowed' ); // Exit if accessed directly.
}

use Alma\Client\Domain\Entity\Payment;
use Alma\Gateway\Application\Exception\Provider\PaymentProviderException;
use Alma\Gateway\Application\Exception\Service\FraudServiceException;
use Alma\Gateway\Application\Provider\PaymentProviderAwareTrait;
use Alma\Gateway\Application\Provider\PaymentProviderFactory;
use Alma\Plugin\Infrastructure\Adapter\OrderAdapterInterface;

class FraudService {

	use PaymentProviderAwareTrait;

	public function __construct(
		PaymentProviderFactory $paymentProviderFactory
	) {
		$this->paymentProviderFactory = $paymentProviderFactory;
	}

	/**
	 * Check if the order total matches the payment amount. If not, flag as fraud and update order status.
	 * @throws FraudServiceException
	 */
	public function manageMismatch( OrderAdapterInterface $order, Payment $payment ): void {
		if ( ! $this->doesAmountMatch( $order, $payment ) ) {
			$this->rejectAsFraud( $order, $payment, Payment::FRAUD_AMOUNT_MISMATCH );
			throw new FraudServiceException( 'Potential fraud detected: order total does not match payment amount.' );
		}
	}

	/**
	 * @throws FraudServiceException
	 */
	public function managePotentialFraud( OrderAdapterInterface $order, Payment $payment ): void {
		if ( ! $this->isPaymentStateValid( $payment ) ) {
			$this->rejectAsFraud( $order, $payment, Payment::FRAUD_STATE_ERROR );
			throw new FraudServiceException( 'Potential fraud detected: payment processing status is not authorized or captured.' );
		}
	}

	public function isPaymentStateValid( Payment $payment ): bool {
		return in_array(
			$payment->getProcessingStatus(),
			array( Payment::PROCESSING_STATUS_AUTHORIZED, Payment::PROCESSING_STATUS_CAPTURED ),
			true
		);
	}

	public function doesAmountMatch( OrderAdapterInterface $order, Payment $payment ): bool {
		return $order->getTotal() === $payment->getPurchaseAmount();
	}

	/**
	 * @throws FraudServiceException
	 */
	private function rejectAsFraud( OrderAdapterInterface $order, Payment $payment, string $reason ): void {
		try {
			$this->getPaymentProvider()->flagAsFraud( $payment->getId(), $reason );
		} catch ( PaymentProviderException $e ) {
			throw new FraudServiceException( 'Can not flag the payment as potential fraud', 0, $e );
		}
		$order->updateStatus( 'failed', $reason );
	}
}
