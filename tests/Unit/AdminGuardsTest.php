<?php
/**
 * Capability and nonce guard tests for admin handlers.
 *
 * @package Cokama\SiteAssistant\Tests\Unit
 */

namespace Cokama\SiteAssistant\Tests\Unit;

use Brain\Monkey\Functions;
use Cokama\SiteAssistant\Admin\Admin;
use Cokama\SiteAssistant\Vendor\Cokama\Core\Core;

final class JsonStop extends \RuntimeException {
	/** @var mixed */
	public $payload;
	/** @var int */
	public $status;
	public function __construct( $payload, $status ) {
		parent::__construct( 'json stop' );
		$this->payload = $payload;
		$this->status  = (int) $status;
	}
}

final class WpDieStop extends \RuntimeException {
	/** @var array<string,mixed> */
	public $args;
	public function __construct( $args ) {
		parent::__construct( 'wp_die stop' );
		$this->args = $args;
	}
}

final class AdminGuardsTest extends UnitTestCase {

	/** @var Admin */
	private $admin;

	/** @var string */
	private $nonce_action = '';

	protected function setUp(): void {
		parent::setUp();
		$ref         = new \ReflectionClass( Core::class );
		$core        = $ref->newInstanceWithoutConstructor();
		$this->admin = new Admin( $core );
		$test        = $this;
		$this->nonce_action = '';
		Functions\when( 'wp_die' )->alias(
			static function ( $message, $title = '', $args = array() ) {
				throw new WpDieStop( array( 'message' => $message, 'title' => $title, 'args' => $args ) );
			}
		);
		Functions\when( 'wp_send_json_error' )->alias(
			static function ( $data = null, $status = null ) {
				throw new JsonStop( $data, null === $status ? 200 : $status );
			}
		);
		Functions\when( 'wp_send_json_success' )->alias(
			static function ( $data = null, $status = null ) {
				throw new JsonStop( $data, null === $status ? 200 : $status );
			}
		);
		Functions\when( 'wp_unslash' )->returnArg( 1 );
		Functions\when( 'sanitize_text_field' )->returnArg( 1 );
		Functions\when( 'esc_html__' )->returnArg( 1 );
		Functions\when( 'admin_url' )->returnArg( 1 );
		Functions\when( 'add_query_arg' )->alias(
			static function ( $args, $url ) {
				return $url . '?' . http_build_query( $args );
			}
		);
		Functions\when( 'wp_nonce_url' )->returnArg( 1 );
		Functions\when( 'wp_safe_redirect' )->justReturn( true );
		Functions\when( 'check_ajax_referer' )->alias(
			static function ( $action ) use ( $test ) {
				$test->nonce_action = (string) $action;
				return 1;
			}
		);
		Functions\when( 'check_admin_referer' )->alias(
			static function ( $action ) use ( $test ) {
				$test->nonce_action = (string) $action;
				throw new \RuntimeException( 'nonce check reached' );
			}
		);
		Functions\when( 'get_current_user_id' )->justReturn( 12 );
		Functions\when( 'wp_doing_ajax' )->justReturn( true );
	}

	public function test_ajax_handlers_require_capability_before_nonce() {
		Functions\when( 'current_user_can' )->justReturn( false );
		foreach ( array( 'ajax_run_start', 'ajax_run_step', 'ajax_dismiss_pro' ) as $method ) {
			$caught = null;
			try {
				$this->admin->$method();
			} catch ( JsonStop $e ) {
				$caught = $e;
			}
			$this->assertInstanceOf( JsonStop::class, $caught, $method . ' must stop for low capability' );
			$this->assertSame( 403, $caught->status );
			$this->assertSame( '', $this->nonce_action );
		}
		$this->assertSame( array(), $this->user_meta );
		$this->assertSame( array(), $this->options );
	}

	public function test_ajax_dismiss_pro_checks_nonce_and_writes_only_own_user_meta() {
		Functions\when( 'current_user_can' )->justReturn( true );
		$caught = null;
		try {
			$this->admin->ajax_dismiss_pro();
		} catch ( JsonStop $e ) {
			$caught = $e;
		}
		$this->assertInstanceOf( JsonStop::class, $caught );
		$this->assertSame( 200, $caught->status );
		$this->assertSame( array( 'dismissed' => true ), $caught->payload );
		$this->assertSame( 'cokama_sai_pro', $this->nonce_action );
		$this->assertSame( '1', $this->user_meta[12]['cokama_sai_pro_dismissed'] );
	}

