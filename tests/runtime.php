<?php
/**
 * Run only in a disposable WordPress site with WooCommerce and this plugin active.
 * This script edits synthetic pages and is excluded from the release package.
 */

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'LWFW_Activator' ) ) {
	throw new RuntimeException( 'Boot WordPress with the plugin active before running the tests.' );
}

$lwfw_assertions = 0;
$lwfw_assert = static function ( $condition, $message ) use ( &$lwfw_assertions ) {
	++$lwfw_assertions;
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
};

// New installs expose only the consistently prefixed shortcode.
$lwfw_assert( shortcode_exists( 'lwfw_withdrawal_form' ), 'The lwfw_withdrawal_form shortcode must be registered.' );
$lwfw_assert( ! shortcode_exists( 'lineweb_withdrawal_form' ), 'The legacy shortcode must no longer be registered.' );
$lwfw_page_id = (int) get_option( 'lwfw_withdrawal_page_id' );
$lwfw_assert( $lwfw_page_id > 0, 'Activation must create the public page.' );
$lwfw_assert( '[lwfw_withdrawal_form]' === get_post_field( 'post_content', $lwfw_page_id ), 'New pages must use the canonical shortcode.' );
$lwfw_assert( false !== strpos( do_shortcode( '[lwfw_withdrawal_form]' ), 'name="lwfw_prepare_nonce"' ), 'The shortcode must render the public form.' );

// Upgrade only the managed page, preserving block markup, slashes and status.
$lwfw_content = '<!-- wp:paragraph {"label":"A \u0022quote\u0022"} --><p>Merchant content C:\\menu</p><!-- /wp:paragraph --><iframe src="https://example.com/embed"></iframe>' . "\n[lineweb_withdrawal_form]\n[[lineweb_withdrawal_form]]";
$lwfw_expected = '<!-- wp:paragraph {"label":"A \u0022quote\u0022"} --><p>Merchant content C:\\menu</p><!-- /wp:paragraph --><iframe src="https://example.com/embed"></iframe>' . "\n[lwfw_withdrawal_form]\n[[lineweb_withdrawal_form]]";
wp_set_current_user( 1 );
wp_update_post( wp_slash( array( 'ID' => $lwfw_page_id, 'post_content' => $lwfw_content, 'post_status' => 'draft' ) ) );
$lwfw_assert( $lwfw_content === get_post_field( 'post_content', $lwfw_page_id ), 'Fixture content changed before upgrade: ' . wp_json_encode( get_post_field( 'post_content', $lwfw_page_id ) ) );
$lwfw_other_id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Unrelated fixture', 'post_content' => '[lineweb_withdrawal_form]' ) );
delete_option( 'lwfw_shortcode_version' );
wp_set_current_user( 0 );
LWFW_Activator::maybe_upgrade_shortcode();
$lwfw_assert( $lwfw_expected === get_post_field( 'post_content', $lwfw_page_id ), 'Upgrade must preserve all content except the active legacy shortcode: ' . wp_json_encode( get_post_field( 'post_content', $lwfw_page_id ) ) );
$lwfw_assert( 'draft' === get_post_status( $lwfw_page_id ), 'Upgrade must not publish a draft.' );
$lwfw_assert( '[lineweb_withdrawal_form]' === get_post_field( 'post_content', $lwfw_other_id ), 'Upgrade must not edit unrelated pages.' );
$lwfw_assert( '1' === get_option( 'lwfw_shortcode_version' ), 'Successful upgrade must be marked complete.' );
LWFW_Activator::maybe_upgrade_shortcode();
$lwfw_assert( $lwfw_expected === get_post_field( 'post_content', $lwfw_page_id ), 'Upgrade must be idempotent.' );

