<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Append-only local audit log table, retention cleanup, CSV export,
 * and WordPress native GDPR personal data exporter & eraser hooks.
 */
class Postlora_Audit {

	const DB_VERSION = '1';
	const CRON_HOOK  = 'postlora_audit_retention_cleanup';

	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'postlora_audit_logs';
	}

	public static function activate() {
		self::create_tables();
		add_option( 'postlora_ai_mode', 'byom_cloud' );
		add_option( 'postlora_widget_enabled', 1 );
		add_option( 'postlora_hide_on_checkout', 1 );
		add_option( 'postlora_enable_wismo', 1 );
		add_option( 'postlora_enable_returns', 1 );
		add_option( 'postlora_enable_credit', 1 );
		add_option( 'postlora_audit_retention_days', 90 );
		add_option( 'postlora_handoff_email', get_option( 'admin_email', '' ) );

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'postlora_db_version', '' ) !== self::DB_VERSION ) {
			self::create_tables();
		}
	}

	private static function create_tables() {
		global $wpdb;
		$table   = self::table_name();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			conversation_id VARCHAR(64) NOT NULL,
			order_id BIGINT UNSIGNED DEFAULT NULL,
			email_hash VARCHAR(64) DEFAULT '',
			event_type VARCHAR(48) NOT NULL,
			ai_mode VARCHAR(24) NOT NULL DEFAULT 'byom_cloud',
			auth_method VARCHAR(24) NOT NULL DEFAULT 'none',
			payload_json LONGTEXT NOT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY idx_conversation (conversation_id),
			KEY idx_order_id (order_id),
			KEY idx_email_hash (email_hash),
			KEY idx_created_at (created_at)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
		update_option( 'postlora_db_version', self::DB_VERSION );
	}

	/**
	 * Append an immutable server-side audit record. Models have zero write/modify access.
	 *
	 * @param array<string, mixed> $entry Entry data.
	 */
	public static function log( array $entry ) {
		global $wpdb;
		$table = self::table_name();

		$email      = isset( $entry['email'] ) ? strtolower( sanitize_email( (string) $entry['email'] ) ) : '';
		$email_hash = '' !== $email ? hash( 'sha256', $email ) : '';

		// Strip raw email from payload JSON before storing to minimize PII footprint.
		$payload = isset( $entry['payload'] ) && is_array( $entry['payload'] ) ? $entry['payload'] : array();
		unset( $payload['email'], $payload['billing_email'], $payload['access_token'], $payload['accept_token'] );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table,
			array(
				'conversation_id' => sanitize_text_field( substr( (string) ( $entry['conversation_id'] ?? '' ), 0, 64 ) ),
				'order_id'        => ! empty( $entry['order_id'] ) ? absint( $entry['order_id'] ) : null,
				'email_hash'      => $email_hash,
				'event_type'      => sanitize_key( (string) ( $entry['event_type'] ?? 'event' ) ),
				'ai_mode'         => sanitize_key( (string) ( $entry['ai_mode'] ?? get_option( 'postlora_ai_mode', 'byom_cloud' ) ) ),
				'auth_method'     => sanitize_key( (string) ( $entry['auth_method'] ?? 'none' ) ),
				'payload_json'    => wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				'created_at'      => current_time( 'mysql', true ),
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Fetch summary KPI metrics for the last 30 days.
	 *
	 * @return array<string, int>
	 */
	public static function get_30d_stats() {
		global $wpdb;
		$table = self::table_name();
		$since = gmdate( 'Y-m-d H:i:s', time() - ( 30 * DAY_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT event_type, COUNT(*) AS cnt, COUNT(DISTINCT conversation_id) AS convs FROM %i WHERE created_at >= %s GROUP BY event_type',
				$table,
				$since
			),
			ARRAY_A
		);

		$stats = array(
			'conversations'      => 0,
			'order_lookups'      => 0,
			'returns_submitted'  => 0,
			'credits_issued'     => 0,
			'human_handoffs'     => 0,
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$stats['conversations'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(DISTINCT conversation_id) FROM %i WHERE created_at >= %s',
				$table,
				$since
			)
		);

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$type = (string) ( $row['event_type'] ?? '' );
				$cnt  = (int) ( $row['cnt'] ?? 0 );
				if ( 'order_lookup' === $type ) {
					$stats['order_lookups'] = $cnt;
				} elseif ( 'return_submitted' === $type ) {
					$stats['returns_submitted'] = $cnt;
				} elseif ( 'credit_accepted' === $type ) {
					$stats['credits_issued'] = $cnt;
				} elseif ( 'human_handoff' === $type ) {
					$stats['human_handoffs'] = $cnt;
				}
			}
		}

		return $stats;
	}

	/**
	 * Fetch recent audit rows for admin dashboard / CSV export.
	 *
	 * @param int $limit Max rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_recent( $limit = 100 ) {
		global $wpdb;
		$table = self::table_name();
		$limit = min( 500, max( 1, absint( $limit ) ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, conversation_id, order_id, event_type, ai_mode, auth_method, payload_json, created_at FROM %i ORDER BY id DESC LIMIT %d',
				$table,
				$limit
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	public static function init_privacy_hooks() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'purge_expired_logs' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	public static function purge_expired_logs() {
		global $wpdb;
		$days = max( 7, min( 365, (int) get_option( 'postlora_audit_retention_days', 90 ) ) );
		$cut  = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $table, $cut ) );
	}

	public static function register_exporter( $exporters ) {
		$exporters['postlora-audit-logs'] = array(
			'exporter_friendly_name' => __( 'Postlora Support Audit Logs', 'postlora-for-woocommerce' ),
			'callback'               => array( __CLASS__, 'export_personal_data' ),
		);
		return $exporters;
	}

	public static function export_personal_data( $email_address, $page = 1 ) {
		global $wpdb;
		$email = strtolower( sanitize_email( (string) $email_address ) );
		if ( '' === $email ) {
			return array( 'data' => array(), 'done' => true );
		}
		$hash   = hash( 'sha256', $email );
		$table  = self::table_name();
		$offset = ( max( 1, absint( $page ) ) - 1 ) * 100;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, conversation_id, order_id, event_type, ai_mode, auth_method, payload_json, created_at FROM %i WHERE email_hash = %s ORDER BY id ASC LIMIT 100 OFFSET %d',
				$table,
				$hash,
				$offset
			),
			ARRAY_A
		);

		$export_items = array();
		foreach ( (array) $rows as $row ) {
			$export_items[] = array(
				'group_id'    => 'postlora-audit',
				'group_label' => __( 'Postlora Support Audit Logs', 'postlora-for-woocommerce' ),
				'item_id'     => 'postlora-log-' . (int) $row['id'],
				'data'        => array(
					array( 'name' => __( 'Timestamp (UTC)', 'postlora-for-woocommerce' ), 'value' => (string) $row['created_at'] ),
					array( 'name' => __( 'Conversation ID', 'postlora-for-woocommerce' ), 'value' => (string) $row['conversation_id'] ),
					array( 'name' => __( 'Order ID', 'postlora-for-woocommerce' ), 'value' => (string) ( $row['order_id'] ?? '' ) ),
					array( 'name' => __( 'Event Type', 'postlora-for-woocommerce' ), 'value' => (string) $row['event_type'] ),
					array( 'name' => __( 'Details', 'postlora-for-woocommerce' ), 'value' => (string) $row['payload_json'] ),
				),
			);
		}

		return array(
			'data' => $export_items,
			'done' => count( (array) $rows ) < 100,
		);
	}

	public static function register_eraser( $erasers ) {
		$erasers['postlora-audit-logs'] = array(
			'eraser_friendly_name' => __( 'Postlora Support Audit Logs', 'postlora-for-woocommerce' ),
			'callback'             => array( __CLASS__, 'erase_personal_data' ),
		);
		return $erasers;
	}

	public static function erase_personal_data( $email_address, $page = 1 ) {
		global $wpdb;
		$email = strtolower( sanitize_email( (string) $email_address ) );
		if ( '' === $email ) {
			return array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true );
		}
		$hash  = hash( 'sha256', $email );
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE email_hash = %s', $table, $hash ) );

		return array(
			'items_removed'  => $deleted > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
