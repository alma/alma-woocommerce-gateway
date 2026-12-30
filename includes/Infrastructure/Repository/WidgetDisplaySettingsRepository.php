<?php

namespace Alma\Gateway\Infrastructure\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	die( 'Not allowed' ); // Exit if accessed directly.
}

use Alma\Gateway\Application\Port\WidgetDisplaySettingsRepositoryInterface;
use Alma\Gateway\Domain\Exception\WidgetDisplaySettingsException;
use Alma\Gateway\Domain\Widget\WidgetDisplayConfiguration;
use Alma\Gateway\Domain\Widget\WidgetDisplaySettings;
use Alma\Gateway\Infrastructure\Config\WidgetDisplaySettingsConfig as Fields;
use Alma\Plugin\Infrastructure\Repository\ConfigRepositoryInterface;

class WidgetDisplaySettingsRepository implements WidgetDisplaySettingsRepositoryInterface {

	private ConfigRepositoryInterface $configRepository;

	public function __construct( ConfigRepositoryInterface $configRepository ) {
		$this->configRepository = $configRepository;
	}

	/**
	 * A stored value that no longer passes validation falls back to the defaults,
	 * so that the widget keeps rendering on the shop.
	 */
	public function load(): WidgetDisplayConfiguration {
		try {
			return $this->fromSettings( $this->configRepository->getSettings() );
		} catch ( WidgetDisplaySettingsException $e ) {
			return WidgetDisplayConfiguration::defaults();
		}
	}

	/**
	 * @param array<string, mixed> $settings
	 *
	 * @throws WidgetDisplaySettingsException
	 */
	public function fromSettings( array $settings ): WidgetDisplayConfiguration {
		return new WidgetDisplayConfiguration(
			$this->settingsFor( $settings, Fields::PRODUCT_PREFIX ),
			$this->isChecked( $settings, Fields::CART_SAME_AS_PRODUCT, true ),
			$this->settingsFor( $settings, Fields::CART_PREFIX )
		);
	}

	/**
	 * @return array<string, string|list<string>>
	 */
	public function toSettings( WidgetDisplayConfiguration $configuration ): array {
		return array_merge(
			$this->fieldsFor( $configuration->productSettings(), Fields::PRODUCT_PREFIX ),
			array( Fields::CART_SAME_AS_PRODUCT => $configuration->isCartSameAsProduct() ? 'yes' : 'no' ),
			$this->fieldsFor( $configuration->cartSettings(), Fields::CART_PREFIX )
		);
	}

	/**
	 * @param array<string, mixed> $settings
	 *
	 * @throws WidgetDisplaySettingsException
	 */
	private function settingsFor( array $settings, string $prefix ): WidgetDisplaySettings {
		$defaults = WidgetDisplaySettings::defaults();

		return new WidgetDisplaySettings(
			$this->isChecked( $settings, $prefix . Fields::MONOCHROME, $defaults->isMonochrome() ),
			$this->isChecked( $settings, $prefix . Fields::HIDE_BORDER, $defaults->hidesBorder() ),
			$this->isChecked( $settings, $prefix . Fields::ANIMATION, $defaults->isAnimated() ),
			$this->delay( $settings, $prefix . Fields::TRANSITION_DELAY, $defaults->delay() ),
			$this->isChecked( $settings, $prefix . Fields::HIDE_IF_NOT_ELIGIBLE, $defaults->hidesIfNotEligible() ),
			$this->cards( $settings, $prefix . Fields::CARDS, $defaults->cards() )
		);
	}

	/**
	 * @return array<string, string|list<string>>
	 */
	private function fieldsFor( WidgetDisplaySettings $settings, string $prefix ): array {
		return array(
			$prefix . Fields::MONOCHROME           => $settings->isMonochrome() ? 'yes' : 'no',
			$prefix . Fields::HIDE_BORDER          => $settings->hidesBorder() ? 'yes' : 'no',
			$prefix . Fields::ANIMATION            => $settings->isAnimated() ? 'yes' : 'no',
			$prefix . Fields::TRANSITION_DELAY     => (string) $settings->delay(),
			$prefix . Fields::HIDE_IF_NOT_ELIGIBLE => $settings->hidesIfNotEligible() ? 'yes' : 'no',
			$prefix . Fields::CARDS                => $settings->cards(),
		);
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	private function isChecked( array $settings, string $key, bool $default ): bool {
		if ( ! isset( $settings[ $key ] ) ) {
			return $default;
		}

		return 'yes' === $settings[ $key ];
	}

	/**
	 * @param array<string, mixed> $settings
	 * @param list<string>         $default
	 *
	 * @return list<string>
	 */
	private function cards( array $settings, string $key, array $default ): array {
		if ( ! isset( $settings[ $key ] ) ) {
			return $default;
		}

		return is_array( $settings[ $key ] ) ? array_values( array_map( 'strval', $settings[ $key ] ) ) : array();
	}

	/**
	 * @param array<string, mixed> $settings
	 *
	 * @throws WidgetDisplaySettingsException
	 */
	private function delay( array $settings, string $key, float $default ): float {
		if ( ! isset( $settings[ $key ] ) || '' === $settings[ $key ] ) {
			return $default;
		}

		// The domain rejects NAN like any other invalid delay.
		return is_numeric( $settings[ $key ] ) ? (float) $settings[ $key ] : NAN;
	}
}