// Explicit reactivation restores the existing public page without duplicating it.
$lwfw_count = (int) wp_count_posts( 'page' )->publish;
wp_set_current_user( 1 );
LWFW_Activator::activate();
$lwfw_assert( $lwfw_page_id === (int) get_option( 'lwfw_withdrawal_page_id' ), 'Reactivation must reuse the managed page.' );
$lwfw_assert( $lwfw_expected === get_post_field( 'post_content', $lwfw_page_id ), 'Reactivation must preserve slashes and avoid duplicate forms.' );
$lwfw_assert( 'publish' === get_post_status( $lwfw_page_id ), 'Explicit reactivation restores the required public page.' );
$lwfw_assert( $lwfw_count + 1 === (int) wp_count_posts( 'page' )->publish, 'Reactivation must not create another page.' );

// A missing or non-page target must not cause unrelated content to be rewritten.
update_option( 'lwfw_withdrawal_page_id', 999999 );
delete_option( 'lwfw_shortcode_version' );
LWFW_Activator::maybe_upgrade_shortcode();
$lwfw_assert( $lwfw_expected === get_post_field( 'post_content', $lwfw_page_id ), 'A missing target must not modify another page.' );
$lwfw_post_id = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Non-page fixture', 'post_content' => '[lineweb_withdrawal_form]' ) );
update_option( 'lwfw_withdrawal_page_id', $lwfw_post_id );
delete_option( 'lwfw_shortcode_version' );
LWFW_Activator::maybe_upgrade_shortcode();
$lwfw_assert( '[lineweb_withdrawal_form]' === get_post_field( 'post_content', $lwfw_post_id ), 'A non-page target must remain unchanged.' );
update_option( 'lwfw_withdrawal_page_id', $lwfw_page_id );

// Exercise syntax supported by WordPress, not just the default bare shortcode.
foreach ( array(
	'[lineweb_withdrawal_form /]' => '[lwfw_withdrawal_form /]',
	'[lineweb_withdrawal_form label="test"]body[/lineweb_withdrawal_form]' => '[lwfw_withdrawal_form label="test"]body[/lwfw_withdrawal_form]',
	'[[lineweb_withdrawal_form]literal[/lineweb_withdrawal_form]]' => '[[lineweb_withdrawal_form]literal[/lineweb_withdrawal_form]]',
	'[lineweb_withdrawal_form_extra]' => '[lineweb_withdrawal_form_extra]',
) as $lwfw_old => $lwfw_new ) {
	wp_update_post( wp_slash( array( 'ID' => $lwfw_page_id, 'post_content' => $lwfw_old ) ) );
	delete_option( 'lwfw_shortcode_version' );
	LWFW_Activator::maybe_upgrade_shortcode();
	$lwfw_assert( $lwfw_new === get_post_field( 'post_content', $lwfw_page_id ), 'Unexpected upgrade result for: ' . $lwfw_old );
}

// A no-op page write must leave the migration pending so a later request retries.
wp_update_post( array( 'ID' => $lwfw_page_id, 'post_content' => '[lineweb_withdrawal_form]' ) );
delete_option( 'lwfw_shortcode_version' );
$lwfw_block_update = static function ( $query ) use ( $wpdb ) {
	if ( 0 === strpos( $query, "UPDATE `{$wpdb->posts}` SET `post_content`" ) ) {
		return $query . ' AND 1 = 0';
	}
	return $query;
};
add_filter( 'query', $lwfw_block_update );
LWFW_Activator::maybe_upgrade_shortcode();
remove_filter( 'query', $lwfw_block_update );
$lwfw_assert( false === get_option( 'lwfw_shortcode_version' ), 'A failed page update must remain retryable.' );
$lwfw_assert( '[lineweb_withdrawal_form]' === get_post_field( 'post_content', $lwfw_page_id ), 'Failed updates must leave content untouched.' );

// The blueprint makes another request to verify the registered init upgrade hook.
file_put_contents( '/lwfw-test-results/runtime.json', wp_json_encode( array( 'assertions' => $lwfw_assertions, 'wordpress' => get_bloginfo( 'version' ), 'woocommerce' => WC_VERSION, 'php' => PHP_VERSION ) ) );
echo "LWFW runtime regressions passed: {$lwfw_assertions} assertions. WP " . get_bloginfo( 'version' ) . ', WooCommerce ' . WC_VERSION . ".\n";
