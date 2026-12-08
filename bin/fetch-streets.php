<?php
/**
 * Dev helper: download the full data.gov.il streets list (every locality, with or without streets).
 * Run from the site folder:  wp eval-file wp-content/plugins/eshkolit/bin/fetch-streets.php
 * Writes bin/streets-raw.json, the input for bin/build-data.py.
 */
$resource = '9ad3862c-8391-4b2f-84a4-2d4c68625f4b';
$rows     = array();
$offset   = 0;
$limit    = 32000;
do {
	WP_CLI::log( "Fetching offset $offset…" );
	$res = wp_remote_get(
		"https://data.gov.il/api/3/action/datastore_search?resource_id=$resource&limit=$limit&offset=$offset",
		array( 'timeout' => 120, 'user-agent' => 'Mozilla/5.0 (Macintosh) eshkolit-dev' )
	);
	if ( is_wp_error( $res ) ) {
		WP_CLI::error( $res->get_error_message() );
	}
	$body = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( empty( $body['success'] ) ) {
		WP_CLI::error( 'data.gov.il returned no data.' );
	}
	$batch  = $body['result']['records'];
	$rows   = array_merge( $rows, $batch );
	$offset += $limit;
} while ( count( $batch ) === $limit );
file_put_contents( __DIR__ . '/streets-raw.json', wp_json_encode( $rows, JSON_UNESCAPED_UNICODE ) );
WP_CLI::success( count( $rows ) . ' rows saved to ' . __DIR__ . '/streets-raw.json' );
