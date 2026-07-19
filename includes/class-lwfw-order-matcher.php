<?php
/**
 * Privacy-safe WooCommerce order association.
 *
 * @package LinewebWithdrawal
 */

defined( 'ABSPATH' ) || exit;

/**
 * Matches an order only when both the reference and billing email agree.
 */
final class LWFW_Order_Matcher {

	/**
	 * Match a native or custom order number for the supplied email.
	 *
	 * Failure is deliberately silent so the public UI cannot enumerate orders.
	 *
	 * @param string $reference Consumer-supplied order/contract reference.
	 * @param string $email     Consumer-supplied email.
	 * @return WC_Order|null
	 */
	public static function match( $reference, $email ) {
		if ( ! function_exists( 'wc_get_order' ) || ! function_exists( 'wc_get_orders' ) ) {
			return null;
		}

		if ( ctype_digit( $reference ) ) {
			$order = wc_get_order( absint( $reference ) );

			if ( $order instanceof WC_Order && self::email_matches( $order, $email ) ) {
				return $order;
			}
		}

		$orders = wc_get_orders(
			array(
				'billing_email' => $email,
				'limit'         => 100,
				'orderby'       => 'date',
				'order'         => 'DESC',
				'return'        => 'objects',
			)
		);

		foreach ( $orders as $order ) {
			if ( ! $order instanceof WC_Order || ! self::email_matches( $order, $email ) ) {
				continue;
			}

			if ( hash_equals( (string) $order->get_order_number(), (string) $reference ) ) {
				return $order;
			}
		}

		return null;
	}

	/**
	 * Resolve a signed order link used in account pages and emails.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $key      WooCommerce order key.
	 * @return WC_Order|null
	 */
	public static function from_order_key( $order_id, $key ) {
		if ( ! function_exists( 'wc_get_order' ) || ! $order_id || ! $key ) {
			return null;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return null;
		}

		return hash_equals( (string) $order->get_order_key(), (string) $key ) ? $order : null;
	}

	/**
	 * Compare billing email without leaking information.
	 *
	 * @param WC_Order $order Order object.
	 * @param string   $email Email to compare.
	 * @return bool
	 */
	private static function email_matches( WC_Order $order, $email ) {
		return hash_equals(
			strtolower( (string) $order->get_billing_email() ),
			strtolower( (string) $email )
		);
	}
}
