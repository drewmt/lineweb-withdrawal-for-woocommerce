<?php
/**
 * WordPress privacy tooling integration.
 *
 * @package LinewebWithdrawal
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers exporter data and suggested privacy-policy copy.
 */
final class LWFW_Privacy {

	/**
	 * Register privacy hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_action( 'admin_init', array( __CLASS__, 'add_policy_content' ) );
	}

	/**
	 * Register the personal-data exporter.
	 *
	 * @param array<string, array<string, mixed>> $exporters Existing exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_exporter( $exporters ) {
		$exporters['lineweb-withdrawal-for-woocommerce'] = array(
			'exporter_friendly_name' => __( 'Withdrawal statements', 'lineweb-withdrawal-for-woocommerce' ),
			'callback'               => array( __CLASS__, 'export_personal_data' ),
		);

		return $exporters;
	}

	/**
	 * Export receipt records matching the requested email address.
	 *
	 * @param string $email_address Requested email.
	 * @param int    $page          Export page.
	 * @return array<string, mixed>
	 */
	public static function export_personal_data( $email_address, $page = 1 ) {
		$limit   = 50;
		$records = LWFW_Database::find_by_email( sanitize_email( $email_address ), $page, $limit );
		$data    = array();

		foreach ( $records as $record ) {
			$data[] = array(
				'group_id'    => 'lwfw-withdrawal-statements',
				'group_label' => __( 'Withdrawal statements', 'lineweb-withdrawal-for-woocommerce' ),
				'item_id'     => 'lwfw-' . $record['reference'],
				'data'        => array(
					array(
						'name'  => __( 'Receipt reference', 'lineweb-withdrawal-for-woocommerce' ),
						'value' => $record['reference'],
					),
					array(
						'name'  => __( 'Name', 'lineweb-withdrawal-for-woocommerce' ),
						'value' => $record['consumer_name'],
					),
					array(
						'name'  => __( 'Email', 'lineweb-withdrawal-for-woocommerce' ),
						'value' => $record['consumer_email'],
					),
					array(
						'name'  => __( 'Order or contract reference', 'lineweb-withdrawal-for-woocommerce' ),
						'value' => $record['order_reference'],
					),
					array(
						'name'  => __( 'Statement', 'lineweb-withdrawal-for-woocommerce' ),
						'value' => $record['statement'],
					),
					array(
						'name'  => __( 'Submitted', 'lineweb-withdrawal-for-woocommerce' ),
						'value' => $record['submitted_at_local'] . ' (' . $record['timezone'] . ')',
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => count( $records ) < $limit,
		);
	}

	/**
	 * Add suggested site-specific privacy-policy text.
	 *
	 * @return void
	 */
	public static function add_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content  = '<p>';
		$content .= esc_html__( 'When a consumer submits an electronic withdrawal statement, the site stores their name, email address, order or contract reference, statement, receipt reference, and submission date, time, and timezone. This information is used to acknowledge and handle the statement and may need to be retained for consumer-law, accounting, or dispute purposes.', 'lineweb-withdrawal-for-woocommerce' );
		$content .= '</p><p>';
		$content .= esc_html__( 'The plugin does not store the consumer IP address or browser user agent and does not send data to Lineweb or another remote service. Store administrators must define and document an appropriate retention period and assess erasure requests against applicable legal obligations.', 'lineweb-withdrawal-for-woocommerce' );
		$content .= '</p>';

		wp_add_privacy_policy_content(
			__( 'Lineweb Withdrawal for WooCommerce', 'lineweb-withdrawal-for-woocommerce' ),
			wp_kses_post( wpautop( $content, false ) )
		);
	}
}
