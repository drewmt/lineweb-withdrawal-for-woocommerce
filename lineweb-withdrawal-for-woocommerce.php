<?php
/**
 * Plugin Name:       Lineweb Withdrawal for WooCommerce
 * Plugin URI:        https://github.com/drewmt/lineweb-withdrawal-for-woocommerce
 * Description:       Adds a public two-step electronic withdrawal statement and receipt workflow for WooCommerce stores.
 * Version:           1.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.2
 * WC tested up to:   11.1
 * Author:            Andrew Matia - Lineweb
 * Author URI:        https://www.lineweb.gr/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lineweb-withdrawal-for-woocommerce
 *
 * @package LinewebWithdrawal
 */

defined( 'ABSPATH' ) || exit;

define( 'LWFW_VERSION', '1.1.0' );
define( 'LWFW_FILE', __FILE__ );
define( 'LWFW_PATH', plugin_dir_path( __FILE__ ) );
define( 'LWFW_URL', plugin_dir_url( __FILE__ ) );

require_once LWFW_PATH . 'includes/class-lwfw-database.php';
require_once LWFW_PATH . 'includes/class-lwfw-filters.php';
require_once LWFW_PATH . 'includes/class-lwfw-export.php';
require_once LWFW_PATH . 'includes/class-lwfw-activator.php';
require_once LWFW_PATH . 'includes/class-lwfw-order-matcher.php';
require_once LWFW_PATH . 'includes/class-lwfw-mailer.php';
require_once LWFW_PATH . 'includes/class-lwfw-frontend.php';
require_once LWFW_PATH . 'includes/class-lwfw-admin.php';
require_once LWFW_PATH . 'includes/class-lwfw-privacy.php';
require_once LWFW_PATH . 'includes/class-lwfw-plugin.php';

register_activation_hook( __FILE__, array( 'LWFW_Activator', 'activate' ) );

add_action( 'before_woocommerce_init', array( 'LWFW_Plugin', 'declare_compatibility' ) );
add_action( 'plugins_loaded', array( 'LWFW_Plugin', 'boot' ) );
