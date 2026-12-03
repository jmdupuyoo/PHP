<?php
/**
 * Vérification des liens externes depuis le serveur du site (requêtes en parallèle).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PMCPP_Links {

	const MAX_PER_CALL = 40;

	/** Indices de domaine expiré, parqué ou à vendre. */
	const PARKED_HINTS = array(
		'domain is for sale', 'this domain is for sale', 'buy this domain', 'domain may be for sale', 'domaine est à vendre',
		'ce nom de domaine', 'nom de domaine à vendre', 'nom de domaine est disponible', 'domaine est disponible', 'webexpire', 'domain has expired', 'domaine a expiré', 'domaine expiré',
		'parked free', 'parkingcrew', 'sedoparking', 'sedo.com', 'hugedomains', 'dan.com', 'afternic', 'bodis.com',
		'domain parking', 'site en construction', 'website coming soon', 'under construction', 'account suspended',
		'compte suspendu', 'this site can’t be reached', 'default web site page', 'welcome to nginx', 'it works!',
		'domain for sale', 'domain name for sale', 'premium domain', 'make an offer', 'faire une offre pour ce domaine',
		'acheter ce nom de domaine', 'ce domaine est en vente', 'dovendi', 'domainmarket', 'atom.com/name', 'squadhelp',
		'site en cours de construction', 'page par défaut', 'hostinger horizons', 'parked domain', 'domaine parqué',
	);

	/**
	 * Domaine racheté pour un tout autre usage (casino, paris, crédit…) : le site affiché n'a plus rien à voir
	 * avec l'organisme, même si la page répond normalement.
	 */
	const HIJACK_HINTS = array(
		'casino en ligne', 'casino online', 'online casino', 'meilleurs casinos', 'paris sportifs', 'sports betting',
		'machines à sous', 'slot gacor', 'judi online', 'bonus sans dépôt', 'free spins', 'tours gratuits', 'poker en ligne',
		'crypto casino', 'betting sites', 'escort', 'viagra', 'cialis', 'prêt rapide', 'payday loan',
	);

	/** Titres qui trahissent un site vide ou une page par défaut. */
	const EMPTY_TITLE_HINTS = array(
		'bonjour tout le monde', 'hello world', 'just another wordpress site', 'un site utilisant wordpress',
		'coming soon', 'bientôt disponible', 'en construction', 'index of /', 'est à vendre', 'is for sale', 'nom de domaine',
	);

	/** Mots trop courants pour juger qu'une page correspond à un organisme. */
	const STOPWORDS = array(
		'association', 'associations', 'syndicat', 'societe', 'federation', 'groupement', 'union', 'centre', 'ecole', 'ecoles',
		'formation', 'formations', 'departement', 'departemental', 'departementale', 'regional', 'regionale', 'national',
		'nationale', 'pays', 'region', 'canton', 'province', 'avec', 'pour', 'dans', 'sous', 'leur', 'leurs', 'notre', 'votre',
		'site', 'page', 'accueil', 'officiel', 'france', 'cours', 'stage', 'stages', 'des', 'les', 'aux', 'une',
		'asbl', 'sarl', 'gaec', 'earl', 'sas', 'eurl', 'scop', 'the', 'and',
	);

	/** Taille téléchargée au maximum, et taille gardée pour l'analyse une fois les scripts retirés. */
	const MAX_DOWNLOAD = 2000000;
	const MAX_BODY     = 200000;

	const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36 PontMCPPlus-LinkCheck';

	/**
	 * Vérifie une liste d'URL.
	 *
	 * @param string[] $urls URL à vérifier.
	 * @return array Résultat par URL.
	 */
	public static function check( array $urls, array $expect = array() ) {
		$urls = array_values( array_unique( array_filter( array_map( 'trim', $urls ) ) ) );
		if ( count( $urls ) > self::MAX_PER_CALL ) {
			PMCPP_Tools::fail( 'Au maximum ' . self::MAX_PER_CALL . ' liens par appel (reçus : ' . count( $urls ) . '). Utilisez offset/limit.' );
		}
		$timeout = max( 3, min( 30, (int) PMCPP_Settings::get( 'link_timeout' ) ) );
		$raw     = self::fetch_all( $urls, $timeout );
		$out     = array();
		foreach ( $urls as $i => $url ) {
			$out[] = self::analyse( $url, $raw[ $i ], isset( $expect[ $url ] ) ? (array) $expect[ $url ] : array() );
		}
		return $out;
	}

	/** Lance les requêtes (en parallèle si la bibliothèque Requests le permet). */
	private static function fetch_all( array $urls, $timeout ) {
		$results = array();
		$class   = class_exists( '\WpOrg\Requests\Requests' ) ? '\WpOrg\Requests\Requests' : ( class_exists( 'Requests' ) ? 'Requests' : null );
		$valid   = array();
		foreach ( $urls as $i => $url ) {
			if ( ! self::is_valid( $url ) ) {
				$results[ $i ] = array( 'error' => 'URL mal formée', 'verdict' => 'invalide' );
			} elseif ( ! wp_http_validate_url( $url ) ) {
				$host = (string) wp_parse_url( $url, PHP_URL_HOST );
				$ips  = gethostbynamel( $host );
				$results[ $i ] = $ips
					? array( 'error' => 'Adresse non publique (réseau local) : non vérifiée', 'verdict' => 'invalide' )
					: array( 'error' => 'Le domaine « ' . $host . ' » n’existe plus (aucune réponse DNS) : organisme fermé, ou site déplacé vers un autre domaine.', 'verdict' => 'domaine_inexistant' );
			} else {
				$valid[ $i ] = $url;
			}
		}
		if ( $class && method_exists( $class, 'request_multiple' ) && $valid ) {
			$requests = array();
			foreach ( $valid as $i => $url ) {
				$requests[ $i ] = array(
					'url'     => $url,
					'type'    => 'GET',
					'headers' => array( 'Accept' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.8', 'Accept-Language' => 'fr-FR,fr;q=0.9,en;q=0.5' ),
				);
			}
			$options = array(
				'timeout'          => $timeout,
				'connect_timeout'  => min( 10, $timeout ),
				'follow_redirects' => true,
				'redirects'        => 8,
				'useragent'        => self::UA,
				'verify'           => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
			);
			try {
				$responses = call_user_func( array( $class, 'request_multiple' ), $requests, $options );
				foreach ( $responses as $i => $resp ) {
					if ( $resp instanceof Exception ) {
						$results[ $i ] = array( 'error' => $resp->getMessage() );
					} else {
						$results[ $i ] = array(
							'status'    => (int) $resp->status_code,
							'final_url' => (string) $resp->url,
							'body'      => self::slim_body( (string) $resp->body ),
							'redirects' => (int) $resp->redirects,
						);
					}
				}
			} catch ( Exception $e ) {
				$class = null; // Repli séquentiel.
			}
		}
		// Certificat expiré ou invalide : on relit la page sans vérification pour juger de son contenu.
		foreach ( $valid as $i => $url ) {
			if ( isset( $results[ $i ]['error'] ) && preg_match( '/ssl|certificate|certificat/i', $results[ $i ]['error'] ) ) {
				$ssl_error = $results[ $i ]['error'];
				$resp      = wp_safe_remote_get( $url, array( 'timeout' => $timeout, 'redirection' => 8, 'user-agent' => self::UA, 'limit_response_size' => self::MAX_DOWNLOAD, 'sslverify' => false ) );
				if ( ! is_wp_error( $resp ) ) {
					$final = $url;
					if ( isset( $resp['http_response'] ) && is_object( $resp['http_response'] ) && method_exists( $resp['http_response'], 'get_response_object' ) ) {
						$final = $resp['http_response']->get_response_object()->url;
					}
					$results[ $i ] = array(
						'status'    => (int) wp_remote_retrieve_response_code( $resp ),
						'final_url' => $final,
						'body'      => self::slim_body( (string) wp_remote_retrieve_body( $resp ) ),
						'redirects' => $final !== $url ? 1 : 0,
						'ssl_error' => $ssl_error,
					);
				}
			}
		}
		foreach ( $valid as $i => $url ) {
			if ( isset( $results[ $i ] ) ) {
				continue;
			}
			$resp = wp_safe_remote_get( $url, array(
				'timeout'             => $timeout,
				'redirection'         => 8,
				'user-agent'          => self::UA,
				'limit_response_size' => self::MAX_DOWNLOAD,
			) );
			if ( is_wp_error( $resp ) ) {
				$results[ $i ] = array( 'error' => $resp->get_error_message() );
				continue;
			}
			$final = $url;
			if ( isset( $resp['http_response'] ) && is_object( $resp['http_response'] ) && method_exists( $resp['http_response'], 'get_response_object' ) ) {
				$final = $resp['http_response']->get_response_object()->url;
			}
			$results[ $i ] = array(
				'status'    => (int) wp_remote_retrieve_response_code( $resp ),
				'final_url' => $final,
				'body'      => self::slim_body( (string) wp_remote_retrieve_body( $resp ) ),
				'redirects' => $final !== $url ? 1 : 0,
			);
		}
		return $results;
	}

	/**
	 * Allège une page avant analyse : retire le contenu des scripts, styles et SVG (souvent des
	 * centaines de Ko en tête des sites Wix, Squarespace…), puis garde 200 000 caractères.
	 * Sans cela, le texte visible de ces sites était coupé et l'organisme semblait absent.
	 * Recherche par strpos plutôt que par expression régulière : pas de limite PCRE sur les grosses pages.
	 */
	public static function slim_body( $html ) {
		$out = '';
		$pos = 0;
		$len = strlen( $html );
		while ( $pos < $len && strlen( $out ) < self::MAX_BODY ) {
			$next = false;
			$tag  = '';
			foreach ( array( 'script', 'style', 'svg' ) as $t ) {
				$p = stripos( $html, '<' . $t, $pos );
				if ( false !== $p && ( false === $next || $p < $next ) ) {
					$c = isset( $html[ $p + strlen( $t ) + 1 ] ) ? $html[ $p + strlen( $t ) + 1 ] : '';
					if ( '' === $c || false !== strpos( " \t\r\n>/", $c ) ) {
						$next = $p;
						$tag  = $t;
					}
				}
			}
			if ( false === $next ) {
				$out .= substr( $html, $pos );
				break;
			}
			$out .= substr( $html, $pos, $next - $pos ) . ' ';
			$end  = stripos( $html, '</' . $tag, $next );
			if ( false === $end ) {
				break;
			}
			$close = strpos( $html, '>', $end );
			$pos   = false === $close ? $len : $close + 1;
		}
		return substr( $out, 0, self::MAX_BODY );
	}

	/** Contrôle syntaxique d'une URL http(s), sans requête réseau. */
	public static function is_valid( $url ) {
		$parts = wp_parse_url( (string) $url );
		return ! empty( $parts['host'] ) && ! empty( $parts['scheme'] ) && in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true )
			&& false !== filter_var( $url, FILTER_VALIDATE_URL ) && false !== strpos( $parts['host'], '.' );
	}

	private static function host( $url ) {
		$h = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return preg_replace( '/^www\./', '', $h );
	}

	/** Interprète une réponse et produit un verdict lisible. */
	/**
	 * Mots significatifs d'un nom d'organisme (pour vérifier que la page liée en parle bien).
	 *
	 * @return string[]
	 */
	public static function keywords( $text ) {
		$t     = strtolower( remove_accents( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) ) );
		$words = preg_split( '/[^a-z0-9]+/', $t, -1, PREG_SPLIT_NO_EMPTY );
		$out   = array();
		$init  = '';
		foreach ( $words as $w ) {
			// Mots de 3 lettres et plus (« efp », « sam »), ou sigles avec chiffres (« api82 », « gdsa29 »).
			if ( ( strlen( $w ) >= 3 || preg_match( '/[a-z][0-9]|[0-9][a-z]/', $w ) ) && ! in_array( $w, self::STOPWORDS, true ) ) {
				$out[] = $w;
			}
			if ( ! in_array( $w, array( 'd', 'de', 'des', 'du', 'la', 'le', 'les', 'l', 'et', 'en', 'au', 'aux', 'a' ), true ) && ! ctype_digit( $w ) ) {
				$init .= $w[0];
			}
		}
		// Sigle formé des initiales (« Fédération royale provinciale liégeoise d'apiculture » → frpla).
		if ( strlen( $init ) >= 3 && strlen( $init ) <= 8 ) {
			$out[] = $init;
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Indices de domaine détourné présents dans le texte, en mots entiers : « cialis » ne doit pas être trouvé
	 * dans « spécialisation », ni « escort » dans « escorte ».
	 *
	 * @param string $lower Texte de la page en minuscules.
	 * @return string[] Indices trouvés.
	 */
	public static function hijack_hints( $lower ) {
		$found = array();
		foreach ( self::HIJACK_HINTS as $hint ) {
			$hit = preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( $hint, '/' ) . '(?![\p{L}\p{N}])/u', $lower );
			if ( false === $hit ) {
				// Page mal encodée (UTF-8 invalide) : limites de mots à l'octet, les lettres accentuées comptent comme lettres.
				$hit = preg_match( '/(?<![a-z0-9\x80-\xff])' . preg_quote( $hint, '/' ) . '(?![a-z0-9\x80-\xff])/', $lower );
			}
			if ( $hit ) {
				$found[] = $hint;
			}
		}
		return $found;
	}

	/** La page (texte, titre ou nom de domaine) cite-t-elle l'un des mots attendus ? */
	private static function mentions( array $expect, $text, array $hosts ) {
		$text  = str_replace( '.', '', $text ); // « F.R.P.L.A. » → « frpla »
		$found = array();
		foreach ( $expect as $kw ) {
			$hit = strlen( $kw ) >= 5 ? false !== strpos( $text, $kw ) : (bool) preg_match( '/\b' . preg_quote( $kw, '/' ) . '\b/', $text );
			foreach ( $hosts as $h ) {
				$hit = $hit || false !== strpos( str_replace( '-', '', $h ), $kw );
			}
			if ( $hit ) {
				$found[] = $kw;
			}
		}
		return $found;
	}

	private static function analyse( $url, array $r, array $expect = array() ) {
		$res = array( 'url' => $url );
		if ( isset( $r['error'] ) ) {
			$res['verdict'] = isset( $r['verdict'] ) ? $r['verdict'] : 'injoignable';
			$res['detail']  = $r['error'];
			return $res;
		}
		$res['status'] = $r['status'];
		if ( $r['final_url'] && untrailingslashit( $r['final_url'] ) !== untrailingslashit( $url ) ) {
			$res['final_url'] = $r['final_url'];
		}
		$title = '';
		if ( preg_match( '#<title[^>]*>(.*?)</title>#is', $r['body'], $m ) ) {
			$title = trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES, 'UTF-8' ) ) );
			$res['title'] = mb_substr( $title, 0, 160 );
		}
		$domain_changed = isset( $res['final_url'] ) && self::host( $res['final_url'] ) !== self::host( $url );
		$lower          = mb_strtolower( mb_substr( wp_strip_all_tags( $r['body'] ), 0, 20000 ) . ' ' . $title );
		$parked         = array();
		foreach ( self::PARKED_HINTS as $hint ) {
			if ( false !== strpos( $lower, $hint ) ) {
				$parked[] = $hint;
			}
		}
		$hijack = self::hijack_hints( $lower );
		$ltitle      = mb_strtolower( $title );
		$empty_title = array();
		foreach ( self::EMPTY_TITLE_HINTS as $hint ) {
			if ( '' !== $ltitle && false !== strpos( $ltitle, $hint ) ) {
				$empty_title[] = $hint;
			}
		}
		// « domain »/« à vendre » dans un titre ne suffit pas seuls si le titre parle aussi de l'organisme.
		$text_norm = strtolower( remove_accents( $lower ) );
		$matched   = $expect ? self::mentions( $expect, $text_norm, array( self::host( $url ), self::host( isset( $res['final_url'] ) ? $res['final_url'] : $url ) ) ) : array();
		// « Bientôt disponible », « en construction »… ne suffisent pas si la page parle bien de l'organisme.
		// Un titre « … est à vendre » ou « nom de domaine », lui, cite souvent le domaine lui-même : toujours suspect.
		if ( $empty_title && $expect && $matched && ! array_diff( $empty_title, array( 'coming soon', 'bientôt disponible', 'en construction' ) ) ) {
			$empty_title = array();
		}
		$visible_text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( preg_replace( '#<(script|style|noscript)[^>]*>.*?</\1>#is', ' ', $r['body'] ) ) ) );

		$s           = $r['status'];
		$final_host  = self::host( isset( $res['final_url'] ) ? $res['final_url'] : $url );
		$social      = (bool) preg_match( '/(^|\.)(facebook|instagram|linkedin|twitter|x)\.com$/', $final_host );
		$login_wall  = isset( $res['final_url'] ) && preg_match( '#/(login|signin|connexion|auth)\b#i', $res['final_url'] );
		if ( $hijack && ( ! $expect || ! $matched ) ) {
			$res['verdict'] = 'detourne';
			$res['detail']  = 'Le domaine affiche un tout autre site (' . implode( ', ', array_slice( $hijack, 0, 3 ) ) . ') : il a été racheté après l’abandon par l’organisme. Lien à remplacer ou à retirer.';
		} elseif ( ! $parked && ! $empty_title && $s >= 200 && $s < 300 && mb_strlen( $visible_text ) < 1500
			&& preg_match( '/bonjour tout le monde|hello world!|un site utilisant wordpress|just another wordpress site/i', $visible_text ) ) {
			$res['verdict'] = 'suspect';
			$res['detail']  = 'Site vide (WordPress fraîchement installé, page d’exemple « Bonjour tout le monde ») : l’ancien site a disparu.';
		} elseif ( $parked || ( $empty_title && $s >= 200 && $s < 400 ) ) {
			$parked = array_merge( $parked, $empty_title );
			// Quel que soit le code HTTP : une page « domaine à vendre » signifie que le site a disparu.
			$res['verdict'] = 'suspect';
			$res['detail']  = 'Domaine expiré, parqué ou à vendre (' . implode( ', ', array_slice( $parked, 0, 3 ) ) . ') : l’organisme a probablement changé d’adresse ou cessé son activité.';
		} elseif ( $social || $login_wall ) {
			$res['verdict'] = 'a_verifier';
			$res['detail']  = 'Réseau social ou page protégée par une connexion : impossible à vérifier automatiquement. Chercher un site officiel à la place si possible.';
		} elseif ( ! empty( $r['ssl_error'] ) && $s >= 200 && $s < 400 ) {
			$res['verdict'] = 'certificat_invalide';
			$res['detail']  = 'Site en ligne mais certificat HTTPS expiré ou invalide (les visiteurs voient une alerte de sécurité) : site probablement peu entretenu, vérifier que l’organisme est toujours actif. (' . $r['ssl_error'] . ')';
		} elseif ( $s >= 200 && $s < 300 && $expect && ! $matched && mb_strlen( $visible_text ) >= 300 ) {
			// La page répond mais ne cite jamais l'organisme : domaine repris, ou lien vers une page sans rapport.
			$res['verdict'] = 'hors_sujet';
			$res['detail']  = 'La page ne mentionne pas l’organisme (mots cherchés : ' . implode( ', ', array_slice( $expect, 0, 5 ) ) . ') : vérifier qu’il s’agit toujours de son site.';
		} elseif ( $s >= 200 && $s < 300 ) {
			if ( $domain_changed ) {
				$res['verdict'] = 'redirige_ailleurs';
				$res['detail']  = 'Redirection vers un autre domaine : à vérifier, puis remplacer le lien par l’adresse finale si c’est le même organisme.';
			} elseif ( isset( $res['final_url'] ) ) {
				$res['verdict'] = 'redirige';
				$res['detail']  = 'Redirection sur le même site : le lien peut être mis à jour avec l’adresse finale.';
			} else {
				$res['verdict'] = 'ok';
			}
		} elseif ( $s >= 500 && 503 !== $s && '' !== $title && mb_strlen( $visible_text ) >= 500 && ( ! $expect || $matched ) ) {
			// Le serveur renvoie une erreur mais la page complète s'affiche (WordPress mal configuré, extension en panne…).
			$res['verdict'] = 'erreur_serveur';
			$res['detail']  = 'La page s’affiche normalement pour les visiteurs, mais le serveur renvoie le code HTTP ' . $s . ' (problème technique de son côté). Lien à conserver ; à revérifier plus tard.';
		} elseif ( in_array( $s, array( 401, 403, 429, 503 ), true ) ) {
			$res['verdict'] = 'a_verifier';
			$res['detail']  = 'Le site refuse les robots ou est temporairement indisponible (HTTP ' . $s . ').';
		} elseif ( in_array( $s, array( 404, 410 ), true ) ) {
			$res['verdict'] = 'casse';
			$res['detail']  = 'Page introuvable (HTTP ' . $s . ').';
		} else {
			$res['verdict'] = 'casse';
			$res['detail']  = 'Réponse HTTP ' . $s . '.';
		}
		return $res;
	}

	/** Extrait les liens externes d'un HTML. */
	public static function extract( $html, $external_only = true ) {
		$links = array();
		if ( preg_match_all( '#<a\s[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)</a>#is', (string) $html, $m, PREG_SET_ORDER ) ) {
			$home = self::host( home_url() );
			foreach ( $m as $a ) {
				$href = html_entity_decode( $a[2], ENT_QUOTES, 'UTF-8' );
				if ( ! preg_match( '#^https?://#i', $href ) ) {
					continue;
				}
				if ( $external_only && self::host( $href ) === $home ) {
					continue;
				}
				$links[] = array( 'url' => $href, 'text' => trim( wp_strip_all_tags( $a[3] ) ) );
			}
		}
		return $links;
	}
}
