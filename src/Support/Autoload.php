<?php
/**
 * Autoloading for the plugin's own classes.
 *
 * @package Cokama\SiteAssistant
 */

namespace Cokama\SiteAssistant\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Loads `Cokama\SiteAssistant\` from src/, skipping the Strauss-prefixed tree.
 */
final class Autoload {

	/**
	 * Register the loader once.
	 *
	 * @return void
	 */
	public static function register() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * Load one class.
	 *
	 * @param string $class_name Class name.
	 * @return void
	 */
	public static function load( $class_name ) {
		$prefix = 'Cokama\\SiteAssistant\\';
		if ( 0 !== strpos( (string) $class_name, $prefix ) ) {
			return;
		}
		$relative = substr( (string) $class_name, strlen( $prefix ) );
		if ( 0 === strpos( $relative, 'Vendor\\' ) || '' === $relative ) {
			return;
		}
		$file = COKAMA_SAI_DIR . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
