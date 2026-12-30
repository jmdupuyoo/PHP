<?php
/**
 * Redirections d'adresses (301, 302, 307, 308) et pages retirées (410), appliquées par le site lui-même.
 * Stockées dans une option ; les compteurs de visites sont dans une option séparée, non chargée à chaque page.
 * Règles par motif (source contenant « * ») : appliquées seulement si l'adresse demandée n'existe pas (404),
 * après les règles exactes. Le motif le plus précis l'emporte. Un « * » dans la destination reprend la partie capturée.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PMCPP_Redirects {

	const OPTION      = 'pmcpp_redirects';
	const HITS_OPTION = 'pmcpp_redirect_hits';
	const CODES       = array( 301, 302, 307, 308, 410 );
	const RESERVED    = array( '/wp-admin', '/wp-json', '/wp-login.php', '/wp-content', '/wp-includes', '/xmlrpc.php', '/.well-known' );

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_redirect' ), 0 );
	}

	/** Toutes les redirections, indexées par chemin source normalisé. */
	public static function all() {
		$r = get_option( self::OPTION, array() );
		return is_array( $r ) ? $r : array();
	}

	private static function save( array $redirects ) {
		ksort( $redirects );
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, $redirects, '', true );
		} else {
			update_option( self::OPTION, $redirects, true );
		}
	}

	private static function host( $url ) {
		$h = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return preg_replace( '/^www\./', '', $h );
	}

	/** Normalise un chemin : décodé, minuscules, « / » initial, sans « / » final, sans paramètres. */
	public static function normalize_path( $path ) {
		$path = (string) $path;
		$path = preg_replace( '/[?#].*$/s', '', $path );
		$path = rawurldecode( $path );
		$path = '/' . ltrim( trim( $path ), '/' );
		$path = preg_replace( '#/{2,}#', '/', $path );
		if ( '/' !== $path ) {
			$path = rtrim( $path, '/' );
		}
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $path, 'UTF-8' ) : strtolower( $path );
	}

	/**
	 * Transforme l'adresse source donnée (URL complète du site ou chemin) en chemin normalisé.
	 *
	 * @throws PMCPP_Tool_Error Adresse invalide.
	 */
	public static function source_path( $source ) {
		$source = trim( (string) $source );
		if ( '' === $source ) {
			PMCPP_Tools::fail( 'Adresse source vide.' );
		}
		if ( preg_match( '#^https?://#i', $source ) ) {
			if ( self::host( $source ) !== self::host( home_url( '/' ) ) ) {
				PMCPP_Tools::fail( 'L’adresse source doit appartenir à ce site (' . home_url( '/' ) . ') : ' . $source );
			}
			$source = (string) wp_parse_url( $source, PHP_URL_PATH );
		}
		$path = self::normalize_path( $source );
		if ( '/' === $path ) {
			PMCPP_Tools::fail( 'La page d’accueil ne peut pas être redirigée.' );
		}
		$home_path = self::normalize_path( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		if ( $path === $home_path ) {
			PMCPP_Tools::fail( 'La page d’accueil ne peut pas être redirigée.' );
		}
		$relative = ( '/' !== $home_path && 0 === strpos( $path, $home_path . '/' ) ) ? substr( $path, strlen( $home_path ) ) : $path;
		foreach ( self::RESERVED as $r ) {
			foreach ( array( $path, $relative ) as $p ) {
				if ( $p === $r || 0 === strpos( $p, $r . '/' ) ) {
					PMCPP_Tools::fail( 'Adresse réservée à WordPress, non redirigeable : ' . $path );
				}
			}
		}
		return $path;
	}

	/**
	 * Adresse de destination absolue (un chemin commençant par « / » est rattaché à ce site).
	 *
	 * @throws PMCPP_Tool_Error Adresse invalide.
	 */
	public static function target_url( $target ) {
		$target = trim( (string) $target );
		if ( '' === $target ) {
			PMCPP_Tools::fail( 'Adresse de destination vide.' );
		}
		if ( '/' === $target[0] && ( ! isset( $target[1] ) || '/' !== $target[1] ) ) {
			$parts  = wp_parse_url( home_url( '/' ) );
			$target = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) . $target;
		}
		// Format seulement : la destination peut ne pas encore répondre (page programmée, nouveau site).
		if ( ! preg_match( '#^https?://[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:\d{1,5})?(/[^\s<>"]*)?$#i', $target ) || '' === esc_url_raw( $target ) ) {
			PMCPP_Tools::fail( 'Adresse de destination invalide (URL complète en http(s):// ou chemin commençant par /) : ' . $target );
		}
		return esc_url_raw( $target );
	}

	/** Chemin normalisé d'une destination si elle est sur ce site, sinon null. */
	private static function local_path( $url ) {
		if ( self::host( $url ) !== self::host( home_url( '/' ) ) ) {
			return null;
		}
		return self::normalize_path( (string) wp_parse_url( $url, PHP_URL_PATH ) );
	}

	/** Vrai si la source est un motif (contient « * »). */
	public static function is_pattern( $path ) {
		return false !== strpos( (string) $path, '*' );
	}

	/** Expression régulière d'un motif : « * » = n'importe quels caractères, y compris « / ». */
	private static function pattern_regex( $pattern ) {
		$parts = array_map( function ( $p ) {
			return preg_quote( $p, '#' );
		}, explode( '*', $pattern ) );
		return '#^' . implode( '(.*)', $parts ) . '$#u';
	}

	/** Précision d'un motif : nombre de caractères fixes (hors « * »). */
	private static function pattern_weight( $pattern ) {
		return strlen( str_replace( '*', '', $pattern ) );
	}

	/**
	 * Vérifie un motif à l'enregistrement : il doit contenir assez de caractères fixes,
	 * et sa destination ne doit pas elle-même correspondre au motif (boucle).
	 */
	private static function check_pattern( $path, $to ) {
		if ( preg_match( '#\*{2,}#', $path ) ) {
			PMCPP_Tools::fail( 'Motif invalide (« ** ») : ' . $path . '. Un seul « * » suffit, il couvre déjà plusieurs niveaux.' );
		}
		$fixed = trim( str_replace( '*', '', $path ), '/.' );
		if ( strlen( $fixed ) < 3 ) {
			PMCPP_Tools::fail( 'Motif trop large : ' . $path . '. Rediriger toutes les pages introuvables vers une même page produit des soft-404 chez Google. Donnez une extension (/*.html) ou un dossier (/ancien-dossier/*).' );
		}
		if ( '' !== $to && false === strpos( $to, '*' ) ) {
			$local = self::local_path( $to );
			if ( null !== $local && preg_match( self::pattern_regex( $path ), $local ) ) {
				PMCPP_Tools::fail( 'Boucle de redirection : la destination ' . $local . ' correspond elle-même au motif ' . $path . '.' );
			}
		}
	}

	/** Cherche la règle par motif la plus précise pour un chemin. Renvoie [ motif, règle, partie capturée ] ou null. */
	public static function match_pattern( $path ) {
		$best = null;
		foreach ( self::all() as $src => $r ) {
			if ( ! self::is_pattern( $src ) || ! preg_match( self::pattern_regex( $src ), $path, $m ) ) {
				continue;
			}
			if ( null === $best || self::pattern_weight( $src ) > self::pattern_weight( $best[0] ) ) {
				$best = array( $src, $r, isset( $m[1] ) ? $m[1] : '' );
			}
		}
		return $best;
	}

	/** Vrai si le chemin demandé relève de WordPress lui-même (jamais redirigé par un motif). */
	private static function is_reserved( $path ) {
		foreach ( self::RESERVED as $r ) {
			if ( $path === $r || 0 === strpos( $path, $r . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Vérifie qu'une redirection source → cible ne crée pas de boucle, en tenant compte des redirections existantes.
	 * Renvoie la chaîne suivie (chemins), ou échoue.
	 */
	private static function check_loop( $source, $target, array $redirects ) {
		$chain = array( $source );
		$next  = self::local_path( $target );
		while ( null !== $next ) {
			if ( in_array( $next, $chain, true ) ) {
				PMCPP_Tools::fail( 'Boucle de redirection : ' . implode( ' → ', array_merge( $chain, array( $next ) ) ) );
			}
			$chain[] = $next;
			if ( ! isset( $redirects[ $next ] ) || 410 === (int) $redirects[ $next ]['code'] || count( $chain ) > 20 ) {
				break;
			}
			$next = self::local_path( $redirects[ $next ]['to'] );
		}
		return $chain;
	}

	/**
	 * Crée ou remplace une redirection.
	 *
	 * @return array Redirection enregistrée, avec un éventuel avertissement.
	 */
	public static function add( $source, $target, $code = 301, $note = '', $overwrite = false ) {
		$code = (int) ( $code ? $code : 301 );
		if ( ! in_array( $code, self::CODES, true ) ) {
			PMCPP_Tools::fail( 'Code invalide : ' . $code . ' (301, 302, 307, 308 ou 410).' );
		}
		$path      = self::source_path( $source );
		$redirects = self::all();
		if ( isset( $redirects[ $path ] ) && ! $overwrite ) {
			PMCPP_Tools::fail( 'Une redirection existe déjà pour ' . $path . ' (vers ' . $redirects[ $path ]['to'] . '). Utilisez overwrite pour la remplacer.' );
		}
		$to      = '';
		$warning = '';
		$pattern = self::is_pattern( $path );
		if ( 410 !== $code ) {
			$to = self::target_url( $target );
			if ( $pattern ) {
				self::check_pattern( $path, $to );
			} else {
				if ( false !== strpos( $to, '*' ) ) {
					PMCPP_Tools::fail( 'Le « * » dans la destination n’est permis que si la source est un motif.' );
				}
				$chain = self::check_loop( $path, $to, $redirects );
				if ( count( $chain ) > 2 ) {
					$warning = 'Redirection en chaîne : ' . implode( ' → ', $chain ) . '. Mieux vaut viser directement l’adresse finale.';
				}
			}
		} elseif ( $pattern ) {
			self::check_pattern( $path, '' );
		}
		$redirects[ $path ] = array(
			'to'      => $to,
			'code'    => $code,
			'note'    => sanitize_text_field( (string) $note ),
			'created' => current_time( 'mysql' ),
		);
		self::save( $redirects );
		PMCPP_Log::add( 'create_redirect', $path . ' → ' . ( 410 === $code ? '410 (retirée)' : $to . ' (' . $code . ')' ), array( 'source' => $path, 'target' => $to ) );
		$out = array_merge( array( 'source' => $path ), $redirects[ $path ] );
		if ( $pattern ) {
			$out['type'] = 'motif';
			$out['info'] = 'Règle par motif : appliquée seulement aux adresses introuvables (404), après les règles exactes.';
		}
		if ( $warning ) {
			$out['warning'] = $warning;
		}
		// Les redirections existantes qui pointaient vers cette source forment maintenant une chaîne.
		foreach ( $redirects as $p => $r ) {
			if ( $p !== $path && '' !== $r['to'] && self::local_path( $r['to'] ) === $path ) {
				$out['chained_from'][] = $p;
			}
		}
		return $out;
	}

	public static function delete( $source ) {
		$path      = self::source_path( $source );
		$redirects = self::all();
		if ( ! isset( $redirects[ $path ] ) ) {
			PMCPP_Tools::fail( 'Aucune redirection pour ' . $path . '.' );
		}
		$old = $redirects[ $path ];
		unset( $redirects[ $path ] );
		self::save( $redirects );
		$hits = get_option( self::HITS_OPTION, array() );
		if ( is_array( $hits ) && isset( $hits[ $path ] ) ) {
			unset( $hits[ $path ] );
			update_option( self::HITS_OPTION, $hits, false );
		}
		PMCPP_Log::add( 'delete_redirect', $path . ' (vers ' . ( $old['to'] ? $old['to'] : '410' ) . ') supprimée', array( 'source' => $path ) );
		return $path;
	}

	/** Liste lisible, avec compteurs de visites. */
	public static function listing() {
		$hits = get_option( self::HITS_OPTION, array() );
		$out  = array();
		foreach ( self::all() as $path => $r ) {
			$h     = is_array( $hits ) && isset( $hits[ $path ] ) ? $hits[ $path ] : array( 0, '' );
			$out[] = array(
				'source'   => $path,
				'type'     => self::is_pattern( $path ) ? 'motif' : 'exacte',
				'url'      => self::is_pattern( $path ) ? '' : home_url( $path ),
				'target'   => $r['to'],
				'code'     => (int) $r['code'],
				'note'     => $r['note'],
				'created'  => $r['created'],
				'hits'     => (int) $h[0],
				'last_hit' => $h[1],
			);
		}
		return $out;
	}

	/** Chemin de la requête courante, normalisé. */
	public static function request_path() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
		return self::normalize_path( (string) wp_parse_url( 'http://x' . $uri, PHP_URL_PATH ) );
	}

	/** Cherche la redirection d'un chemin. */
	public static function match( $path ) {
		$redirects = self::all();
		return isset( $redirects[ $path ] ) ? $redirects[ $path ] : null;
	}

	/** Destination finale, avec les paramètres de la requête reportés si la destination n'en a pas. */
	public static function destination( array $r, $query ) {
		$to = $r['to'];
		if ( '' !== (string) $query && false === strpos( $to, '?' ) ) {
			$hash = '';
			if ( false !== ( $pos = strpos( $to, '#' ) ) ) {
				$hash = substr( $to, $pos );
				$to   = substr( $to, 0, $pos );
			}
			$to .= '?' . $query . $hash;
		}
		return $to;
	}

	public static function maybe_redirect() {
		if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! self::all() ) {
			return;
		}
		$path = self::request_path();
		$r    = self::match( $path );
		$key  = $path;
		$by   = 'Pont MCP+';
		if ( $r && self::is_pattern( $path ) ) {
			$r = null; // Une adresse contenant « * » n'est jamais une règle exacte.
		}
		if ( ! $r ) {
			// Motifs : seulement pour une adresse introuvable, jamais pour une page existante.
			if ( ! is_404() || self::is_reserved( $path ) ) {
				return;
			}
			$p = self::match_pattern( $path );
			if ( ! $p ) {
				return;
			}
			list( $key, $r, $captured ) = $p;
			if ( false !== strpos( $r['to'], '*' ) ) {
				$r['to'] = str_replace( '*', ltrim( $captured, '/' ), $r['to'] );
			}
			$by = 'Pont MCP+ (motif ' . $key . ')';
		}
		self::count_hit( $key );
		if ( 410 === (int) $r['code'] ) {
			status_header( 410 );
			nocache_headers();
			header( 'Content-Type: text/html; charset=utf-8' );
			echo '<!doctype html><meta charset="utf-8"><title>Page retirée</title><p>Cette page a été retirée. <a href="' . esc_url( home_url( '/' ) ) . '">Retour à l’accueil</a></p>';
			exit;
		}
		$query = isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : '';
		wp_redirect( self::destination( $r, $query ), (int) $r['code'], $by );
		exit;
	}

	private static function count_hit( $path ) {
		$hits = get_option( self::HITS_OPTION, array() );
		if ( ! is_array( $hits ) ) {
			$hits = array();
		}
		$count         = isset( $hits[ $path ] ) ? (int) $hits[ $path ][0] : 0;
		$hits[ $path ] = array( $count + 1, current_time( 'mysql' ) );
		if ( false === get_option( self::HITS_OPTION ) ) {
			add_option( self::HITS_OPTION, $hits, '', false );
		} else {
			update_option( self::HITS_OPTION, $hits, false );
		}
	}
}
