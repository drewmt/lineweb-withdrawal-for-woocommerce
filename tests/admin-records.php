<?php
/** Merchant search/export regressions. Run only in the disposable test site. */

$lwfw_assertions = 0;
$lwfw_assert = static function ( $condition, $message ) use ( &$lwfw_assertions ) {
	++$lwfw_assertions;
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
};
$lwfw_fixtures = array();
foreach ( array( 'ORDER-needle', 'ORDER-other', 'ORDER-100%_literal' ) as $lwfw_index => $lwfw_order ) {
	$lwfw_record = LWFW_Database::insert( array(
		'reference' => wp_generate_uuid4(),
		'order_id' => 0,
		'order_reference' => $lwfw_order,
		'consumer_name' => 'Δοκιμή, "Example"',
		'consumer_email' => 'merchant-test-' . $lwfw_index . '@example.com',
		'statement' => 'Synthetic statement; never export signed receipt URLs.',
		'submitted_at_gmt' => '2026-09-0' . ( $lwfw_index + 1 ) . ' 21:30:00',
		'submitted_at_local' => '2026-09-0' . ( $lwfw_index + 2 ) . ' 00:30:00',
		'timezone' => 'Europe/Athens',
	) );
	$lwfw_assert( ! is_wp_error( $lwfw_record ), 'Fixture insert must succeed.' );
	$lwfw_fixtures[] = $lwfw_record;
}

$lwfw_rows = LWFW_Database::get_page( 1, 20, array( 'search' => 'needle' ) );
$lwfw_assert( 1 === count( $lwfw_rows ) && 'ORDER-needle' === $lwfw_rows[0]['order_reference'], 'Merchant search must return only the matching order.' );

$lwfw_assert( 1 === LWFW_Database::count( array( 'search' => 'merchant-test-1@example.com' ) ), 'Search must match email addresses.' );
$lwfw_assert( 1 === LWFW_Database::count( array( 'search' => $lwfw_fixtures[0]['reference'] ) ), 'Search must match receipt references.' );
$lwfw_assert( 1 === LWFW_Database::count( array( 'search' => '100%_literal' ) ), 'SQL LIKE wildcard characters must be treated literally.' );
$lwfw_assert( 0 === LWFW_Database::count( array( 'search' => "' OR 1=1 --" ) ), 'Search text must not change SQL query structure.' );
$lwfw_assert( 0 === LWFW_Database::count( array( 'date_to' => '2026-09-01' ) ), 'Date filters use the recorded local date, not the previous UTC day.' );
$lwfw_assert( 1 === LWFW_Database::count( array( 'date_from' => '2026-09-02', 'date_to' => '2026-09-02' ) ), 'Both date bounds include the entire recorded local day.' );
$lwfw_assert( 2 === LWFW_Database::count( array( 'date_from' => '2026-09-03' ) ), 'An open-ended date range must work.' );
LWFW_Database::mark_reviewed( $lwfw_fixtures[0]['reference'] );
LWFW_Database::mark_acknowledgement( $lwfw_fixtures[0]['reference'], false );
$lwfw_filters = array( 'review_status' => 'reviewed', 'email_status' => 'failed', 'date_from' => '2026-09-02', 'date_to' => '2026-09-02', 'search' => 'needle' );
$lwfw_assert( 1 === LWFW_Database::count( $lwfw_filters ), 'All filters must combine with AND.' );
$lwfw_assert( 2 === LWFW_Database::count( array( 'review_status' => 'received', 'email_status' => 'pending' ) ), 'Pending review and pending email are separate states.' );
$lwfw_assert( $lwfw_fixtures[1]['id'] === LWFW_Database::get_page( 2, 1 )[0]['id'], 'Pagination must preserve newest-first ordering.' );
$lwfw_assert( 0 === count( LWFW_Database::get_page( 2, 1, $lwfw_filters ) ), 'Filtered pagination must not leak unrelated rows.' );
foreach ( array(
	array( 'search' => array( 'unexpected' ) ),
	array( 'search' => str_repeat( 'x', 801 ) ),
	array( 'date_from' => '2026-02-30' ),
	array( 'date_to' => '2026-9-2' ),
	array( 'date_from' => '2026-09-04', 'date_to' => '2026-09-02' ),
	array( 'review_status' => 'refunded' ),
	array( 'email_status' => 'delivered' ),
) as $lwfw_invalid ) {
	$lwfw_assert( is_wp_error( LWFW_Filters::parse( $lwfw_invalid ) ), 'Malformed filters must be rejected.' );
	$lwfw_assert( 0 === LWFW_Database::count( $lwfw_invalid ), 'Invalid filters must never broaden a database search.' );
}
$lwfw_assert( ! is_wp_error( LWFW_Filters::parse( array( 'date_from' => '2024-02-29' ) ) ), 'Leap days are valid.' );

