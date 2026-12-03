<?php
/**
 * Tests de la version 1.4 : redirections (validation, boucles, lots, application sur le site, 410, compteurs).
 * Usage : php tests/v14_test.php (depuis le dossier qui contient wordpress/, serveur local lancé sur localhost:8099).
 */
$_SERVER['HTTP_HOST'] = 'localhost:8099';
require getcwd() . '/wordpress/wp-load.php';
wp_set_current_user( 1 );

$fail = 0;
function ok( $cond, $msg ) {
	global $fail;
	echo ( $cond ? 'OK   ' : 'ÉCHEC ' ) . $msg . "\n";
	if ( ! $cond ) {
		$fail++;
	}
}
function call( $tool, $args = array() ) {
	$r = PMCPP_Tools::call( $tool, $args );
	$t = $r['content'][0]['text'];
	$j = json_decode( $t, true );
	return array( ! empty( $r['isError'] ), null === $j ? $t : $j );
}
function head( $path ) {
	$ch = curl_init( 'http://localhost:8099' . $path );
	curl_setopt_array( $ch, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_NOBODY => false, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 20, CURLOPT_PROXY => '' ) );
	$raw  = curl_exec( $ch );
	$code = curl_getinfo( $ch, CURLINFO_HTTP_CODE );
	curl_close( $ch );
	preg_match( '/^location:\s*(\S+)/mi', (string) $raw, $m );
	return array( $code, isset( $m[1] ) ? $m[1] : '' );
}

delete_option( PMCPP_Redirects::OPTION );
delete_option( PMCPP_Redirects::HITS_OPTION );

// Normalisation.
ok( '/apis-mellifera-capensis' === PMCPP_Redirects::normalize_path( '/Apis-Mellifera-Capensis/?x=1' ), 'normalisation : minuscules, « / » final et paramètres retirés' );
ok( '/abeille-%c3%a9' !== PMCPP_Redirects::normalize_path( '/abeille-%C3%A9/' ) && '/abeille-é' === PMCPP_Redirects::normalize_path( '/abeille-%C3%A9/' ), 'normalisation : adresse encodée décodée' );

// Validation.
list( $e, $r ) = call( 'create_redirect', array( 'source' => '/', 'target' => 'https://blog.example/' ) );
ok( $e && false !== strpos( $r, 'accueil' ), 'accueil non redirigeable' );
list( $e, $r ) = call( 'create_redirect', array( 'source' => '/wp-admin/options.php', 'target' => 'https://blog.example/' ) );
ok( $e && false !== strpos( $r, 'réservée' ), 'wp-admin non redirigeable' );
list( $e, $r ) = call( 'create_redirect', array( 'source' => 'https://autre-site.example/page/', 'target' => 'https://blog.example/' ) );
ok( $e && false !== strpos( $r, 'appartenir' ), 'source d’un autre site refusée' );
list( $e, $r ) = call( 'create_redirect', array( 'source' => '/page-a/', 'target' => 'javascript:alert(1)' ) );
ok( $e && false !== strpos( $r, 'invalide' ), 'destination invalide refusée' );
list( $e, $r ) = call( 'create_redirect', array( 'source' => '/page-a/', 'code' => 404, 'target' => 'https://blog.example/' ) );
ok( $e, 'code 404 refusé' );

// Création simple, en URL complète, vers un autre site.
list( $e, $r ) = call( 'create_redirect', array( 'source' => 'http://localhost:8099/apis-mellifera-capensis/', 'target' => 'https://blog.example/abeille-du-cap/', 'note' => 'fiche déplacée sur le blog' ) );
ok( ! $e && '/apis-mellifera-capensis' === $r['source'] && 301 === $r['code'], 'création 301 vers un autre site (source en URL complète)' );
list( $e, $r ) = call( 'create_redirect', array( 'source' => '/apis-mellifera-capensis', 'target' => 'https://blog.example/autre/' ) );
ok( $e && false !== strpos( $r, 'existe déjà' ), 'doublon refusé sans overwrite' );
list( $e, $r ) = call( 'create_redirect', array( 'source' => '/apis-mellifera-capensis', 'target' => 'https://blog.example/abeille-du-cap/', 'overwrite' => true, 'note' => 'fiche déplacée sur le blog' ) );
ok( ! $e, 'remplacement avec overwrite' );

// Boucles.
call( 'create_redirect', array( 'source' => '/a1/', 'target' => '/a2/' ) );
list( $e, $r ) = call( 'create_redirect', array( 'source' => '/a2/', 'target' => '/a1/' ) );
ok( $e && false !== strpos( $r, 'Boucle' ), 'boucle A → B → A refusée' );
list( $e, $r ) = call( 'create_redirect', array( 'source' => '/a3/', 'target' => '/a3' ) );
ok( $e && false !== strpos( $r, 'Boucle' ), 'redirection vers elle-même refusée' );
list( $e, $r ) = call( 'create_redirect', array( 'source' => '/a0/', 'target' => '/a1/' ) );
ok( ! $e && ! empty( $r['warning'] ) && false !== strpos( $r['warning'], 'chaîne' ), 'chaîne signalée (avertissement)' );
list( $e, $r ) = call( 'create_redirect', array( 'source' => '/a2/', 'target' => 'https://blog.example/x/' ) );
ok( ! $e && ! empty( $r['chained_from'] ) && in_array( '/a1', $r['chained_from'], true ), 'redirections qui pointent vers la nouvelle source signalées' );

