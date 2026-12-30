<?php

namespace Alma\Gateway\Domain\Widget;

if ( ! defined( 'ABSPATH' ) ) {
	die( 'Not allowed' ); // Exit if accessed directly.
}

use Alma\Gateway\Domain\Exception\WidgetPreviewRangeException;

final class WidgetPreviewRange {

	public const STEP           = 1000;
	public const MARGIN_PERCENT = 20;

	private int $min;
	private int $max;
	private int $start;

	private function __construct( int $min, int $max, int $start ) {
		$this->min   = $min;
		$this->max   = $max;
		$this->start = $start;
	}

	/**
	 * @param list<array{minAmount: int, maxAmount: int}> $plans Amounts in cents.
	 *
	 * @throws WidgetPreviewRangeException
	 */
	public static function fromPlans( array $plans ): self {
		if ( empty( $plans ) ) {
			throw new WidgetPreviewRangeException( 'The preview price range needs at least one enabled fee plan.' );
		}

		$largestMin = max( array_column( $plans, 'minAmount' ) );
		$largestMax = max( array_column( $plans, 'maxAmount' ) );

		return new self(
			self::STEP,
			self::roundUpToStep( intdiv( $largestMax * ( 100 + self::MARGIN_PERCENT ) + 99, 100 ) ),
			max( self::STEP, self::roundUpToStep( $largestMin ) )
		);
	}

	/** @return array{min: int, max: int, start: int, step: int} */
	public function toArray(): array {
		return array(
			'min'   => $this->min,
			'max'   => $this->max,
			'start' => $this->start,
			'step'  => self::STEP,
		);
	}

	private static function roundUpToStep( int $amount ): int {
		return intdiv( $amount + self::STEP - 1, self::STEP ) * self::STEP;
	}
}
