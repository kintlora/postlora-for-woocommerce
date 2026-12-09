<?php
/** Shared by the Returns and Postlora plugins. Both installations use the same site option. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Kintlora_Store_Connection {
	private const OPTION = 'kintlora_wc_connection_v1';
	private const ENDPOINT = 'https://kintlora.com/api/v1/woocommerce-stores/connection';

	public static function configured() {
		return (bool) get_option( self::OPTION, '' );
	}

	private static function seal( $value ) {
		if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return new WP_Error( 'encryption', 'WordPress could not encrypt the connection key.' );
		}
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$key   = hash( 'sha256', wp_salt( 'auth' ) . self::OPTION, true );
		return base64_encode( $nonce . sodium_crypto_secretbox( $value, $nonce, $key ) );
	}

	private static function open( $value ) {
		$raw = base64_decode( $value, true );
		if ( ! $raw || ! function_exists( 'sodium_crypto_secretbox_open' ) || strlen( $raw ) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
			return false;
		}
		$n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
		return sodium_crypto_secretbox_open( substr( $raw, $n ), substr( $raw, 0, $n ), hash( 'sha256', wp_salt( 'auth' ) . self::OPTION, true ) );
	}

	private static function cache_id( $key ) {
		return 'kintlora_wc_config_' . hash( 'sha256', home_url( '/' ) . $key );
	}

	private static function request( $key, $disconnect = false ) {
		$res = wp_safe_remote_post( self::ENDPOINT, array(
			'timeout' => 8, 'redirection' => 0,
			'headers' => array( 'Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( array( 'site_url' => home_url( '/' ), 'disconnect' => $disconnect ) ),
		) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return new WP_Error( 'connection', sanitize_text_field( $data['error'] ?? 'Could not connect to Kintlora.' ) );
		}
		if ( $disconnect ) {
			return true;
		}
		foreach ( array( 'returns', 'postlora' ) as $product ) {
			$row = $data[ $product ] ?? array();
			if ( ! in_array( $row['status'] ?? '', array( 'enabled', 'disabled', 'legacy' ), true ) ||
				( 'enabled' === $row['status'] && ( empty( $row['id'] ) || empty( $row['secret'] ) ) ) ) {
				return new WP_Error( 'connection', 'Kintlora returned an incomplete store configuration.' );
			}
		}
		$cache = self::seal( wp_json_encode( $data ) );
		if ( is_wp_error( $cache ) ) {
			return $cache;
		}
		set_transient( self::cache_id( $key ), $cache, MINUTE_IN_SECONDS );
		return $data;
	}

	/** Null preserves separately configured installations. An empty array means this product is unavailable. */
	public static function credentials( $product, $refresh = false ) {
		$saved = get_option( self::OPTION, '' );
		if ( ! $saved ) {
			return null;
		}
		$key = self::open( $saved );
		if ( ! $key ) {
			return array();
		}
		$cache_id = self::cache_id( $key );
		$cached   = $refresh ? false : get_transient( $cache_id );
		if ( 'unavailable' === $cached ) {
			return array();
		}
		$data = $cached ? json_decode( (string) self::open( $cached ), true ) : null;
		if ( ! is_array( $data ) ) {
			$data = self::request( $key );
			if ( is_wp_error( $data ) ) {
				set_transient( $cache_id, 'unavailable', 15 );
				return array();
			}
		}
		$row = $data[ $product ];
		if ( 'legacy' === $row['status'] ) {
			return null;
		}
		return 'enabled' === $row['status'] ? $row : array();
	}

	public static function menu() {
		add_submenu_page( 'woocommerce', 'Kintlora connection', 'Kintlora connection', 'manage_woocommerce', 'kintlora-store-connection', array( __CLASS__, 'settings' ) );
	}

	public static function settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$message = '';
		$error   = false;
		if ( isset( $_POST['kintlora_connection_disconnect'] ) ) {
			check_admin_referer( 'kintlora_connect_store' );
			$key = self::open( get_option( self::OPTION, '' ) );
			if ( $key ) {
				$result = self::request( $key, true );
				$error = is_wp_error( $result );
				delete_transient( self::cache_id( $key ) );
			}
			delete_option( self::OPTION );
			$message = $error ? 'Key removed from WordPress. Check the connection in Kintlora Cloud.' : 'WordPress disconnected.';
		} elseif ( isset( $_POST['kintlora_connection_save'] ) ) {
			check_admin_referer( 'kintlora_connect_store' );
			$key = sanitize_text_field( wp_unslash( $_POST['kintlora_store_key'] ?? '' ) );
			if ( '' === $key ) {
				$key = self::open( get_option( self::OPTION, '' ) );
			}
			$data = $key && preg_match( '/^kwc_[0-9a-f]{64}$/D', $key ) ? self::request( $key ) : new WP_Error( 'key', 'Enter the connection key from WooCommerce stores in Kintlora Cloud.' );
			$saved = is_wp_error( $data ) ? $data : self::seal( $key );
			$error = is_wp_error( $saved );
			if ( $error ) {
				$message = $saved->get_error_message();
			} else {
				update_option( self::OPTION, $saved, false );
				$message = 'WordPress connected. Enabled products can use this store connection.';
			}
		}
		?>
		<div class="wrap"><h1>Kintlora connection</h1>
			<?php if ( $message ) : ?><div class="notice <?php echo $error ? 'notice-error' : 'notice-success'; ?>"><p><?php echo esc_html( $message ); ?></p></div><?php endif; ?>
			<p>Connect this WooCommerce site once for Kintlora Returns Cloud and Postlora Managed AI. Manage products in <a href="https://kintlora.com/app">WooCommerce stores</a>.</p>
			<form method="post">
				<?php wp_nonce_field( 'kintlora_connect_store' ); ?>
				<label for="kintlora-store-key">Store connection key</label>
				<input type="password" id="kintlora-store-key" name="kintlora_store_key" class="regular-text" autocomplete="new-password" <?php echo self::configured() ? '' : 'required'; ?> />
				<?php if ( self::configured() ) : ?><p class="description">A key is saved. Leave this field blank to refresh the connection.</p><?php endif; ?>
				<?php submit_button( self::configured() ? 'Refresh connection' : 'Connect store', 'primary', 'kintlora_connection_save' ); ?>
				<?php if ( self::configured() ) { submit_button( 'Disconnect WordPress', 'secondary', 'kintlora_connection_disconnect' ); } ?>
			</form>
		</div>
		<?php
	}
}

add_action( 'admin_menu', array( 'Kintlora_Store_Connection', 'menu' ) );
