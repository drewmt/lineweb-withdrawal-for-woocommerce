<?php
/**
 * Activation lifecycle.
 *
 * @package LinewebWithdrawal
 */

defined( 'ABSPATH' ) || exit;

/**
 * Installs storage and the dedicated public page.
 */
final class LWFW_Activator {

	/**
	 * Activate the plugin.
	 *
	 * @return void
	 */
	public static function activate() {
		LWFW_Database::install();
		self::ensure_withdrawal_page();
	}

	/**
	 * Create or recover the public withdrawal page.
	 *
	 * @return int Page ID, or zero on failure.
	 */
	public static function ensure_withdrawal_page() {
		$page_id = absint( get_option( 'lwfw_withdrawal_page_id' ) );
		$page    = $page_id ? get_post( $page_id ) : null;

		if ( $page instanceof WP_Post && 'page' === $page->post_type ) {
			return self::restore_page( $page );
		}

		$existing = get_page_by_path( 'contract-withdrawal' );

		if ( $existing instanceof WP_Post ) {
			return self::restore_page( $existing );
		}

		$page_id = wp_insert_post(
			array(
				'post_title'   => __( 'Withdraw from a contract', 'lineweb-withdrawal-for-woocommerce' ),
				'post_name'    => 'contract-withdrawal',
				'post_content' => '[lineweb_withdrawal_form]',
				'post_status'  => 'publish',
				'post_type'    => 'page',
			),
			true
		);

		if ( is_wp_error( $page_id ) ) {
			return 0;
		}

		update_option( 'lwfw_withdrawal_page_id', (int) $page_id, false );

		return (int) $page_id;
	}

	/**
	 * Restore the required shortcode and published state during activation.
	 *
	 * Existing merchant content is preserved.
	 *
	 * @param WP_Post $page Existing withdrawal page.
	 * @return int
	 */
	private static function restore_page( WP_Post $page ) {
		$content = $page->post_content;

		if ( ! has_shortcode( $content, 'lineweb_withdrawal_form' ) ) {
			$content = trim( $content . "\n\n[lineweb_withdrawal_form]" );
		}

		wp_update_post(
			array(
				'ID'           => $page->ID,
				'post_content' => $content,
				'post_status'  => 'publish',
			)
		);
		update_option( 'lwfw_withdrawal_page_id', $page->ID, false );

		return (int) $page->ID;
	}
}
