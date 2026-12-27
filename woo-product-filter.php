<?php
/**
 * Plugin Name: Product Filter for WooCommerce by WBW
 * Plugin URI: https://woobewoo.com/product/woocommerce-filter/
 * Description: Filter products in your store in most efficient way
 * Version: 4.2.0-rc3
 * Author: woobewoo
 * Author URI: https://woobewoo.com/
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Text Domain: woo-product-filter
 * Domain Path: /languages
 * WC tested up to: 11.3
 * Requires Plugins: woocommerce
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package WooBeWoo\WC_Product_Filter
 */

defined( 'ABSPATH' ) || exit;

/**
 * Base config constants and functions.
 *
 * @version 3.3.0
 */
require_once __DIR__ . DIRECTORY_SEPARATOR . 'config.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'functions.php';

// woobewoo_pf_decode_settings() and woobewoo_pf_encode_settings() live in functions.php (loaded above), so they
// exist even while a host's opcode cache still serves an older copy of this file right after the folder is replaced.

/**
 * HPOS.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

/**
 * The translations shipped in /languages. WordPress loads a wordpress.org language pack on its own and that one
 * wins; this call adds the shipped file where no pack exists for the site's language (Hebrew, 4.1.0).
 *
 * @since 4.1.0
 */
add_action(
	'init',
	function () {
		load_plugin_textdomain( 'woo-product-filter', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' ); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
	}
);

/**
 * Connect all required core classes.
 *
 * @version 3.4.0
 */
// 4.0.0: also boot under WP-CLI (no REQUEST_URI there) so `wp wpf ...` commands and eval scripts can use the plugin.
// 4.0.1: and when WordPress cron runs from PHP CLI (a system cron calling wp-cron.php), or the index jobs never run.
if ( woobewoo_pf_request() || ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) || 'cli' === PHP_SAPI ) {

	woobewoo_pf_import_class( 'WooBeWoo_PF_Db' );
	woobewoo_pf_import_class( 'WooBeWoo_PF_Installer' );
	woobewoo_pf_import_class( 'WooBeWoo_PF_Base_Object' );
	woobewoo_pf_import_class( 'WooBeWoo_PF_Module' );
	woobewoo_pf_import_class( 'WooBeWoo_PF_Model' );
	woobewoo_pf_import_class( 'WooBeWoo_PF_View' );
	woobewoo_pf_import_class( 'WooBeWoo_PF_Controller' );
	woobewoo_pf_import_class( 'WooBeWoo_PF_Helper' );
	woobewoo_pf_import_class( 'WooBeWoo_PF_Dispatcher' );
	woobewoo_pf_import_class( 'WooBeWoo_PF_Field' );
	woobewoo_pf_import_class( 'WooBeWoo_PF_Table' );
	woobewoo_pf_import_class( 'WooBeWoo_PF_Frame' );

	/**
	 * Deprecated classes.
	 *
	 * @deprecated since version 1.0.1
	 */
	woobewoo_pf_import_class( 'WooBeWoo_PF_Lang' );
	woobewoo_pf_import_class( 'WooBeWoo_PF_Req' );
	woobewoo_pf_import_class( 'WooBeWoo_PF_Uri' );
	woobewoo_pf_import_class( 'WooBeWoo_PF_Html' );
	woobewoo_pf_import_class( 'WooBeWoo_PF_Response' );
	woobewoo_pf_import_class( 'WooBeWoo_PF_Field_Adapter' );
	woobewoo_pf_import_class( 'WooBeWoo_PF_Validator' );
	woobewoo_pf_import_class( 'WooBeWoo_PF_Errors' );
	woobewoo_pf_import_class( 'WooBeWoo_PF_Utils' );
	woobewoo_pf_import_class( 'WooBeWoo_PF_Mod_Installer' );
	woobewoo_pf_import_class( 'WooBeWoo_PF_Installer_Db_Updater' );
	woobewoo_pf_import_class( 'WooBeWoo_PF_Date' );

	/**
	 * Check plugin version - maybe we need to update database, and check global errors in request.
	 */
	WooBeWoo_PF_Installer::update();
	WooBeWoo_PF_Errors::init();
	WooBeWoo_PF_Req::cleanRequest(); // 4.2.0: the plugin's own address parameters are text, never arrays

	/**
	 * Start application.
	 */
	WooBeWoo_PF_Frame::_()->parseRoute();
	WooBeWoo_PF_Frame::_()->init();
	WooBeWoo_PF_Frame::_()->exec();

}