	public function test_settings_and_disclaimer_handlers_reject_low_capability() {
		Functions\when( 'current_user_can' )->justReturn( false );
		foreach ( array( 'handle_settings', 'handle_disclaimer', 'handle_pause' ) as $method ) {
			$caught = null;
			try {
				$this->admin->$method();
			} catch ( WpDieStop $e ) {
				$caught = $e;
			}
			$this->assertInstanceOf( WpDieStop::class, $caught, $method . ' must wp_die for low capability' );
			$this->assertSame( 403, $caught->args['args']['response'] );
			$this->assertSame( '', $this->nonce_action );
		}
		$this->assertSame( array(), $this->options );
		$this->assertSame( array(), $this->user_meta );
	}

	public function test_settings_handler_verifies_nonce_before_writing() {
		Functions\when( 'current_user_can' )->justReturn( true );
		$_POST  = array( 'monthly_cap_tokens' => '999999' );
		$caught = null;
		try {
			$this->admin->handle_settings();
		} catch ( \RuntimeException $e ) {
			$caught = $e;
		} finally {
			$_POST = array();
		}
		$this->assertNotNull( $caught );
		$this->assertSame( 'cokama_sai_settings', $this->nonce_action );
		$this->assertSame( array(), $this->options );
	}

	public function test_pause_handler_verifies_nonce_before_writing() {
		Functions\when( 'current_user_can' )->justReturn( true );
		$caught = null;
		try {
			$this->admin->handle_pause();
		} catch ( \RuntimeException $e ) {
			$caught = $e;
		}
		$this->assertNotNull( $caught );
		$this->assertSame( 'cokama_sai_pause', $this->nonce_action );
		$this->assertSame( array(), $this->options );
	}

	public function test_dismissed_pro_line_is_never_shown_again() {
		Functions\when( 'get_user_meta' )->alias(
			static function ( $user_id, $key, $single = false ) {
				return 'cokama_sai_pro_dismissed' === $key ? '1' : '';
			}
		);
		$ref    = new \ReflectionClass( Admin::class );
		$method = $ref->getMethod( 'render_upsell' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		ob_start();
		$method->invoke( $this->admin );
		$html = (string) ob_get_clean();
		$this->assertSame( '', $html );
	}

	public function test_disclaimer_banner_always_contains_short_and_full_text() {
		$ref    = new \ReflectionClass( Admin::class );
		$method = $ref->getMethod( 'render_disclaimer_banner' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		ob_start();
		$method->invoke( $this->admin );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Use at your own peril', $html );
		$this->assertStringContainsString( 'at your own risk', $html );
		$source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/vendor-prefixed/cokama/site-assistant-core/src/Disclaimer.php' );
		$this->assertStringNotContainsString( 'apply_filters', $source );
		$this->assertStringNotContainsString( 'get_option', $source );
	}

	public function test_run_start_handler_verifies_nonce_and_prompt_whitelist() {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'get_user_meta' )->justReturn( array( 'version' => '1', 'time' => time() ) );
		$_POST  = array( 'prompt' => 'not-a-prompt' );
		$caught = null;
		try {
			$this->admin->ajax_run_start();
		} catch ( JsonStop $e ) {
			$caught = $e;
		} finally {
			$_POST = array();
		}
		$this->assertInstanceOf( JsonStop::class, $caught );
		$this->assertSame( 'cokama_sai_run', $this->nonce_action );
		$this->assertSame( 403, $caught->status );
		$this->assertSame( 'unknown_prompt', $caught->payload['code'] );
	}

	public function test_free_steps_aside_when_pro_is_active() {
		Functions\when( 'apply_filters' )->alias(
			static function ( $hook, $value ) {
				return 'cokama_sai_pro_active' === $hook ? true : $value;
			}
		);
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'esc_url' )->returnArg( 1 );
		$this->assertTrue( Admin::pro_active() );

		$registered = array();
		Functions\when( 'add_submenu_page' )->alias(
			static function ( $parent ) use ( &$registered ) {
				$registered[] = $parent;
				return 'hook';
			}
		);
		$this->admin->menu();
		$this->assertSame( array( '' ), $registered, 'With Pro active the free page is registered hidden, outside any menu.' );

		ob_start();
		$this->admin->render_step_aside();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Cokama Site Assistant Pro is active and includes everything here.', $html );
		$this->assertStringContainsString( 'page=cokama-site-assistant-pro', $html );
		$this->assertStringNotContainsString( 'cokama-sai-run', $html );
	}

	public function test_free_is_not_hidden_without_pro() {
		Functions\when( 'apply_filters' )->alias(
			static function ( $hook, $value ) {
				return $value;
			}
		);
		$this->assertSame( defined( 'COKAMA_SAP_VERSION' ), Admin::pro_active() );
	}

	public function test_free_config_enables_only_security() {
		$config = \Cokama\SiteAssistant\Support\Config::core();
		$this->assertSame( array( 'security' ), $config->features() );
		$this->assertSame( array( 'malware', 'security', 'updates' ), array_keys( \Cokama\SiteAssistant\Vendor\Cokama\SiteAssistant\Core\Prompts\Catalog::all( $config ) ) );
	}
}
