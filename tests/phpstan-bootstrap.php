<?php
/**
 * PHPStan bootstrap: plugin constants and the prefixed autoloader.
 *
 * @package Cokama\SiteAssistant\Tests
 */

defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . '/wordpress-stub/' );
define( 'COKAMA_SAI_VERSION', '1.2.22' );
define( 'COKAMA_SAI_FILE', dirname( __DIR__ ) . '/cokama-site-assistant.php' );
define( 'COKAMA_SAI_DIR', dirname( __DIR__ ) . '/' );
define( 'COKAMA_SAI_URL', 'https://example.test/wp-content/plugins/cokama-site-assistant/' );
define( 'COKAMA_SAI_SLUG', 'cokama-site-assistant' );
define( 'COKAMA_SAI_PREFIX', 'cokama_sai_' );

$cokama_sai_prefixed = dirname( __DIR__ ) . '/vendor-prefixed/autoload.php';
if ( is_readable( $cokama_sai_prefixed ) ) {
	require_once $cokama_sai_prefixed;
}
require_once dirname( __DIR__ ) . '/src/Support/Autoload.php';
\Cokama\SiteAssistant\Support\Autoload::register();
