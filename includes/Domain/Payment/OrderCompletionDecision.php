<?php

namespace Alma\Gateway\Domain\Payment;

if ( ! defined( 'ABSPATH' ) ) {
	die( 'Not allowed' ); // Exit if accessed directly.
}

/**
 * Decides, from the order alone, what a payment coming back from Alma may do to it.
 * The customer return endpoint is public, so the order is the gate, not the payment alone.
 */
final class OrderCompletionDecision {

	/** Complete the order, once the payment passes the fraud checks. */
	public const COMPLETE = 'complete';

	public const ALREADY_PAID = 'already_paid';

	/** The order was cancelled before the payment arrived: hold it for the merchant if the payment is genuine. */
	public const HOLD_FOR_REVIEW = 'hold_for_review';

	/** This payment was already handed to the merchant: only the merchant moves the order from here. */
	public const ALREADY_HELD = 'already_held';

	public const REFUSE = 'refuse';

	public static function decide( string $orderStatus, bool $isPaid, bool $isHeldForReview ): string {
		if ( $isPaid ) {
			return self::ALREADY_PAID;
		}

		// Holding sets the order on-hold, a status that completes: without this, the next call would complete it.
		if ( $isHeldForReview ) {
			return self::ALREADY_HELD;
		}

		switch ( $orderStatus ) {
			case 'pending':
			case 'on-hold':
			case 'failed':
				return self::COMPLETE;

			case 'cancelled':
				return self::HOLD_FOR_REVIEW;

			default:
				return self::REFUSE;
		}
	}
}