$lwfw_stream = fopen( 'php://temp', 'w+' );
$lwfw_before = LWFW_Database::get_by_reference( $lwfw_fixtures[0]['reference'] );
$lwfw_assert( 1 === LWFW_Export::write_csv( $lwfw_stream, $lwfw_filters ), 'CSV must export exactly the same filtered set as the screen.' );
rewind( $lwfw_stream );
$lwfw_assert( "\xEF\xBB\xBF" === fread( $lwfw_stream, 3 ), 'UTF-8 BOM supports Greek spreadsheet content.' );
$lwfw_headers = fgetcsv( $lwfw_stream, 0, ',', '"', '' );
$lwfw_cells = fgetcsv( $lwfw_stream, 0, ',', '"', '' );
$lwfw_assert( 'reference' === $lwfw_headers[0] && 10 === count( $lwfw_headers ), 'Export columns must be fixed and exclude signatures, tokens and statement bodies.' );
$lwfw_assert( 'Δοκιμή, "Example"' === $lwfw_cells[2] && 10 === count( $lwfw_cells ), 'CSV must round-trip Greek, commas and quotes without splitting cells.' );
$lwfw_assert( false === fgetcsv( $lwfw_stream, 0, ',', '"', '' ), 'Filtered export must contain no unrelated record.' );
$lwfw_assert( $lwfw_before === LWFW_Database::get_by_reference( $lwfw_fixtures[0]['reference'] ), 'Export must leave the immutable record and its workflow status unchanged.' );
fclose( $lwfw_stream );

foreach ( array( '=1+1', '+1+1', '-1+1', '@SUM(1)', "\t=1+1", "\r=1+1", "\n=1+1", '  =1+1', '＝1+1', '＋1', '－1', '＠SUM(1)', "\u{00A0}=1+1", '="a";,=1+1' ) as $lwfw_formula ) {
	$wpdb->update( LWFW_Database::table_name(), array( 'consumer_name' => $lwfw_formula ), array( 'id' => $lwfw_fixtures[0]['id'] ) );
	$lwfw_stream = fopen( 'php://temp', 'w+' );
	LWFW_Export::write_csv( $lwfw_stream, $lwfw_filters );
	fseek( $lwfw_stream, 3 );
	fgetcsv( $lwfw_stream, 0, ',', '"', '' );
	$lwfw_cells = fgetcsv( $lwfw_stream, 0, ',', '"', '' );
	$lwfw_assert( "'" . $lwfw_formula === $lwfw_cells[2] && 10 === count( $lwfw_cells ), 'Formula-like input must be explicitly text-prefixed inside its CSV cell.' );
	fclose( $lwfw_stream );
}
$lwfw_stream = fopen( 'php://temp', 'w+' );
$lwfw_assert( 0 === LWFW_Export::write_csv( $lwfw_stream, array( 'search' => 'not-found' ) ), 'An empty filtered export contains only the header.' );
$lwfw_assert( is_wp_error( LWFW_Export::write_csv( $lwfw_stream, array( 'review_status' => 'bad' ) ) ), 'Exports reject invalid statuses.' );
fclose( $lwfw_stream );

