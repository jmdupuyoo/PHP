<?php
/**
 * Outils : référencement (Yoast, Rank Math, SEOPress, ou méta propres à Pont MCP+ si aucune extension SEO).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PMCPP_SEO {

	const KEYS = array(
		'yoast'    => array( 'title' => '_yoast_wpseo_title', 'description' => '_yoast_wpseo_metadesc', 'keyword' => '_yoast_wpseo_focuskw' ),
		'rankmath' => array( 'title' => 'rank_math_title', 'description' => 'rank_math_description', 'keyword' => 'rank_math_focus_keyword' ),
		'seopress' => array( 'title' => '_seopress_titles_title', 'description' => '_seopress_titles_desc', 'keyword' => '_seopress_analysis_target_kw' ),
		'pontmcp'  => array( 'title' => '_pmcpp_seo_title', 'description' => '_pmcpp_seo_description', 'keyword' => '_pmcpp_seo_keyword' ),
	);

	public static function provider() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			return 'rankmath';
		}
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			return 'seopress';
		}
		return 'pontmcp';
	}

	public static function get( $id ) {
		$keys = self::KEYS[ self::provider() ];
		$out  = array( 'provider' => self::provider() );
		foreach ( $keys as $field => $meta ) {
			$out[ $field ] = (string) get_post_meta( $id, $meta, true );
		}
		return $out;
	}

	public static function set( $id, array $values ) {
		$keys = self::KEYS[ self::provider() ];
		foreach ( $keys as $field => $meta ) {
			if ( isset( $values[ $field ] ) ) {
				update_post_meta( $id, $meta, sanitize_text_field( $values[ $field ] ) );
			}
		}
	}
}

/** Sortie des balises quand aucune extension SEO n'est active. */
class PMCPP_SEO_Output {

	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'head' ), 1 );
		add_filter( 'pre_get_document_title', array( __CLASS__, 'title' ), 20 );
	}

	public static function title( $title ) {
		// Tant que l'ancienne extension Pont MCP est active, c'est elle qui affiche ces balises.
		if ( ! class_exists( 'Pont_MCP_Tools_SEO' ) && 'pontmcp' === PMCPP_SEO::provider() && is_singular() ) {
			$t = get_post_meta( get_queried_object_id(), '_pmcpp_seo_title', true );
			if ( $t ) {
				return $t;
			}
		}
		return $title;
	}

	public static function head() {
		if ( class_exists( 'Pont_MCP_Tools_SEO' ) || 'pontmcp' !== PMCPP_SEO::provider() || ! is_singular() ) {
			return;
		}
		$id   = get_queried_object_id();
		$desc = get_post_meta( $id, '_pmcpp_seo_description', true );
		if ( $desc ) {
			echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
			echo '<meta property="og:description" content="' . esc_attr( $desc ) . '">' . "\n";
		}
		$title = get_post_meta( $id, '_pmcpp_seo_title', true );
		echo '<meta property="og:title" content="' . esc_attr( $title ? $title : get_the_title( $id ) ) . '">' . "\n";
		echo '<meta property="og:url" content="' . esc_url( get_permalink( $id ) ) . '">' . "\n";
		if ( has_post_thumbnail( $id ) ) {
			echo '<meta property="og:image" content="' . esc_url( get_the_post_thumbnail_url( $id, 'large' ) ) . '">' . "\n";
		}
	}
}

PMCPP_Tools::register(
	'get_seo',
	'Titre SEO, méta description et mot-clé principal d’un contenu (via l’extension SEO active, sinon méta propres à Pont MCP+ affichées dans l’en-tête).',
	array( 'id' => array( 'type' => 'integer' ) ),
	array( 'id' ),
	function ( $a ) {
		$p = PMCPP_Tools::get_post( $a['id'] );
		return PMCPP_SEO::get( $p->ID ) + array( 'post_title' => $p->post_title, 'excerpt' => $p->post_excerpt, 'link' => get_permalink( $p ) );
	}
);

PMCPP_Tools::register(
	'update_seo',
	'Modifie le titre SEO (≈ 50-60 caractères), la méta description (≈ 140-160 caractères) et/ou le mot-clé principal d’un contenu.',
	array(
		'id'          => array( 'type' => 'integer' ),
		'title'       => array( 'type' => 'string' ),
		'description' => array( 'type' => 'string' ),
		'keyword'     => array( 'type' => 'string' ),
	),
	array( 'id' ),
	function ( $a ) {
		$p = PMCPP_Tools::get_writable_post( $a['id'] );
		PMCPP_SEO::set( $p->ID, $a );
		PMCPP_Log::add( 'update_seo', 'SEO modifié : ' . $p->post_title, array( 'id' => $p->ID ) );
		return PMCPP_SEO::get( $p->ID );
	},
	'draft'
);

