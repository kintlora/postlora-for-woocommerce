<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cryptographic order-ownership verification, anti-bot rate limiting,
 * HMAC-SHA256 signing for zero-loop Managed AI tool summaries,
 * and local at-rest encryption for merchant BYOM API keys.
 */
class Postlora_Security {
	/** Read local settings only. Older versions could save an auto-selected Managed AI mode. */
	public static function ai_mode() {
		$selected = get_option( 'postlora_ai_mode', 'off' );
		if ( 'managed' === $selected ) {
			return '1' === get_option( 'postlora_managed_opt_in', '' ) ? 'managed' : 'off';
		}
		return in_array( $selected, array( 'byom_cloud', 'self_hosted' ), true ) ? $selected : 'off';
	}

	public static function managed_endpoint() {
		if ( 'managed' !== self::ai_mode() ) {
			return '';
		}
		$shared = Postlora_Store_Connection::credentials( 'postlora' );
		if ( null !== $shared ) {
			return $shared ? POSTLORA_MANAGED_DEFAULT_ENDPOINT : '';
		}
		return rtrim( (string) get_option( 'postlora_managed_endpoint', POSTLORA_MANAGED_DEFAULT_ENDPOINT ), '/' );
	}


	const HONEYPOT_FIELD      = 'postlora_website';
	const OTP_TTL_SECONDS     = 900;  // 15 minutes.
	const OTP_MAX_ATTEMPTS    = 5;
	const OTP_RESEND_COOLDOWN = 60;
	const OTP_HOURLY_LIMIT    = 5;
	const SESSION_TTL_SECONDS = 1800; // 30 minutes.
	const CONFIRM_TTL_SECONDS = 900;  // 15 minutes.

	private static function hash_secret( $value ) {
		return hash_hmac( 'sha256', (string) $value, wp_salt( 'auth' ) );
	}

