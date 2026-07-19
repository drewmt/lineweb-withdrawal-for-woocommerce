<?php
/**
 * Public withdrawal workflow.
 *
 * @package LinewebWithdrawal
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders and processes the public two-step statement flow.
 */
final class LWFW_Frontend {

	/**
	 * Validation messages for the current request.
	 *
	 * @var array<int, string>
	 */
	private static $errors = array();

	/**
	 * Sanitised values to repopulate after validation.
	 *
	 * @var array<string, string>
	 */
	private static $values = array();

	/**
	 * Register public hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'init', array( __CLASS__, 'handle_request' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_styles' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render_persistent_action' ) );
		add_shortcode( 'lineweb_withdrawal_form', array( __CLASS__, 'render_shortcode' ) );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( __CLASS__, 'add_order_action' ), 20, 2 );
		add_action( 'woocommerce_email_after_order_table', array( __CLASS__, 'render_email_link' ), 30, 4 );
	}

	/**
	 * Process either public form step before template output begins.
	 *
	 * @return void
	 */
	public static function handle_request() {
		if ( 'POST' !== strtoupper( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) ) {
			return;
		}

		$action = isset( $_POST['lwfw_action'] ) ? sanitize_key( wp_unslash( $_POST['lwfw_action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Routes to a handler that performs action-specific verification.

		if ( 'prepare' === $action ) {
			self::prepare_statement();
		} elseif ( 'confirm' === $action ) {
			self::confirm_statement();
		}
	}

	/**
	 * Enqueue the small public stylesheet.
	 *
	 * @return void
	 */
	public static function enqueue_styles() {
		wp_enqueue_style(
			'lwfw-public',
			LWFW_URL . 'assets/css/public.css',
			array(),
			LWFW_VERSION
		);
	}

	/**
	 * Render the dedicated shortcode.
	 *
	 * @return string
	 */
	public static function render_shortcode() {
		$reference = isset( $_GET['lwfw_receipt'] ) ? sanitize_text_field( wp_unslash( $_GET['lwfw_receipt'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only signed receipt lookup.
		$signature = isset( $_GET['lwfw_signature'] ) ? sanitize_text_field( wp_unslash( $_GET['lwfw_signature'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only signed receipt lookup.

		if ( $reference && $signature ) {
			return self::render_receipt( $reference, $signature );
		}

		$token = isset( $_GET['lwfw_token'] ) ? sanitize_text_field( wp_unslash( $_GET['lwfw_token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only short-lived draft lookup.

		if ( $token ) {
			return self::render_confirmation( $token );
		}

		return self::render_form();
	}

	/**
	 * Render a prominent action available throughout the storefront.
	 *
	 * @return void
	 */
	public static function render_persistent_action() {
		if ( is_admin() || is_feed() || wp_doing_ajax() ) {
			return;
		}

		$page_id = absint( get_option( 'lwfw_withdrawal_page_id' ) );

		if ( $page_id && is_page( $page_id ) ) {
			return;
		}

		printf(
			'<a class="lwfw-persistent-action" href="%1$s">%2$s</a>',
			esc_url( self::page_url() ),
			esc_html__( 'Withdraw from contract here', 'lineweb-withdrawal-for-woocommerce' )
		);
	}

	/**
	 * Add a signed shortcut next to eligible account orders without making a legal decision.
	 *
	 * @param array<string, array<string, string>> $actions Existing actions.
	 * @param WC_Order                             $order   Order object.
	 * @return array<string, array<string, string>>
	 */
	public static function add_order_action( $actions, $order ) {
		if ( ! $order instanceof WC_Order ) {
			return $actions;
		}

		$actions['lwfw-withdraw'] = array(
			'url'  => self::order_url( $order ),
			'name' => __( 'Withdraw from contract', 'lineweb-withdrawal-for-woocommerce' ),
		);

		return $actions;
	}

	/**
	 * Add the public shortcut to customer order emails.
	 *
	 * @param WC_Order $order         Order object.
	 * @param bool     $sent_to_admin Whether this is an administrator email.
	 * @param bool     $plain_text    Whether the email is plain text.
	 * @param object   $email         WooCommerce email object.
	 * @return void
	 */
	public static function render_email_link( $order, $sent_to_admin, $plain_text, $email ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( $sent_to_admin || ! $order instanceof WC_Order ) {
			return;
		}

		$url  = self::order_url( $order );
		$text = __( 'Withdraw from contract here', 'lineweb-withdrawal-for-woocommerce' );

		if ( $plain_text ) {
			echo "\n" . esc_html( $text ) . ': ' . esc_url( $url ) . "\n";

			return;
		}

		printf(
			'<p class="lwfw-email-action"><a href="%1$s">%2$s</a></p>',
			esc_url( $url ),
			esc_html( $text )
		);
	}

	/**
	 * Validate and create a short-lived confirmation draft.
	 *
	 * @return void
	 */
	private static function prepare_statement() {
		$nonce = isset( $_POST['lwfw_prepare_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['lwfw_prepare_nonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, 'lwfw_prepare_statement' ) ) {
			self::$errors[] = __( 'The form expired. Please refresh the page and try again.', 'lineweb-withdrawal-for-woocommerce' );

			return;
		}

		$honeypot  = isset( $_POST['lwfw_company'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['lwfw_company'] ) ) ) : '';
		$name      = isset( $_POST['lwfw_name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['lwfw_name'] ) ) ) : '';
		$order_ref = isset( $_POST['lwfw_order_reference'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['lwfw_order_reference'] ) ) ) : '';
		$email     = isset( $_POST['lwfw_email'] ) ? sanitize_email( wp_unslash( $_POST['lwfw_email'] ) ) : '';

		self::$values = array(
			'name'            => $name,
			'order_reference' => $order_ref,
			'email'           => $email,
		);

		if ( $honeypot ) {
			self::$errors[] = __( 'The statement could not be prepared. Please try again.', 'lineweb-withdrawal-for-woocommerce' );

			return;
		}

		if ( '' === $name || self::text_length( $name ) > 200 ) {
			self::$errors[] = __( 'Enter your full name.', 'lineweb-withdrawal-for-woocommerce' );
		}

		if ( '' === $order_ref || self::text_length( $order_ref ) > 100 ) {
			self::$errors[] = __( 'Enter the order or contract reference.', 'lineweb-withdrawal-for-woocommerce' );
		}

		if ( ! is_email( $email ) || self::text_length( $email ) > 254 ) {
			self::$errors[] = __( 'Enter a valid email address for the acknowledgement.', 'lineweb-withdrawal-for-woocommerce' );
		}

		if ( self::$errors ) {
			return;
		}

		if ( ! self::consume_rate_limit( $email, $order_ref ) ) {
			self::$errors[] = __( 'Too many attempts were made for this email address. Please wait a few minutes and try again.', 'lineweb-withdrawal-for-woocommerce' );

			return;
		}

		$order     = LWFW_Order_Matcher::match( $order_ref, $email );
		$token     = wp_generate_password( 48, false, false );
		$statement = sprintf(
			/* translators: %s: consumer-supplied order or contract reference. */
			__( 'I hereby give notice that I withdraw from the contract identified by %s.', 'lineweb-withdrawal-for-woocommerce' ),
			$order_ref
		);
		$pending = array(
			'reference'       => wp_generate_uuid4(),
			'consumer_name'   => $name,
			'consumer_email'  => $email,
			'order_reference' => $order_ref,
			'order_id'        => $order instanceof WC_Order ? $order->get_id() : 0,
			'statement'       => $statement,
		);

		set_transient( 'lwfw_pending_' . $token, $pending, 20 * MINUTE_IN_SECONDS );

		wp_safe_redirect(
			add_query_arg(
				array( 'lwfw_token' => $token ),
				self::page_url()
			)
		);
		exit;
	}

	/**
	 * Persist a confirmed statement and send its acknowledgement.
	 *
	 * @return void
	 */
	private static function confirm_statement() {
		$token = isset( $_POST['lwfw_token'] ) ? sanitize_text_field( wp_unslash( $_POST['lwfw_token'] ) ) : '';
		$nonce = isset( $_POST['lwfw_confirm_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['lwfw_confirm_nonce'] ) ) : '';

		if ( ! $token || ! wp_verify_nonce( $nonce, 'lwfw_confirm_' . $token ) ) {
			self::$errors[] = __( 'The confirmation expired. Please start again.', 'lineweb-withdrawal-for-woocommerce' );

			return;
		}

		$pending = get_transient( 'lwfw_pending_' . $token );

		if ( ! is_array( $pending ) ) {
			self::$errors[] = __( 'The confirmation expired. Please start again.', 'lineweb-withdrawal-for-woocommerce' );

			return;
		}

		if ( isset( $pending['confirmed_reference'] ) ) {
			$record = LWFW_Database::get_by_reference( $pending['confirmed_reference'] );

			if ( $record ) {
				self::redirect_to_receipt( $record );
			}

			self::$errors[] = __( 'The confirmed receipt could not be found. Please contact the store.', 'lineweb-withdrawal-for-woocommerce' );

			return;
		}

		$now_gmt   = current_time( 'mysql', true );
		$now_local = current_time( 'mysql' );
		$timezone  = wp_timezone_string();
		$record    = LWFW_Database::insert(
			array(
				'reference'          => sanitize_text_field( $pending['reference'] ),
				'order_id'           => absint( $pending['order_id'] ),
				'order_reference'    => sanitize_text_field( $pending['order_reference'] ),
				'consumer_name'      => sanitize_text_field( $pending['consumer_name'] ),
				'consumer_email'     => sanitize_email( $pending['consumer_email'] ),
				'statement'          => sanitize_textarea_field( $pending['statement'] ),
				'submitted_at_gmt'   => $now_gmt,
				'submitted_at_local' => $now_local,
				'timezone'           => $timezone,
			)
		);

		if ( is_wp_error( $record ) || ! is_array( $record ) ) {
			self::$errors[] = is_wp_error( $record ) ? $record->get_error_message() : __( 'The statement could not be recorded. Please contact the store.', 'lineweb-withdrawal-for-woocommerce' );

			return;
		}

		$is_new = ! empty( $record['_created'] );
		unset( $record['_created'] );

		if ( $is_new ) {
			self::add_order_note( $record );
			LWFW_Mailer::notify_merchant( $record );
		}

		LWFW_Mailer::send_acknowledgement( $record );

		set_transient(
			'lwfw_pending_' . $token,
			array( 'confirmed_reference' => $record['reference'] ),
			10 * MINUTE_IN_SECONDS
		);

		self::redirect_to_receipt( $record );
	}

	/**
	 * Render the initial public form.
	 *
	 * @return string
	 */
	private static function render_form() {
		$values = self::$values ? self::$values : self::prefill_values();

		ob_start();
		?>
		<section class="lwfw-card" aria-labelledby="lwfw-heading">
			<header class="lwfw-card__header">
				<span class="lwfw-card__mark" aria-hidden="true"></span>
				<h2 id="lwfw-heading"><?php esc_html_e( 'Electronic withdrawal statement', 'lineweb-withdrawal-for-woocommerce' ); ?></h2>
				<p class="lwfw-card__intro"><?php esc_html_e( 'Use this form to notify the store that you withdraw from an identified contract. You do not need an account or a reason.', 'lineweb-withdrawal-for-woocommerce' ); ?></p>
			</header>
			<?php self::render_errors(); ?>
			<form method="post" class="lwfw-form">
				<?php wp_nonce_field( 'lwfw_prepare_statement', 'lwfw_prepare_nonce' ); ?>
				<input type="hidden" name="lwfw_action" value="prepare">
				<div class="lwfw-honeypot" aria-hidden="true">
					<label for="lwfw_company"><?php esc_html_e( 'Company website', 'lineweb-withdrawal-for-woocommerce' ); ?></label>
					<input id="lwfw_company" name="lwfw_company" type="text" tabindex="-1" autocomplete="off">
				</div>
				<p class="lwfw-form__field">
					<label for="lwfw_name"><?php esc_html_e( 'Full name', 'lineweb-withdrawal-for-woocommerce' ); ?></label>
					<input id="lwfw_name" name="lwfw_name" type="text" value="<?php echo esc_attr( $values['name'] ); ?>" maxlength="200" autocomplete="name" required>
				</p>
				<p class="lwfw-form__field">
					<label for="lwfw_order_reference"><?php esc_html_e( 'Order or contract reference', 'lineweb-withdrawal-for-woocommerce' ); ?></label>
					<input id="lwfw_order_reference" name="lwfw_order_reference" type="text" value="<?php echo esc_attr( $values['order_reference'] ); ?>" maxlength="100" required>
				</p>
				<p class="lwfw-form__field">
					<label for="lwfw_email"><?php esc_html_e( 'Email for the acknowledgement', 'lineweb-withdrawal-for-woocommerce' ); ?></label>
					<input id="lwfw_email" name="lwfw_email" type="email" value="<?php echo esc_attr( $values['email'] ); ?>" maxlength="254" autocomplete="email" required>
				</p>
				<p class="lwfw-privacy-note"><?php esc_html_e( 'The store uses these details to record, acknowledge, and handle your statement. Submission does not automatically determine legal eligibility or issue a refund.', 'lineweb-withdrawal-for-woocommerce' ); ?></p>
				<div class="lwfw-form__actions">
					<button type="submit" class="lwfw-button"><?php esc_html_e( 'Continue', 'lineweb-withdrawal-for-woocommerce' ); ?></button>
				</div>
			</form>
		</section>
		<?php

		return (string) ob_get_clean();
	}

	/**
	 * Render the mandatory separate confirmation step.
	 *
	 * @param string $token Pending statement token.
	 * @return string
	 */
	private static function render_confirmation( $token ) {
		$pending = get_transient( 'lwfw_pending_' . $token );

		if ( ! is_array( $pending ) || isset( $pending['confirmed_reference'] ) ) {
			self::$errors[] = __( 'The confirmation expired or was already completed. Please start again.', 'lineweb-withdrawal-for-woocommerce' );

			return self::render_form();
		}

		ob_start();
		?>
		<section class="lwfw-card" aria-labelledby="lwfw-confirm-heading">
			<header class="lwfw-card__header">
				<span class="lwfw-card__mark" aria-hidden="true"></span>
				<h2 id="lwfw-confirm-heading"><?php esc_html_e( 'Review your withdrawal statement', 'lineweb-withdrawal-for-woocommerce' ); ?></h2>
				<p class="lwfw-card__intro"><?php esc_html_e( 'Check the details below. Nothing is submitted until you use the separate confirmation button.', 'lineweb-withdrawal-for-woocommerce' ); ?></p>
			</header>
			<?php self::render_errors(); ?>
			<dl class="lwfw-summary">
				<dt><?php esc_html_e( 'Name', 'lineweb-withdrawal-for-woocommerce' ); ?></dt>
				<dd><?php echo esc_html( $pending['consumer_name'] ); ?></dd>
				<dt><?php esc_html_e( 'Order or contract reference', 'lineweb-withdrawal-for-woocommerce' ); ?></dt>
				<dd><?php echo esc_html( $pending['order_reference'] ); ?></dd>
				<dt><?php esc_html_e( 'Acknowledgement email', 'lineweb-withdrawal-for-woocommerce' ); ?></dt>
				<dd><?php echo esc_html( $pending['consumer_email'] ); ?></dd>
				<dt><?php esc_html_e( 'Statement', 'lineweb-withdrawal-for-woocommerce' ); ?></dt>
				<dd><?php echo esc_html( $pending['statement'] ); ?></dd>
			</dl>
			<form method="post" class="lwfw-confirm-form">
				<?php wp_nonce_field( 'lwfw_confirm_' . $token, 'lwfw_confirm_nonce' ); ?>
				<input type="hidden" name="lwfw_action" value="confirm">
				<input type="hidden" name="lwfw_token" value="<?php echo esc_attr( $token ); ?>">
				<button type="submit" class="lwfw-button"><?php esc_html_e( 'Confirm withdrawal', 'lineweb-withdrawal-for-woocommerce' ); ?></button>
				<a class="lwfw-secondary-link" href="<?php echo esc_url( self::page_url() ); ?>"><?php esc_html_e( 'Go back', 'lineweb-withdrawal-for-woocommerce' ); ?></a>
			</form>
		</section>
		<?php

		return (string) ob_get_clean();
	}

	/**
	 * Render a signed receipt without requiring a user account.
	 *
	 * @param string $reference Receipt reference.
	 * @param string $signature Receipt signature.
	 * @return string
	 */
	private static function render_receipt( $reference, $signature ) {
		$record = LWFW_Database::get_by_reference( $reference );

		if ( ! $record || ! hash_equals( self::receipt_signature( $record ), $signature ) ) {
			return '<div class="lwfw-notice lwfw-notice--error">' . esc_html__( 'This receipt link is invalid.', 'lineweb-withdrawal-for-woocommerce' ) . '</div>';
		}

		ob_start();
		?>
		<section class="lwfw-card lwfw-receipt" aria-labelledby="lwfw-receipt-heading">
			<p class="lwfw-status"><?php esc_html_e( 'Withdrawal statement received', 'lineweb-withdrawal-for-woocommerce' ); ?></p>
			<header class="lwfw-card__header">
				<span class="lwfw-card__mark" aria-hidden="true"></span>
				<h2 id="lwfw-receipt-heading"><?php esc_html_e( 'Your receipt', 'lineweb-withdrawal-for-woocommerce' ); ?></h2>
				<p class="lwfw-card__intro"><?php esc_html_e( 'Keep this receipt reference and the acknowledgement email for your records.', 'lineweb-withdrawal-for-woocommerce' ); ?></p>
			</header>
			<dl class="lwfw-summary">
				<dt><?php esc_html_e( 'Receipt reference', 'lineweb-withdrawal-for-woocommerce' ); ?></dt>
				<dd><code><?php echo esc_html( $record['reference'] ); ?></code></dd>
				<dt><?php esc_html_e( 'Name', 'lineweb-withdrawal-for-woocommerce' ); ?></dt>
				<dd><?php echo esc_html( $record['consumer_name'] ); ?></dd>
				<dt><?php esc_html_e( 'Order or contract reference', 'lineweb-withdrawal-for-woocommerce' ); ?></dt>
				<dd><?php echo esc_html( $record['order_reference'] ); ?></dd>
				<dt><?php esc_html_e( 'Statement', 'lineweb-withdrawal-for-woocommerce' ); ?></dt>
				<dd><?php echo esc_html( $record['statement'] ); ?></dd>
				<dt><?php esc_html_e( 'Submitted', 'lineweb-withdrawal-for-woocommerce' ); ?></dt>
				<dd><?php echo esc_html( $record['submitted_at_local'] . ' (' . $record['timezone'] . ')' ); ?></dd>
			</dl>
			<p class="lwfw-privacy-note"><?php esc_html_e( 'The merchant will separately assess and handle the statement. This receipt does not itself confirm refund eligibility or cancellation.', 'lineweb-withdrawal-for-woocommerce' ); ?></p>
		</section>
		<?php

		return (string) ob_get_clean();
	}

	/**
	 * Display validation errors accessibly.
	 *
	 * @return void
	 */
	private static function render_errors() {
		if ( ! self::$errors ) {
			return;
		}

		echo '<div class="lwfw-notice lwfw-notice--error" role="alert"><ul>';

		foreach ( self::$errors as $error ) {
			echo '<li>' . esc_html( $error ) . '</li>';
		}

		echo '</ul></div>';
	}

	/**
	 * Prefill details only from a valid WooCommerce order key.
	 *
	 * @return array<string, string>
	 */
	private static function prefill_values() {
		$values   = array(
			'name'            => '',
			'order_reference' => '',
			'email'           => '',
		);
		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only order-key prefill.
		$key      = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only order-key prefill.
		$order    = LWFW_Order_Matcher::from_order_key( $order_id, $key );

		if ( ! $order instanceof WC_Order ) {
			return $values;
		}

		$values['name']            = trim( $order->get_formatted_billing_full_name() );
		$values['order_reference'] = (string) $order->get_order_number();
		$values['email']           = (string) $order->get_billing_email();

		return $values;
	}

	/**
	 * Add an internal note once when an order was safely matched.
	 *
	 * @param array<string, mixed> $record Confirmed record.
	 * @return void
	 */
	private static function add_order_note( array $record ) {
		if ( empty( $record['order_id'] ) || ! LWFW_Database::claim_order_note( $record['reference'] ) ) {
			return;
		}

		$order = wc_get_order( absint( $record['order_id'] ) );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$order->add_order_note(
			sprintf(
				/* translators: 1: receipt reference, 2: local submission date/time, 3: timezone. */
				__( 'Electronic withdrawal statement received. Receipt: %1$s. Submitted: %2$s (%3$s). No order status or refund was changed automatically.', 'lineweb-withdrawal-for-woocommerce' ),
				$record['reference'],
				$record['submitted_at_local'],
				$record['timezone']
			)
		);
	}

	/**
	 * Redirect to the signed public receipt.
	 *
	 * @param array<string, mixed> $record Confirmed record.
	 * @return void
	 */
	private static function redirect_to_receipt( array $record ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'lwfw_receipt'   => $record['reference'],
					'lwfw_signature' => self::receipt_signature( $record ),
				),
				self::page_url()
			)
		);
		exit;
	}

	/**
	 * Create a non-reversible receipt signature tied to the stored email.
	 *
	 * @param array<string, mixed> $record Confirmed record.
	 * @return string
	 */
	private static function receipt_signature( array $record ) {
		return hash_hmac(
			'sha256',
			$record['reference'] . '|' . strtolower( $record['consumer_email'] ),
			wp_salt( 'auth' )
		);
	}

	/**
	 * Resolve the public page URL.
	 *
	 * @return string
	 */
	private static function page_url() {
		$page_id = absint( get_option( 'lwfw_withdrawal_page_id' ) );
		$url     = $page_id ? get_permalink( $page_id ) : '';

		return $url ? $url : home_url( '/contract-withdrawal/' );
	}

	/**
	 * Create a signed order shortcut.
	 *
	 * @param WC_Order $order Order object.
	 * @return string
	 */
	private static function order_url( WC_Order $order ) {
		return add_query_arg(
			array(
				'order_id' => $order->get_id(),
				'key'      => $order->get_order_key(),
			),
			self::page_url()
		);
	}

	/**
	 * Apply a privacy-minimal, email-keyed preparation rate limit.
	 *
	 * @param string $email     Valid consumer email.
	 * @param string $order_ref Consumer-supplied contract reference.
	 * @return bool
	 */
	private static function consume_rate_limit( $email, $order_ref ) {
		$key   = 'lwfw_rate_' . hash_hmac( 'sha256', strtolower( $email ) . '|' . strtolower( $order_ref ), wp_salt( 'nonce' ) );
		$count = absint( get_transient( $key ) );

		if ( $count >= 8 ) {
			return false;
		}

		set_transient( $key, $count + 1, 15 * MINUTE_IN_SECONDS );

		return true;
	}

	/**
	 * Return the character length without requiring mbstring.
	 *
	 * @param string $text Text to measure.
	 * @return int
	 */
	private static function text_length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
	}
}
