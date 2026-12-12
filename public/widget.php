<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Storefront widget loader.
 *
 * Full-page cache safety invariant:
 * - Never outputs user identity, email, nonce, or session tokens into cacheable HTML.
 * - Hides automatically on WooCommerce Checkout pages by default.
 */
class Postlora_Widget {

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render_mount_point' ), 30 );
	}

	private static function should_render() {
		if ( is_admin() || ! (bool) get_option( 'postlora_widget_enabled', 1 ) || 'off' === Postlora_Security::ai_mode() ) {
			return false;
		}
		if ( (bool) get_option( 'postlora_hide_on_checkout', 1 ) && function_exists( 'is_checkout' ) && is_checkout() ) {
			return false;
		}
		return (bool) apply_filters( 'postlora_should_render_widget', true );
	}

	public static function enqueue_assets() {
		if ( ! self::should_render() ) {
			return;
		}

		wp_enqueue_style(
			'postlora-widget',
			POSTLORA_PLUGIN_URL . 'assets/css/postlora-widget.css',
			array(),
			POSTLORA_VERSION
		);

		wp_enqueue_script(
			'postlora-widget',
			POSTLORA_PLUGIN_URL . 'assets/js/postlora-widget.js',
			array(),
			POSTLORA_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		// Only static, non-user-specific public config is localized (100% page-cache safe).
		$lang        = Postlora_I18n::normalize_lang();
		$strings     = Postlora_I18n::get_widget_strings( $lang );
		$brand_color = sanitize_hex_color( (string) get_option( 'postlora_brand_color', '#143e31' ) );
		wp_localize_script(
			'postlora-widget',
			'PostloraConfig',
			array(
				'restBase'      => esc_url_raw( untrailingslashit( rest_url( 'postlora/v1' ) ) ),
				'siteLang'      => $lang,
				'brandColor'    => $brand_color ? $brand_color : '#143e31',
				'launcherLabel' => $strings['launcher_label'] ?? $strings['title'],
			)
		);
	}

	public static function render_mount_point() {
		if ( ! self::should_render() ) {
			return;
		}
		echo '<div id="postlora-widget-root" aria-live="polite"></div>';
	}
}
