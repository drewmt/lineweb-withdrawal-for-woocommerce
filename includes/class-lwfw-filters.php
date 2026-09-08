<?php
/**
 * Shared merchant list and CSV filter validation.
 *
 * @package LinewebWithdrawal
 */

defined( 'ABSPATH' ) || exit;

/** Validates one filter contract for screen and export requests. */
final class LWFW_Filters {

	/**
	 * Parse unslashed input, rejecting malformed filters instead of broadening a search.
	 *
	 * @param array $input Unslashed request values.
	 * @return array|WP_Error
	 */
	public static function parse( array $input ) {
		$filters = array_fill_keys( array( 'search', 'date_from', 'date_to', 'review_status', 'email_status' ), '' );
		foreach ( $filters as $key => $value ) {
			if ( isset( $input[ $key ] ) ) {
				if ( ! is_string( $input[ $key ] ) ) {
					return self::invalid();
				}
				$filters[ $key ] = trim( $input[ $key ] );
			}
		}
		if ( strlen( $filters['search'] ) > 800 ) {
			return self::invalid();
		}
		$filters['search'] = sanitize_text_field( $filters['search'] );
		foreach ( array( 'date_from', 'date_to' ) as $key ) {
			if ( '' === $filters[ $key ] ) {
				continue;
			}
			if ( ! preg_match( '/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $filters[ $key ], $parts ) || ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
				return self::invalid();
			}
		}
		if ( $filters['date_from'] && $filters['date_to'] && $filters['date_from'] > $filters['date_to'] ) {
			return self::invalid();
		}
		if ( ! in_array( $filters['review_status'], array( '', 'received', 'reviewed' ), true ) || ! in_array( $filters['email_status'], array( '', 'pending', 'sending', 'sent', 'failed' ), true ) ) {
			return self::invalid();
		}
		return $filters;
	}

	/**
	 * A non-sensitive validation error shared by both request paths.
	 *
	 * @return WP_Error
	 */
	private static function invalid() {
		return new WP_Error( 'lwfw_invalid_filters', __( 'Check the search filters. Use valid dates in order and select one of the available statuses.', 'lineweb-withdrawal-for-woocommerce' ) );
	}
}
