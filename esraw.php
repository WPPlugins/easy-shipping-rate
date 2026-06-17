<?php

/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the plugin
 * admin area. This file also includes all of the dependencies used by the plugin,
 * registers the activation and deactivation functions, and defines a function
 * that starts the plugin.
 *
 * @link              https://wordpress.org/plugins/easy-shipping-rate/
 * @since             1.0.0
 * @package           Esraw
 *
 * @wordpress-plugin
 * Plugin Name:       Easy Shipping Rate for WooCommerce
 * Plugin URI:        https://wordpress.org/plugins/easy-shipping-rate/
 * Description:       Create flexible, conditional shipping methods for WooCommerce based on cart total, weight, dimensions, products, user role, location and more.
 * Version:           1.1.0
 * Requires at least: 4.0.1
 * Requires PHP:      7.4
 * Author:            FLINIMI
 * Author URI:        https://profiles.wordpress.org/azouamauriac/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       easy-shipping-rate
 * Domain Path:       /languages
 * Requires Plugins:  woocommerce
 * WC requires at least: 4.0.0
 * WC tested up to:   10.8
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Currently plugin version.
 * Start at version 1.0.0 and use SemVer - https://semver.org
 * Rename this for your plugin and update it as you release new versions.
 */
define( 'ESRAW_VERSION', '1.1.0' );

/**
 * The code that runs during plugin activation.
 * This action is documented in includes/class-esraw-activator.php
 */
function activate_esraw() {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-esraw-activator.php';
	Esraw_Activator::activate();
}

/**
 * The code that runs during plugin deactivation.
 * This action is documented in includes/class-esraw-deactivator.php
 */
function deactivate_esraw() {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-esraw-deactivator.php';
	Esraw_Deactivator::deactivate();
}

register_activation_hook( __FILE__, 'activate_esraw' );
register_deactivation_hook( __FILE__, 'deactivate_esraw' );

/**
 * Declare HPOS and Cart/Checkout Blocks compatibility: this plugin only
 * registers a shipping method and never touches the orders datastore.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

require_once plugin_dir_path( __FILE__ ) . 'includes/functions.php';

/** Admin notice shown when the required WooCommerce plugin is inactive. */
function esraw_woocommerce_missing_notice() {
	echo '<div class="notice notice-error"><p>';
	echo esc_html__( 'Easy Shipping Rate for WooCommerce requires WooCommerce to be installed and active.', 'easy-shipping-rate' );
	echo '</p></div>';
}

/**
 * Bootstrap on plugins_loaded so WC_Shipping_Method (our parent class) exists,
 * and bail with a notice rather than fatally erroring when WooCommerce is absent.
 */
function run_esraw() {

	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'esraw_woocommerce_missing_notice' );
		return;
	}

	require_once plugin_dir_path( __FILE__ ) . 'includes/class-esraw-shipping-easy-rate.php';
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-esraw.php';

	$plugin = new Esraw();
	$plugin->run();
}
add_action( 'plugins_loaded', 'run_esraw' );

/**
 * Add a "Settings" shortcut to the plugins list.
 *
 * @param array $links Existing action links.
 * @return array
 */
function esraw_plugin_action_links( $links ) {
	$settings_url  = admin_url( 'admin.php?page=wc-settings&tab=shipping&section=esraw' );
	$settings_link = '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'easy-shipping-rate' ) . '</a>';
	array_unshift( $links, $settings_link );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'esraw_plugin_action_links' );
