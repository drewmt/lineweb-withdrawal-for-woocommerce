<?php
/** Public workflow regression phases, each run in a fresh disposable request. */

final class LWFW_Test_Redirect extends RuntimeException {}

$lwfw_assert = static function ( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
};
wp_set_current_user( 0 );
add_filter( 'pre_wp_mail', static function ( $result, $attributes ) {
	$mail = get_option( 'lwfw_test_mail', array() );
	$mail[] = $attributes;
	update_option( 'lwfw_test_mail', $mail );
	return true;
}, 10, 2 );
add_filter( 'wp_redirect', static function ( $url ) {
	throw new LWFW_Test_Redirect( $url );
} );

if ( 'invalid' === $lwfw_phase ) {
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_POST = array( 'lwfw_action' => 'prepare', 'lwfw_prepare_nonce' => 'invalid' );
	LWFW_Frontend::handle_request();
	$lwfw_assert( false !== strpos( do_shortcode( '[lwfw_withdrawal_form]' ), 'The form expired.' ), 'Invalid nonces must show an error.' );
	$lwfw_assert( 0 === LWFW_Database::count(), 'An invalid nonce must not create a statement.' );
} elseif ( 'prepare' === $lwfw_phase ) {
	WC_Install::create_tables();
	$order = wc_create_order();
	$lwfw_assert( $order instanceof WC_Order, 'Could not create the synthetic order.' );
	$order->set_billing_email( 'workflow@example.com' );
	$order->set_status( 'processing' );
	$order->save();
	update_option( 'lwfw_test_order_id', $order->get_id() );
	update_option( 'lwfw_test_mail', array() );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_POST = array(
		'lwfw_action' => 'prepare',
		'lwfw_prepare_nonce' => wp_create_nonce( 'lwfw_prepare_statement' ),
		'lwfw_name' => 'Synthetic Consumer',
		'lwfw_email' => 'workflow@example.com',
		'lwfw_order_reference' => $order->get_order_number(),
	);
	try {
		LWFW_Frontend::handle_request();
		throw new RuntimeException( 'Expected a redirect to the confirmation step.' );
	} catch ( LWFW_Test_Redirect $redirect ) {
		parse_str( wp_parse_url( $redirect->getMessage(), PHP_URL_QUERY ), $query );
		$lwfw_assert( ! empty( $query['lwfw_token'] ), 'Preparation must lead to a confirmation token.' );
		update_option( 'lwfw_test_token', $query['lwfw_token'] );
		$_GET = $query;
	}
	$lwfw_assert( false !== strpos( do_shortcode( '[lwfw_withdrawal_form]' ), 'name="lwfw_confirm_nonce"' ), 'A separate confirmation form must be rendered.' );
	$lwfw_assert( 0 === LWFW_Database::count(), 'Preparing must not persist the final statement.' );
} elseif ( in_array( $lwfw_phase, array( 'confirm', 'duplicate' ), true ) ) {
	$token = get_option( 'lwfw_test_token' );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_POST = array( 'lwfw_action' => 'confirm', 'lwfw_token' => $token, 'lwfw_confirm_nonce' => wp_create_nonce( 'lwfw_confirm_' . $token ) );
	try {
		LWFW_Frontend::handle_request();
		throw new RuntimeException( 'Expected a redirect to the receipt.' );
	} catch ( LWFW_Test_Redirect $redirect ) {
		parse_str( wp_parse_url( $redirect->getMessage(), PHP_URL_QUERY ), $query );
		$lwfw_assert( ! empty( $query['lwfw_receipt'] ) && ! empty( $query['lwfw_signature'] ), 'Confirmation must return a signed receipt.' );
		if ( 'duplicate' === $lwfw_phase ) {
			$lwfw_assert( $query === get_option( 'lwfw_test_receipt' ), 'Duplicate confirmation must return the same receipt.' );
		}
		update_option( 'lwfw_test_receipt', $query );
		$_GET = $query;
	}
	$lwfw_assert( 1 === LWFW_Database::count(), 'Confirmation must create exactly one statement.' );
	$record = LWFW_Database::get_by_reference( $query['lwfw_receipt'] );
	$lwfw_assert( (int) get_option( 'lwfw_test_order_id' ) === (int) $record['order_id'], 'The statement must safely associate the matching order.' );
	$lwfw_assert( 'sent' === $record['acknowledgement_status'], 'The captured acknowledgement must be recorded.' );
	$lwfw_assert( 2 === count( get_option( 'lwfw_test_mail', array() ) ), 'Send one merchant email and one acknowledgement, without duplicates.' );
	$lwfw_assert( 'processing' === wc_get_order( $record['order_id'] )->get_status(), 'The statement must not cancel the order.' );
	$lwfw_assert( false !== strpos( do_shortcode( '[lwfw_withdrawal_form]' ), 'Synthetic Consumer' ), 'A valid signed receipt must display the statement.' );
} elseif ( 'receipt-security' === $lwfw_phase ) {
	$_GET = get_option( 'lwfw_test_receipt' );
	$_GET['lwfw_signature'] = 'invalid';
	$html = do_shortcode( '[lwfw_withdrawal_form]' );
	$lwfw_assert( false !== strpos( $html, 'This receipt link is invalid.' ), 'Invalid signatures must be rejected.' );
	$lwfw_assert( false === strpos( $html, 'Synthetic Consumer' ), 'Invalid signatures must not disclose consumer data.' );
}

file_put_contents( '/lwfw-test-results/workflow-' . $lwfw_phase . '.txt', $lwfw_phase . ' passed' );
