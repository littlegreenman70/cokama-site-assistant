<?php
/**
 * Plugin bootstrap.
 *
 * @package Cokama\SiteAssistant
 */

namespace Cokama\SiteAssistant;

use Cokama\SiteAssistant\Admin\Admin;
use Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Storage\Log;
use Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Storage\Reports;
use Cokama\SiteAssistant\Support\Config;
use Cokama\SiteAssistant\Vendor\Cokama\Core\Core;

/**
 * Wires the plugin once WordPress is loaded.
 */
final class Plugin {

	/**
	 * Cleanup cron hook.
	 */
	const CRON_HOOK = 'cokama_sai_cleanup_log';

	/**
	 * Singleton.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Tools core instance.
	 *
	 * @var Core|null
	 */
	private $core = null;

	/**
	 * Init callback.
	 *
	 * @return void
	 */
	public static function boot() {
		self::instance();
	}

	/**
	 * Instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->start();
		}
		return self::$instance;
	}

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	private function start() {
		$this->core = Core::boot(
			array(
				'plugin_file' => COKAMA_SAI_FILE,
				'slug'        => COKAMA_SAI_SLUG,
				'prefix'      => 'cokama_sai',
				'name'        => __( 'Cokama Site Assistant', 'cokama-site-assistant' ),
				'version'     => COKAMA_SAI_VERSION,
				'text_domain' => 'cokama-site-assistant',
				'capability'  => Config::capability(),
				'description' => __( 'Three AI-explained security checks for your site.', 'cokama-site-assistant' ),
				'tagline'     => __( 'Read-only checks for malware signs, security settings and updates.', 'cokama-site-assistant' ),
				'wporg_url'   => 'https://wordpress.org/plugins/cokama-site-assistant/',
				'icon'        => 'dashicons-shield',
			)
		);

		$admin = new Admin( $this->core );
		$admin->hooks();

		add_action( self::CRON_HOOK, array( $this, 'cleanup_log' ) );
	}

	/**
	 * Tools core instance.
	 *
	 * @return Core|null
	 */
	public function core() {
		return $this->core;
	}

	/**
	 * Daily log cleanup.
	 *
	 * @return void
	 */
	public function cleanup_log() {
		( new Log( Config::core() ) )->cleanup( 90 );
	}

	/**
	 * Activation: create tables and schedule daily cleanup.
	 *
	 * @return void
	 */
	public static function activate() {
		$config = Config::core();
		( new Log( $config ) )->install();
		( new Reports( $config ) )->install();
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 3600, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Deactivation: unschedule cleanup.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}
}