// Lot.
list( $e, $r ) = call( 'create_redirect', array(
	'note'  => 'migration des races',
	'items' => array(
		array( 'source' => '/apis-mellifera-unicolor/', 'target' => 'https://blog.example/abeille-malgache/' ),
		array( 'source' => '/page-supprimee/', 'code' => 410 ),
		array( 'source' => '/wp-json/x', 'target' => 'https://blog.example/' ),
	),
) );
ok( ! $e && 2 === $r['created'] && 1 === count( $r['errors'] ) && 2 === $r['errors'][0]['item'], 'lot : 2 créées, 1 refusée avec son numéro' );
ok( 'migration des races' === $r['redirects'][0]['note'], 'lot : note commune appliquée' );

list( $e, $r ) = call( 'list_redirects' );
ok( ! $e && 6 === $r['count'], 'liste : 6 redirections' );

// Application sur le site.
list( $code, $loc ) = head( '/apis-mellifera-capensis/' );
ok( 301 === $code && 'https://blog.example/abeille-du-cap/' === $loc, 'site : 301 vers le blog' );
list( $code, $loc ) = head( '/Apis-Mellifera-Capensis' );
ok( 301 === $code, 'site : casse et « / » final ignorés' );
list( $code, $loc ) = head( '/apis-mellifera-capensis/?utm_source=x' );
ok( 'https://blog.example/abeille-du-cap/?utm_source=x' === $loc, 'site : paramètres reportés sur la destination' );
list( $code, $loc ) = head( '/page-supprimee/' );
ok( 410 === $code, 'site : 410 page retirée' );
list( $code, $loc ) = head( '/a0/' );
ok( 301 === $code && 'http://localhost:8099/a1/' === $loc, 'site : destination relative rattachée au site' );

// Une page publiée existante est bien redirigée (migration avant dépublication).
$pid = wp_insert_post( array( 'post_title' => 'Abeille test redirection', 'post_name' => 'abeille-test-redirection', 'post_status' => 'publish', 'post_type' => 'page', 'post_content' => 'x' ) );
list( $code ) = head( '/abeille-test-redirection/' );
ok( 200 === $code, 'site : page publiée accessible avant redirection' );
call( 'create_redirect', array( 'source' => get_permalink( $pid ), 'target' => 'https://blog.example/abeille-test/' ) );
list( $code, $loc ) = head( '/abeille-test-redirection/' );
ok( 301 === $code && 'https://blog.example/abeille-test/' === $loc, 'site : page encore publiée redirigée' );

// Compteurs (écrits par le serveur : vider le cache d’options de ce processus).
wp_cache_delete( PMCPP_Redirects::HITS_OPTION, 'options' );
wp_cache_delete( 'notoptions', 'options' );
list( $e, $r ) = call( 'list_redirects' );
$cap = array_values( array_filter( $r['redirects'], function ( $x ) { return '/apis-mellifera-capensis' === $x['source']; } ) );
ok( 3 === $cap[0]['hits'] && '' !== $cap[0]['last_hit'], 'compteur : 3 visites redirigées' );
global $wpdb;
$al = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", PMCPP_Redirects::HITS_OPTION ) );
ok( in_array( $al, array( 'no', 'off' ), true ), 'compteurs non chargés à chaque page (autoload ' . $al . ')' );

// test_redirect.
list( $e, $r ) = call( 'test_redirect', array( 'urls' => array( '/page-supprimee/', '/a0/' ) ) );
ok( ! $e && 410 === $r[0]['status'] && 301 === $r[1]['status'] && 'http://localhost:8099/a1/' === $r[1]['location'] && 'Pont MCP+' === $r[1]['by'], 'test_redirect : codes, Location et origine' );

// Suppression.
list( $e, $r ) = call( 'delete_redirect', array( 'sources' => array( '/a0', '/a1/', '/inexistante/' ) ) );
ok( ! $e && 2 === count( $r['deleted'] ) && 1 === count( $r['errors'] ), 'suppression : 2 supprimées, 1 inconnue signalée' );
list( $code ) = head( '/a0/' );
ok( 404 === $code, 'site : adresse supprimée redevient introuvable' );
call( 'delete_redirect', array( 'source' => get_permalink( $pid ) ) );
list( $code ) = head( '/abeille-test-redirection/' );
ok( 200 === $code, 'site : la page publiée revient après suppression de la redirection' );
wp_delete_post( $pid, true );

// Journal et instructions.
$log = PMCPP_Log::recent( 50, 'create_redirect' );
ok( count( $log ) >= 5, 'journal : créations enregistrées' );
ok( false !== strpos( PMCPP_Server::instructions(), 'create_redirect' ), 'instructions : redirections mentionnées' );

// Niveau d'accès « Brouillons » : création interdite, lecture permise.
$s = PMCPP_Settings::all();
PMCPP_Settings::update( array( 'access_level' => 'draft' ) );
list( $e, $r ) = call( 'create_redirect', array( 'source' => '/x/', 'target' => '/y/' ) );
ok( $e, 'niveau Brouillons : création refusée' );
list( $e, $r ) = call( 'list_redirects' );
ok( ! $e, 'niveau Brouillons : liste permise' );
PMCPP_Settings::update( array( 'access_level' => $s['access_level'] ) );

delete_option( PMCPP_Redirects::OPTION );
delete_option( PMCPP_Redirects::HITS_OPTION );

echo $fail ? "\n$fail ÉCHEC(S)\n" : "\nTous les tests passent.\n";
exit( $fail ? 1 : 0 );
