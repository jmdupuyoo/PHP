<?php
/**
 * Serveur d'autorisation OAuth 2.1 minimal (PKCE S256 + enregistrement dynamique des clients),
 * conforme à ce qu'attendent les connecteurs personnalisés de claude.ai.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PMCPP_OAuth {

	const CLIENTS_OPTION = 'pmcpp_clients';
	const TOKENS_OPTION  = 'pmcpp_tokens';
	const ACCESS_TTL     = 3600;            // 1 heure.
	const REFRESH_TTL    = 7776000;         // 90 jours.
	const CODE_TTL       = 600;             // 10 minutes.
	const CAPABILITY     = 'manage_options';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'serve_well_known' ), 0 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Adresses                                                            */
	/* ------------------------------------------------------------------ */

	public static function issuer() {
		return untrailingslashit( home_url() );
	}

	public static function mcp_url() {
		return rest_url( PMCPP_REST_NS . '/mcp' );
	}

	public static function resource_metadata_url() {
		return rest_url( PMCPP_REST_NS . '/oauth/protected-resource' );
	}

	public static function protected_resource_metadata() {
		return array(
			'resource'                 => self::mcp_url(),
			'authorization_servers'    => array( self::issuer() ),
			'bearer_methods_supported' => array( 'header' ),
			'resource_name'            => get_bloginfo( 'name' ) . ' (Pont MCP+)',
		);
	}

	public static function server_metadata() {
		return array(
			'issuer'                                => self::issuer(),
			'authorization_endpoint'                => rest_url( PMCPP_REST_NS . '/oauth/authorize' ),
			'token_endpoint'                        => rest_url( PMCPP_REST_NS . '/oauth/token' ),
			'registration_endpoint'                 => rest_url( PMCPP_REST_NS . '/oauth/register' ),
			'revocation_endpoint'                   => rest_url( PMCPP_REST_NS . '/oauth/revoke' ),
			'response_types_supported'              => array( 'code' ),
			'grant_types_supported'                 => array( 'authorization_code', 'refresh_token' ),
			'code_challenge_methods_supported'      => array( 'S256' ),
			'token_endpoint_auth_methods_supported' => array( 'none', 'client_secret_post', 'client_secret_basic' ),
			'scopes_supported'                      => array( 'mcp' ),
		);
	}

	/**
	 * Répond aux URL /.well-known/... à la racine du site (RFC 8414 et RFC 9728).
	 */
	public static function serve_well_known() {
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$path = (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH );
		if ( false === strpos( $path, '/.well-known/' ) ) {
			return;
		}
		$data = null;
		if ( preg_match( '#/\.well-known/oauth-protected-resource#', $path ) ) {
			$data = self::protected_resource_metadata();
		} elseif ( preg_match( '#/\.well-known/(oauth-authorization-server|openid-configuration)#', $path ) ) {
			$data = self::server_metadata();
		}
		if ( null === $data ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Access-Control-Allow-Origin: *' );
		header( 'Cache-Control: no-store' );
		echo wp_json_encode( $data, JSON_UNESCAPED_SLASHES );
		exit;
	}

	public static function register_routes() {
		$open = '__return_true';
		register_rest_route( PMCPP_REST_NS, '/oauth/protected-resource', array( 'methods' => 'GET', 'callback' => function () {
			return new WP_REST_Response( PMCPP_OAuth::protected_resource_metadata() );
		}, 'permission_callback' => $open ) );
		register_rest_route( PMCPP_REST_NS, '/oauth/server-metadata', array( 'methods' => 'GET', 'callback' => function () {
			return new WP_REST_Response( PMCPP_OAuth::server_metadata() );
		}, 'permission_callback' => $open ) );
		register_rest_route( PMCPP_REST_NS, '/oauth/register', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'route_register' ), 'permission_callback' => $open ) );
		register_rest_route( PMCPP_REST_NS, '/oauth/authorize', array( 'methods' => 'GET, POST', 'callback' => array( __CLASS__, 'route_authorize' ), 'permission_callback' => $open ) );
		register_rest_route( PMCPP_REST_NS, '/oauth/token', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'route_token' ), 'permission_callback' => $open ) );
		register_rest_route( PMCPP_REST_NS, '/oauth/revoke', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'route_revoke' ), 'permission_callback' => $open ) );
	}

	/* ------------------------------------------------------------------ */
	/* Clients                                                             */
	/* ------------------------------------------------------------------ */

	public static function clients() {
		$c = get_option( self::CLIENTS_OPTION, array() );
		return is_array( $c ) ? $c : array();
	}

	public static function get_client( $client_id ) {
		$clients = self::clients();
		return isset( $clients[ $client_id ] ) ? $clients[ $client_id ] : null;
	}

	public static function redirect_allowed( $uri ) {
		$parts = wp_parse_url( $uri );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) || ! empty( $parts['fragment'] ) ) {
			return false;
		}
		$host = strtolower( $parts['host'] );
		$local = in_array( $host, array( 'localhost', '127.0.0.1' ), true );
		if ( 'https' !== $parts['scheme'] && ! ( $local && 'http' === $parts['scheme'] ) ) {
			return false;
		}
		foreach ( PMCPP_Settings::redirect_hosts() as $allowed ) {
			if ( $host === $allowed || substr( $host, -strlen( '.' . $allowed ) ) === '.' . $allowed ) {
				return true;
			}
		}
		return false;
	}

	public static function route_register( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = $request->get_body_params();
		}
		$uris = isset( $body['redirect_uris'] ) ? (array) $body['redirect_uris'] : array();
		if ( empty( $uris ) ) {
			return self::oauth_error( 'invalid_redirect_uri', 'redirect_uris est obligatoire.', 400 );
		}
		foreach ( $uris as $uri ) {
			if ( ! is_string( $uri ) || ! self::redirect_allowed( $uri ) ) {
				return self::oauth_error( 'invalid_redirect_uri', 'Adresse de retour non autorisée : ' . ( is_string( $uri ) ? $uri : '?' ) . '. Ajoutez son domaine dans Réglages > Pont MCP+.', 400 );
			}
		}
		$method    = isset( $body['token_endpoint_auth_method'] ) ? (string) $body['token_endpoint_auth_method'] : 'none';
		$client_id = 'pmcpp_' . wp_generate_password( 24, false, false );
		$client    = array(
			'client_id'                  => $client_id,
			'client_name'                => isset( $body['client_name'] ) ? sanitize_text_field( $body['client_name'] ) : 'Client MCP',
			'redirect_uris'              => array_values( $uris ),
			'token_endpoint_auth_method' => in_array( $method, array( 'client_secret_post', 'client_secret_basic' ), true ) ? $method : 'none',
			'created'                    => time(),
		);
		$response = $client;
		if ( 'none' !== $client['token_endpoint_auth_method'] ) {
			$secret                    = wp_generate_password( 40, false, false );
			$client['secret_hash']     = hash( 'sha256', $secret );
			$response['client_secret'] = $secret;
			$response['client_secret_expires_at'] = 0;
		}
		$clients               = self::clients();
		$clients[ $client_id ] = $client;
		update_option( self::CLIENTS_OPTION, $clients, false );

		unset( $response['created'] );
		$response['client_id_issued_at'] = $client['created'];
		$response['grant_types']         = array( 'authorization_code', 'refresh_token' );
		$response['response_types']      = array( 'code' );
		return new WP_REST_Response( $response, 201 );
	}

	/* ------------------------------------------------------------------ */
	/* Autorisation (écran de consentement dans WordPress)                 */
	/* ------------------------------------------------------------------ */

	public static function route_authorize( WP_REST_Request $request ) {
		$p = array();
		foreach ( array( 'response_type', 'client_id', 'redirect_uri', 'state', 'code_challenge', 'code_challenge_method', 'scope', 'resource' ) as $k ) {
			$p[ $k ] = (string) $request->get_param( $k );
		}

		$client = self::get_client( $p['client_id'] );
		if ( ! $client ) {
			self::render_page( 'Client inconnu', '<p>Ce client n’est pas enregistré. Supprimez puis ajoutez de nouveau le connecteur dans Claude.</p>' );
		}
		if ( ! in_array( $p['redirect_uri'], $client['redirect_uris'], true ) ) {
			self::render_page( 'Adresse de retour invalide', '<p>L’adresse de retour ne correspond pas à celle enregistrée par le client.</p>' );
		}
		if ( 'code' !== $p['response_type'] ) {
			self::redirect_with( $p['redirect_uri'], array( 'error' => 'unsupported_response_type', 'state' => $p['state'] ) );
		}
		if ( '' === $p['code_challenge'] || 'S256' !== $p['code_challenge_method'] ) {
			self::redirect_with( $p['redirect_uri'], array( 'error' => 'invalid_request', 'error_description' => 'PKCE S256 obligatoire', 'state' => $p['state'] ) );
		}

		// L'API REST ignore le cookie de connexion sans nonce : on le valide nous-mêmes.
		$user_id = wp_validate_auth_cookie( '', 'logged_in' );
		if ( ! $user_id ) {
			$here = add_query_arg( array_map( 'rawurlencode', array_filter( $p ) ), rest_url( PMCPP_REST_NS . '/oauth/authorize' ) );
			wp_safe_redirect( wp_login_url( $here ) );
			exit;
		}
		wp_set_current_user( $user_id );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			self::render_page( 'Accès refusé', '<p>Seul un administrateur du site peut autoriser ce connecteur.</p>' );
		}

		if ( 'POST' === $request->get_method() ) {
			if ( ! wp_verify_nonce( (string) $request->get_param( '_pmcpp_nonce' ), 'pmcpp_authorize_' . $p['client_id'] ) ) {
				self::render_page( 'Session expirée', '<p>Le formulaire a expiré. Relancez la connexion depuis Claude.</p>' );
			}
			if ( 'allow' !== $request->get_param( 'decision' ) ) {
				self::redirect_with( $p['redirect_uri'], array( 'error' => 'access_denied', 'state' => $p['state'] ) );
			}
			$code = wp_generate_password( 48, false, false );
			set_transient(
				'pmcpp_code_' . hash( 'sha256', $code ),
				array(
					'client_id'      => $p['client_id'],
					'redirect_uri'   => $p['redirect_uri'],
					'code_challenge' => $p['code_challenge'],
					'user_id'        => $user_id,
					'resource'       => $p['resource'],
				),
				self::CODE_TTL
			);
			PMCPP_Log::add( 'oauth', 'Connecteur autorisé pour « ' . $client['client_name'] . ' »', array( 'client_id' => $p['client_id'] ) );
			self::redirect_with( $p['redirect_uri'], array( 'code' => $code, 'state' => $p['state'] ) );
		}

		$user   = wp_get_current_user();
		$hidden = '';
		foreach ( $p as $k => $v ) {
			$hidden .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		$host = wp_parse_url( $p['redirect_uri'], PHP_URL_HOST );
		$html = '<p><strong>' . esc_html( $client['client_name'] ) . '</strong> (' . esc_html( $host ) . ') demande l’accès au site <strong>'
			. esc_html( get_bloginfo( 'name' ) ) . '</strong> au nom de <strong>' . esc_html( $user->display_name ) . '</strong>.</p>'
			. '<p>Niveau d’accès accordé : <strong>' . esc_html( PMCPP_Settings::LEVELS[ PMCPP_Settings::access_level() ] ) . '</strong>.<br>'
			. '<small>Modifiable dans Réglages &gt; Pont MCP+. Toutes les actions sont journalisées et l’accès peut être révoqué à tout moment.</small></p>'
			. '<form method="post" action="' . esc_url( rest_url( PMCPP_REST_NS . '/oauth/authorize' ) ) . '">' . $hidden
			. wp_nonce_field( 'pmcpp_authorize_' . $p['client_id'], '_pmcpp_nonce', false, false )
			. '<p><button class="button button-primary" name="decision" value="allow">Autoriser</button> '
			. '<button class="button" name="decision" value="deny">Refuser</button></p></form>';
		self::render_page( 'Autoriser Claude', $html );
	}

	private static function redirect_with( $uri, array $args ) {
		$args = array_filter( $args, 'strlen' );
		// wp_redirect (et non wp_safe_redirect) : l'adresse a été validée à l'enregistrement du client.
		wp_redirect( add_query_arg( array_map( 'rawurlencode', $args ), $uri ) );
		exit;
	}

	private static function render_page( $title, $body ) {
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Frame-Options: DENY' );
		echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'
			. esc_html( $title ) . '</title><style>body{font:16px/1.5 -apple-system,Segoe UI,Roboto,sans-serif;background:#f0f0f1;margin:0;padding:40px 16px}'
			. '.box{max-width:520px;margin:auto;background:#fff;padding:24px 28px;border-radius:8px;box-shadow:0 1px 3px rgba(0,0,0,.1)}'
			. '.button{font-size:15px;padding:8px 18px;border-radius:4px;border:1px solid #2271b1;background:#fff;color:#2271b1;cursor:pointer}'
			. '.button-primary{background:#2271b1;color:#fff}</style></head><body><div class="box"><h1>' . esc_html( $title ) . '</h1>' . $body . '</div></body></html>';
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Jetons                                                              */
	/* ------------------------------------------------------------------ */

	private static function oauth_error( $code, $desc, $status = 400 ) {
		$r = new WP_REST_Response( array( 'error' => $code, 'error_description' => $desc ), $status );
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	private static function client_credentials( WP_REST_Request $request ) {
		$id     = (string) $request->get_param( 'client_id' );
		$secret = (string) $request->get_param( 'client_secret' );
		$auth   = self::authorization_header( $request );
		if ( 0 === stripos( $auth, 'Basic ' ) ) {
			$decoded = base64_decode( substr( $auth, 6 ) );
			if ( false !== $decoded && false !== strpos( $decoded, ':' ) ) {
				list( $id, $secret ) = array_map( 'rawurldecode', explode( ':', $decoded, 2 ) );
			}
		}
		return array( $id, $secret );
	}

	private static function check_client( $client, $secret ) {
		if ( ! $client ) {
			return false;
		}
		if ( 'none' === $client['token_endpoint_auth_method'] ) {
			return true;
		}
		return isset( $client['secret_hash'] ) && hash_equals( $client['secret_hash'], hash( 'sha256', $secret ) );
	}

	public static function route_token( WP_REST_Request $request ) {
		list( $client_id, $secret ) = self::client_credentials( $request );
		$client = self::get_client( $client_id );
		if ( ! self::check_client( $client, $secret ) ) {
			return self::oauth_error( 'invalid_client', 'Client inconnu ou secret invalide.', 401 );
		}
		$grant = (string) $request->get_param( 'grant_type' );

		if ( 'authorization_code' === $grant ) {
			$code = (string) $request->get_param( 'code' );
			$key  = 'pmcpp_code_' . hash( 'sha256', $code );
			$data = get_transient( $key );
			delete_transient( $key ); // Usage unique.
			if ( ! $data || $data['client_id'] !== $client_id ) {
				return self::oauth_error( 'invalid_grant', 'Code invalide ou expiré.' );
			}
			if ( (string) $request->get_param( 'redirect_uri' ) !== $data['redirect_uri'] ) {
				return self::oauth_error( 'invalid_grant', 'redirect_uri ne correspond pas.' );
			}
			$verifier  = (string) $request->get_param( 'code_verifier' );
			$challenge = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
			if ( '' === $verifier || ! hash_equals( $data['code_challenge'], $challenge ) ) {
				return self::oauth_error( 'invalid_grant', 'Vérification PKCE échouée.' );
			}
			return self::issue_tokens( $client_id, (int) $data['user_id'] );
		}

		if ( 'refresh_token' === $grant ) {
			$tokens = self::tokens();
			$hash   = hash( 'sha256', (string) $request->get_param( 'refresh_token' ) );
			if ( empty( $tokens[ $hash ] ) || 'refresh' !== $tokens[ $hash ]['type'] || $tokens[ $hash ]['client_id'] !== $client_id || $tokens[ $hash ]['expires'] < time() ) {
				return self::oauth_error( 'invalid_grant', 'Jeton de renouvellement invalide.' );
			}
			$user_id = (int) $tokens[ $hash ]['user_id'];
			unset( $tokens[ $hash ] ); // Rotation.
			self::save_tokens( $tokens );
			return self::issue_tokens( $client_id, $user_id );
		}

		return self::oauth_error( 'unsupported_grant_type', 'grant_type non pris en charge.' );
	}

	public static function route_revoke( WP_REST_Request $request ) {
		$tokens = self::tokens();
		$hash   = hash( 'sha256', (string) $request->get_param( 'token' ) );
		if ( isset( $tokens[ $hash ] ) ) {
			unset( $tokens[ $hash ] );
			self::save_tokens( $tokens );
		}
		return new WP_REST_Response( null, 200 );
	}

	public static function tokens() {
		$t = get_option( self::TOKENS_OPTION, array() );
		return is_array( $t ) ? $t : array();
	}

	private static function save_tokens( array $tokens ) {
		$now = time();
		foreach ( $tokens as $h => $t ) {
			if ( $t['expires'] < $now ) {
				unset( $tokens[ $h ] );
			}
		}
		update_option( self::TOKENS_OPTION, $tokens, false );
	}

	private static function issue_tokens( $client_id, $user_id ) {
		$access  = wp_generate_password( 64, false, false );
		$refresh = wp_generate_password( 64, false, false );
		$tokens  = self::tokens();
		$now     = time();
		$tokens[ hash( 'sha256', $access ) ]  = array( 'type' => 'access', 'client_id' => $client_id, 'user_id' => $user_id, 'expires' => $now + self::ACCESS_TTL, 'created' => $now );
		$tokens[ hash( 'sha256', $refresh ) ] = array( 'type' => 'refresh', 'client_id' => $client_id, 'user_id' => $user_id, 'expires' => $now + self::REFRESH_TTL, 'created' => $now );
		self::save_tokens( $tokens );
		$r = new WP_REST_Response(
			array(
				'access_token'  => $access,
				'token_type'    => 'Bearer',
				'expires_in'    => self::ACCESS_TTL,
				'refresh_token' => $refresh,
				'scope'         => 'mcp',
			)
		);
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	/** Révoque tous les jetons d'un client (page de réglages). */
	public static function revoke_client( $client_id ) {
		$tokens = self::tokens();
		foreach ( $tokens as $h => $t ) {
			if ( $t['client_id'] === $client_id ) {
				unset( $tokens[ $h ] );
			}
		}
		self::save_tokens( $tokens );
		$clients = self::clients();
		unset( $clients[ $client_id ] );
		update_option( self::CLIENTS_OPTION, $clients, false );
	}

	/* ------------------------------------------------------------------ */
	/* Validation des requêtes MCP                                         */
	/* ------------------------------------------------------------------ */

	/** Lit l'en-tête Authorization, y compris quand Apache/LiteSpeed le masque. */
	public static function authorization_header( WP_REST_Request $request = null ) {
		$candidates = array();
		if ( $request ) {
			$candidates[] = $request->get_header( 'authorization' );
		}
		foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION', 'REDIRECT_REDIRECT_HTTP_AUTHORIZATION' ) as $k ) {
			if ( ! empty( $_SERVER[ $k ] ) ) {
				$candidates[] = wp_unslash( $_SERVER[ $k ] );
			}
		}
		if ( function_exists( 'getallheaders' ) ) {
			foreach ( (array) getallheaders() as $name => $value ) {
				if ( 'authorization' === strtolower( $name ) ) {
					$candidates[] = $value;
				}
			}
		}
		foreach ( $candidates as $c ) {
			if ( is_string( $c ) && '' !== trim( $c ) ) {
				return trim( $c );
			}
		}
		return '';
	}

	/**
	 * Authentifie une requête MCP. Renvoie l'identifiant de l'utilisateur ou 0.
	 */
	public static function authenticate( WP_REST_Request $request ) {
		$auth = self::authorization_header( $request );
		if ( 0 !== stripos( $auth, 'Bearer ' ) ) {
			return 0;
		}
		$hash   = hash( 'sha256', trim( substr( $auth, 7 ) ) );
		$tokens = self::tokens();
		if ( empty( $tokens[ $hash ] ) || 'access' !== $tokens[ $hash ]['type'] || $tokens[ $hash ]['expires'] < time() ) {
			return 0;
		}
		$user = get_user_by( 'id', (int) $tokens[ $hash ]['user_id'] );
		if ( ! $user || ! user_can( $user, self::CAPABILITY ) ) {
			return 0;
		}
		return (int) $user->ID;
	}

	public static function unauthorized_response() {
		$r = new WP_REST_Response( array( 'error' => 'invalid_token', 'error_description' => 'Authentification requise.' ), 401 );
		$r->header( 'WWW-Authenticate', 'Bearer resource_metadata="' . self::resource_metadata_url() . '"' );
		return $r;
	}

	/** Règle .htaccess pour transmettre l'en-tête Authorization à PHP (Apache / LiteSpeed). */
	public static function write_htaccess_rule() {
		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}
		$file = ABSPATH . '.htaccess';
		if ( file_exists( $file ) && is_writable( $file ) ) {
			return insert_with_markers( $file, 'Pont MCP+', array(
				'<IfModule mod_setenvif.c>',
				'SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1',
				'</IfModule>',
			) );
		}
		return false;
	}
}
