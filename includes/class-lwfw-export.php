<?php
/**
 * Capability-protected merchant CSV exports.
 *
 * @package LinewebWithdrawal
 */

defined( 'ABSPATH' ) || exit;

/** Builds a complete, bounded export before sending any private content. */
final class LWFW_Export {
	// php://temp streams are not WordPress filesystem paths; no credentials or public files are involved.
	// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fclose, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

	/** Maximum records per download; narrow the date range for larger archives. */
	const MAX_ROWS = 10000;

	/**
	 * Handle only authenticated, authorized POST requests.
	 *
	 * @return void
	 */
	public static function download() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to export withdrawal statements.', 'lineweb-withdrawal-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			wp_die( esc_html__( 'Use the export button on the withdrawal screen.', 'lineweb-withdrawal-for-woocommerce' ), '', array( 'response' => 405 ) );
		}
		$nonce = isset( $_POST['lwfw_export_nonce'] ) && is_string( $_POST['lwfw_export_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['lwfw_export_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'lwfw_export_records' ) ) {
			wp_die( esc_html__( 'The export request expired. Reload the withdrawal screen and try again.', 'lineweb-withdrawal-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$filters = LWFW_Filters::parse( wp_unslash( $_POST ) );
		if ( is_wp_error( $filters ) ) {
			wp_die( esc_html( $filters->get_error_message() ), '', array( 'response' => 400 ) );
		}

		// A temporary stream avoids public export files and discards partial output on failure.
		$stream = fopen( 'php://temp/maxmemory:2097152', 'w+' );
		$result = $stream ? self::write_csv( $stream, $filters ) : self::failure();
		if ( is_wp_error( $result ) ) {
			if ( is_resource( $stream ) ) {
				fclose( $stream );
			}
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 500 ) );
		}
		rewind( $stream );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="lineweb-withdrawals-' . gmdate( 'Y-m-d-His' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fully serialized CSV, not HTML; write_csv protects cell boundaries and formula prefixes.
		fpassthru( $stream );
		fclose( $stream );
		exit;
	}

	/**
	 * Write the export to a caller-owned stream without changing any receipt or order.
	 *
	 * @param resource $stream  Writable stream.
	 * @param array    $filters Merchant filters.
	 * @return int|WP_Error Exported row count or an error; never serve partial output.
	 */
	public static function write_csv( $stream, array $filters ) {
		$filters = LWFW_Filters::parse( $filters );
		if ( is_wp_error( $filters ) ) {
			return $filters;
		}
		$through = LWFW_Database::export_last_id();
		if ( is_wp_error( $through ) ) {
			return $through;
		}
		$columns = array( 'reference', 'order_reference', 'consumer_name', 'consumer_email', 'submitted_at_gmt', 'submitted_at_local', 'timezone', 'acknowledgement_status', 'review_status', 'reviewed_at_gmt' );
		if ( false === fwrite( $stream, "\xEF\xBB\xBF" ) || false === fputcsv( $stream, $columns, ',', '"', '' ) ) {
			return self::failure();
		}
		$count = 0;
		$after = 0;
		do {
			$rows = LWFW_Database::get_export_batch( $filters, $after, $through );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			$batch_size = count( $rows );
			foreach ( $rows as $record ) {
				if ( ++$count > self::MAX_ROWS ) {
					return new WP_Error( 'lwfw_export_limit', __( 'More than 10,000 statements match. Narrow the date range or search before exporting.', 'lineweb-withdrawal-for-woocommerce' ) );
				}
				$cells = array();
				foreach ( $columns as $column ) {
					$value = (string) $record[ $column ];
					// Quoting alone does not prevent a spreadsheet from interpreting a cell as a formula.
					if ( preg_match( '/\A(?:[\s\p{Z}\p{C}]*[=+\-@＝＋－＠]|[\t\r\n])/u', $value ) ) {
						$value = "'" . $value;
					}
					$cells[] = $value;
				}
				if ( false === fputcsv( $stream, $cells, ',', '"', '' ) ) {
					return self::failure();
				}
				$after = (int) $record['id'];
			}
		} while ( 250 === $batch_size );
		return $count;
	}

	/**
	 * Return a safe storage error without filesystem details or private data.
	 *
	 * @return WP_Error
	 */
	private static function failure() {
		return new WP_Error( 'lwfw_export_write', __( 'The export could not be created. Please try again.', 'lineweb-withdrawal-for-woocommerce' ) );
	}
}
