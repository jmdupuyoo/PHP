<?php
/**
 * Outils : CSS additionnel du thème (avec révisions).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

PMCPP_Tools::register(
	'get_custom_css',
	'Lit le CSS additionnel du thème actif (Personnaliser > CSS additionnel). À lire avant toute modification.',
	array(),
	array(),
	function () {
		$post = wp_get_custom_css_post();
		return array( 'css' => wp_get_custom_css(), 'post_id' => $post ? $post->ID : null );
	}
);

PMCPP_Tools::register(
	'update_custom_css',
	'Modifie le CSS additionnel. mode=append (défaut) ajoute à la fin, mode=replace remplace tout. Chaque modification crée une révision annulable avec restore_custom_css.',
	array(
		'css'  => array( 'type' => 'string' ),
		'mode' => array( 'type' => 'string', 'enum' => array( 'append', 'replace' ) ),
	),
	array( 'css' ),
	function ( $a ) {
		$current = wp_get_custom_css();
		$new     = 'replace' === PMCPP_Tools::arg( $a, 'mode', 'append' ) ? $a['css'] : rtrim( $current ) . "\n\n" . $a['css'];
		$res     = wp_update_custom_css_post( $new );
		if ( is_wp_error( $res ) ) {
			PMCPP_Tools::fail( $res->get_error_message() );
		}
		PMCPP_Log::add( 'update_custom_css', 'CSS additionnel modifié (' . PMCPP_Tools::arg( $a, 'mode', 'append' ) . ')', array( 'id' => $res->ID ) );
		return array( 'length' => strlen( $new ), 'post_id' => $res->ID );
	},
	'full'
);

PMCPP_Tools::register(
	'restore_custom_css',
	'Sans argument : liste les révisions du CSS additionnel. Avec revision_id : restaure cette version.',
	array( 'revision_id' => array( 'type' => 'integer' ) ),
	array(),
	function ( $a ) {
		$post = wp_get_custom_css_post();
		if ( ! $post ) {
			PMCPP_Tools::fail( 'Aucun CSS additionnel enregistré.' );
		}
		if ( empty( $a['revision_id'] ) ) {
			return array_values( array_map( function ( $r ) {
				return array( 'revision_id' => $r->ID, 'date' => $r->post_modified, 'length' => strlen( $r->post_content ), 'start' => mb_substr( $r->post_content, 0, 120 ) );
			}, wp_get_post_revisions( $post->ID, array( 'numberposts' => 20 ) ) ) );
		}
		$rev_id = (int) $a['revision_id']; // Variable obligatoire : wp_get_post_revision() reçoit son argument par référence.
		$rev    = wp_get_post_revision( $rev_id );
		if ( ! $rev || (int) $rev->post_parent !== (int) $post->ID ) {
			PMCPP_Tools::fail( 'Révision introuvable pour le CSS additionnel.' );
		}
		$res = wp_update_custom_css_post( $rev->post_content );
		if ( is_wp_error( $res ) ) {
			PMCPP_Tools::fail( $res->get_error_message() );
		}
		PMCPP_Log::add( 'restore_custom_css', 'CSS restauré (révision du ' . $rev->post_modified . ')', array( 'id' => $post->ID ) );
		return 'CSS restauré.';
	},
	'full'
);
