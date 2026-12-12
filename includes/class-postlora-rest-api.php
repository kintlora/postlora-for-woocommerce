<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Same-origin REST API for Postlora for WooCommerce (`postlora/v1`).
 *
 * Security invariants:
 * - `/bootstrap` emits strict `Cache-Control: no-store` so full-page cache plugins never cache user state.
 * - Order reads & writes run strictly same-origin on the merchant store (zero inbound remote callbacks).
 * - Managed AI mode receives only HMAC-SHA256 signed minimal summaries (never raw access_tokens).
 */
class Postlora_REST_API {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes() {
		register_rest_route(
			'postlora/v1',
			'/bootstrap',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'bootstrap' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'postlora/v1',
			'/verification/send',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'send_verification_code' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'postlora/v1',
			'/orders/lookup',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'lookup_order' ),
				// Guest sign-in exchanges a single-use OTP for an order session inside lookup_order().
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'postlora/v1',
			'/returns/stage',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'stage_return' ),
				'permission_callback' => array( __CLASS__, 'can_stage_return' ),
			)
		);

		register_rest_route(
			'postlora/v1',
			'/returns/submit',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'submit_return' ),
				'permission_callback' => array( __CLASS__, 'can_submit_return' ),
			)
		);

		register_rest_route(
			'postlora/v1',
			'/returns/accept-credit',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'accept_credit' ),
				'permission_callback' => array( __CLASS__, 'can_accept_credit' ),
			)
		);

		register_rest_route(
			'postlora/v1',
			'/chat',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'local_chat' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'postlora/v1',
			'/handoff',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handoff_to_human' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'postlora/v1',
			'/admin/self-test',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'admin_self_test' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_woocommerce' );
				},
			)
		);
	}

	/**
	 * Uncached widget bootstrap (safe behind WP Rocket / LiteSpeed / Cloudflare Page Cache).
	 */
	public static function bootstrap( WP_REST_Request $request ) {
		// An open widget can outlive a change of provider or withdrawal of consent.
		if ( '1' === $request->get_param( 'check_managed' ) ) {
			$response = new WP_REST_Response( array( 'managed_endpoint' => Postlora_Security::managed_endpoint() ) );
			$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
			return $response;
		}

		$lang = Postlora_I18n::normalize_lang( (string) $request->get_param( 'lang' ) );
		$mode = Postlora_Security::ai_mode();

		try {
			$conversation_id = 'pl_' . bin2hex( random_bytes( 12 ) );
		} catch ( \Throwable $e ) {
			$conversation_id = 'pl_' . wp_generate_password( 24, false, false );
		}

		$managed_ticket   = null;
		$managed_endpoint = '';
		if ( 'managed' === $mode ) {
			$managed_endpoint = Postlora_Security::managed_endpoint();
			$store_policy     = substr( trim( (string) get_option( 'postlora_store_policy', '' ) ), 0, 2500 );
			$managed_ticket   = Postlora_Security::sign_managed_payload(
				array(
					'type'            => 'bootstrap_ticket',
					'conversation_id' => $conversation_id,
					'site_origin'     => home_url(),
					'lang'            => $lang,
					'eu_withdrawal'   => '' !== Postlora_Orders::get_eu_withdrawal_url(),
					'kintlora_active' => Postlora_Orders::is_kintlora_active(),
					'store_policy'    => $store_policy,
				)
			);
		}

		$response = new WP_REST_Response(
			array(
				'conversation_id'     => $conversation_id,
				'lang'                => $lang,
				'mode'                => $mode,
				'is_logged_in'        => is_user_logged_in(),
				'turnstile_site_key'  => Postlora_Security::is_turnstile_enabled() ? trim( (string) get_option( 'postlora_turnstile_site_key', '' ) ) : '',
				'kintlora_connected'  => Postlora_Orders::is_kintlora_active(),
				'eu_withdrawal_url'   => Postlora_Orders::get_eu_withdrawal_url(),
				'portal_url'          => Postlora_Orders::get_portal_url(),
				'managed_endpoint'    => $managed_endpoint,
				'managed_ticket'      => $managed_ticket,
				'strings'             => Postlora_I18n::get_widget_strings( $lang ),
			),
			200
		);
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
		$response->header( 'Pragma', 'no-cache' );
		return $response;
	}

	/**
	 * Send one-time 6-digit OTP to the order's billing email (always uniform non-enumerating response).
	 */
	public static function send_verification_code( WP_REST_Request $request ) {
		$guard = Postlora_Security::guard_public_request( $request, 'verify_send', 8, 300, true );
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}

		$order_ref = sanitize_text_field( (string) $request->get_param( 'order_id' ) );
		$email     = strtolower( sanitize_email( (string) $request->get_param( 'email' ) ) );
		if ( '' === $order_ref || '' === $email ) {
			return new WP_Error( 'invalid_input', __( 'Order number and billing email are required.', 'postlora-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$order = Postlora_Orders::resolve_order( $order_ref );
		if ( $order instanceof WC_Order && strtolower( (string) $order->get_billing_email() ) === $email ) {
			Postlora_Security::send_order_verification_code( $order );
		}

		return rest_ensure_response(
			array(
				'sent'    => true,
				'message' => __( 'If a matching order was found for that email address, a 6-digit verification code has been sent.', 'postlora-for-woocommerce' ),
			)
		);
	}

	/**
	 * Single-step verified order lookup: verifies OTP / order_key / logged-in owner and returns
	 * order status, tracking items, Kintlora return eligibility, access_token, and (in Managed mode)
	 * an HMAC-SHA256 signed tool summary for tamper-proof handoff to postlora-api.kintlora.com.
	 */
	public static function lookup_order( WP_REST_Request $request ) {
		$guard = Postlora_Security::guard_public_request( $request, 'order_lookup', 15, 60, false );
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}

		$order_ref       = sanitize_text_field( (string) $request->get_param( 'order_id' ) );
		$email           = strtolower( sanitize_email( (string) $request->get_param( 'email' ) ) );
		$conversation_id = sanitize_text_field( (string) $request->get_param( 'conversation_id' ) );
		if ( '' === $order_ref || '' === $email ) {
			return new WP_Error( 'invalid_input', __( 'Order number and billing email are required.', 'postlora-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$order = Postlora_Orders::resolve_order( $order_ref );
		$auth  = Postlora_Security::verify_order_ownership( $request, $order, $email );
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$summary = Postlora_Orders::build_verified_order_summary( $order );
		$signed  = null;
		if ( 'managed' === Postlora_Security::ai_mode() ) {
			$signed = Postlora_Security::sign_managed_payload(
				array(
					'type'            => 'verified_order_context',
					'conversation_id' => $conversation_id,
					'order'           => $summary,
				)
			);
		}

		Postlora_Audit::log(
			array(
				'conversation_id' => $conversation_id,
				'order_id'        => (int) $order->get_id(),
				'email'           => $email,
				'event_type'      => 'order_lookup',
				'auth_method'     => $auth['auth_method'],
				'payload'         => array(
					'order_status'       => $summary['order_status'],
					'tracking_count'     => count( (array) $summary['tracking_items'] ),
					'can_request_return' => (bool) $summary['can_request_return'],
				),
			)
		);

		return rest_ensure_response(
			array(
				'order'              => $summary,
				'access_token'       => $auth['access_token'],
				'auth_method'        => $auth['auth_method'],
				'signed_tool_result' => $signed,
			)
		);
	}

	public static function can_stage_return( WP_REST_Request $request ) {
		return self::check_return_permission( $request, 'return_stage' );
	}

	public static function can_submit_return( WP_REST_Request $request ) {
		return self::check_return_permission( $request, 'return_submit' );
	}

	public static function can_accept_credit( WP_REST_Request $request ) {
		return self::check_return_permission( $request, 'accept_credit' );
	}

	/** Authorize the customer before dispatch, without spending a confirmation or credit offer. */
	private static function check_return_permission( WP_REST_Request $request, $action ) {
		// WordPress repeats permission checks for the Allow header. Avoid charging either rate limit twice.
		static $results;
		$results ??= new WeakMap();
		if ( doing_filter( 'rest_post_dispatch' ) && isset( $results[ $request ][ $action ] ) ) {
			return $results[ $request ][ $action ];
		}

		$result = Postlora_Security::guard_public_request( $request, $action, 'return_stage' === $action ? 12 : 8, 60 );
		if ( true === $result ) {
			if ( 'accept_credit' === $action ) {
				$inner  = self::credit_request( $request );
				$result = is_wp_error( $inner ) ? $inner : Kintlora_Security::permission_check_credit_offer( $inner );
			} else {
				$access = self::return_access( $request, 'return_submit' === $action );
				$result = is_wp_error( $access ) ? $access : true;
			}
		}
		$cached              = $results[ $request ] ?? array();
		$cached[ $action ]   = $result;
		$results[ $request ] = $cached;
		return $result;
	}

	/** Always authorize submission against the order saved in the card, never a client-supplied ID. */
	private static function return_access( WP_REST_Request $request, $submit ) {
		if ( $submit ) {
			$token  = sanitize_text_field( (string) $request->get_param( 'confirm_token' ) );
			$staged = Postlora_Security::get_staged_return( $token );
			if ( empty( $staged['order_id'] ) ) {
				return new WP_Error( 'postlora_confirm_expired', __( 'This confirmation card has expired or was already submitted.', 'postlora-for-woocommerce' ), array( 'status' => 403 ) );
			}
			$order = wc_get_order( (int) $staged['order_id'] );
		} else {
			$order = Postlora_Orders::resolve_order( sanitize_text_field( (string) $request->get_param( 'order_id' ) ) );
		}

		$email  = strtolower( sanitize_email( (string) $request->get_param( 'email' ) ) );
		$method = Postlora_Security::check_order_access( $request, $order, $email );
		if ( is_wp_error( $method ) ) {
			return $method;
		}
		return array(
			'order'       => $order,
			'email'       => $email,
			'auth_method' => $method,
		);
	}

	/** Stage a return summary and issue a one-time confirmation. */
	public static function stage_return( WP_REST_Request $request ) {
		$access = self::return_access( $request, false );
		if ( is_wp_error( $access ) ) {
			return $access;
		}

		$staged = Postlora_Orders::stage_return_summary(
			$access['order'],
			(array) $request->get_param( 'items' ),
			(string) $request->get_param( 'reason_code' ),
			(string) $request->get_param( 'note' )
		);
		if ( is_wp_error( $staged ) ) {
			return $staged;
		}

		return rest_ensure_response(
			array(
				'confirm_token' => Postlora_Security::issue_confirm_token( $staged ),
				'summary'       => $staged,
			)
		);
	}

	/**
	 * Two-phase deterministic write: triggered ONLY when customer clicks the Confirm button
	 * carrying a valid one-time confirm_token + verified order access_token.
	 */
	public static function submit_return( WP_REST_Request $request ) {
		$access = self::return_access( $request, true );
		if ( is_wp_error( $access ) ) {
			return $access;
		}

		$order           = $access['order'];
		$email           = $access['email'];
		$confirm_token   = sanitize_text_field( (string) $request->get_param( 'confirm_token' ) );
		$conversation_id = sanitize_text_field( (string) $request->get_param( 'conversation_id' ) );
		$staged          = Postlora_Security::consume_confirm_token( $confirm_token );
		if ( (int) ( $staged['order_id'] ?? 0 ) !== (int) $order->get_id() ) {
			return new WP_Error( 'postlora_confirm_expired', __( 'This confirmation card has expired or was already submitted.', 'postlora-for-woocommerce' ), array( 'status' => 403 ) );
		}

		$result = Postlora_Orders::execute_kintlora_return( $order, $email, $staged );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		Postlora_Audit::log(
			array(
				'conversation_id' => $conversation_id,
				'order_id'        => (int) $order->get_id(),
				'email'           => $email,
				'event_type'      => 'return_submitted',
				'auth_method'     => $access['auth_method'],
				'payload'         => array(
					'return_id'     => $result['return_id'] ?? null,
					'status'        => $result['status'] ?? 'pending',
					'return_amount' => $result['return_amount'] ?? $staged['return_amount'],
					'items'         => $staged['items'],
					'reason_code'   => $staged['reason_code'],
					'confirmed_via' => 'ui_button_token',
				),
			)
		);

		return rest_ensure_response( $result );
	}

	/** Pass identical sanitized offer fields to Kintlora's permission check and redemption handler. */
	private static function credit_request( WP_REST_Request $request ) {
		if (
			! Postlora_Orders::is_kintlora_active()
			|| ! method_exists( 'Kintlora_REST_API', 'accept_instant_credit' )
			|| ! class_exists( 'Kintlora_Security' )
			|| ! method_exists( 'Kintlora_Security', 'permission_check_credit_offer' )
		) {
			return new WP_Error( 'postlora_credit_unavailable', __( 'Instant store credit is not available.', 'postlora-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$inner = new WP_REST_Request( 'POST', '/kintlora/v1/returns/accept-credit' );
		$inner->set_param( 'return_id', absint( $request->get_param( 'return_id' ) ) );
		$inner->set_param( 'email', strtolower( sanitize_email( (string) $request->get_param( 'email' ) ) ) );
		$inner->set_param( 'accept_token', sanitize_text_field( (string) $request->get_param( 'accept_token' ) ) );
		return $inner;
	}

	/** Kintlora rechecks and atomically consumes the customer's offer before issuing credit. */
	public static function accept_credit( WP_REST_Request $request ) {
		$inner = self::credit_request( $request );
		if ( is_wp_error( $inner ) ) {
			return $inner;
		}

		$res = Kintlora_REST_API::accept_instant_credit( $inner );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = $res instanceof WP_REST_Response ? (array) $res->get_data() : (array) $res;

		Postlora_Audit::log(
			array(
				'conversation_id' => sanitize_text_field( (string) $request->get_param( 'conversation_id' ) ),
				'email'           => $inner->get_param( 'email' ),
				'event_type'      => 'credit_accepted',
				'auth_method'     => 'credit_offer_token',
				'payload'         => array(
					'return_id'     => $inner->get_param( 'return_id' ),
					'coupon_code'   => $data['coupon_code'] ?? '',
					'credit_amount' => $data['credit_amount'] ?? null,
				),
			)
		);

		return rest_ensure_response( $data );
	}

	/**
	 * Free Local PHP chat turn (BYOM Cloud API or Self-Hosted Ollama / llama.cpp). Zero requests to Kintlora servers.
	 */
	public static function local_chat( WP_REST_Request $request ) {
		$guard = Postlora_Security::guard_public_request( $request, 'local_chat', 25, 60, false );
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}

		$mode = Postlora_Security::ai_mode();
		if ( 'managed' === $mode ) {
			return new WP_Error( 'postlora_managed_mode', __( 'Store is configured for Managed AI streaming.', 'postlora-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$messages = $request->get_param( 'messages' );
		if ( ! is_array( $messages ) || empty( $messages ) ) {
			return new WP_Error( 'invalid_messages', __( 'Messages are required.', 'postlora-for-woocommerce' ), array( 'status' => 400 ) );
		}
		if ( count( $messages ) > 24 ) {
			return new WP_Error( 'conversation_limit', __( 'Conversation turn limit reached. Please contact a human agent.', 'postlora-for-woocommerce' ), array( 'status' => 429 ) );
		}

		$lang           = Postlora_I18n::normalize_lang( (string) $request->get_param( 'lang' ) );
		$verified_order = null;
		$wc_order       = null;

		$order_ref    = sanitize_text_field( (string) $request->get_param( 'order_id' ) );
		$email        = strtolower( sanitize_email( (string) $request->get_param( 'email' ) ) );
		$access_token = sanitize_text_field( (string) $request->get_param( 'access_token' ) );
		if ( '' !== $order_ref && '' !== $email && '' !== $access_token ) {
			$candidate = Postlora_Orders::resolve_order( $order_ref );
			if ( $candidate instanceof WC_Order && Postlora_Security::verify_session_token( $access_token, (int) $candidate->get_id(), $email ) ) {
				$wc_order       = $candidate;
				$verified_order = Postlora_Orders::build_verified_order_summary( $candidate );
			}
		}

		$result = Postlora_Local_LLM::run_turn( $messages, $verified_order, $wc_order, $lang );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Escalate to human merchant email (enforces guest_email capture when session has no verified order email).
	 */
	public static function handoff_to_human( WP_REST_Request $request ) {
		$guard = Postlora_Security::guard_public_request( $request, 'handoff', 6, 300, false );
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}

		$guest_email      = strtolower( sanitize_email( (string) $request->get_param( 'email' ) ) );
		$note             = sanitize_textarea_field( substr( (string) $request->get_param( 'note' ), 0, 1000 ) );
		$summary          = sanitize_textarea_field( substr( (string) $request->get_param( 'summary' ), 0, 1000 ) );
		$reason_code      = sanitize_key( (string) $request->get_param( 'reason_code' ) ) ?: 'customer_request';
		$claimed_order_id = absint( $request->get_param( 'order_id' ) );
		$access_token     = sanitize_text_field( (string) $request->get_param( 'access_token' ) );
		$conversation_id  = sanitize_text_field( (string) $request->get_param( 'conversation_id' ) );

		if ( '' === $guest_email || ! is_email( $guest_email ) ) {
			return new WP_Error(
				'postlora_email_required',
				__( 'Please provide a valid email address so our support team can reply to you.', 'postlora-for-woocommerce' ),
				array( 'status' => 400 )
			);
		}

		// Prevent IDOR: only bind an order to the handoff if ownership is cryptographically or session-verified.
		$order_id  = 0;
		$order_obj = null;
		if ( $claimed_order_id > 0 ) {
			$candidate = wc_get_order( $claimed_order_id );
			if ( $candidate instanceof WC_Order ) {
				$email_matches = strtolower( (string) $candidate->get_billing_email() ) === $guest_email;
				$is_verified   = ( '' !== $access_token && Postlora_Security::verify_session_token( $access_token, (int) $candidate->get_id(), $guest_email ) )
					|| ( is_user_logged_in() && $email_matches && ( current_user_can( 'manage_woocommerce' ) || (int) $candidate->get_customer_id() === get_current_user_id() ) );
				if ( $is_verified ) {
					$order_id  = (int) $candidate->get_id();
					$order_obj = $candidate;
				}
			}
		}

		$ticket_id = 'PL-' . strtoupper( substr( hash( 'sha256', $conversation_id . '|' . microtime( true ) ), 0, 8 ) );
		$to        = sanitize_email( (string) get_option( 'postlora_handoff_email', get_option( 'admin_email', '' ) ) );
		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		$subject = sprintf( '[%1$s] Postlora Support Escalation %2$s', $site_name, $ticket_id );
		$body    = implode(
			"\n",
			array(
				'Ticket: ' . $ticket_id,
				'Customer Email: ' . $guest_email,
				'Verified Order ID: ' . ( $order_id ? '#' . $order_id : 'Not verified yet' ),
				'Reason: ' . $reason_code,
				'Conversation ID: ' . $conversation_id,
				'',
				'Customer Message:',
				$note,
				'',
				'Conversation Summary:',
				$summary,
			)
		);

		$fs_ticket = self::maybe_create_fluent_support_ticket(
			array(
				'fallback_ticket_id' => $ticket_id,
				'email'              => $guest_email,
				'order'              => $order_obj instanceof WC_Order ? $order_obj : null,
				'order_id'           => $order_id,
				'reason_code'        => $reason_code,
				'note'               => $note,
				'summary'            => $summary,
				'conversation_id'    => $conversation_id,
			)
		);

		$display_ticket_id = $fs_ticket ? 'FS-' . $fs_ticket : $ticket_id;

		// Send merchant email when Fluent Support did not create a ticket (fallback / standalone mode).
		if ( ! $fs_ticket ) {
			$headers = array( 'Reply-To: ' . $guest_email );
			if ( '' !== $to ) {
				wp_mail( $to, $subject, $body, $headers );
			}
		}

		/**
		 * Extensibility hook for connecting Postlora human escalations to local helpdesks
		 * or external webhooks without bloating core plugin storage.
		 *
		 * @param array<string, mixed> $handoff_payload Structured escalation payload.
		 * @param WC_Order|null        $order           Verified WooCommerce order if present.
		 */
		do_action(
			'postlora_human_handoff',
			array(
				'ticket_id'                => $display_ticket_id,
				'fluent_support_ticket_id' => $fs_ticket,
				'email'                    => $guest_email,
				'order_id'                 => $order_id ?: null,
				'reason_code'              => $reason_code,
				'note'                     => $note,
				'summary'                  => $summary,
				'conversation_id'          => $conversation_id,
			),
			$order_obj instanceof WC_Order ? $order_obj : null
		);

		Postlora_Audit::log(
			array(
				'conversation_id' => $conversation_id,
				'order_id'        => $order_id ?: null,
				'email'           => $guest_email,
				'event_type'      => 'human_handoff',
				'auth_method'     => $order_id ? 'verified_session' : 'guest_email_form',
				'payload'         => array(
					'ticket_id'                => $display_ticket_id,
					'fluent_support_ticket_id' => $fs_ticket,
					'channel'                  => $fs_ticket ? 'fluent_support' : 'email',
					'reason_code'              => $reason_code,
				),
			)
		);

		return rest_ensure_response(
			array(
				'ticket_id'                => $display_ticket_id,
				'fluent_support_ticket_id' => $fs_ticket,
				'channel'                  => $fs_ticket ? 'fluent_support' : 'email',
				'sent'                     => true,
			)
		);
	}

	/**
	 * Detect whether Fluent Support is active and exposes its official ticket/customer API.
	 *
	 * @return bool
	 */
	public static function is_fluent_support_active() {
		return function_exists( 'FluentSupportApi' ) && class_exists( '\FluentSupport\App\Models\Customer' );
	}

	/**
	 * Automatically create a Fluent Support ticket when Fluent Support is installed and enabled.
	 * Looks up existing customers strictly by email (never overwrites existing profile fields)
	 * and falls back gracefully to null so Postlora always delivers via email if anything fails.
	 *
	 * @param array<string, mixed> $args Escalation arguments.
	 * @return int|null Fluent Support ticket ID on success, or null to fall back to email.
	 */
	public static function maybe_create_fluent_support_ticket( array $args ) {
		if ( ! (bool) get_option( 'postlora_fluent_support_enabled', 1 ) || ! self::is_fluent_support_active() ) {
			return null;
		}

		$email       = strtolower( sanitize_email( (string) ( $args['email'] ?? '' ) ) );
		$order       = $args['order'] ?? null;
		$order_id    = absint( $args['order_id'] ?? 0 );
		$reason_code = sanitize_key( (string) ( $args['reason_code'] ?? 'customer_request' ) );
		$note        = (string) ( $args['note'] ?? '' );
		$summary     = (string) ( $args['summary'] ?? '' );
		$conv_id     = sanitize_text_field( (string) ( $args['conversation_id'] ?? '' ) );
		$fallback_id = sanitize_text_field( (string) ( $args['fallback_ticket_id'] ?? '' ) );

		if ( '' === $email ) {
			return null;
		}

		try {
			$customer_class = '\FluentSupport\App\Models\Customer';
			$customer       = $customer_class::where( 'email', $email )->first();

			if ( ! $customer ) {
				$first_name = '';
				$last_name  = '';
				$wp_user_id = 0;

				if ( $order instanceof WC_Order ) {
					$first_name = sanitize_text_field( (string) $order->get_billing_first_name() );
					$last_name  = sanitize_text_field( (string) $order->get_billing_last_name() );
					$wp_user_id = (int) $order->get_user_id();
				}
				if ( $wp_user_id <= 0 ) {
					$wp_user = get_user_by( 'email', $email );
					if ( $wp_user instanceof WP_User ) {
						$wp_user_id = (int) $wp_user->ID;
						if ( '' === $first_name ) {
							$first_name = sanitize_text_field( (string) $wp_user->first_name );
						}
						if ( '' === $last_name ) {
							$last_name = sanitize_text_field( (string) $wp_user->last_name );
						}
					}
				}
				if ( '' === $first_name ) {
					$parts      = explode( '@', $email );
					$first_name = sanitize_text_field( (string) ( $parts[0] ?? 'Customer' ) );
				}

				$customer_data = array(
					'email'      => $email,
					'first_name' => $first_name,
					'last_name'  => $last_name,
					'status'     => 'active',
				);
				if ( $wp_user_id > 0 ) {
					$customer_data['user_id'] = $wp_user_id;
				}
				$customer = $customer_class::create( $customer_data );
			}

			if ( ! $customer || empty( $customer->id ) ) {
				return null;
			}

			$order_label = $order instanceof WC_Order
				? '#' . $order->get_order_number()
				: ( $order_id ? '#' . $order_id : __( 'Unverified', 'postlora-for-woocommerce' ) );

			$title = sprintf(
				'Postlora %1$s — Order %2$s (%3$s)',
				$fallback_id,
				$order_label,
				$reason_code
			);

			$html_lines = array(
				'<p><strong>Source:</strong> Postlora AI Support Escalation</p>',
				'<p><strong>Order:</strong> ' . esc_html( $order_label ) . ' | <strong>Reason:</strong> ' . esc_html( $reason_code ) . ' | <strong>Conversation:</strong> ' . esc_html( $conv_id ) . '</p>',
			);
			if ( '' !== trim( $note ) ) {
				$html_lines[] = '<p><strong>Customer Message:</strong><br>' . nl2br( esc_html( $note ) ) . '</p>';
			}
			if ( '' !== trim( $summary ) ) {
				$html_lines[] = '<p><strong>AI Conversation Summary:</strong><br>' . nl2br( esc_html( $summary ) ) . '</p>';
			}

			$priority = ( 'chargeback_or_legal' === $reason_code ) ? 'critical' : 'normal';

			$ticket_api = FluentSupportApi( 'tickets' );
			if ( ! is_object( $ticket_api ) || ! method_exists( $ticket_api, 'createTicket' ) ) {
				return null;
			}

			$created = $ticket_api->createTicket(
				array(
					'customer_id' => (int) $customer->id,
					'title'       => sanitize_text_field( substr( $title, 0, 190 ) ),
					'content'     => implode( "\n", $html_lines ),
					'priority'    => $priority,
					'source'      => 'postlora',
				)
			);

			if ( is_object( $created ) && ! empty( $created->id ) ) {
				return (int) $created->id;
			}
		} catch ( \Throwable $e ) {
			return null;
		}

		return null;
	}

	public static function admin_self_test() {
		return rest_ensure_response( Postlora_Local_LLM::run_self_test() );
	}
}
