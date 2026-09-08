<?php
/**
 * Merchant record screens.
 *
 * @package LinewebWithdrawal
 */

defined( 'ABSPATH' ) || exit;

/**
 * Provides a read-focused WooCommerce administration screen.
 */
final class LWFW_Admin {

	/**
	 * Register administration hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_styles' ) );
		add_action( 'admin_post_lwfw_mark_reviewed', array( __CLASS__, 'mark_reviewed' ) );
		add_action( 'admin_post_lwfw_export_records', array( 'LWFW_Export', 'download' ) );
	}

	/**
	 * Load the administration stylesheet only on the withdrawal screens.
	 *
	 * @param string $hook_suffix Current administration screen hook.
	 * @return void
	 */
	public static function enqueue_styles( $hook_suffix ) {
		if ( 'woocommerce_page_lwfw-withdrawals' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'lwfw-admin',
			LWFW_URL . 'assets/css/admin.css',
			array(),
			LWFW_VERSION
		);
	}

	/**
	 * Add the records screen below WooCommerce.
	 *
	 * @return void
	 */
	public static function add_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Withdrawal statements', 'lineweb-withdrawal-for-woocommerce' ),
			__( 'Withdrawals', 'lineweb-withdrawal-for-woocommerce' ),
			'manage_woocommerce',
			'lwfw-withdrawals',
			array( __CLASS__, 'render_screen' )
		);
	}

	/**
	 * Render either the list or a single receipt.
	 *
	 * @return void
	 */
	public static function render_screen() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to view withdrawal statements.', 'lineweb-withdrawal-for-woocommerce' ) );
		}

		$reference = isset( $_GET['reference'] ) ? sanitize_text_field( wp_unslash( $_GET['reference'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Capability-protected read-only view.

		if ( $reference ) {
			self::render_detail( $reference );

			return;
		}

		self::render_list();
	}

	/**
	 * Mark a receipt as reviewed without changing its order.
	 *
	 * @return void
	 */
	public static function mark_reviewed() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to update withdrawal statements.', 'lineweb-withdrawal-for-woocommerce' ) );
		}

		$reference = isset( $_POST['reference'] ) ? sanitize_text_field( wp_unslash( $_POST['reference'] ) ) : '';
		$nonce     = isset( $_POST['lwfw_admin_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['lwfw_admin_nonce'] ) ) : '';

		if ( ! $reference || ! wp_verify_nonce( $nonce, 'lwfw_mark_reviewed_' . $reference ) ) {
			wp_die( esc_html__( 'The request could not be verified.', 'lineweb-withdrawal-for-woocommerce' ) );
		}

		LWFW_Database::mark_reviewed( $reference );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'      => 'lwfw-withdrawals',
					'reference' => $reference,
					'updated'   => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Render paginated records.
	 *
	 * @return void
	 */
	private static function render_list() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Capability-protected read-only search; CSV export separately verifies its POST nonce.
		$filters  = LWFW_Filters::parse( wp_unslash( $_GET ) );
		$page     = isset( $_GET['paged'] ) && is_scalar( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
		$per_page = 20;
		$total    = is_wp_error( $filters ) ? 0 : LWFW_Database::count( $filters );
		$pages    = max( 1, (int) ceil( $total / $per_page ) );
		$page     = min( $page, $pages );
		$records  = is_wp_error( $filters ) ? array() : LWFW_Database::get_page( $page, $per_page, $filters );
		?>
		<div class="wrap lwfw-admin">
			<header class="lwfw-admin__header">
				<div>
					<p class="lwfw-admin__eyebrow">WooCommerce</p>
					<h1><?php esc_html_e( 'Withdrawal statements', 'lineweb-withdrawal-for-woocommerce' ); ?></h1>
					<p class="lwfw-admin__intro"><?php esc_html_e( 'These are timestamped consumer statements. Review each one using your own legal and operational process; the plugin does not decide eligibility or change orders automatically.', 'lineweb-withdrawal-for-woocommerce' ); ?></p>
				</div>
			</header>
			<?php if ( is_wp_error( $filters ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $filters->get_error_message() ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=lwfw-withdrawals' ) ); ?>"><?php esc_html_e( 'Reset filters', 'lineweb-withdrawal-for-woocommerce' ); ?></a></p></div>
			<?php else : ?>
				<?php self::render_filters( $filters, $total ); ?>
			<?php endif; ?>
			<section class="lwfw-admin__panel" aria-labelledby="lwfw-statements-table-heading">
				<h2 id="lwfw-statements-table-heading" class="screen-reader-text"><?php esc_html_e( 'Withdrawal statements', 'lineweb-withdrawal-for-woocommerce' ); ?></h2>
				<div class="lwfw-admin__table-scroll">
			<table class="widefat lwfw-admin__table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Submitted', 'lineweb-withdrawal-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Receipt', 'lineweb-withdrawal-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Consumer', 'lineweb-withdrawal-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Order / contract', 'lineweb-withdrawal-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Email receipt', 'lineweb-withdrawal-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Review', 'lineweb-withdrawal-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! $records ) : ?>
							<tr><td class="lwfw-admin__empty" colspan="6"><?php esc_html_e( 'No withdrawal statements match this view.', 'lineweb-withdrawal-for-woocommerce' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $records as $record ) : ?>
							<?php
							$url = add_query_arg(
								array(
									'page'      => 'lwfw-withdrawals',
									'reference' => $record['reference'],
								),
								admin_url( 'admin.php' )
							);
							?>
							<tr>
								<td class="lwfw-admin__date"><?php echo esc_html( $record['submitted_at_local'] ); ?></td>
								<td><a class="lwfw-admin__reference" href="<?php echo esc_url( $url ); ?>"><code><?php echo esc_html( self::short_reference( $record['reference'] ) ); ?></code></a></td>
								<td><?php echo esc_html( $record['consumer_name'] ); ?></td>
								<td><?php echo esc_html( $record['order_reference'] ); ?></td>
								<td><span class="lwfw-admin-status lwfw-admin-status--<?php echo esc_attr( sanitize_html_class( $record['acknowledgement_status'] ) ); ?>"><?php echo esc_html( self::acknowledgement_label( $record['acknowledgement_status'] ) ); ?></span></td>
								<td><span class="lwfw-admin-status lwfw-admin-status--<?php echo esc_attr( sanitize_html_class( $record['review_status'] ) ); ?>"><?php echo esc_html( self::review_label( $record['review_status'] ) ); ?></span></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
				</div>
			<?php if ( $pages > 1 ) : ?>
				<div class="tablenav lwfw-admin__pagination"><div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%', add_query_arg( $filters, admin_url( 'admin.php?page=lwfw-withdrawals' ) ) ),
								'current' => $page,
								'total'   => $pages,
							)
						)
					);
					?>
				</div></div>
			<?php endif; ?>
			</section>
		</div>
		<?php
	}

	/**
	 * Render the shared filter toolbar and a separate nonce-protected export form.
	 *
	 * @param array $filters Validated filters.
	 * @param int   $total   Matching record count.
	 * @return void
	 */
	private static function render_filters( array $filters, $total ) {
		$statuses = array(
			'review_status' => array(
				''         => __( 'All review statuses', 'lineweb-withdrawal-for-woocommerce' ),
				'received' => __( 'Awaiting review', 'lineweb-withdrawal-for-woocommerce' ),
				'reviewed' => __( 'Reviewed', 'lineweb-withdrawal-for-woocommerce' ),
			),
			'email_status'  => array(
				''        => __( 'All email statuses', 'lineweb-withdrawal-for-woocommerce' ),
				'pending' => __( 'Pending', 'lineweb-withdrawal-for-woocommerce' ),
				'sending' => __( 'Sending', 'lineweb-withdrawal-for-woocommerce' ),
				'sent'    => __( 'Accepted by mailer', 'lineweb-withdrawal-for-woocommerce' ),
				'failed'  => __( 'Failed', 'lineweb-withdrawal-for-woocommerce' ),
			),
		);
		?>
		<section class="lwfw-admin__filters" aria-label="<?php esc_attr_e( 'Filter withdrawal statements', 'lineweb-withdrawal-for-woocommerce' ); ?>">
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="lwfw-admin__filter-form">
				<input type="hidden" name="page" value="lwfw-withdrawals">
				<div class="lwfw-admin__filter-search">
					<label for="lwfw-search"><?php esc_html_e( 'Find a statement', 'lineweb-withdrawal-for-woocommerce' ); ?></label>
					<input type="search" id="lwfw-search" name="search" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="<?php esc_attr_e( 'Order, email or receipt reference', 'lineweb-withdrawal-for-woocommerce' ); ?>" maxlength="200">
				</div>
				<?php
				foreach ( array(
					'date_from' => __( 'From date', 'lineweb-withdrawal-for-woocommerce' ),
					'date_to'   => __( 'To date', 'lineweb-withdrawal-for-woocommerce' ),
				) as $key => $label ) :
					?>
					<div>
						<label for="lwfw-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
						<input type="date" id="lwfw-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $filters[ $key ] ); ?>" aria-describedby="lwfw-date-help">
					</div>
				<?php endforeach; ?>
				<?php foreach ( $statuses as $key => $options ) : ?>
					<div>
						<label for="lwfw-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( 'review_status' === $key ? __( 'Review status', 'lineweb-withdrawal-for-woocommerce' ) : __( 'Email status', 'lineweb-withdrawal-for-woocommerce' ) ); ?></label>
						<select id="lwfw-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>">
							<?php foreach ( $options as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters[ $key ], $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				<?php endforeach; ?>
				<div class="lwfw-admin__filter-actions">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Apply filters', 'lineweb-withdrawal-for-woocommerce' ); ?></button>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=lwfw-withdrawals' ) ); ?>" class="button"><?php esc_html_e( 'Reset', 'lineweb-withdrawal-for-woocommerce' ); ?></a>
				</div>
			</form>
			<p class="description" id="lwfw-date-help"><?php esc_html_e( 'Dates include the entire day and use the local date recorded on each receipt.', 'lineweb-withdrawal-for-woocommerce' ); ?></p>
		</section>
		<div class="lwfw-admin__results">
			<p>
				<?php
				/* translators: %s: Number of matching withdrawal statements. */
				printf( esc_html( _n( '%s statement', '%s statements', $total, 'lineweb-withdrawal-for-woocommerce' ) ), esc_html( number_format_i18n( $total ) ) );
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="lwfw_export_records">
				<?php wp_nonce_field( 'lwfw_export_records', 'lwfw_export_nonce', false ); ?>
				<?php foreach ( $filters as $key => $value ) : ?>
					<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
				<?php endforeach; ?>
				<button type="submit" class="button" aria-describedby="lwfw-export-help" <?php disabled( $total > LWFW_Export::MAX_ROWS ); ?>><?php esc_html_e( 'Export matching CSV', 'lineweb-withdrawal-for-woocommerce' ); ?></button>
			</form>
		</div>
		<p class="lwfw-admin__export-help" id="lwfw-export-help"><?php esc_html_e( 'Exports all matching pages, up to 10,000 statements. Contains personal data: store and share it securely. Mailer acceptance does not confirm inbox delivery.', 'lineweb-withdrawal-for-woocommerce' ); ?></p>
		<?php
	}

	/**
	 * Render one record in full.
	 *
	 * @param string $reference Receipt reference.
	 * @return void
	 */
	private static function render_detail( $reference ) {
		$record = LWFW_Database::get_by_reference( $reference );
		$back   = add_query_arg( 'page', 'lwfw-withdrawals', admin_url( 'admin.php' ) );
		?>
		<div class="wrap lwfw-admin">
			<a class="lwfw-admin__back" href="<?php echo esc_url( $back ); ?>">&larr; <?php esc_html_e( 'All withdrawal statements', 'lineweb-withdrawal-for-woocommerce' ); ?></a>
			<?php if ( ! $record ) : ?>
				<header class="lwfw-admin__header"><div><h1><?php esc_html_e( 'Withdrawal statement not found', 'lineweb-withdrawal-for-woocommerce' ); ?></h1></div></header>
			<?php else : ?>
				<header class="lwfw-admin__header">
					<div>
						<p class="lwfw-admin__eyebrow">WooCommerce</p>
						<h1><?php esc_html_e( 'Withdrawal statement', 'lineweb-withdrawal-for-woocommerce' ); ?></h1>
					</div>
					<span class="lwfw-admin-status lwfw-admin-status--<?php echo esc_attr( sanitize_html_class( $record['review_status'] ) ); ?>"><?php echo esc_html( self::review_label( $record['review_status'] ) ); ?></span>
				</header>
				<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Displays a non-sensitive success notice. ?>
					<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'The statement was marked as reviewed. No order or refund was changed.', 'lineweb-withdrawal-for-woocommerce' ); ?></p></div>
				<?php endif; ?>
				<section class="lwfw-admin__detail-card">
				<table class="form-table lwfw-admin__details" role="presentation">
					<tbody>
						<?php self::detail_row( __( 'Receipt reference', 'lineweb-withdrawal-for-woocommerce' ), $record['reference'] ); ?>
						<?php self::detail_row( __( 'Name', 'lineweb-withdrawal-for-woocommerce' ), $record['consumer_name'] ); ?>
						<?php self::detail_row( __( 'Email', 'lineweb-withdrawal-for-woocommerce' ), $record['consumer_email'] ); ?>
						<?php self::detail_row( __( 'Order or contract reference', 'lineweb-withdrawal-for-woocommerce' ), $record['order_reference'] ); ?>
						<?php self::detail_row( __( 'Statement', 'lineweb-withdrawal-for-woocommerce' ), $record['statement'] ); ?>
						<?php self::detail_row( __( 'Submitted', 'lineweb-withdrawal-for-woocommerce' ), $record['submitted_at_local'] . ' (' . $record['timezone'] . ')' ); ?>
						<?php self::detail_row( __( 'Email acknowledgement', 'lineweb-withdrawal-for-woocommerce' ), self::acknowledgement_label( $record['acknowledgement_status'] ) . ' (' . absint( $record['acknowledgement_attempts'] ) . ')' ); ?>
						<?php self::detail_row( __( 'Review status', 'lineweb-withdrawal-for-woocommerce' ), self::review_label( $record['review_status'] ) ); ?>
					</tbody>
				</table>
				</section>
				<div class="lwfw-admin__actions">
					<?php self::render_order_link( $record ); ?>
				<?php if ( 'reviewed' !== $record['review_status'] ) : ?>
					<form class="lwfw-admin__review-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
						<input type="hidden" name="action" value="lwfw_mark_reviewed">
						<input type="hidden" name="reference" value="<?php echo esc_attr( $record['reference'] ); ?>">
						<?php wp_nonce_field( 'lwfw_mark_reviewed_' . $record['reference'], 'lwfw_admin_nonce' ); ?>
						<?php submit_button( __( 'Mark as reviewed', 'lineweb-withdrawal-for-woocommerce' ), 'secondary' ); ?>
					</form>
				<?php endif; ?>
				</div>
				<p class="lwfw-admin__guidance"><?php esc_html_e( 'Marking a record as reviewed is an internal workflow aid, not an approval, rejection, cancellation, or refund.', 'lineweb-withdrawal-for-woocommerce' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render a safely escaped detail table row.
	 *
	 * @param string $label Row label.
	 * @param string $value Row value.
	 * @return void
	 */
	private static function detail_row( $label, $value ) {
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $label ); ?></th>
			<td><?php echo nl2br( esc_html( $value ) ); ?></td>
		</tr>
		<?php
	}

	/**
	 * Link the safely associated order when it still exists.
	 *
	 * @param array<string, mixed> $record Receipt record.
	 * @return void
	 */
	private static function render_order_link( array $record ) {
		if ( empty( $record['order_id'] ) ) {
			return;
		}

		$order = wc_get_order( absint( $record['order_id'] ) );

		if ( ! $order instanceof WC_Order ) {
			return;
		}
		?>
		<p><a class="button button-primary" href="<?php echo esc_url( $order->get_edit_order_url() ); ?>"><?php esc_html_e( 'View matched WooCommerce order', 'lineweb-withdrawal-for-woocommerce' ); ?></a></p>
		<?php
	}

	/**
	 * Human-readable delivery state.
	 *
	 * @param string $status Stored status.
	 * @return string
	 */
	private static function acknowledgement_label( $status ) {
		$labels = array(
			'pending' => __( 'Pending', 'lineweb-withdrawal-for-woocommerce' ),
			'sending' => __( 'Sending', 'lineweb-withdrawal-for-woocommerce' ),
			'sent'    => __( 'Accepted by mailer', 'lineweb-withdrawal-for-woocommerce' ),
			'failed'  => __( 'Failed', 'lineweb-withdrawal-for-woocommerce' ),
		);

		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * Human-readable review state.
	 *
	 * @param string $status Stored status.
	 * @return string
	 */
	private static function review_label( $status ) {
		return 'reviewed' === $status
			? __( 'Reviewed', 'lineweb-withdrawal-for-woocommerce' )
			: __( 'Awaiting review', 'lineweb-withdrawal-for-woocommerce' );
	}

	/**
	 * Shorten a UUID only in the list screen.
	 *
	 * @param string $reference Full receipt reference.
	 * @return string
	 */
	private static function short_reference( $reference ) {
		return substr( $reference, 0, 8 ) . '...';
	}
}
