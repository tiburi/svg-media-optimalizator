<?php
/**
 * Autoloader for bundled third-party libraries (namespace-prefixed to avoid conflicts).
 *
 * @package SVG_Media_Optimalizator
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	function ( $class_name ) {
		$prefix = 'SVGMO\\Vendor\\enshrined\\svgSanitize\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$file = __DIR__ . '/enshrined-svg-sanitize/src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);
