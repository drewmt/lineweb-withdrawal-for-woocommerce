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
		if ( self::ensure_withdrawal_page() ) {
			update_option( 'lwfw_shortcode_version', '1', false );
		}
	}

	/**
	 * Upgrade the managed page without publishing it or rewriting other pages.
	 *
	 * @return void
	 */
	public static function maybe_upgrade_shortcode() {
		global $wpdb;

		if ( '1' === get_option( 'lwfw_shortcode_version' ) ) {
			return;
		}

		$page_id = absint( get_option( 'lwfw_withdrawal_page_id' ) );
		$page    = $page_id ? get_post( $page_id ) : null;

		if ( $page instanceof WP_Post && 'page' === $page->post_type ) {
			$content = self::upgrade_shortcode_content( $page->post_content );

			if ( $content !== $page->post_content ) {
				// Rename only stored shortcode tags. Avoid guest KSES stripping trusted
				// merchant markup, and leave a concurrently edited page untouched.
				$updated = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time content migration; cache cleared after success.
					$wpdb->posts,
					array( 'post_content' => $content ),
					array(
						'ID'           => $page->ID,
						'post_content' => $page->post_content,
					),
					array( '%s' ),
					array( '%d', '%s' )
				);

				if ( 1 !== $updated ) {
					return;
				}

				clean_post_cache( $page->ID );
			}
		}

		update_option( 'lwfw_shortcode_version', '1', false );
	}

	/**
	 * Rename active legacy shortcodes while leaving escaped examples untouched.
	 *
	 * @param string $content Existing page content.
	 * @return string
	 */
	private static function upgrade_shortcode_content( $content ) {
		return preg_replace_callback(
			'/' . get_shortcode_regex( array( 'lineweb_withdrawal_form' ) ) . '/s',
			static function ( $matches ) {
				if ( '[' === $matches[1] && ']' === $matches[6] ) {
					return $matches[0];
				}

				$shortcode = preg_replace( '/^(\[?)\[lineweb_withdrawal_form\b/', '$1[lwfw_withdrawal_form', $matches[0] );

				return preg_replace( '/\[\/lineweb_withdrawal_form\](\]?)$/', '[/lwfw_withdrawal_form]$1', $shortcode );
			},
			$content
		);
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
				'post_content' => '[lwfw_withdrawal_form]',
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
		$content = self::upgrade_shortcode_content( $page->post_content );

		if ( ! has_shortcode( $content, 'lwfw_withdrawal_form' ) ) {
			$content = trim( $content . "\n\n[lwfw_withdrawal_form]" );
		}

		$updated = wp_update_post(
			wp_slash(
				array(
					'ID'           => $page->ID,
					'post_content' => $content,
					'post_status'  => 'publish',
				)
			),
			true
		);
		if ( is_wp_error( $updated ) || ! $updated ) {
			return 0;
		}

		update_option( 'lwfw_withdrawal_page_id', $page->ID, false );

		return (int) $page->ID;
	}
}
