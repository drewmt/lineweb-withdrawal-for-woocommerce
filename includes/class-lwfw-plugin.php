<?php
/**
 * Plugin bootstrap.
 *
 * @package LinewebWithdrawal
 */

defined( 'ABSPATH' ) || exit;

/**
 * Connects the focused plugin components to WordPress and WooCommerce.
 */
final class LWFW_Plugin {

	/**
	 * Start the plugin after all plugins are loaded.
	 *
	 * @return void
	 */
	public static function boot() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'woocommerce_notice' ) );

			return;
		}

		if ( LWFW_Database::SCHEMA_VERSION !== get_option( 'lwfw_schema_version' ) ) {
			LWFW_Database::install();
		}

		LWFW_Frontend::register();
		LWFW_Admin::register();
		LWFW_Privacy::register();

		add_action( 'init', array( 'LWFW_Activator', 'maybe_upgrade_shortcode' ), 5 );
		add_action( 'lwfw_retry_acknowledgement', array( 'LWFW_Mailer', 'retry_acknowledgement' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LWFW_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Declare HPOS support through WooCommerce's public feature API.
	 *
	 * @return void
	 */
	public static function declare_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				LWFW_FILE,
				true
			);
		}
	}

	/**
	 * Explain the missing dependency on older WordPress versions.
	 *
	 * @return void
	 */
	public static function woocommerce_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		?>
		<div class="notice notice-error"><p>
			<?php esc_html_e( 'Lineweb Withdrawal for WooCommerce requires WooCommerce to be installed and active.', 'lineweb-withdrawal-for-woocommerce' ); ?>
		</p></div>
		<?php
	}

	/**
	 * Add a direct records link on the Plugins screen.
	 *
	 * @param array<int, string> $links Existing links.
	 * @return array<int, string>
	 */
	public static function action_links( $links ) {
		$url = add_query_arg( 'page', 'lwfw-withdrawals', admin_url( 'admin.php' ) );

		array_unshift(
			$links,
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'View statements', 'lineweb-withdrawal-for-woocommerce' ) . '</a>'
		);

		return $links;
	}
}
