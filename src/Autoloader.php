<?php

namespace Glovario;

defined( 'ABSPATH' ) || exit;

final class Autoloader {
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'autoload' ) );
	}

	public static function autoload( $class ) {
		if ( 0 !== strpos( $class, 'Glovario\\' ) ) {
			return;
		}

		$relative = substr( $class, strlen( 'Glovario\\' ) );
		$file     = GLOVARIO_PATH . 'src/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
