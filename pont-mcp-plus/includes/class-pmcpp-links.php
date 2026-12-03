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
	);

	const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36 PontMCPPlus-LinkCheck';

	/**
	 * Vérifie une liste d'URL.
	 *
	 * @param string[] $urls URL à vérifier.
	 * @return array Résultat par URL.
	 */
	public static function check( array $urls ) {
		$urls = array_values( array_unique( array_filter( array_map( 'trim', $urls ) ) ) );
		if ( count( $urls ) > self::MAX_PER_CALL ) {
			PMCPP_Tools::fail( 'Au maximum ' . self::MAX_PER_CALL . ' liens par appel (reçus : ' . count( $urls ) . '). Utilisez offset/limit.' );
		}
		$timeout = max( 3, min( 30, (int) PMCPP_Settings::get( 'link_timeout' ) ) );
		$raw     = self::fetch_all( $urls, $timeout );
		$out     = array();
		foreach ( $urls as $i => $url ) {
			$out[] = self::analyse( $url, $raw[ $i ] );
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
							'body'      => substr( (string) $resp->body, 0, 200000 ),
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
				$resp      = wp_safe_remote_get( $url, array( 'timeout' => $timeout, 'redirection' => 8, 'user-agent' => self::UA, 'limit_response_size' => 200000, 'sslverify' => false ) );
				if ( ! is_wp_error( $resp ) ) {
					$final = $url;
					if ( isset( $resp['http_response'] ) && is_object( $resp['http_response'] ) && method_exists( $resp['http_response'], 'get_response_object' ) ) {
						$final = $resp['http_response']->get_response_object()->url;
					}
					$results[ $i ] = array(
						'status'    => (int) wp_remote_retrieve_response_code( $resp ),
						'final_url' => $final,
						'body'      => (string) wp_remote_retrieve_body( $resp ),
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
				'limit_response_size' => 200000,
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
				'body'      => (string) wp_remote_retrieve_body( $resp ),
				'redirects' => $final !== $url ? 1 : 0,
			);
		}
		return $results;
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
	private static function analyse( $url, array $r ) {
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

		$s           = $r['status'];
		$final_host  = self::host( isset( $res['final_url'] ) ? $res['final_url'] : $url );
		$social      = (bool) preg_match( '/(^|\.)(facebook|instagram|linkedin|twitter|x)\.com$/', $final_host );
		$login_wall  = isset( $res['final_url'] ) && preg_match( '#/(login|signin|connexion|auth)\b#i', $res['final_url'] );
		if ( $parked ) {
			// Quel que soit le code HTTP : une page « domaine à vendre » signifie que le site a disparu.
			$res['verdict'] = 'suspect';
			$res['detail']  = 'Domaine expiré, parqué ou à vendre (' . implode( ', ', array_slice( $parked, 0, 3 ) ) . ') : l’organisme a probablement changé d’adresse ou cessé son activité.';
		} elseif ( $social || $login_wall ) {
			$res['verdict'] = 'a_verifier';
			$res['detail']  = 'Réseau social ou page protégée par une connexion : impossible à vérifier automatiquement. Chercher un site officiel à la place si possible.';
		} elseif ( ! empty( $r['ssl_error'] ) && $s >= 200 && $s < 400 ) {
			$res['verdict'] = 'certificat_invalide';
			$res['detail']  = 'Site en ligne mais certificat HTTPS expiré ou invalide (les visiteurs voient une alerte de sécurité) : site probablement peu entretenu, vérifier que l’organisme est toujours actif. (' . $r['ssl_error'] . ')';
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