	/**
	 * Resolve sanitized client IP from REMOTE_ADDR (prevents proxy header spoofing).
	 *
	 * @return string
	 */
	public static function get_client_ip() {
		$ip = 'unknown';
		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$raw = trim( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) );
			if ( filter_var( $raw, FILTER_VALIDATE_IP ) ) {
				$ip = $raw;
			}
		}
		return (string) apply_filters( 'postlora_client_ip', $ip );
	}

	public static function is_turnstile_enabled() {
		$site   = trim( (string) get_option( 'postlora_turnstile_site_key', '' ) );
		$secret = trim( (string) get_option( 'postlora_turnstile_secret_key', '' ) );
		return '' !== $site && '' !== $secret;
	}

	/**
	 * Public endpoint guard: honeypot + per-IP rate limit + optional Turnstile.
	 *
	 * @param WP_REST_Request $request          Incoming request.
	 * @param string          $bucket           Rate-limit bucket name.
	 * @param int             $max_requests     Max requests in window.
	 * @param int             $window_seconds   Window duration in seconds.
	 * @param bool            $verify_turnstile Whether to check Turnstile when enabled.
	 * @return true|WP_Error
	 */
	public static function guard_public_request( WP_REST_Request $request, $bucket, $max_requests, $window_seconds, $verify_turnstile = false ) {
		$hp = trim( (string) $request->get_param( self::HONEYPOT_FIELD ) );
		if ( '' !== $hp ) {
			return new WP_Error( 'postlora_bot_detected', __( 'Request rejected.', 'postlora-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$ip  = self::get_client_ip();
		$key = 'postlora_rl_' . sanitize_key( $bucket ) . '_' . substr( hash( 'sha256', $ip ), 0, 20 );
		$now = time();
		$rec = get_transient( $key );
		if ( ! is_array( $rec ) || (int) ( $rec['reset_at'] ?? 0 ) <= $now ) {
			$rec = array(
				'count'    => 0,
				'reset_at' => $now + max( 1, (int) $window_seconds ),
			);
		}
		if ( (int) $rec['count'] >= (int) $max_requests ) {
			return new WP_Error( 'postlora_rate_limited', __( 'Too many requests. Please wait a moment and try again.', 'postlora-for-woocommerce' ), array( 'status' => 429 ) );
		}
		$rec['count'] = (int) $rec['count'] + 1;
		set_transient( $key, $rec, max( 1, (int) $rec['reset_at'] - $now ) );

		if ( $verify_turnstile && self::is_turnstile_enabled() ) {
			$token = sanitize_text_field( (string) $request->get_param( 'turnstile_token' ) );
			if ( '' === $token ) {
				return new WP_Error( 'postlora_turnstile_missing', __( 'Please complete the security check and try again.', 'postlora-for-woocommerce' ), array( 'status' => 400 ) );
			}
			$res = wp_safe_remote_post(
				// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Server-side Turnstile siteverify REST API call, not a remote asset.
				'https://challenges.cloudflare.com/turnstile/v0/siteverify',
				array(
					'timeout' => 10,
					'body'    => array(
						'secret'   => trim( (string) get_option( 'postlora_turnstile_secret_key', '' ) ),
						'response' => $token,
						'remoteip' => 'unknown' !== $ip ? $ip : '',
					),
				)
			);
			if ( is_wp_error( $res ) ) {
				return new WP_Error( 'postlora_turnstile_unavailable', __( 'Security check temporarily unavailable.', 'postlora-for-woocommerce' ), array( 'status' => 503 ) );
			}
			$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( ! is_array( $body ) || empty( $body['success'] ) ) {
				return new WP_Error( 'postlora_turnstile_failed', __( 'Security verification failed. Please retry.', 'postlora-for-woocommerce' ), array( 'status' => 403 ) );
			}
		}

		return true;
	}

	/**
	 * Send a single-use 6-digit email verification code for an order (uniformly rate-limited).
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @return bool
	 */
	public static function send_order_verification_code( WC_Order $order ) {
		$order_id = (int) $order->get_id();
		$email    = strtolower( sanitize_email( (string) $order->get_billing_email() ) );
		if ( ! $order_id || '' === $email ) {
			return false;
		}

		// Reuse Kintlora's OTP pipeline directly when Kintlora is active so OTP codes remain unified.
		if ( class_exists( 'Kintlora_Security' ) && method_exists( 'Kintlora_Security', 'send_order_verification_code' ) ) {
			return (bool) Kintlora_Security::send_order_verification_code( $order, 'portal' );
		}

		$cd_key = 'postlora_otp_cd_' . $order_id;
		$hr_key = 'postlora_otp_hr_' . $order_id;
		if ( false !== get_transient( $cd_key ) || (int) get_transient( $hr_key ) >= self::OTP_HOURLY_LIMIT ) {
			return false;
		}

		try {
			$code = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
		} catch ( \Throwable $e ) {
			return false;
		}

		set_transient(
			'postlora_otp_' . $order_id,
			array(
				'code_hash'  => self::hash_secret( $code ),
				'email'      => $email,
				'attempts'   => 0,
				'expires_at' => time() + self::OTP_TTL_SECONDS,
			),
			self::OTP_TTL_SECONDS
		);
		set_transient( $cd_key, 1, self::OTP_RESEND_COOLDOWN );
		set_transient( $hr_key, (int) get_transient( $hr_key ) + 1, HOUR_IN_SECONDS );

		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$subject   = sprintf( '[%1$s] Verification Code for Order #%2$d', $site_name, $order_id );
		$message   = sprintf(
			"Your one-time verification code for order #%1\$d is: %2\$s\n\nThis code expires in 15 minutes. If you did not request this, you can safely ignore this email.",
			$order_id,
			$code
		);

		return (bool) wp_mail( $email, $subject, $message );
	}

	/**
	 * Issue a short-lived order-bound session token.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $email    Billing email.
	 * @return string
	 */
	public static function issue_session_token( $order_id, $email ) {
		try {
			$token = bin2hex( random_bytes( 24 ) );
		} catch ( \Throwable $e ) {
			$token = wp_generate_password( 48, false, false );
		}
		$key = 'postlora_sess_' . substr( hash( 'sha256', $token ), 0, 24 );
		set_transient(
			$key,
			array(
				'order_id' => (int) $order_id,
				'email'    => strtolower( sanitize_email( (string) $email ) ),
			),
			self::SESSION_TTL_SECONDS
		);
		return $token;
	}

	/**
	 * Verify a session token matches order_id and billing email.
	 *
	 * @param string $token    Session token.
	 * @param int    $order_id Order ID.
	 * @param string $email    Billing email.
	 * @return bool
	 */
	public static function verify_session_token( $token, $order_id, $email ) {
		$token = trim( (string) $token );
		if ( strlen( $token ) < 32 ) {
			return false;
		}
		$rec = get_transient( 'postlora_sess_' . substr( hash( 'sha256', $token ), 0, 24 ) );
		return is_array( $rec )
			&& (int) ( $rec['order_id'] ?? 0 ) === (int) $order_id
			&& strtolower( (string) ( $rec['email'] ?? '' ) ) === strtolower( sanitize_email( (string) $email ) );
	}

	/**
	 * Check existing order access without creating a session or consuming an OTP.
	 * Guests exchange an OTP for an access token at /orders/lookup.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @param WC_Order|null   $order   Resolved WooCommerce order.
	 * @param string          $email   Submitted billing email.
	 * @return string|WP_Error Authentication method or a denial.
	 */
	public static function check_order_access( WP_REST_Request $request, $order, $email ) {
		$email         = strtolower( sanitize_email( (string) $email ) );
		$order_id      = $order instanceof WC_Order ? (int) $order->get_id() : 0;
		$email_matches = '' !== $email && $order instanceof WC_Order && strtolower( (string) $order->get_billing_email() ) === $email;

		// 1. Logged-in store manager.
		if ( is_user_logged_in() && current_user_can( 'manage_woocommerce' ) && $email_matches ) {
			return 'store_manager';
		}

		// 2. Logged-in customer who owns this order.
		if ( is_user_logged_in() && $email_matches && (int) $order->get_customer_id() === get_current_user_id() ) {
			return 'logged_in_owner';
		}

		// 3. WooCommerce native cryptographic order_key.
		$order_key = sanitize_text_field( (string) $request->get_param( 'order_key' ) );
		if ( '' !== $order_key ) {
			$expected = $order instanceof WC_Order ? (string) $order->get_order_key() : '';
			if ( $email_matches && '' !== $expected && hash_equals( $expected, $order_key ) ) {
				return 'order_key';
			}
			return new WP_Error( 'postlora_invalid_credentials', __( 'Order verification failed. Please request a 6-digit verification code.', 'postlora-for-woocommerce' ), array( 'status' => 403 ) );
		}

		// 4. Existing short-lived access_token.
		$access_token = sanitize_text_field( (string) $request->get_param( 'access_token' ) );
		if ( '' !== $access_token ) {
			if ( $email_matches && self::verify_session_token( $access_token, $order_id, $email ) ) {
				return 'session_token';
			}
			return new WP_Error( 'postlora_session_expired', __( 'Your verification session expired. Please verify your order again.', 'postlora-for-woocommerce' ), array( 'status' => 403 ) );
		}

		return new WP_Error( 'postlora_verification_required', __( 'Order verification is required. Please enter the 6-digit code sent to your billing email.', 'postlora-for-woocommerce' ), array( 'status' => 403 ) );
	}

	/**
	 * Verify the order lookup and issue or reuse a session for later return actions.
	 *
	 * @return array{ok:true,auth_method:string,access_token:string}|WP_Error
	 */
	public static function verify_order_ownership( WP_REST_Request $request, $order, $email ) {
		$email    = strtolower( sanitize_email( (string) $email ) );
		$order_id = $order instanceof WC_Order ? (int) $order->get_id() : 0;
		$method   = self::check_order_access( $request, $order, $email );
		if ( ! is_wp_error( $method ) ) {
			return array(
				'ok'           => true,
				'auth_method'  => $method,
				'access_token' => 'session_token' === $method
					? sanitize_text_field( (string) $request->get_param( 'access_token' ) )
					: self::issue_session_token( $order_id, $email ),
			);
		}
		if ( 'postlora_verification_required' !== $method->get_error_code() ) {
			return $method;
		}

		// One-time email OTP (check standalone transient first, then Kintlora transient).
		$code = (string) preg_replace( '/\D+/', '', (string) $request->get_param( 'verification_code' ) );
		if ( '' !== $code && $order_id > 0 ) {
			$otp_key = 'postlora_otp_' . $order_id;
			$record  = get_transient( $otp_key );
			if ( ! is_array( $record ) ) {
				$otp_key = 'kintlora_otp_' . $order_id . '_portal';
				$record  = get_transient( $otp_key );
			}

			if ( ! is_array( $record ) || empty( $record['code_hash'] ) ) {
				return new WP_Error( 'postlora_invalid_code', __( 'Invalid or expired verification code. Please request a new code.', 'postlora-for-woocommerce' ), array( 'status' => 403 ) );
			}

			$attempts = (int) ( $record['attempts'] ?? 0 );
			if ( $attempts >= self::OTP_MAX_ATTEMPTS ) {
				delete_transient( $otp_key );
				return new WP_Error( 'postlora_code_locked', __( 'Too many failed verification attempts. Please request a new code.', 'postlora-for-woocommerce' ), array( 'status' => 403 ) );
			}

			$valid = '' !== $email && strtolower( (string) $order->get_billing_email() ) === $email
				&& strtolower( (string) ( $record['email'] ?? '' ) ) === $email
				&& hash_equals( (string) $record['code_hash'], self::hash_secret( $code ) );

			if ( ! $valid ) {
				$record['attempts'] = $attempts + 1;
				if ( $record['attempts'] >= self::OTP_MAX_ATTEMPTS ) {
					delete_transient( $otp_key );
				} else {
					$ttl = max( 1, (int) ( $record['expires_at'] ?? ( time() + 60 ) ) - time() );
					set_transient( $otp_key, $record, $ttl );
				}
				return new WP_Error( 'postlora_invalid_code', __( 'Invalid or expired verification code. Please check the code and try again.', 'postlora-for-woocommerce' ), array( 'status' => 403 ) );
			}

			delete_transient( $otp_key );
			return array(
				'ok'           => true,
				'auth_method'  => 'email_otp',
				'access_token' => self::issue_session_token( $order_id, $email ),
			);
		}

		return $method;
	}

	/**
	 * Issue a deterministic one-time confirm_token for two-phase return submission.
	 *
	 * @param array<string, mixed> $staged Staged return summary.
	 * @return string
	 */
	public static function issue_confirm_token( array $staged ) {
		try {
			$token = bin2hex( random_bytes( 20 ) );
		} catch ( \Throwable $e ) {
			$token = wp_generate_password( 40, false, false );
		}
		set_transient( 'postlora_confirm_' . hash( 'sha256', $token ), $staged, self::CONFIRM_TTL_SECONDS );
		return $token;
	}

	/**
	 * Look up the staged order without spending the customer's confirmation.
	 *
	 * @param string $token Confirm token.
	 * @return array<string, mixed>|null
	 */
	public static function get_staged_return( $token ) {
		$token = trim( (string) $token );
		if ( strlen( $token ) < 24 ) {
			return null;
		}
		$key = 'postlora_confirm_' . hash( 'sha256', $token );
		$val = get_transient( $key );
		return is_array( $val ) ? $val : null;
	}

	/** Only the request that successfully removes this one-time token can submit. */
	public static function consume_confirm_token( $token ) {
		$val = self::get_staged_return( $token );
		if ( ! $val || ! delete_transient( 'postlora_confirm_' . hash( 'sha256', trim( (string) $token ) ) ) ) {
			return null;
		}
		return $val;
	}

	/**
	 * Sign a minimal JSON payload with HMAC-SHA256 using the merchant's Managed AI store secret.
	 * Allows the browser widget to pass tamper-proof tool results & bootstrap tickets to postlora-api.kintlora.com
	 * with zero inbound remote callbacks.
	 *
	 * @param array<string, mixed> $payload Payload to sign.
	 * @return array<string, mixed>|null
	 */
	public static function sign_managed_payload( array $payload ) {
		if ( 'managed' !== self::ai_mode() ) {
			return null;
		}
		$shared   = Postlora_Store_Connection::credentials( 'postlora' );
		$store_id = null === $shared ? trim( (string) get_option( 'postlora_managed_store_id', '' ) ) : ( $shared['id'] ?? '' );
		$secret   = null === $shared ? self::decrypt_secret( (string) get_option( 'postlora_managed_secret_enc', '' ) ) : ( $shared['secret'] ?? '' );
		if ( '' === $store_id || '' === $secret ) {
			return null;
		}

		$envelope = array(
			'store_id' => $store_id,
			'iat'      => time(),
			'exp'      => time() + 900,
			'payload'  => $payload,
		);
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Base64url encoding of signed HMAC-SHA256 JSON payload.
		$encoded   = rtrim( strtr( base64_encode( wp_json_encode( $envelope, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ), '+/', '-_' ), '=' );
		$signature = hash_hmac( 'sha256', $encoded, $secret );

		return array(
			'data' => $encoded,
			'sig'  => $signature,
		);
	}

	/**
	 * Encrypt a secret (BYOM API key or Managed secret) at rest using AES-256-GCM when OpenSSL is available.
	 *
	 * @param string $plain Plaintext secret.
	 * @return string
	 */
	public static function encrypt_secret( $plain ) {
		$plain = trim( (string) $plain );
		if ( '' === $plain ) {
			return '';
		}
		if ( function_exists( 'openssl_encrypt' ) && in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ) ) {
			$key = hash( 'sha256', wp_salt( 'auth' ) . '|postlora-secret-v1', true );
			try {
				$iv = random_bytes( 12 );
			} catch ( \Throwable $e ) {
				$iv = substr( hash( 'sha256', uniqid( '', true ), true ), 0, 12 );
			}
			$tag        = '';
			$ciphertext = openssl_encrypt( $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
			if ( false !== $ciphertext ) {
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding binary AES-256-GCM IV, auth tag, and ciphertext for option storage.
				return 'v1:' . base64_encode( $iv . $tag . $ciphertext );
			}
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Fallback encoding when OpenSSL AES-256-GCM is unavailable.
		return 'b64:' . base64_encode( $plain );
	}

	/**
	 * Decrypt a secret encrypted by encrypt_secret().
	 *
	 * @param string $stored Stored cipher string.
	 * @return string
	 */
	public static function decrypt_secret( $stored ) {
		$stored = trim( (string) $stored );
		if ( '' === $stored ) {
			return '';
		}
		if ( 0 === strpos( $stored, 'v1:' ) && function_exists( 'openssl_decrypt' ) ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding stored AES-256-GCM ciphertext payload.
			$raw = base64_decode( substr( $stored, 3 ), true );
			if ( false !== $raw && strlen( $raw ) > 28 ) {
				$key        = hash( 'sha256', wp_salt( 'auth' ) . '|postlora-secret-v1', true );
				$iv         = substr( $raw, 0, 12 );
				$tag        = substr( $raw, 12, 16 );
				$ciphertext = substr( $raw, 28 );
				$plain      = openssl_decrypt( $ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
				return false !== $plain ? $plain : '';
			}
		}
		if ( 0 === strpos( $stored, 'b64:' ) ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding fallback stored API secret.
			$plain = base64_decode( substr( $stored, 4 ), true );
			return false !== $plain ? $plain : '';
		}
		return $stored;
	}

	/**
	 * Validate a merchant-configured BYOM or Self-Hosted model endpoint URL.
	 *
	 * @param string $url  Endpoint URL.
	 * @param string $mode AI mode ('byom_cloud' | 'self_hosted').
	 * @return true|WP_Error
	 */
	public static function validate_llm_endpoint( $url, $mode ) {
		$url   = trim( (string) $url );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return new WP_Error( 'postlora_invalid_url', __( 'Please enter a valid AI endpoint URL.', 'postlora-for-woocommerce' ), array( 'status' => 400 ) );
		}
		$scheme = strtolower( (string) $parts['scheme'] );
		if ( 'byom_cloud' === $mode ) {
			if ( 'https' !== $scheme || ! wp_http_validate_url( $url ) ) {
				return new WP_Error( 'postlora_https_required', __( 'Cloud BYOM endpoints must use a valid public HTTPS URL.', 'postlora-for-woocommerce' ), array( 'status' => 400 ) );
			}
			return true;
		}
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return new WP_Error( 'postlora_invalid_scheme', __( 'Self-hosted endpoints must use http:// or https://.', 'postlora-for-woocommerce' ), array( 'status' => 400 ) );
		}
		return true;
	}
}
