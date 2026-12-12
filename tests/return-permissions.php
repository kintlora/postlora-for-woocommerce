<?php
/**
 * Offline REST tests. Run php tests/return-permissions.php, optionally passing
 * the companion plugin directory to exercise its real credit permission check.
 */
if ( 'cli' !== PHP_SAPI || defined( 'ABSPATH' ) ) {
	exit;
}
define( 'ABSPATH', __DIR__ );

function check( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}
class WP_Error {
	public function __construct( public $code, public $message, public $data = array() ) {}
	public function get_error_code() { return $this->code; }
}
class WP_REST_Server {
	const READABLE = 'GET';
	const CREATABLE = 'POST';
}
class WP_REST_Request {
	private $params = array();
	public function set_param( $key, $value ) { $this->params[ $key ] = $value; }
	public function get_param( $key ) { return $this->params[ $key ] ?? null; }
}
function register_rest_route( $namespace, $route, $args ) { $GLOBALS['routes'][ $route ] = $args; }
function doing_filter( $name ) { return 'rest_post_dispatch' === $name && ! empty( $GLOBALS['allow_header'] ); }
function rest_ensure_response( $data ) { return $data; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $value ) { return $value; }
function sanitize_text_field( $value ) { return trim( $value ); }
function sanitize_email( $value ) { return trim( $value ); }
function sanitize_key( $value ) { return $value; }
function absint( $value ) { return abs( (int) $value ); }
function wp_salt() { return 'offline-test'; }
function apply_filters( $name, $value ) { return $value; }
function is_user_logged_in() { return 0 !== get_current_user_id(); }
function get_current_user_id() { return $GLOBALS['user'] ?? 0; }
function current_user_can() { return false; }
function set_transient( $key, $value ) { $GLOBALS['cache'][ $key ] = $value; }
function get_transient( $key ) { return $GLOBALS['cache'][ $key ] ?? false; }
function delete_transient( $key ) {
	if ( ! isset( $GLOBALS['cache'][ $key ] ) || ! empty( $GLOBALS['delete_failed'] ) ) {
		return false;
	}
	unset( $GLOBALS['cache'][ $key ] );
	return true;
}
class WC_Order {
	public function get_id() { return 10; }
	public function get_billing_email() { return 'guest@example.org'; }
	public function get_customer_id() { return 3; }
	public function get_order_key() { return 'order-key'; }
}
function wc_get_order( $id ) { return 10 === (int) $id ? new WC_Order() : false; }
class Postlora_Orders {
	public static function is_kintlora_active() { return ! empty( $GLOBALS['active'] ); }
	public static function resolve_order( $id ) { return wc_get_order( $id ); }
	public static function stage_return_summary( $order ) {
		return array( 'order_id' => $order->get_id(), 'items' => array(), 'return_amount' => 12, 'reason_code' => 'other' );
	}
	public static function execute_kintlora_return( $order, $email, $staged ) {
		return array( 'return_id' => 45 );
	}
}
class Postlora_Audit {
	public static function log( $entry ) { $GLOBALS['events'][] = $entry['event_type']; }
}
class Kintlora_REST_API {
	public static function accept_instant_credit( $request ) {
		check( delete_transient( 'kintlora_offer_' . $request->get_param( 'return_id' ) ), 'Consume offer once' );
		return array( 'coupon_code' => 'TEST' );
	}
}
if ( isset( $argv[1] ) ) {
	require $argv[1] . '/includes/class-kintlora-security.php';
} else {
	class Kintlora_Security {
		public static function permission_check_credit_offer( $request ) {
			$offer = get_transient( 'kintlora_offer_' . $request->get_param( 'return_id' ) );
			return $offer && $offer['email'] === $request->get_param( 'email' )
				&& hash_equals( $offer['token_hash'], hash( 'sha256', $request->get_param( 'accept_token' ) ) )
				? true : new WP_Error( 'invalid_token', 'Invalid token' );
		}
	}
}
require __DIR__ . '/../includes/class-postlora-security.php';
require __DIR__ . '/../includes/class-postlora-rest-api.php';
Postlora_REST_API::register_routes();

