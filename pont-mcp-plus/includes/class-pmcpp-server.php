<?php
/**
 * Point d'accès MCP (transport « Streamable HTTP », réponses JSON).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PMCPP_Server {

	const PROTOCOL_VERSIONS = array( '2025-06-18', '2025-03-26', '2024-11-05' );

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes() {
		register_rest_route(
			PMCPP_REST_NS,
			'/mcp',
			array(
				'methods'             => 'GET, POST, DELETE',
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => '__return_true', // Authentification OAuth gérée dans handle().
			)
		);
	}

	public static function instructions() {
		$site  = get_bloginfo( 'name' );
		$text  = 'Serveur WordPress du site « ' . $site . ' » (' . home_url( '/' ) . '), via Pont MCP+. Niveau d’accès : '
			. PMCPP_Settings::LEVELS[ PMCPP_Settings::access_level() ] . '.' . "\n";
		$text .= "Commencez par site_overview. Les nouveaux contenus sont créés en brouillon sauf demande explicite. "
			. "Avant de modifier un contenu, lisez-le avec get_content. Chaque modification crée une révision : list_revisions puis restore_revision permettent de revenir en arrière ; activity_log liste ce que Claude a fait.\n";
		$text .= "Pour le design : theme_info puis fetch_site_url (HTML réel), get_custom_css avant update_custom_css.\n";
		$text .= "Annuaires (pages de formations par département/région/pays) : directory_list_pages, puis directory_get_entries pour lire les fiches (département, organisme, description, liens). "
			. "check_links ou directory_audit vérifient les liens depuis le serveur du site. Les verdicts suspect, detourne et hors_sujet signalent un domaine repris ou à vendre même si la page répond : traitez-les comme des liens cassés. "
			. "Corrigez avec directory_update_entry, directory_add_entry, directory_remove_entry, ou directory_move_entry (remove_url retire un seul lien d’une fiche, y compris dans une liste). "
			. "Ne supprimez une fiche qu’après avoir vérifié par une recherche que l’organisme ou la formation n’existe plus ; sinon remplacez le lien par la nouvelle adresse.\n"
			. "Redirections : list_redirects, create_redirect (301 par défaut, 410 pour une page retirée ; plusieurs à la fois avec items ; motifs avec « * », ex. /*.html, appliqués seulement aux adresses introuvables), delete_redirect, test_redirect. Ne redirigez une page qu’une fois sa destination publiée, puis vérifiez avec test_redirect.\n"
			. "Suivi d’audience : get_tracking puis set_tracking (Google Analytics 4 ou Tag Manager, consentement CNIL, validation Search Console et Bing). Apparence : create_menu, assign_menu_location, list_widgets, save_widget, remove_widget, list_customizer_settings, update_customizer_settings. Extensions : brevo_list_forms, brevo_get_form, brevo_save_form (extension Brevo), list_snippets, save_snippet, set_snippet_active (Code Snippets), insert_affiliate_link (Amazon), list_languages et traductions de chaînes (Polylang).\n"
			. "Connecteur : connector_version indique si une nouvelle version de Pont MCP+ est disponible ; connector_update l’installe (avec l’accord de l’utilisateur), connector_rollback revient à la précédente.";
		$extra = trim( (string) PMCPP_Settings::get( 'instructions_extra' ) );
		if ( '' !== $extra ) {
			$text .= "\n" . $extra;
		}
		return $text;
	}

	public static function handle( WP_REST_Request $request ) {
		if ( 'POST' !== $request->get_method() ) {
			// Pas de flux SSE côté serveur : le client doit utiliser POST.
			$r = new WP_REST_Response( array( 'error' => 'Méthode non prise en charge. Utilisez POST.' ), 405 );
			$r->header( 'Allow', 'POST' );
			return $r;
		}

		$user_id = PMCPP_OAuth::authenticate( $request );
		if ( ! $user_id ) {
			return PMCPP_OAuth::unauthorized_response();
		}
		wp_set_current_user( $user_id );

		$payload = json_decode( $request->get_body(), true );
		if ( null === $payload ) {
			return self::json( self::error( null, -32700, 'JSON invalide' ) );
		}

		$is_batch  = is_array( $payload ) && array_keys( $payload ) === range( 0, count( $payload ) - 1 );
		$messages  = $is_batch ? $payload : array( $payload );
		$responses = array();
		foreach ( $messages as $msg ) {
			$res = self::dispatch( $msg );
			if ( null !== $res ) {
				$responses[] = $res;
			}
		}
		if ( empty( $responses ) ) {
			return new WP_REST_Response( null, 202 );
		}
		return self::json( $is_batch ? $responses : $responses[0] );
	}

	private static function json( $data ) {
		$r = new WP_REST_Response( $data, 200 );
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	private static function error( $id, $code, $message ) {
		return array( 'jsonrpc' => '2.0', 'id' => $id, 'error' => array( 'code' => $code, 'message' => $message ) );
	}

	private static function result( $id, $result ) {
		return array( 'jsonrpc' => '2.0', 'id' => $id, 'result' => $result );
	}

	public static function dispatch( $msg ) {
		if ( ! is_array( $msg ) || ! isset( $msg['method'] ) ) {
			// Réponse d'un client à une requête serveur, ou message invalide.
			return isset( $msg['id'] ) && ! isset( $msg['result'] ) && ! isset( $msg['error'] ) ? self::error( $msg['id'], -32600, 'Requête invalide' ) : null;
		}
		$id     = array_key_exists( 'id', $msg ) ? $msg['id'] : null;
		$notify = ! array_key_exists( 'id', $msg );
		$params = isset( $msg['params'] ) && is_array( $msg['params'] ) ? $msg['params'] : array();

		switch ( $msg['method'] ) {
			case 'initialize':
				$asked   = isset( $params['protocolVersion'] ) ? $params['protocolVersion'] : '';
				$version = in_array( $asked, self::PROTOCOL_VERSIONS, true ) ? $asked : self::PROTOCOL_VERSIONS[0];
				return self::result( $id, array(
					'protocolVersion' => $version,
					'capabilities'    => array( 'tools' => array( 'listChanged' => false ) ),
					'serverInfo'      => array( 'name' => 'pont-mcp-plus', 'title' => get_bloginfo( 'name' ), 'version' => PMCPP_VERSION ),
					'instructions'    => self::instructions(),
				) );

			case 'ping':
				return self::result( $id, new stdClass() );

			case 'tools/list':
				return self::result( $id, array( 'tools' => PMCPP_Tools::definitions() ) );

			case 'tools/call':
				$name = isset( $params['name'] ) ? (string) $params['name'] : '';
				$args = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();
				return self::result( $id, PMCPP_Tools::call( $name, $args ) );

			case 'resources/list':
				return self::result( $id, array( 'resources' => array() ) );

			case 'prompts/list':
				return self::result( $id, array( 'prompts' => array() ) );

			default:
				if ( $notify ) {
					return null; // notifications/initialized, notifications/cancelled...
				}
				return self::error( $id, -32601, 'Méthode inconnue : ' . $msg['method'] );
		}
	}
}
