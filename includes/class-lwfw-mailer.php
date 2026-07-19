<?php
/**
 * Withdrawal acknowledgement email delivery.
 *
 * @package LinewebWithdrawal
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends the durable acknowledgement and merchant notification.
 */
final class LWFW_Mailer {

	/**
	 * Maximum customer acknowledgement attempts.
	 */
	const MAX_ATTEMPTS = 3;

	/**
	 * Send the customer acknowledgement unless it has already been sent.
	 *
	 * @param array<string, mixed> $record Confirmed withdrawal record.
	 * @return bool
	 */
	public static function send_acknowledgement( array $record ) {
		if ( 'sent' === $record['acknowledgement_status'] ) {
			return true;
		}

		if ( ! LWFW_Database::claim_acknowledgement( $record['reference'], self::MAX_ATTEMPTS ) ) {
			return true;
		}

		self::schedule_retry( $record['reference'], (int) $record['acknowledgement_attempts'] + 1 );

		$subject = sprintf(
			/* translators: %s: withdrawal receipt reference. */
			__( 'Withdrawal statement received - %s', 'lineweb-withdrawal-for-woocommerce' ),
			$record['reference']
		);
		$message = self::customer_message( $record );
		$sent    = wp_mail(
			sanitize_email( $record['consumer_email'] ),
			wp_specialchars_decode( $subject ),
			$message,
			array( 'Content-Type: text/plain; charset=UTF-8' )
		);

		LWFW_Database::mark_acknowledgement( $record['reference'], $sent );

		if ( $sent ) {
			wp_clear_scheduled_hook( 'lwfw_retry_acknowledgement', array( $record['reference'] ) );
		}

		return $sent;
	}

	/**
	 * Send a concise notification to the store administrator.
	 *
	 * @param array<string, mixed> $record Confirmed withdrawal record.
	 * @return bool
	 */
	public static function notify_merchant( array $record ) {
		$email = sanitize_email( get_option( 'admin_email' ) );

		if ( ! $email ) {
			return false;
		}

		$subject = sprintf(
			/* translators: %s: withdrawal receipt reference. */
			__( 'New withdrawal statement - %s', 'lineweb-withdrawal-for-woocommerce' ),
			$record['reference']
		);
		$url     = add_query_arg(
			array(
				'page'      => 'lwfw-withdrawals',
				'reference' => $record['reference'],
			),
			admin_url( 'admin.php' )
		);
		$message = sprintf(
			/* translators: 1: consumer name, 2: order reference, 3: submission date/time, 4: administration URL. */
			__( "A consumer submitted an electronic withdrawal statement.\n\nName: %1\$s\nOrder or contract reference: %2\$s\nSubmitted: %3\$s\n\nReview the record: %4\$s", 'lineweb-withdrawal-for-woocommerce' ),
			$record['consumer_name'],
			$record['order_reference'],
			self::format_timestamp( $record ),
			$url
		);

		return wp_mail(
			$email,
			wp_specialchars_decode( $subject ),
			$message,
			array( 'Content-Type: text/plain; charset=UTF-8' )
		);
	}

	/**
	 * Retry a failed acknowledgement from WP-Cron.
	 *
	 * @param string $reference Receipt reference.
	 * @return void
	 */
	public static function retry_acknowledgement( $reference ) {
		$record = LWFW_Database::get_by_reference( sanitize_text_field( $reference ) );

		if ( ! $record || 'sent' === $record['acknowledgement_status'] ) {
			return;
		}

		if ( (int) $record['acknowledgement_attempts'] >= self::MAX_ATTEMPTS ) {
			return;
		}

		self::send_acknowledgement( $record );
	}

	/**
	 * Build the durable customer acknowledgement.
	 *
	 * @param array<string, mixed> $record Confirmed withdrawal record.
	 * @return string
	 */
	private static function customer_message( array $record ) {
		return sprintf(
			/* translators: 1: name, 2: order reference, 3: statement, 4: date/time, 5: timezone, 6: receipt reference, 7: site name. */
			__( "We acknowledge receipt of your electronic withdrawal statement.\n\nName: %1\$s\nOrder or contract reference: %2\$s\nStatement: %3\$s\nSubmitted: %4\$s\nTimezone: %5\$s\nReceipt reference: %6\$s\n\nPlease keep this message for your records. Submission records the statement; the merchant will separately assess its legal and operational handling.\n\n%7\$s", 'lineweb-withdrawal-for-woocommerce' ),
			$record['consumer_name'],
			$record['order_reference'],
			$record['statement'],
			$record['submitted_at_local'],
			$record['timezone'],
			$record['reference'],
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
		);
	}

	/**
	 * Format the local timestamp with its recorded timezone.
	 *
	 * @param array<string, mixed> $record Confirmed withdrawal record.
	 * @return string
	 */
	private static function format_timestamp( array $record ) {
		return $record['submitted_at_local'] . ' (' . $record['timezone'] . ')';
	}

	/**
	 * Schedule another attempt with a bounded delay.
	 *
	 * @param string $reference Receipt reference.
	 * @param int    $attempt   Attempt that just failed.
	 * @return void
	 */
	private static function schedule_retry( $reference, $attempt ) {
		if ( $attempt > self::MAX_ATTEMPTS ) {
			return;
		}

		$args = array( $reference );

		if ( wp_next_scheduled( 'lwfw_retry_acknowledgement', $args ) ) {
			return;
		}

		wp_schedule_single_event(
			time() + ( MINUTE_IN_SECONDS * 10 * max( 1, $attempt ) ),
			'lwfw_retry_acknowledgement',
			$args
		);
	}
}