// Exercise a real continuation batch and verify each row appears only once.
for ( $lwfw_index = 0; $lwfw_index < 251; ++$lwfw_index ) {
	$lwfw_data = $lwfw_fixtures[2];
	$lwfw_data['reference'] = wp_generate_uuid4();
	$lwfw_data['order_reference'] = 'BATCH-' . $lwfw_index;
	$lwfw_inserted = LWFW_Database::insert( $lwfw_data );
	$lwfw_fixtures[] = $lwfw_inserted;
}
$lwfw_stream = fopen( 'php://temp', 'w+' );
$lwfw_assert( 251 === LWFW_Export::write_csv( $lwfw_stream, array( 'search' => 'BATCH-' ) ), 'Exports must continue beyond the first 250-row batch.' );
fseek( $lwfw_stream, 3 );
fgetcsv( $lwfw_stream, 0, ',', '"', '' );
$lwfw_references = array();
while ( false !== ( $lwfw_row = fgetcsv( $lwfw_stream, 0, ',', '"', '' ) ) ) {
	$lwfw_references[] = $lwfw_row[0];
}
$lwfw_assert( 251 === count( array_unique( $lwfw_references ) ), 'Continuation batches must not duplicate or skip records.' );
fclose( $lwfw_stream );

// A database failure must be reported, not silently downloaded as an empty CSV.
$lwfw_suppress = $wpdb->suppress_errors( true );
$lwfw_break_query = static function ( $query ) {
	return false !== strpos( $query, 'SELECT MAX(id)' ) ? 'SELECT missing_export_column FROM nonexistent_export_table' : $query;
};
add_filter( 'query', $lwfw_break_query );
$lwfw_stream = fopen( 'php://temp', 'w+' );
$lwfw_assert( is_wp_error( LWFW_Export::write_csv( $lwfw_stream, array() ) ), 'Database failures must abort export.' );
fclose( $lwfw_stream );
remove_filter( 'query', $lwfw_break_query );
$wpdb->suppress_errors( $lwfw_suppress );

// Test the endpoint authorization before it can send download headers or exit.
final class LWFW_Test_Export_Denied extends RuntimeException {}
$lwfw_die_handler = static function () {
	return static function ( $message, $title, $args ) {
		throw new LWFW_Test_Export_Denied( $message, $args['response'] );
	};
};
add_filter( 'wp_die_handler', $lwfw_die_handler );
foreach ( array( array( 0, 'POST', '', 403 ), array( 1, 'GET', '', 405 ), array( 1, 'POST', 'invalid', 403 ) ) as $lwfw_case ) {
	wp_set_current_user( $lwfw_case[0] );
	$_SERVER['REQUEST_METHOD'] = $lwfw_case[1];
	$_POST = array( 'lwfw_export_nonce' => $lwfw_case[2] );
	try {
		LWFW_Export::download();
		throw new RuntimeException( 'Export unexpectedly accepted an unauthorized request.' );
	} catch ( LWFW_Test_Export_Denied $lwfw_error ) {
		$lwfw_assert( $lwfw_case[3] === $lwfw_error->getCode(), 'Export must deny missing capability, non-POST requests and invalid nonces.' );
	}
}
remove_filter( 'wp_die_handler', $lwfw_die_handler );
$_POST = array();
$_GET = array( 'page' => 'lwfw-withdrawals', 'search' => 'BATCH-', 'paged' => '2' );
wp_set_current_user( 1 );
ob_start();
LWFW_Admin::render_screen();
$lwfw_html = ob_get_clean();
$lwfw_assert( false !== strpos( $lwfw_html, 'Export matching CSV' ) && false !== strpos( $lwfw_html, 'name="search" value="BATCH-"' ), 'The screen must carry the applied filters into its separate export form.' );
$lwfw_assert( false !== strpos( $lwfw_html, 'search=BATCH-' ), 'Pagination must retain active search filters.' );
$_GET = array();
wp_set_current_user( 0 );

foreach ( $lwfw_fixtures as $lwfw_record ) {
	$wpdb->delete( LWFW_Database::table_name(), array( 'id' => $lwfw_record['id'] ), array( '%d' ) );
}
file_put_contents( ( getenv( 'LWFW_TEST_RESULTS_DIR' ) ?: '/lwfw-test-results' ) . '/admin-records.json', wp_json_encode( array( 'assertions' => $lwfw_assertions ) ) );
