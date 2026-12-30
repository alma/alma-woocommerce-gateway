<?php

namespace Alma\Gateway\Application\Port;

if ( ! defined( 'ABSPATH' ) ) {
	die( 'Not allowed' ); // Exit if accessed directly.
}

use Alma\Gateway\Domain\Widget\WidgetDisplayConfiguration;

interface WidgetDisplaySettingsRepositoryInterface {

	public function load(): WidgetDisplayConfiguration;
}
