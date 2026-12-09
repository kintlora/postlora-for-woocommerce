<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Standalone WISMO order & shipment tracking lookup + automatic bridge to Kintlora for WooCommerce
 * (item-level partial returns, 110% Store Credit, damage photo portal, and EU 2023/2673 withdrawal routing).
 */
class Postlora_Orders {

	public static function is_kintlora_active() {
		return class_exists( 'Kintlora_REST_API' ) && class_exists( 'Kintlora_Tracking' );
	}

	/**
	 * Resolve numeric or custom formatted WooCommerce order numbers (supports Sequential Order Numbers via meta/filter).
	 *
	 * @param string|int $raw_ref Raw order reference entered by customer.
	 * @return WC_Order|null
	 */
	public static function resolve_order( $raw_ref ) {
		$raw = trim( sanitize_text_field( (string) $raw_ref ) );
		if ( '' === $raw ) {
			return null;
		}
		$clean    = ltrim( $raw, '#' );
		$order_id = (int) apply_filters( 'postlora_resolve_order_id', 0, $clean );

		if ( ! $order_id && ctype_digit( $clean ) ) {
			$order_id = absint( $clean );
		}

		if ( $order_id > 0 ) {
			$order = wc_get_order( $order_id );
			if ( $order instanceof WC_Order ) {
				return $order;
			}
		}

		// Fallback lookup for common Sequential Order Numbers meta fields (HPOS-compatible wc_get_orders).
		if ( function_exists( 'wc_get_orders' ) ) {
			foreach ( array( '_order_number_formatted', '_order_number' ) as $meta_key ) {
				$matches = wc_get_orders(
					array(
						'limit'      => 1,
						// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Fallback lookup for custom sequential order numbers.
						'meta_key'   => $meta_key,
						// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Fallback lookup for custom sequential order numbers.
						'meta_value' => $clean,
					)
				);
				if ( ! empty( $matches ) && $matches[0] instanceof WC_Order ) {
					return $matches[0];
				}
			}
		}

		return null;
	}

	/**
	 * Build carrier tracking URLs when no explicit URL is stored (EU / US / JP carriers).
	 *
	 * @param string $provider        Carrier name.
	 * @param string $tracking_number Tracking code.
	 * @param string $custom_url      Explicit tracking URL if present.
	 * @return string
	 */
	public static function build_tracking_url( $provider, $tracking_number, $custom_url = '' ) {
		if ( ! empty( $custom_url ) && preg_match( '#^https?://#i', $custom_url ) ) {
			return esc_url_raw( $custom_url );
		}
		$num = rawurlencode( trim( (string) $tracking_number ) );
		if ( '' === $num ) {
			return '';
		}
		$p = strtolower( trim( (string) $provider ) );

		if ( false !== strpos( $p, 'dhl' ) ) {
			return 'https://www.dhl.com/global-en/home/tracking.html?tracking-id=' . $num;
		}
		if ( false !== strpos( $p, 'dpd' ) ) {
			return 'https://tracking.dpd.de/status/en_US/parcel/' . $num;
		}
		if ( false !== strpos( $p, 'ups' ) ) {
			return 'https://www.ups.com/track?tracknum=' . $num;
		}
		if ( false !== strpos( $p, 'fedex' ) ) {
			return 'https://www.fedex.com/fedextrack/?trknbr=' . $num;
		}
		if ( false !== strpos( $p, 'usps' ) ) {
			return 'https://tools.usps.com/go/TrackConfirmAction?tLabels=' . $num;
		}
		if ( false !== strpos( $p, 'royal' ) ) {
			return 'https://www.royalmail.com/track-your-item#/tracking-results/' . $num;
		}
		if ( false !== strpos( $p, 'yamato' ) || false !== strpos( $p, 'kuroneko' ) ) {
			return 'https://jizen.kuronekoyamato.co.jp/jizen/servlet/crjz.b.NQ0010?id=' . $num;
		}
		if ( false !== strpos( $p, 'japan post' ) || false !== strpos( $p, 'jp post' ) ) {
			return 'https://trackings.post.japanpost.jp/services/srv/search/?requestNo1=' . $num . '&locale=en';
		}
		if ( false !== strpos( $p, 'sagawa' ) ) {
			return 'https://k2k.sagawa-exp.co.jp/p/web/okurijosearch.do?okurijoNo=' . $num;
		}

		return '';
	}

