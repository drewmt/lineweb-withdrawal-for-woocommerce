<?php
/**
 * Withdrawal receipt persistence.
 *
 * @package LinewebWithdrawal
 */

defined( 'ABSPATH' ) || exit;

/**
 * Manages the immutable withdrawal receipt table.
 */
final class LWFW_Database {
	// The plugin owns this audit table and requires uncached, current receipt state.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

	/**
	 * Schema version.
	 */
	const SCHEMA_VERSION = '1.2.0';

	/**
	 * Return the table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;

		return $wpdb->prefix . 'lwfw_withdrawals';
	}

	/**
	 * Install or update the table.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			reference varchar(36) NOT NULL,
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			order_reference varchar(100) NOT NULL,
			consumer_name varchar(200) NOT NULL,
			consumer_email varchar(254) NOT NULL,
			statement longtext NOT NULL,
			submitted_at_gmt datetime NOT NULL,
			submitted_at_local datetime NOT NULL,
			timezone varchar(100) NOT NULL,
			acknowledgement_status varchar(20) NOT NULL DEFAULT 'pending',
			acknowledgement_attempts smallint(5) unsigned NOT NULL DEFAULT 0,
			acknowledgement_attempted_at_gmt datetime DEFAULT NULL,
			acknowledgement_sent_at_gmt datetime DEFAULT NULL,
			order_note_added tinyint(1) unsigned NOT NULL DEFAULT 0,
			review_status varchar(20) NOT NULL DEFAULT 'received',
			reviewed_at_gmt datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY reference (reference),
			KEY order_id (order_id),
			KEY consumer_email (consumer_email(191)),
			KEY submitted_at_gmt (submitted_at_gmt)
		) {$charset_collate};";

		dbDelta( $sql );
		update_option( 'lwfw_schema_version', self::SCHEMA_VERSION, false );
	}

	/**
	 * Atomically claim an acknowledgement delivery attempt.
	 *
	 * A stale claim can be recovered by WP-Cron after five minutes.
	 *
	 * @param string $reference    Receipt reference.
	 * @param int    $max_attempts Maximum delivery attempts.
	 * @return bool
	 */
	public static function claim_acknowledgement( $reference, $max_attempts ) {
		global $wpdb;

		$table_name = self::table_name();
		$now        = current_time( 'mysql', true );
		$stale      = gmdate( 'Y-m-d H:i:s', time() - ( 5 * MINUTE_IN_SECONDS ) );
		$updated    = $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i
				SET acknowledgement_status = 'sending', acknowledgement_attempted_at_gmt = %s
				WHERE reference = %s
					AND acknowledgement_attempts < %d
					AND (
						acknowledgement_status IN ('pending', 'failed')
						OR (acknowledgement_status = 'sending' AND acknowledgement_attempted_at_gmt < %s)
					)",
				$table_name,
				$now,
				$reference,
				$max_attempts,
				$stale
			)
		);

		return 1 === $updated;
	}

	/**
	 * Insert a confirmed statement.
	 *
	 * @param array<string, mixed> $data Receipt data.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function insert( array $data ) {
		global $wpdb;

		$inserted = $wpdb->insert(
			self::table_name(),
			array(
				'reference'                => $data['reference'],
				'order_id'                 => $data['order_id'] ? (int) $data['order_id'] : 0,
				'order_reference'          => $data['order_reference'],
				'consumer_name'            => $data['consumer_name'],
				'consumer_email'           => $data['consumer_email'],
				'statement'                => $data['statement'],
				'submitted_at_gmt'         => $data['submitted_at_gmt'],
				'submitted_at_local'       => $data['submitted_at_local'],
				'timezone'                 => $data['timezone'],
				'acknowledgement_status'   => 'pending',
				'acknowledgement_attempts' => 0,
				'review_status'            => 'received',
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s' )
		);

		if ( false === $inserted ) {
			$existing = self::get_by_reference( $data['reference'] );

			if ( $existing ) {
				$existing['_created'] = false;

				return $existing;
			}

			return new WP_Error(
				'lwfw_storage_error',
				__( 'The withdrawal statement could not be recorded. Please try again or contact the store.', 'lineweb-withdrawal-for-woocommerce' )
			);
		}

		$record = self::get_by_reference( $data['reference'] );

		if ( $record ) {
			$record['_created'] = true;
		}

		return $record;
	}

	/**
	 * Get a receipt by public reference.
	 *
	 * @param string $reference Public reference.
	 * @return array<string, mixed>|null
	 */
	public static function get_by_reference( $reference ) {
		global $wpdb;

		$table_name = self::table_name();
		$row        = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE reference = %s LIMIT 1', $table_name, $reference ),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Mark an acknowledgement attempt.
	 *
	 * @param string $reference Receipt reference.
	 * @param bool   $sent      Whether wp_mail accepted the message.
	 * @return void
	 */
	public static function mark_acknowledgement( $reference, $sent ) {
		global $wpdb;

		$table_name = self::table_name();
		$status     = $sent ? 'sent' : 'failed';

		if ( $sent ) {
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i
					SET acknowledgement_status = %s,
						acknowledgement_attempts = acknowledgement_attempts + 1,
						acknowledgement_sent_at_gmt = %s
					WHERE reference = %s',
					$table_name,
					$status,
					current_time( 'mysql', true ),
					$reference
				)
			);

			return;
		}

		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i
				SET acknowledgement_status = %s,
					acknowledgement_attempts = acknowledgement_attempts + 1
				WHERE reference = %s',
				$table_name,
				$status,
				$reference
			)
		);
	}

	/**
	 * Atomically claim responsibility for adding the WooCommerce order note.
	 *
	 * @param string $reference Receipt reference.
	 * @return bool
	 */
	public static function claim_order_note( $reference ) {
		global $wpdb;

		$table_name = self::table_name();
		$updated    = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET order_note_added = 1 WHERE reference = %s AND order_note_added = 0',
				$table_name,
				$reference
			)
		);

		return 1 === $updated;
	}

	/**
	 * Get a page of records for the merchant screen.
	 *
	 * @param int   $page     Page number.
	 * @param int   $per_page Rows per page.
	 * @param array $filters Merchant filters.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_page( $page, $per_page, array $filters = array() ) {
		global $wpdb;

		$table_name = self::table_name();
		$where      = self::filter_where( $filters );
		$per_page   = min( 500, max( 1, (int) $per_page ) );
		$offset     = max( 0, ( $page - 1 ) * $per_page );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- filter_where uses fixed clauses and wpdb::prepare for every value, including escaped LIKE patterns.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- filter_where returns only fixed clauses and individually prepared values.
				"SELECT * FROM %i WHERE {$where} ORDER BY submitted_at_gmt DESC, id DESC LIMIT %d OFFSET %d",
				$table_name,
				$per_page,
				$offset
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Count matching records.
	 *
	 * @param array $filters Merchant filters.
	 * @return int
	 */
	public static function count( array $filters = array() ) {
		global $wpdb;

		$table_name = self::table_name();
		$where      = self::filter_where( $filters );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- filter_where returns only fixed clauses and individually prepared values.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", $table_name ) );
	}

	/**
	 * Read one bounded, keyset-paginated export batch, excluding later inserts.
	 *
	 * @param array $filters Merchant filters.
	 * @param int   $after   Last exported ID.
	 * @param int   $through Highest ID at export start.
	 * @return array|WP_Error
	 */
	public static function get_export_batch( array $filters, $after, $through ) {
		global $wpdb;

		$where = self::filter_where( $filters );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- filter_where uses fixed clauses and wpdb::prepare for every value, including escaped LIKE patterns.
		$rows = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- filter_where returns only fixed clauses and individually prepared values.
			$wpdb->prepare( "SELECT * FROM %i WHERE {$where} AND id > %d AND id <= %d ORDER BY id ASC LIMIT 250", self::table_name(), $after, $through ),
			ARRAY_A
		);
		if ( $wpdb->last_error ) {
			return new WP_Error( 'lwfw_export_query', __( 'The export could not be completed. Please try again.', 'lineweb-withdrawal-for-woocommerce' ) );
		}
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Read the export high-water mark.
	 *
	 * @return int|WP_Error
	 */
	public static function export_last_id() {
		global $wpdb;

		$id = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', self::table_name() ) );
		if ( $wpdb->last_error ) {
			return new WP_Error( 'lwfw_export_query', __( 'The export could not be completed. Please try again.', 'lineweb-withdrawal-for-woocommerce' ) );
		}
		return (int) $id;
	}

	/**
	 * Compose only fixed SQL clauses with prepared values; invalid filters fail closed.
	 *
	 * @param array $input Merchant filters.
	 * @return string
	 */
	private static function filter_where( array $input ) {
		global $wpdb;

		$filters = LWFW_Filters::parse( $input );
		if ( is_wp_error( $filters ) ) {
			return '1 = 0';
		}
		$clauses = array( '1 = 1' );
		if ( '' !== $filters['search'] ) {
			$like      = '%' . $wpdb->esc_like( $filters['search'] ) . '%';
			$clauses[] = $wpdb->prepare( '(reference LIKE %s OR order_reference LIKE %s OR consumer_email LIKE %s)', $like, $like, $like );
		}
		if ( $filters['date_from'] ) {
			$clauses[] = $wpdb->prepare( 'submitted_at_local >= %s', $filters['date_from'] . ' 00:00:00' );
		}
		if ( $filters['date_to'] ) {
			$clauses[] = $wpdb->prepare( 'submitted_at_local <= %s', $filters['date_to'] . ' 23:59:59' );
		}
		if ( $filters['review_status'] ) {
			$clauses[] = $wpdb->prepare( 'review_status = %s', $filters['review_status'] );
		}
		if ( $filters['email_status'] ) {
			$clauses[] = $wpdb->prepare( 'acknowledgement_status = %s', $filters['email_status'] );
		}
		return implode( ' AND ', $clauses );
	}

	/**
	 * Mark a record as reviewed without changing the WooCommerce order.
	 *
	 * @param string $reference Receipt reference.
	 * @return bool
	 */
	public static function mark_reviewed( $reference ) {
		global $wpdb;

		return false !== $wpdb->update(
			self::table_name(),
			array(
				'review_status'   => 'reviewed',
				'reviewed_at_gmt' => current_time( 'mysql', true ),
			),
			array( 'reference' => $reference ),
			array( '%s', '%s' ),
			array( '%s' )
		);
	}

	/**
	 * Find records belonging to an email address for privacy export.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Export page.
	 * @param int    $limit Rows per page.
	 * @return array<int, array<string, mixed>>
	 */
	public static function find_by_email( $email, $page = 1, $limit = 50 ) {
		global $wpdb;

		$table_name = self::table_name();
		$offset     = max( 0, ( $page - 1 ) * $limit );
		$rows       = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE consumer_email = %s ORDER BY id ASC LIMIT %d OFFSET %d',
				$table_name,
				$email,
				$limit,
				$offset
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
}