// Model both permission checks WordPress performs for an HTTP POST.
function dispatch( $action, $params, $allowed, $execute = false ) {
	$route   = $GLOBALS['routes'][ '/returns/' . $action ];
	$request = new WP_REST_Request();
	foreach ( $params as $key => $value ) {
		$request->set_param( $key, $value );
	}
	$permission = $route['permission_callback']( $request );
	check( $allowed ? true === $permission : is_wp_error( $permission ), 'Wrong authorization for ' . $action );
	$result = $execute && $allowed ? $route['callback']( $request ) : $permission;
	$cache  = $GLOBALS['cache'] ?? array();
	$GLOBALS['allow_header'] = true;
	check( $permission === $route['permission_callback']( $request ), 'Allow header should reflect the original permission' );
	$GLOBALS['allow_header'] = false;
	check( $cache === ( $GLOBALS['cache'] ?? array() ), 'Header generation must not spend tokens or rate limits' );
	return $result;
}

$base = array( 'order_id' => 10, 'email' => 'guest@example.org' );
dispatch( 'stage', $base, false );
dispatch( 'stage', $base + array( 'order_key' => 'order-key' ), true );
$user = 3;
dispatch( 'stage', $base, true );
$user = 4;
dispatch( 'stage', $base, false );
$user = 0;
check( ! preg_grep( '/^postlora_sess_/', array_keys( $cache ) ), 'Permissions must not create sessions' );

$otp = array( 'code_hash' => hash_hmac( 'sha256', '123456', wp_salt() ), 'email' => $base['email'] );
set_transient( 'postlora_otp_10', $otp );
dispatch( 'stage', $base + array( 'verification_code' => '123456' ), false );
check( get_transient( 'postlora_otp_10' ) === $otp, 'Only order lookup can exchange an OTP' );
$lookup = new WP_REST_Request();
$lookup->set_param( 'verification_code', '123456' );
$auth = Postlora_Security::verify_order_ownership( $lookup, wc_get_order( 10 ), $base['email'] );
check( 'email_otp' === $auth['auth_method'] && ! get_transient( 'postlora_otp_10' ), 'Exchange OTP once' );
$verified = $base + array( 'access_token' => $auth['access_token'] );
$card = dispatch( 'stage', $verified, true, true );
$submit = $verified + array( 'confirm_token' => $card['confirm_token'] );
dispatch( 'submit', $verified, false );
dispatch( 'submit', array( 'email' => 'other@example.org' ) + $submit, false );
dispatch( 'submit', array( 'order_id' => 11, 'access_token' => Postlora_Security::issue_session_token( 11, $base['email'] ) ) + $submit, false );
$delete_failed = true;
check( is_wp_error( dispatch( 'submit', $submit, true, true ) ), 'Fail closed on concurrent redemption' );
$delete_failed = false;
check( 45 === dispatch( 'submit', $submit, true, true )['return_id'], 'Submit the authorized order' );
dispatch( 'submit', $submit, false );

$offer = array( 'return_id' => 45, 'email' => 'Guest@example.org', 'accept_token' => 'offer-key' );
set_transient( 'kintlora_offer_45', array( 'email' => $base['email'], 'token_hash' => hash( 'sha256', 'offer-key' ) ) );
dispatch( 'accept-credit', $offer, false );
$active = true;
dispatch( 'accept-credit', array( 'postlora_website' => 'bot' ) + $offer, false );
dispatch( 'accept-credit', array( 'accept_token' => '' ) + $offer, false );
dispatch( 'accept-credit', array( 'accept_token' => 'wrong' ) + $offer, false );
dispatch( 'accept-credit', array( 'email' => 'other@example.org' ) + $offer, false );
dispatch( 'accept-credit', array( 'return_id' => 46 ) + $offer, false );
check( 'TEST' === dispatch( 'accept-credit', $offer, true, true )['coupon_code'], 'Redeem valid offer once' );
dispatch( 'accept-credit', $offer, false );
check( array( 'return_submitted', 'credit_accepted' ) === $events, 'Only successful writes should be logged' );
echo "Return permissions passed\n";
