<?php
/**
 * Outils : redirections d'adresses (déplacement de pages vers ce site ou vers un autre site).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

PMCPP_Tools::register(
	'list_redirects',
	'Liste les redirections gérées par Pont MCP+ : adresse source, destination, code (301 définitive, 302/307 temporaire, 308, 410 page retirée), note, date, nombre de visites redirigées et dernière visite.',
	array(),
	array(),
	function () {
		$list = PMCPP_Redirects::listing();
		return array( 'count' => count( $list ), 'redirects' => $list );
	}
);

PMCPP_Tools::register(
	'create_redirect',
	'Crée une redirection : quand un visiteur ou Google demande l’adresse source (page de ce site, même encore publiée), il est envoyé vers la destination (page de ce site ou d’un autre site). '
	. 'source : URL complète de ce site ou chemin (/ma-page/). target : URL complète ou chemin de ce site. code : 301 par défaut (déplacement définitif, transmet le référencement) ; 410 pour une page retirée sans remplaçant (pas de target). '
	. 'Pour en créer plusieurs d’un coup, passez « items » (liste de {source, target, code, note}). Les boucles sont refusées ; overwrite remplace une redirection existante. '
	. 'Motifs : une source contenant « * » (ex. /*.html, /ancien-dossier/*) couvre plusieurs adresses ; elle ne s’applique qu’aux adresses introuvables (404), après les règles exactes, et le motif le plus précis l’emporte. Un « * » dans la destination reprend la partie capturée (/ancien/* → /nouveau/*). Les motifs trop larges (/*) sont refusés. '
	. 'Vérifiez ensuite avec test_redirect. Créez la redirection seulement quand la page de destination est publiée.',
	array(
		'source'    => array( 'type' => 'string' ),
		'target'    => array( 'type' => 'string' ),
		'code'      => array( 'type' => 'integer', 'enum' => array( 301, 302, 307, 308, 410 ) ),
		'note'      => array( 'type' => 'string', 'description' => 'Raison (ex. « fiche déplacée sur le blog »), conservée avec la redirection.' ),
		'overwrite' => array( 'type' => 'boolean' ),
		'items'     => array(
			'type'  => 'array',
			'items' => array(
				'type'       => 'object',
				'properties' => array(
					'source' => array( 'type' => 'string' ),
					'target' => array( 'type' => 'string' ),
					'code'   => array( 'type' => 'integer' ),
					'note'   => array( 'type' => 'string' ),
				),
				'required'   => array( 'source' ),
			),
		),
	),
	array(),
	function ( $a ) {
		$overwrite = ! empty( $a['overwrite'] );
		if ( ! empty( $a['items'] ) && is_array( $a['items'] ) ) {
			$done = array();
			$errs = array();
			foreach ( $a['items'] as $i => $it ) {
				try {
					$done[] = PMCPP_Redirects::add( PMCPP_Tools::arg( $it, 'source', '' ), PMCPP_Tools::arg( $it, 'target', '' ), PMCPP_Tools::arg( $it, 'code', 301 ), PMCPP_Tools::arg( $it, 'note', PMCPP_Tools::arg( $a, 'note', '' ) ), $overwrite );
				} catch ( PMCPP_Tool_Error $e ) {
					$errs[] = array( 'item' => $i, 'source' => PMCPP_Tools::arg( $it, 'source', '' ), 'error' => $e->getMessage() );
				}
			}
			return array( 'created' => count( $done ), 'errors' => $errs, 'redirects' => $done );
		}
		if ( empty( $a['source'] ) ) {
			PMCPP_Tools::fail( 'Indiquez « source » (et « target »), ou « items ».' );
		}
		return PMCPP_Redirects::add( $a['source'], PMCPP_Tools::arg( $a, 'target', '' ), PMCPP_Tools::arg( $a, 'code', 301 ), PMCPP_Tools::arg( $a, 'note', '' ), $overwrite );
	},
	'full'
);

PMCPP_Tools::register(
	'delete_redirect',
	'Supprime une ou plusieurs redirections (source, ou sources : liste). L’adresse source redevient celle de la page de ce site qui s’y trouve, ou une page introuvable.',
	array(
		'source'  => array( 'type' => 'string' ),
		'sources' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
	),
	array(),
	function ( $a ) {
		$list = ! empty( $a['sources'] ) && is_array( $a['sources'] ) ? $a['sources'] : ( empty( $a['source'] ) ? array() : array( $a['source'] ) );
		if ( ! $list ) {
			PMCPP_Tools::fail( 'Indiquez « source » ou « sources ».' );
		}
		$done = array();
		$errs = array();
		foreach ( $list as $s ) {
			try {
				$done[] = PMCPP_Redirects::delete( $s );
			} catch ( PMCPP_Tool_Error $e ) {
				$errs[] = array( 'source' => $s, 'error' => $e->getMessage() );
			}
		}
		return array( 'deleted' => $done, 'errors' => $errs );
	},
	'full'
);

PMCPP_Tools::register(
	'test_redirect',
	'Vérifie depuis le serveur du site ce que reçoit un visiteur à une ou plusieurs adresses de ce site : code HTTP, adresse de redirection (Location), puis code de la page de destination. Sans argument : teste toutes les redirections enregistrées (30 maximum).',
	array(
		'url'  => array( 'type' => 'string', 'description' => 'URL complète ou chemin de ce site.' ),
		'urls' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
	),
	array(),
	function ( $a ) {
		if ( ! empty( $a['urls'] ) && is_array( $a['urls'] ) ) {
			$list = $a['urls'];
		} elseif ( ! empty( $a['url'] ) ) {
			$list = array( $a['url'] );
		} else {
			$list = array_map( function ( $r ) {
				return 'motif' === $r['type'] ? '' : $r['source'];
			}, PMCPP_Redirects::listing() );
			$list = array_values( array_filter( $list ) );
		}
		$out = array();
		foreach ( array_slice( $list, 0, 30 ) as $u ) {
			$url = preg_match( '#^https?://#i', $u ) ? $u : home_url( '/' . ltrim( $u, '/' ) );
			$res = wp_remote_get( $url, array( 'timeout' => 15, 'redirection' => 0, 'sslverify' => false, 'headers' => array( 'Cache-Control' => 'no-cache' ) ) );
			if ( is_wp_error( $res ) ) {
				$out[] = array( 'url' => $url, 'error' => $res->get_error_message() );
				continue;
			}
			$row = array( 'url' => $url, 'status' => (int) wp_remote_retrieve_response_code( $res ) );
			$loc = wp_remote_retrieve_header( $res, 'location' );
			if ( $loc ) {
				$row['location'] = $loc;
				$by              = wp_remote_retrieve_header( $res, 'x-redirect-by' );
				$row['by']       = $by ? $by : '';
				if ( $by && false !== strpos( $by, '(motif ' ) ) {
					$row['rule'] = 'motif';
				} elseif ( 'Pont MCP+' === $by ) {
					$row['rule'] = 'exacte';
				}
				$dest            = wp_remote_get( $loc, array( 'timeout' => 15, 'redirection' => 5, 'sslverify' => false ) );
				$row['destination_status'] = is_wp_error( $dest ) ? $dest->get_error_message() : (int) wp_remote_retrieve_response_code( $dest );
			}
			$out[] = $row;
		}
		return $out;
	}
);
