<?php
/**
 * Uninstall Postlora for WooCommerce.
 *
 * Cleans up plugin options, scheduled events, cached transients, and the local audit log table.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

wp_clear_scheduled_hook( 'postlora_audit_retention_cleanup' );

$postlora_options = array(
	'postlora_db_version',
	'postlora_ai_mode',
	'postlora_managed_opt_in',
	'postlora_widget_enabled',
	'postlora_hide_on_checkout',
	'postlora_enable_wismo',
	'postlora_enable_returns',
	'postlora_enable_credit',
	'postlora_byom_provider',
	'postlora_byom_base_url',
	'postlora_byom_model',
	'postlora_byom_api_key_enc',
	'postlora_self_hosted_provider',
	'postlora_self_hosted_url',
	'postlora_self_hosted_model',
	'postlora_self_hosted_key_enc',
	'postlora_managed_endpoint',
	'postlora_managed_store_id',
	'postlora_managed_secret_enc',
	'postlora_brand_color',
	'postlora_store_policy',
	'postlora_fluent_support_enabled',
	'postlora_handoff_email',
	'postlora_portal_url',
	'postlora_return_instructions',
	'postlora_audit_retention_days',
	'postlora_turnstile_site_key',
	'postlora_turnstile_secret_key',
);

foreach ( $postlora_options as $postlora_opt ) {
	delete_option( $postlora_opt );
}

delete_transient( 'postlora_detected_portal_url' );

global $wpdb;

// Remove ephemeral Postlora transients (OTP, session, confirm tokens, rate limits).
$postlora_like_transient = $wpdb->esc_like( '_transient_postlora_' ) . '%';
$postlora_like_timeout   = $wpdb->esc_like( '_transient_timeout_postlora_' ) . '%';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cleanup during plugin uninstall.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$postlora_like_transient,
		$postlora_like_timeout
	)
);

// Drop custom audit log table.
$postlora_audit_table = $wpdb->prefix . 'postlora_audit_logs';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Dropping plugin-owned table on uninstall.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $postlora_audit_table ) );
