<?php
/**
 * Plugin-level configuration values passed into Core.
 *
 * @package Cokama\SiteAssistant
 */

namespace Cokama\SiteAssistant\Support;

use Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Config as CoreConfig;

/**
 * Builds the Core config object. Core never reads plugin constants itself.
 */
final class Config {

	/**
	 * Capability required for every screen and action.
	 *
	 * @return string
	 */
	public static function capability() {
		return 'manage_options';
	}

	/**
	 * Core config built from the plugin constants.
	 *
	 * @return CoreConfig
	 */
	public static function core() {
		return new CoreConfig(
			array(
				'prefix'             => 'cokama_sai',
				'text_domain'        => 'cokama-site-assistant',
				'version'            => defined( 'COKAMA_SAI_VERSION' ) ? (string) COKAMA_SAI_VERSION : '1.2.22',
				'capability'         => self::capability(),
				'disclaimer_version' => defined( 'COKAMA_SAI_DISCLAIMER_VERSION' ) ? (string) COKAMA_SAI_DISCLAIMER_VERSION : '1',
				// The free plugin only runs the three read-only security checks.
				'features'           => array( 'security' ),
			)
		);
	}
}
