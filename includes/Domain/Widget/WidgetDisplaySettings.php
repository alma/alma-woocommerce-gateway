<?php

namespace Alma\Gateway\Domain\Widget;

if ( ! defined( 'ABSPATH' ) ) {
	die( 'Not allowed' ); // Exit if accessed directly.
}

use Alma\Gateway\Domain\Exception\WidgetDisplaySettingsException;

final class WidgetDisplaySettings {

	public const CARDS = array( 'cb', 'visa', 'amex', 'mastercard' );

	public const DEFAULT_DELAY = 5.5;
	public const MIN_DELAY     = 1.0;
	public const MAX_DELAY     = 20.0;
	public const DELAY_STEP    = 0.5;

	private bool $monochrome;
	private bool $hideBorder;
	private bool $animation;
	private float $delay;
	private bool $hideIfNotEligible;

	/** @var list<string> */
	private array $cards;

	/**
	 * @param list<string> $cards
	 *
	 * @throws WidgetDisplaySettingsException
	 */
	public function __construct(
		bool $monochrome,
		bool $hideBorder,
		bool $animation,
		float $delay,
		bool $hideIfNotEligible,
		array $cards
	) {
		if ( ! self::isValidDelay( $delay ) ) {
			throw new WidgetDisplaySettingsException(
				sprintf(
					'The animation delay must be between %s and %s seconds, in steps of %s seconds.',
					self::MIN_DELAY,
					self::MAX_DELAY,
					self::DELAY_STEP
				)
			);
		}

		$unknownCards = array_diff( $cards, self::CARDS );
		if ( ! empty( $unknownCards ) ) {
			throw new WidgetDisplaySettingsException(
				sprintf( 'Unknown card logo: %s.', implode( ', ', $unknownCards ) )
			);
		}

		$this->monochrome        = $monochrome;
		$this->hideBorder        = $hideBorder;
		$this->animation         = $animation;
		$this->delay             = $delay;
		$this->hideIfNotEligible = $hideIfNotEligible;
		$this->cards             = array_values( array_intersect( self::CARDS, $cards ) );
	}

	public static function defaults(): self {
		return new self( true, false, true, self::DEFAULT_DELAY, false, array() );
	}

	public static function isValidDelay( float $delay ): bool {
		if ( $delay < self::MIN_DELAY || $delay > self::MAX_DELAY ) {
			return false;
		}

		$steps = $delay / self::DELAY_STEP;

		return abs( $steps - round( $steps ) ) < 1e-9;
	}

	public function isMonochrome(): bool {
		return $this->monochrome;
	}

	public function hidesBorder(): bool {
		return $this->hideBorder;
	}

	public function isAnimated(): bool {
		return $this->animation;
	}

	public function delay(): float {
		return $this->delay;
	}

	public function hidesIfNotEligible(): bool {
		return $this->hideIfNotEligible;
	}

	/** @return list<string> */
	public function cards(): array {
		return $this->cards;
	}

	/**
	 * The widget stops the animation when it receives a negative transition delay.
	 *
	 * @return array{monochrome: bool, hideBorder: bool, transitionDelay: int, hideIfNotEligible: bool, cards: list<string>}
	 */
	public function toWidgetOptions(): array {
		return array(
			'monochrome'        => $this->monochrome,
			'hideBorder'        => $this->hideBorder,
			'transitionDelay'   => $this->transitionDelayInMilliseconds(),
			'hideIfNotEligible' => $this->hideIfNotEligible,
			'cards'             => $this->cards,
		);
	}

	/**
	 * @return array{monochrome: bool, hide_border: bool, transition_delay: int, hide_if_not_eligible: bool, cards?: list<string>}
	 */
	public function toCmsFeatures(): array {
		$features = array(
			'monochrome'           => $this->monochrome,
			'hide_border'          => $this->hideBorder,
			'transition_delay'     => $this->transitionDelayInMilliseconds(),
			'hide_if_not_eligible' => $this->hideIfNotEligible,
		);

		if ( ! empty( $this->cards ) ) {
			$features['cards'] = $this->cards;
		}

		return $features;
	}

	private function transitionDelayInMilliseconds(): int {
		return $this->animation ? (int) round( $this->delay * 1000 ) : -1;
	}
}