PMCPP_Tools::register(
	'seo_audit',
	'Audit SEO d’un contenu : longueur du titre et de la description, structure des titres, images sans texte alternatif, nombre de mots, liens internes/externes, présence du mot-clé. Sans id : vue d’ensemble des contenus publiés sans méta description.',
	array( 'id' => array( 'type' => 'integer' ), 'type' => array( 'type' => 'string', 'description' => 'Pour la vue d’ensemble : page, post… (défaut : any).' ) ),
	array(),
	function ( $a ) {
		if ( empty( $a['id'] ) ) {
			$posts = get_posts( array( 'post_type' => PMCPP_Tools::arg( $a, 'type', 'any' ), 'post_status' => 'publish', 'numberposts' => 300 ) );
			$rows  = array();
			foreach ( $posts as $p ) {
				$seo = PMCPP_SEO::get( $p->ID );
				$issues = array();
				if ( '' === $seo['description'] ) {
					$issues[] = 'pas de méta description';
				}
				$words = str_word_count( wp_strip_all_tags( $p->post_content ) );
				if ( $words < 300 ) {
					$issues[] = $words . ' mots';
				}
				if ( $issues ) {
					$rows[] = array( 'id' => $p->ID, 'title' => $p->post_title, 'issues' => $issues );
				}
			}
			return array( 'checked' => count( $posts ), 'with_issues' => $rows );
		}
		$p       = PMCPP_Tools::get_post( $a['id'] );
		$seo     = PMCPP_SEO::get( $p->ID );
		$html    = apply_filters( 'the_content', $p->post_content );
		$text    = wp_strip_all_tags( $html );
		$title   = $seo['title'] ? $seo['title'] : $p->post_title;
		$issues  = array();
		preg_match_all( '#<h([1-6])[^>]*>(.*?)</h\1>#is', $html, $h, PREG_SET_ORDER );
		preg_match_all( '#<img\b[^>]*>#i', $html, $imgs );
		$no_alt = 0;
		foreach ( $imgs[0] as $img ) {
			if ( ! preg_match( '#\salt=(["\'])\s*\S.*?\1#i', $img ) ) {
				$no_alt++;
			}
		}
		$links    = PMCPP_Links::extract( $html, false );
		$home     = wp_parse_url( home_url(), PHP_URL_HOST );
		$internal = 0;
		foreach ( $links as $l ) {
			if ( wp_parse_url( $l['url'], PHP_URL_HOST ) === $home ) {
				$internal++;
			}
		}
		$tl = mb_strlen( $title );
		$dl = mb_strlen( $seo['description'] );
		if ( $tl < 30 || $tl > 65 ) {
			$issues[] = 'Titre SEO de ' . $tl . ' caractères (idéal 50-60).';
		}
		if ( 0 === $dl ) {
			$issues[] = 'Pas de méta description.';
		} elseif ( $dl < 110 || $dl > 165 ) {
			$issues[] = 'Méta description de ' . $dl . ' caractères (idéal 140-160).';
		}
		$levels = array_map( 'intval', wp_list_pluck( $h, 1 ) );
		if ( in_array( 1, $levels, true ) ) {
			$issues[] = 'Le contenu contient un h1 (le titre de la page en est déjà un).';
		}
		$prev = 1;
		foreach ( $levels as $l ) {
			if ( $l > $prev + 1 ) {
				$issues[] = 'Saut de niveau de titre (h' . $prev . ' → h' . $l . ').';
				break;
			}
			$prev = $l;
		}
		if ( $no_alt ) {
			$issues[] = $no_alt . ' image(s) sans texte alternatif.';
		}
		$words = str_word_count( $text );
		if ( $words < 300 ) {
			$issues[] = 'Texte court (' . $words . ' mots).';
		}
		if ( 0 === $internal ) {
			$issues[] = 'Aucun lien interne.';
		}
		if ( $seo['keyword'] ) {
			$kw = mb_strtolower( $seo['keyword'] );
			if ( false === mb_strpos( mb_strtolower( $title ), $kw ) ) {
				$issues[] = 'Mot-clé absent du titre.';
			}
			if ( false === mb_strpos( mb_strtolower( $seo['description'] ), $kw ) ) {
				$issues[] = 'Mot-clé absent de la méta description.';
			}
		}
		return array(
			'id'             => $p->ID,
			'seo'            => $seo,
			'words'          => $words,
			'headings'       => array_map( function ( $x ) {
				return 'h' . $x[1] . ' ' . html_entity_decode( wp_strip_all_tags( $x[2] ), ENT_QUOTES, 'UTF-8' );
			}, $h ),
			'images'         => count( $imgs[0] ),
			'images_no_alt'  => $no_alt,
			'internal_links' => $internal,
			'external_links' => count( $links ) - $internal,
			'issues'         => $issues,
		);
	}
);