	/**
	 * Read shipment tracking items (reuses Kintlora_Tracking if active, otherwise reads common plugin meta standalone).
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @return array<int, array<string, string>>
	 */
	public static function get_tracking_items( WC_Order $order ) {
		if ( class_exists( 'Kintlora_Tracking' ) && method_exists( 'Kintlora_Tracking', 'get_order_tracking' ) ) {
			return (array) Kintlora_Tracking::get_order_tracking( $order );
		}

		$items = array();
		$seen  = array();
		$add   = function ( $provider, $number, $url = '', $date_shipped = '' ) use ( &$items, &$seen ) {
			$clean_num = sanitize_text_field( (string) $number );
			if ( '' === $clean_num || isset( $seen[ strtolower( $clean_num ) ] ) ) {
				return;
			}
			$seen[ strtolower( $clean_num ) ] = true;
			$clean_provider                   = sanitize_text_field( (string) $provider );
			if ( '' === $clean_provider ) {
				$clean_provider = 'Carrier';
			}
			$clean_date = '';
			if ( is_numeric( $date_shipped ) && (int) $date_shipped > 0 ) {
				$clean_date = gmdate( 'Y-m-d', (int) $date_shipped );
			} elseif ( ! empty( $date_shipped ) ) {
				$clean_date = sanitize_text_field( (string) $date_shipped );
			}
			$items[] = array(
				'provider'        => $clean_provider,
				'tracking_number' => $clean_num,
				'tracking_url'    => self::build_tracking_url( $clean_provider, $clean_num, $url ),
				'date_shipped'    => $clean_date,
			);
		};

		// 1. WooCommerce Shipment Tracking / AST.
		$wc_st = $order->get_meta( '_wc_shipment_tracking_items', true );
		if ( is_array( $wc_st ) ) {
			foreach ( $wc_st as $entry ) {
				if ( is_array( $entry ) ) {
					$add(
						! empty( $entry['custom_tracking_provider'] ) ? $entry['custom_tracking_provider'] : ( $entry['tracking_provider'] ?? '' ),
						$entry['tracking_number'] ?? '',
						$entry['custom_tracking_link'] ?? '',
						$entry['date_shipped'] ?? ''
					);
				}
			}
		}

		// 2. AfterShip.
		$aftership = $order->get_meta( '_aftership_tracking_items', true );
		if ( is_array( $aftership ) ) {
			foreach ( $aftership as $entry ) {
				if ( is_array( $entry ) ) {
					$add(
						$entry['slug'] ?? ( $entry['tracking_provider_name'] ?? '' ),
						$entry['tracking_number'] ?? '',
						$entry['tracking_link'] ?? '',
						''
					);
				}
			}
		}

		// 3. Generic tracking meta fallback.
		$generic = $order->get_meta( '_tracking_number', true );
		if ( ! empty( $generic ) ) {
			$add(
				$order->get_meta( '_tracking_provider', true ),
				$generic,
				$order->get_meta( '_tracking_url', true ),
				''
			);
		}

		return (array) apply_filters( 'postlora_order_tracking_items', $items, $order );
	}

	/**
	 * Resolve configured Kintlora EU 2023/2673 withdrawal page URL (empty string if disabled or non-EU).
	 *
	 * @param int $order_id Optional order ID.
	 * @return string
	 */
	public static function get_eu_withdrawal_url( $order_id = 0 ) {
		if ( class_exists( 'Kintlora_EU_Withdrawal' ) && method_exists( 'Kintlora_EU_Withdrawal', 'get_withdrawal_page_url' ) ) {
			return (string) Kintlora_EU_Withdrawal::get_withdrawal_page_url( absint( $order_id ) );
		}
		return '';
	}

