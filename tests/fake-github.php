<?php
// Simule l'API GitHub pour les tests (dépôt « test/repo »).
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	if ( 0 !== strpos( $url, 'https://api.github.com/repos/test/repo/' ) ) {
		return $pre;
	}
	$auth = isset( $args['headers']['Authorization'] ) ? $args['headers']['Authorization'] : '';
	file_put_contents( __DIR__ . '/fake-github.log', $url . ' | ' . $auth . ' | ' . ( isset( $args['headers']['Accept'] ) ? $args['headers']['Accept'] : '' ) . "\n", FILE_APPEND );
	if ( 'Bearer jeton-test' !== $auth ) {
		return array( 'headers' => array(), 'body' => '{"message":"Not Found"}', 'response' => array( 'code' => 404, 'message' => 'Not Found' ), 'cookies' => array(), 'filename' => null );
	}
	$dir = ABSPATH . 'upd/';
	if ( false !== strpos( $url, '/releases/latest' ) ) {
		$code = 404; $body = '{"message":"Not Found"}';
	} elseif ( false !== strpos( $url, '/contents/dist/pont-mcp-plus.json' ) && false !== strpos( $url, 'ref=ma-branche' ) ) {
		$m = json_decode( file_get_contents( $dir . 'pont-mcp-plus.json' ), true ); unset( $m['package'] );
		$code = 200; $body = wp_json_encode( $m );
	} elseif ( false !== strpos( $url, '/contents/dist/pont-mcp-plus.zip' ) && false !== strpos( $url, 'ref=ma-branche' ) ) {
		$code = 200; $body = file_get_contents( $dir . 'pont-mcp-plus.zip' );
	} else {
		$code = 404; $body = '{}';
	}
	return array( 'headers' => array(), 'body' => $body, 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null );
}, 10, 3 );
