<?php
/**
 * Plugin Name:       Cokama Site Assistant
 * Plugin URI:        https://cokama.com/plugins/cokama-site-assistant/
 * Description:       Three AI-explained security checks for your site: malware signs, security settings and updates, in plain English. Read-only.
 * Version:           1.2.22
 * Requires at least: 7.0
 * Requires PHP:      7.4
 * Author:            iWorks Ireland
 * Author URI:        https://cokama.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cokama-site-assistant
 * Domain Path:       /languages
 *
 * @package Cokama\SiteAssistant
 */

defined( 'ABSPATH' ) || exit;

define( 'COKAMA_SAI_VERSION', '1.2.22' );
define( 'COKAMA_SAI_FILE', __FILE__ );
define( 'COKAMA_SAI_DIR', plugin_dir_path( __FILE__ ) );
define( 'COKAMA_SAI_URL', plugin_dir_url( __FILE__ ) );
define( 'COKAMA_SAI_SLUG', 'cokama-site-assistant' );
define( 'COKAMA_SAI_PREFIX', 'cokama_sai_' );

$cokama_sai_autoload = COKAMA_SAI_DIR . 'vendor-prefixed/autoload.php';
if ( is_readable( $cokama_sai_autoload ) ) {
	require_once $cokama_sai_autoload;
	require_once COKAMA_SAI_DIR . 'src/Support/Autoload.php';
	Cokama\SiteAssistant\Support\Autoload::register();
} else {
	require_once COKAMA_SAI_DIR . 'vendor/autoload.php';
	require_once COKAMA_SAI_DIR . 'src/Support/Autoload.php';
	Cokama\SiteAssistant\Support\Autoload::register();
}

register_activation_hook( __FILE__, array( 'Cokama\\SiteAssistant\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Cokama\\SiteAssistant\\Plugin', 'deactivate' ) );

add_action( 'init', array( 'Cokama\\SiteAssistant\\Plugin', 'boot' ), -1 );
