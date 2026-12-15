<?php
/**
 * PHPUnit bootstrap for unit and integration runs.
 *
 * @package Cokama\SiteAssistant\Tests
 */

require_once dirname( __DIR__ ) . '/vendor/autoload.php';
$cokama_sai_prefixed = dirname( __DIR__ ) . '/vendor-prefixed/autoload.php';
if ( is_readable( $cokama_sai_prefixed ) ) {
	require_once $cokama_sai_prefixed;
}

$cokama_sai_suite = getenv( 'COKAMA_SA_TESTSUITE' );
if ( ! $cokama_sai_suite ) {
	$cokama_sai_suite = 'unit';
}

if ( 'integration' !== $cokama_sai_suite && ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		private $code;
		private $message;
		private $data;
		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}
		public function get_error_code() {
			return $this->code;
		}
		public function get_error_message() {
			return $this->message;
		}
		public function get_error_data() {
			return $this->data;
		}
	}
}
if ( 'integration' !== $cokama_sai_suite && ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}

if ( 'integration' !== $cokama_sai_suite ) {
	defined( 'ABSPATH' ) || define( 'ABSPATH', dirname( __DIR__ ) . '/tests/wordpress/wordpress/' );
	defined( 'COKAMA_SAI_VERSION' ) || define( 'COKAMA_SAI_VERSION', '1.2.21' );
	defined( 'COKAMA_SAI_FILE' ) || define( 'COKAMA_SAI_FILE', dirname( __DIR__ ) . '/cokama-site-assistant.php' );
	defined( 'COKAMA_SAI_DIR' ) || define( 'COKAMA_SAI_DIR', dirname( __DIR__ ) . '/' );
	defined( 'COKAMA_SAI_URL' ) || define( 'COKAMA_SAI_URL', 'https://example.test/wp-content/plugins/cokama-site-assistant/' );
	defined( 'COKAMA_SAI_SLUG' ) || define( 'COKAMA_SAI_SLUG', 'cokama-site-assistant' );
	defined( 'COKAMA_SAI_PREFIX' ) || define( 'COKAMA_SAI_PREFIX', 'cokama_sai_' );
	require_once dirname( __DIR__ ) . '/src/Support/Autoload.php';
	\Cokama\SiteAssistant\Support\Autoload::register();
}

if ( 'integration' === $cokama_sai_suite ) {
	$cokama_sai_wp_tests = getenv( 'WP_TESTS_DIR' );
	if ( ! $cokama_sai_wp_tests ) {
		$cokama_sai_wp_tests = dirname( __DIR__ ) . '/tests/wordpress/wordpress-tests-lib';
	}
	if ( ! is_readable( $cokama_sai_wp_tests . '/includes/functions.php' ) ) {
		fwrite( STDERR, "WP test suite not found at {$cokama_sai_wp_tests}.\n" );
		exit( 1 );
	}
	require_once $cokama_sai_wp_tests . '/includes/functions.php';
	tests_add_filter(
		'muplugins_loaded',
		static function () {
			require_once dirname( __DIR__ ) . '/cokama-site-assistant.php';
		}
	);
	require_once $cokama_sai_wp_tests . '/includes/bootstrap.php';
}
