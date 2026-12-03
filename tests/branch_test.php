<?php
require __DIR__ . '/wordpress/wp-load.php';
function check( $c, $m ) { echo ( $c ? 'OK   ' : 'ÉCHEC ' ) . $m . "\n"; if ( ! $c ) exit( 1 ); }
PMCPP_Settings::update( array( 'update_source' => 'github', 'update_repo' => 'test/repo', 'update_branch' => 'ma-branche', 'update_token' => '' ) );
delete_site_transient( PMCPP_Updater::CACHE );
$i = PMCPP_Updater::latest( true );
check( is_wp_error( $i ) && false !== strpos( $i->get_error_message(), 'jeton' ), 'sans jeton : message clair (' . ( is_wp_error( $i ) ? $i->get_error_message() : '' ) . ')' );
PMCPP_Settings::update( array( 'update_token' => 'jeton-test' ) );
$i = PMCPP_Updater::latest( true );
check( ! is_wp_error( $i ) && '1.9.0' === $i['version'] && 'github-branch' === $i['source'] && strlen( $i['sha256'] ) === 64, 'avec jeton : version 1.9.0 lue sur la branche (pas de release)' );
$t = PMCPP_Updater::inject_update( new stdClass() );
check( isset( $t->response[ PMCPP_Updater::basename() ] ), 'proposée dans Tableau de bord › Mises à jour' );
$r = PMCPP_Updater::install( $i['package'], $i['sha256'] );
check( is_array( $r ) && '1.9.0' === $r['installed'], 'installée depuis le dépôt : ' . ( is_wp_error( $r ) ? $r->get_error_message() : $r['previous'] . ' → ' . $r['installed'] ) );
// Simulation de la mise à jour par WordPress lui-même (Tableau de bord) : passage par upgrader_pre_download.
$f = apply_filters( 'upgrader_pre_download', false, $i['package'], null );
check( is_string( $f ) && is_file( $f ), 'téléchargement via le circuit natif de WordPress' );
@unlink( $f );
