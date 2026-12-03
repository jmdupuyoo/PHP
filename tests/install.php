<?php
// Installation locale de test : WordPress + Pont MCP+ + une page annuaire d'exemple.
define( 'WP_INSTALLING', true );
$_SERVER['HTTP_HOST']   = 'localhost:8099';
$_SERVER['REQUEST_URI'] = '/';
require __DIR__ . '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

if ( ! is_blog_installed() ) {
	wp_install( 'Apiculture test', 'admin', 'admin@example.com', false, '', 'admin' );
	echo "installé\n";
}
update_option( 'permalink_structure', '/%postname%/' );
$r = activate_plugin( 'pont-mcp-plus/pont-mcp-plus.php' );
echo is_wp_error( $r ) ? $r->get_error_message() : "extension activée\n";

$content = file_get_contents( __DIR__ . '/sample-page.html' );
$existing = get_page_by_path( 'formation-apiculture-paca' );
if ( $existing ) {
	wp_update_post( array( 'ID' => $existing->ID, 'post_content' => $content ) );
	echo "page mise à jour {$existing->ID}\n";
} else {
	$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Formations d’apiculture en PACA', 'post_name' => 'formation-apiculture-paca', 'post_content' => $content ) );
	echo "page créée $id\n";
}