	/**
	 * Resolve Kintlora self-service returns portal URL (for damage photo uploads & fair-use fallback).
	 *
	 * @return string
	 */
	public static function get_portal_url() {
		$custom = esc_url_raw( trim( (string) get_option( 'postlora_portal_url', '' ) ) );
		if ( '' !== $custom ) {
			return $custom;
		}
		$cached = get_transient( 'postlora_detected_portal_url' );
		if ( is_string( $cached ) ) {
			return $cached;
		}

		$found = '';
		$page_id = absint( get_option( 'kintlora_portal_page_id', 0 ) );
		if ( $page_id > 0 && 'publish' === get_post_status( $page_id ) ) {
			$link = get_permalink( $page_id );
			if ( $link ) {
				$found = (string) $link;
			}
		}

		if ( '' === $found ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$detected_id = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s ORDER BY ID ASC LIMIT 1",
					'%' . $wpdb->esc_like( '[kintlora_portal' ) . '%'
				)
			);
			if ( $detected_id > 0 ) {
				$link = get_permalink( $detected_id );
				if ( $link ) {
					$found = (string) $link;
				}
			}
		}

		set_transient( 'postlora_detected_portal_url', $found, 10 * MINUTE_IN_SECONDS );
		return $found;
	}

	/**
	 * Build the minimal, PII-minimized verified order & return eligibility context.
	 * Deliberately omits portal_url and eu_withdrawal_url from the LLM-facing payload (Stage 0 finding)
	 * so the model always invokes deterministic routing tools.
	 *
	 * @param WC_Order $order Verified order.
	 * @return array<string, mixed>
	 */
	public static function build_verified_order_summary( WC_Order $order ) {
		$order_id     = (int) $order->get_id();
		$order_status = (string) $order->get_status();
		$created_date = $order->get_date_created() ? $order->get_date_created()->date_i18n( 'Y-m-d' ) : '';

		$ship_parts = array_filter(
			array(
				$order->get_shipping_city() ? $order->get_shipping_city() : $order->get_billing_city(),
				$order->get_shipping_country() ? $order->get_shipping_country() : $order->get_billing_country(),
			)
		);

		$items = array();
		foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
			$orig_qty      = max( 1, (int) $item->get_quantity() );
			$refunded_qty  = abs( (int) $order->get_qty_refunded_for_item( $item_id ) );
			$available_qty = max( 0, $orig_qty - $refunded_qty );
			$line_total    = round( (float) $item->get_total() + (float) $item->get_total_tax(), 2 );
			$unit_total    = round( $line_total / $orig_qty, 2 );
			if ( $available_qty > 0 ) {
				$items[] = array(
					'item_id'       => (int) $item_id,
					'name'          => (string) $item->get_name(),
					'available_qty' => $available_qty,
					'unit_total'    => $unit_total,
				);
			}
		}

		$kintlora_active        = self::is_kintlora_active();
		$returns_enabled        = $kintlora_active && (bool) get_option( 'postlora_enable_returns', 1 );
		$window_days            = (int) get_option( 'kintlora_return_window_days', 30 );
		$ref_date               = $order->get_date_completed() ? $order->get_date_completed() : $order->get_date_created();
		$days_since             = $ref_date ? (int) floor( ( time() - $ref_date->getTimestamp() ) / DAY_IN_SECONDS ) : 0;
		$existing_return        = null;
		$has_active_return      = false;
		$can_request_return     = false;
		$ineligible_reason_code = 'returns_not_enabled';

		if ( $kintlora_active ) {
			global $wpdb;
			$table = $wpdb->prefix . 'kintlora_returns';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$row = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT id, status, resolution_type, return_amount, created_at FROM %i WHERE order_id = %d ORDER BY id DESC LIMIT 1',
					$table,
					$order_id
				),
				ARRAY_A
			);
			if ( is_array( $row ) && ! empty( $row['id'] ) ) {
				$st              = (string) $row['status'];
				$existing_return = array(
					'return_id'     => (int) $row['id'],
					'status'        => $st,
					'return_amount' => null !== $row['return_amount'] ? round( (float) $row['return_amount'], 2 ) : null,
					'created_at'    => (string) $row['created_at'],
				);
				$has_active_return = in_array( $st, array( 'pending', 'approved', 'store_credit_issued', 'refunded' ), true );
			}

			if ( $returns_enabled ) {
				if ( $has_active_return ) {
					$ineligible_reason_code = 'existing_active_return';
				} elseif ( in_array( $order_status, array( 'refunded', 'cancelled', 'failed' ), true ) || empty( $items ) ) {
					$ineligible_reason_code = 'no_returnable_items';
				} elseif ( $days_since > $window_days ) {
					$ineligible_reason_code = 'window_expired';
				} else {
					$can_request_return     = true;
					$ineligible_reason_code = '';
				}
			}
		}

		$auto_approve = $kintlora_active && class_exists( 'Kintlora_Return_Policy' ) && Kintlora_Return_Policy::auto_approve_enabled();
		$instant_cred = $auto_approve && class_exists( 'Kintlora_Return_Policy' ) && Kintlora_Return_Policy::instant_credit_enabled() && (bool) get_option( 'postlora_enable_credit', 1 );

		return array(
			'order_id'               => $order_id,
			'order_number'           => (string) $order->get_order_number(),
			'order_status'           => $order_status,
			'order_date'             => $created_date,
			'currency'               => (string) $order->get_currency(),
			'shipping_destination'   => implode( ', ', $ship_parts ),
			'tracking_items'         => self::get_tracking_items( $order ),
			'existing_return'        => $existing_return,
			'kintlora_connected'     => $kintlora_active,
			'can_request_return'     => $can_request_return,
			'ineligible_reason_code' => $ineligible_reason_code,
			'return_window_days'     => $window_days,
			'days_since'             => $days_since,
			'auto_approve_enabled'   => $auto_approve,
			'allow_instant_credit'   => $instant_cred,
			'credit_bonus_pct'       => (int) get_option( 'kintlora_credit_bonus_pct', 10 ),
			'eu_withdrawal_enabled'  => '' !== self::get_eu_withdrawal_url( $order_id ),
			'items'                  => $items,
		);
	}

	/**
	 * Validate & calculate a staged return request deterministically on the server before issuing confirm_token.
	 *
	 * @param WC_Order             $order       Verified order.
	 * @param array<int, mixed>    $raw_items   Requested [{item_id, qty}].
	 * @param string               $reason_code Normalized reason code.
	 * @param string               $note        Optional note.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function stage_return_summary( WC_Order $order, array $raw_items, $reason_code, $note = '' ) {
		$summary = self::build_verified_order_summary( $order );
		if ( empty( $summary['can_request_return'] ) ) {
			return new WP_Error(
				'postlora_return_ineligible',
				__( 'This order is not currently eligible for a new return request.', 'postlora-for-woocommerce' ),
				array( 'status' => 422 )
			);
		}

		$indexed = array();
		foreach ( $summary['items'] as $it ) {
			$indexed[ (int) $it['item_id'] ] = $it;
		}

		$selected     = array();
		$total_amount = 0.0;
		foreach ( $raw_items as $sel ) {
			if ( ! is_array( $sel ) ) {
				continue;
			}
			$iid = absint( $sel['item_id'] ?? 0 );
			$qty = absint( $sel['qty'] ?? 0 );
			if ( ! $iid || $qty <= 0 || ! isset( $indexed[ $iid ] ) ) {
				continue;
			}
			$clamped      = min( $qty, (int) $indexed[ $iid ]['available_qty'] );
			$line_amount  = round( (float) $indexed[ $iid ]['unit_total'] * $clamped, 2 );
			$total_amount += $line_amount;
			$selected[]   = array(
				'item_id' => $iid,
				'name'    => (string) $indexed[ $iid ]['name'],
				'qty'     => $clamped,
				'amount'  => $line_amount,
			);
		}

		if ( empty( $selected ) ) {
			return new WP_Error( 'postlora_invalid_items', __( 'Please specify at least one valid returnable item.', 'postlora-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$allowed_reasons = array( 'size_fit', 'changed_mind', 'wrong_item', 'defective_damaged', 'other' );
		$reason_clean    = in_array( $reason_code, $allowed_reasons, true ) ? $reason_code : 'other';

		return array(
			'order_id'       => (int) $order->get_id(),
			'order_number'   => (string) $order->get_order_number(),
			'currency'       => (string) $order->get_currency(),
			'items'          => $selected,
			'return_amount'  => round( $total_amount, 2 ),
			'reason_code'    => $reason_clean,
			'note'           => sanitize_textarea_field( substr( (string) $note, 0, 500 ) ),
			'auto_approve'   => ! empty( $summary['auto_approve_enabled'] ),
		);
	}

	/**
	 * Submit a confirmed return by delegating directly to Kintlora_REST_API::submit_return().
	 *
	 * @param WC_Order             $order  Verified order.
	 * @param string               $email  Verified billing email.
	 * @param array<string, mixed> $staged Staged return summary from consumed confirm_token.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function execute_kintlora_return( WC_Order $order, $email, array $staged ) {
		if ( ! self::is_kintlora_active() ) {
			return new WP_Error(
				'postlora_kintlora_missing',
				__( 'Kintlora for WooCommerce is required to submit return requests.', 'postlora-for-woocommerce' ),
				array( 'status' => 400 )
			);
		}

		$req = new WP_REST_Request( 'POST', '/kintlora/v1/returns/submit' );
		$req->set_param( 'order_id', (int) $order->get_id() );
		$req->set_param( 'email', strtolower( sanitize_email( (string) $email ) ) );
		$req->set_param( 'reason', (string) ( $staged['reason_code'] ?? 'other' ) );
		$req->set_param( 'note', (string) ( $staged['note'] ?? '' ) );
		$req->set_param(
			'items',
			array_map(
				static function ( $row ) {
					return array(
						'item_id' => (int) $row['item_id'],
						'qty'     => (int) $row['qty'],
					);
				},
				(array) ( $staged['items'] ?? array() )
			)
		);

		$response = Kintlora_REST_API::submit_return( $req );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data = $response instanceof WP_REST_Response ? (array) $response->get_data() : (array) $response;
		$data['return_instructions'] = wp_kses_post( (string) get_option( 'postlora_return_instructions', '' ) );
		return $data;
	}
}
