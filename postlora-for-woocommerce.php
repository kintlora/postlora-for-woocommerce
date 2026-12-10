<?php
/**
 * Plugin Name:       Postlora for WooCommerce
 * Plugin URI:        https://kintlora.com/products/postlora
 * Description:       Multilingual (EN/DE/JA/ZH) AI post-purchase support for WooCommerce. Free BYOM Cloud API & self-hosted Ollama/llama.cpp, plus optional Managed AI.
 * Version:           0.1.0
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            Kintlora Studio
 * Author URI:        https://kintlora.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       postlora-for-woocommerce
 * Requires Plugins:  woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'POSTLORA_VERSION', '0.1.0' );
define( 'POSTLORA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'POSTLORA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'POSTLORA_MANAGED_DEFAULT_ENDPOINT', 'https://postlora-api.kintlora.com' );

if ( ! class_exists( 'Kintlora_Store_Connection', false ) ) {
	require_once POSTLORA_PLUGIN_DIR . 'includes/class-kintlora-store-connection.php';
}
require_once POSTLORA_PLUGIN_DIR . 'includes/class-postlora-i18n.php';
require_once POSTLORA_PLUGIN_DIR . 'includes/class-postlora-audit.php';
require_once POSTLORA_PLUGIN_DIR . 'includes/class-postlora-security.php';
require_once POSTLORA_PLUGIN_DIR . 'includes/class-postlora-orders.php';
require_once POSTLORA_PLUGIN_DIR . 'includes/class-postlora-local-llm.php';
require_once POSTLORA_PLUGIN_DIR . 'includes/class-postlora-rest-api.php';
require_once POSTLORA_PLUGIN_DIR . 'public/widget.php';
require_once POSTLORA_PLUGIN_DIR . 'admin/settings-page.php';

register_activation_hook( __FILE__, array( 'Postlora_Audit', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Postlora_Audit', 'deactivate' ) );

// Declare WooCommerce HPOS (High-Performance Order Storage) compatibility.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		add_action( 'init', array( 'Postlora_Audit', 'maybe_upgrade' ) );
		Postlora_Audit::init_privacy_hooks();
		Postlora_REST_API::init();
		// Non-production environments can opt into an external private evaluation adapter.
		$eval_adapter = getenv( 'POSTLORA_EVAL_ADAPTER_PATH' );
		if ( in_array( wp_get_environment_type(), array( 'local', 'development', 'staging' ), true )
			&& getenv( 'POSTLORA_EVAL_TOKEN' ) && is_string( $eval_adapter ) && '' !== $eval_adapter && is_file( $eval_adapter ) ) {
			require_once $eval_adapter;
			Postlora_Eval_API::init();
		}
		Postlora_Widget::init();
		Postlora_Admin_Settings::init();
	}
);
