<?php
/** Exact export bounds, using bulk synthetic inserts in the disposable database. */

$lwfw_columns = '(reference, order_reference, consumer_name, consumer_email, statement, submitted_at_gmt, submitted_at_local, timezone)';
for ( $lwfw_batch = 0; $lwfw_batch < 40; ++$lwfw_batch ) {
	$lwfw_values = array();
	for ( $lwfw_i = 0; $lwfw_i < 250; ++$lwfw_i ) {
		$lwfw_values[] = $wpdb->prepare( "(%s, 'CSV_LIMIT_FIXTURE', 'Test', 'test@example.com', 'Synthetic', '2026-09-08 00:00:00', '2026-09-08 03:00:00', 'Europe/Athens')", 'limit-' . $lwfw_batch . '-' . $lwfw_i );
	}
	if ( false === $wpdb->query( 'INSERT INTO ' . LWFW_Database::table_name() . ' ' . $lwfw_columns . ' VALUES ' . implode( ',', $lwfw_values ) ) ) {
		throw new RuntimeException( 'Cannot create export limit fixtures.' );
	}
}
$lwfw_stream = fopen( 'php://temp', 'w+' );
$lwfw_result = LWFW_Export::write_csv( $lwfw_stream, array( 'search' => 'CSV_LIMIT_FIXTURE' ) );
fclose( $lwfw_stream );
if ( 10000 !== $lwfw_result ) {
	throw new RuntimeException( 'Exactly 10,000 matching statements must export successfully.' );
}
$wpdb->query( 'INSERT INTO ' . LWFW_Database::table_name() . ' ' . $lwfw_columns . " VALUES ('limit-overflow', 'CSV_LIMIT_FIXTURE', 'Test', 'test@example.com', 'Synthetic', '2026-09-08 00:00:00', '2026-09-08 03:00:00', 'Europe/Athens')" );
$lwfw_stream = fopen( 'php://temp', 'w+' );
$lwfw_result = LWFW_Export::write_csv( $lwfw_stream, array( 'search' => 'CSV_LIMIT_FIXTURE' ) );
fclose( $lwfw_stream );
if ( ! is_wp_error( $lwfw_result ) || 'lwfw_export_limit' !== $lwfw_result->get_error_code() ) {
	throw new RuntimeException( 'A 10,001-record export must abort rather than silently truncate.' );
}
$wpdb->delete( LWFW_Database::table_name(), array( 'order_reference' => 'CSV_LIMIT_FIXTURE' ), array( '%s' ) );
file_put_contents( ( getenv( 'LWFW_TEST_RESULTS_DIR' ) ?: '/lwfw-test-results' ) . '/export-limit.txt', 'Exact 10,000-row success and 10,001-row rejection passed.' );
