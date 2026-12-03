<?php
/**
 * Lecture et modification des pages « annuaire » construites avec l'éditeur de blocs :
 *   h2 = rubrique (ex. « Formations professionnalisantes », « Ruchers écoles »)
 *   h3 = département / région / canton
 *   h4 = organisme (une fiche), suivi d'un ou plusieurs paragraphes (description + lien).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PMCPP_Directory {

	/** Blocs qui peuvent faire partie du corps d'une fiche. */
	const BODY_BLOCKS = array( 'core/paragraph', 'core/list', 'core/image', 'core/quote', 'core/freeform' );

	/** @var array Blocs de premier niveau. */
	public $blocks = array();

	/** @var WP_Post */
	public $post;

	/** @var int Blocs « Groupe » sans mise en forme dont les fiches ont été remontées au premier niveau. */
	public $unwrapped = 0;

	public function __construct( WP_Post $post ) {
		$this->post = $post;
		if ( ! has_blocks( $post->post_content ) ) {
			PMCPP_Tools::fail( 'Cette page n’utilise pas l’éditeur de blocs : les outils d’annuaire ne s’appliquent pas. Utilisez get_content et replace_in_content.' );
		}
		$this->blocks = $this->unwrap_groups( parse_blocks( $post->post_content ) );
	}

	/** Le bloc contient-il directement un titre du niveau donné ? */
	private static function contains_heading( array $blocks, $level ) {
		foreach ( $blocks as $b ) {
			if ( self::heading_level( $b ) === $level ) {
				return true;
			}
		}
		return false;
	}

	/** Groupe de simple mise en page (aucune couleur, classe, ancre ni style) : le retirer ne change pas l'affichage. */
	private static function is_plain_group( array $b ) {
		if ( 'core/group' !== $b['blockName'] ) {
			return false;
		}
		$attrs = isset( $b['attrs'] ) ? (array) $b['attrs'] : array();
		unset( $attrs['layout'] );
		if ( isset( $attrs['tagName'] ) && 'div' === $attrs['tagName'] ) {
			unset( $attrs['tagName'] );
		}
		return empty( $attrs );
	}

	/**
	 * Fiches rangées dans un bloc « Groupe » (ex. un département entier) : on remonte leur contenu
	 * au premier niveau pour pouvoir les lire et les modifier comme les autres.
	 */
	private function unwrap_groups( array $blocks ) {
		$out = array();
		foreach ( $blocks as $b ) {
			if ( self::is_plain_group( $b ) && self::contains_heading( $b['innerBlocks'], 4 ) && ! self::contains_heading( $b['innerBlocks'], 2 ) ) {
				$this->unwrapped++;
				foreach ( $this->unwrap_groups( $b['innerBlocks'] ) as $inner ) {
					$out[] = self::separator();
					$out[] = $inner;
				}
				$out[] = self::separator();
				continue;
			}
			$out[] = $b;
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Analyse                                                             */
	/* ------------------------------------------------------------------ */

	public static function is_separator( $block ) {
		return empty( $block['blockName'] ) && '' === trim( (string) $block['innerHTML'] );
	}

	public static function heading_level( $block ) {
		if ( 'core/heading' !== $block['blockName'] ) {
			return 0;
		}
		if ( isset( $block['attrs']['level'] ) ) {
			return (int) $block['attrs']['level'];
		}
		return preg_match( '#<h([1-6])#i', $block['innerHTML'], $m ) ? (int) $m[1] : 2;
	}

	/**
	 * Remplace les occurrences restantes de l'ancienne adresse par la nouvelle (texte affiché, autres liens).
	 * Si la nouvelle adresse contient l'ancienne (ex. « https://site.fr/ » → « https://site.fr/formation/ »),
	 * les adresses déjà remplacées sont protégées : sinon elles seraient remplacées une seconde fois
	 * (« https://site.fr/formation/formation/ », bogue des versions 1.0 à 1.3.2).
	 */
	public static function replace_rest( $html, $old, $new ) {
		if ( '' === $old || false === strpos( $new, $old ) ) {
			return str_replace( $old, $new, $html );
		}
		// Toutes les formes sous lesquelles la nouvelle adresse peut déjà figurer (lien, texte affiché sans « / » final).
		$display = untrailingslashit( preg_replace( '#^(https?://[^/]+)/$#', '$1', $new ) );
		$protect = array_values( array_unique( array( esc_url( $new ), $new, esc_html( $display ), $display, untrailingslashit( $new ) ) ) );
		usort( $protect, function ( $a, $b ) {
			return strlen( $b ) - strlen( $a );
		} );
		// Une forme qui ne contient pas l'ancienne adresse n'a pas besoin d'être protégée.
		$protect = array_values( array_filter( $protect, function ( $p ) use ( $old ) {
			return false !== strpos( $p, $old );
		} ) );
		$marks   = array();
		foreach ( $protect as $k => $p ) {
			$marks[ $k ] = "\x00pmcpp" . $k . "\x00";
		}
		$html = str_replace( $protect, $marks, $html );
		$html = str_replace( $old, $new, $html );
		return str_replace( $marks, $protect, $html );
	}

	/** HTML complet d'un bloc, y compris ses blocs imbriqués (éléments de liste, colonnes…). */
	public static function full_html( $block ) {
		if ( empty( $block['innerBlocks'] ) ) {
			return isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';
		}
		$html = '';
		$n    = 0;
		foreach ( (array) $block['innerContent'] as $chunk ) {
			if ( is_string( $chunk ) ) {
				$html .= $chunk;
			} elseif ( isset( $block['innerBlocks'][ $n ] ) ) {
				$html .= self::full_html( $block['innerBlocks'][ $n++ ] );
			}
		}
		return $html;
	}

	/** Applique une transformation au HTML d'un bloc et de tous ses blocs imbriqués. */
	public static function map_html( array $block, callable $fn ) {
		$block['innerHTML']    = $fn( (string) $block['innerHTML'] );
		$block['innerContent'] = array_map( function ( $c ) use ( $fn ) {
			return is_string( $c ) ? $fn( $c ) : $c;
		}, (array) $block['innerContent'] );
		foreach ( (array) $block['innerBlocks'] as $k => $inner ) {
			$block['innerBlocks'][ $k ] = self::map_html( $inner, $fn );
		}
		return $block;
	}

	public static function block_text( $block ) {
		$html = self::full_html( $block );
		return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	public static function normalize( $text ) {
		$t = strtolower( remove_accents( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) ) );
		$t = str_replace( array( '’', "'", '-', '–', '—' ), ' ', $t );
		return trim( preg_replace( '/\s+/', ' ', $t ) );
	}

	/** Code entre parenthèses, ex. « Département du Var (83) » → 83, « (2B) » → 2b. */
	public static function code( $text ) {
		return preg_match( '/\(([0-9]{1,3}[ab]?)\)/i', (string) $text, $m ) ? strtolower( $m[1] ) : '';
	}

	/**
	 * Structure de la page : rubriques, départements, fiches avec leurs indices de blocs.
	 */
	public function analyse() {
		$sections = array();
		$depts    = array();
		$entries  = array();
		$section  = null;
		$dept     = null;
		$entry    = null;
		$keys     = array();
		$orphan   = false;

		$close_entry = function () use ( &$entry, &$entries ) {
			if ( null !== $entry ) {
				$entries[] = $entry;
				$entry     = null;
			}
		};

		foreach ( $this->blocks as $i => $b ) {
			if ( self::is_separator( $b ) ) {
				continue;
			}
			$level = self::heading_level( $b );
			if ( $level ) {
				$orphan = false;
				$close_entry();
				$text = self::block_text( $b );
				if ( $level <= 2 ) {
					$section    = count( $sections );
					$sections[] = array( 'title' => $text, 'index' => $i );
					$dept       = null;
				} elseif ( 3 === $level ) {
					$dept    = count( $depts );
					$depts[] = array( 'name' => $text, 'code' => self::code( $text ), 'index' => $i, 'section' => $section, 'last' => $i, 'entries' => 0 );
				} elseif ( 4 === $level ) {
					$base = sanitize_title( $text );
					$base = '' === $base ? 'fiche' : $base;
					$key  = $base;
					$n    = 2;
					while ( isset( $keys[ $key ] ) ) {
						$key = $base . '-' . $n++;
					}
					$keys[ $key ] = true;
					$entry        = array( 'key' => $key, 'name' => $text, 'section' => $section, 'dept' => $dept, 'heading' => $i, 'body' => array() );
					if ( null !== $dept ) {
						$depts[ $dept ]['entries']++;
						$depts[ $dept ]['last'] = $i;
					}
				}
				continue;
			}
			$name = $b['blockName'] ? $b['blockName'] : 'core/freeform';
			$has_link = (bool) preg_match( '#<a\s[^>]*href=["\']https?://#i', self::full_html( $b ) );
			if ( null !== $entry && in_array( $name, self::BODY_BLOCKS, true ) && ( empty( $entry['linked'] ) || $has_link ) ) {
				$entry['body'][] = $i;
				$entry['linked'] = ! empty( $entry['linked'] ) || $has_link;
				if ( null !== $entry['dept'] ) {
					$depts[ $entry['dept'] ]['last'] = $i;
				}
				continue;
			}
			if ( null !== $entry && ! empty( $entry['linked'] ) ) {
				// Une fiche se termine au paragraphe portant son lien : le texte sans lien qui suit
				// (conclusion de page, transition) n'appartient ni à la fiche ni au département.
				$close_entry();
				$orphan = true;
				continue;
			}
			$close_entry();
			if ( null !== $dept && ! $orphan && in_array( $name, self::BODY_BLOCKS, true ) ) {
				// Texte d'introduction d'un département (sans fiche).
				$depts[ $dept ]['last'] = $i;
			}
		}
		$close_entry();
		return array( 'sections' => $sections, 'departments' => $depts, 'entries' => $entries );
	}

	/** Représentation publique d'une fiche. */
	public function describe_entry( array $e, array $structure, $include_html = true ) {
		$html = '';
		foreach ( $e['body'] as $i ) {
			$html .= trim( serialize_block( $this->blocks[ $i ] ) ) . "\n";
		}
		$rendered = '';
		foreach ( $e['body'] as $i ) {
			$rendered .= self::full_html( $this->blocks[ $i ] );
		}
		$out = array(
			'key'         => $e['key'],
			'name'        => $e['name'],
			'section'     => null !== $e['section'] ? $structure['sections'][ $e['section'] ]['title'] : null,
			'department'  => null !== $e['dept'] ? $structure['departments'][ $e['dept'] ]['name'] : null,
			'description' => trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $rendered ), ENT_QUOTES, 'UTF-8' ) ) ),
			'links'       => wp_list_pluck( PMCPP_Links::extract( $rendered, false ), 'url' ),
		);
		if ( $include_html ) {
			$out['html'] = trim( $rendered );
		}
		return $out;
	}

	public function find_entry( $key ) {
		$s = $this->analyse();
		foreach ( $s['entries'] as $e ) {
			if ( $e['key'] === $key ) {
				return array( $e, $s );
			}
		}
		// Tolérance : recherche par nom.
		$norm = self::normalize( $key );
		foreach ( $s['entries'] as $e ) {
			if ( self::normalize( $e['name'] ) === $norm ) {
				return array( $e, $s );
			}
		}
		PMCPP_Tools::fail( 'Fiche introuvable : « ' . $key . ' ». Utilisez directory_get_entries pour obtenir les clés.' );
	}

	/** Trouve un département par nom, code (« 83 », « 2B ») ou fragment de nom. */
	public function find_department( array $s, $query, $section = null ) {
		$q      = self::normalize( $query );
		$qcode  = self::code( '(' . trim( (string) $query, '() ' ) . ')' );
		$qcode  = $qcode ? $qcode : self::code( $query );
		$best   = null;
		foreach ( $s['departments'] as $idx => $d ) {
			if ( null !== $section && $d['section'] !== $section ) {
				continue;
			}
			if ( self::normalize( $d['name'] ) === $q || ( $qcode && $d['code'] === $qcode ) ) {
				return $idx;
			}
			if ( null === $best && '' !== $q && false !== strpos( self::normalize( $d['name'] ), $q ) ) {
				$best = $idx;
			}
		}
		return $best;
	}

	public function find_section( array $s, $query ) {
		if ( null === $query || '' === $query ) {
			return null;
		}
		$q = self::normalize( $query );
		foreach ( $s['sections'] as $idx => $sec ) {
			if ( self::normalize( $sec['title'] ) === $q ) {
				return $idx;
			}
		}
		foreach ( $s['sections'] as $idx => $sec ) {
			if ( false !== strpos( self::normalize( $sec['title'] ), $q ) ) {
				return $idx;
			}
		}
		PMCPP_Tools::fail( 'Rubrique (titre h2) introuvable : « ' . $query . ' ».' );
	}

	/* ------------------------------------------------------------------ */
	/* Construction de blocs                                               */
	/* ------------------------------------------------------------------ */

	public static function separator() {
		return array( 'blockName' => null, 'attrs' => array(), 'innerBlocks' => array(), 'innerHTML' => "\n\n", 'innerContent' => array( "\n\n" ) );
	}

	/** Bloc titre, en reprenant si possible la présentation d'un titre existant de même niveau. */
	public function heading_block( $level, $text ) {
		$text = esc_html( wp_strip_all_tags( $text ) );
		foreach ( $this->blocks as $b ) {
			if ( self::heading_level( $b ) === $level && preg_match( '#^(\s*<h' . $level . '[^>]*>).*?(</h' . $level . '>\s*)$#is', $b['innerHTML'], $m ) ) {
				$html = $m[1] . $text . $m[2];
				return array( 'blockName' => 'core/heading', 'attrs' => $b['attrs'], 'innerBlocks' => array(), 'innerHTML' => $html, 'innerContent' => array( $html ) );
			}
		}
		$attrs = 2 === $level ? array() : array( 'level' => $level );
		$html  = "\n<h{$level}>{$text}</h{$level}>\n";
		return array( 'blockName' => 'core/heading', 'attrs' => $attrs, 'innerBlocks' => array(), 'innerHTML' => $html, 'innerContent' => array( $html ) );
	}

	public static function paragraph_block( $inner_html ) {
		$html = "\n<p>" . $inner_html . "</p>\n";
		return array( 'blockName' => 'core/paragraph', 'attrs' => array(), 'innerBlocks' => array(), 'innerHTML' => $html, 'innerContent' => array( $html ) );
	}

	/** Lien affiché comme dans les pages existantes : l'adresse sans « / » final. */
	public static function link_html( $url ) {
		$display = untrailingslashit( preg_replace( '#^(https?://[^/]+)/$#', '$1', $url ) );
		return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noreferrer noopener">' . esc_html( $display ) . '</a>';
	}

	/**
	 * Blocs du corps d'une fiche à partir d'une description (HTML simple autorisé) et d'une URL.
	 */
	public static function body_blocks( $description, $url = '' ) {
		$description = trim( wp_kses_post( (string) $description ) );
		$paragraphs  = array();
		if ( preg_match_all( '#<p[^>]*>(.*?)</p>#is', $description, $m ) ) {
			$paragraphs = array_map( 'trim', $m[1] );
		} elseif ( '' !== $description ) {
			$paragraphs = array_map( 'trim', preg_split( "/\n\s*\n/", $description ) );
		}
		$paragraphs = array_values( array_filter( $paragraphs, 'strlen' ) );
		if ( $url ) {
			if ( ! PMCPP_Links::is_valid( $url ) ) {
				PMCPP_Tools::fail( 'URL invalide : ' . $url );
			}
			if ( false === strpos( $description, $url ) ) {
				if ( $paragraphs ) {
					$paragraphs[ count( $paragraphs ) - 1 ] .= ' ' . self::link_html( $url );
				} else {
					$paragraphs[] = self::link_html( $url );
				}
			}
		}
		if ( ! $paragraphs ) {
			PMCPP_Tools::fail( 'La fiche doit contenir une description ou une URL.' );
		}
		$blocks = array();
		foreach ( $paragraphs as $p ) {
			$blocks[] = self::paragraph_block( $p );
		}
		return $blocks;
	}

	/** Intercale des séparateurs entre blocs. */
	public static function with_separators( array $blocks ) {
		$out = array();
		foreach ( $blocks as $b ) {
			$out[] = self::separator();
			$out[] = $b;
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Modifications                                                       */
	/* ------------------------------------------------------------------ */

	/** Supprime les blocs d'indices donnés ainsi que le séparateur qui les précède. */
	private function remove_indices( array $indices ) {
		$drop = array();
		foreach ( $indices as $i ) {
			$drop[ $i ] = true;
			if ( isset( $this->blocks[ $i - 1 ] ) && self::is_separator( $this->blocks[ $i - 1 ] ) ) {
				$drop[ $i - 1 ] = true;
			}
		}
		$this->blocks = array_values( array_diff_key( $this->blocks, $drop ) );
	}

	/** Insère des blocs (avec séparateurs) juste après l'indice donné (-1 = au début). */
	private function insert_after( $index, array $blocks ) {
		array_splice( $this->blocks, $index + 1, 0, self::with_separators( $blocks ) );
	}

	public function update_entry( $key, array $changes ) {
		list( $e, $s ) = $this->find_entry( $key );
		$before        = $this->describe_entry( $e, $s );

		$remove = ! empty( $changes['remove_url'] ) ? $changes['remove_url']
			: ( ! empty( $changes['old_url'] ) && array_key_exists( 'new_url', $changes ) && '' === trim( (string) $changes['new_url'] ) ? $changes['old_url'] : '' );
		if ( $remove ) {
			$found = false;
			foreach ( $e['body'] as $i ) {
				$b = $this->blocks[ $i ];
				$full = self::full_html( $b );
				if ( false === strpos( $full, $remove ) && false === strpos( $full, esc_url( $remove ) ) ) {
					continue;
				}
				$found = true;
				$strip = function ( $html ) use ( $remove ) {
					// Lien affiché comme une adresse : supprimé avec l'espace qui le précède. Lien sur un nom : le nom reste, sans lien.
					return preg_replace_callback(
						'#(\s*)<a\s[^>]*href=(["\'])(?:' . preg_quote( esc_url( $remove ), '#' ) . '|' . preg_quote( $remove, '#' ) . ')\2[^>]*>(.*?)</a>#is',
						function ( $m ) {
							return preg_match( '#^\s*(https?://|www\.)#i', wp_strip_all_tags( $m[3] ) ) ? '' : $m[1] . $m[3];
						},
						$html
					);
				};
				$this->blocks[ $i ] = self::map_html( $b, $strip );
			}
			if ( ! $found ) {
				PMCPP_Tools::fail( 'Lien « ' . $remove . ' » absent de la fiche « ' . $e['name'] . ' ».' );
			}
		}

		if ( ( isset( $changes['description'] ) || isset( $changes['url'] ) ) && empty( $changes['replace_body'] ) ) {
			foreach ( $e['body'] as $i ) {
				$bn = $this->blocks[ $i ]['blockName'];
				if ( $bn && 'core/paragraph' !== $bn ) {
					PMCPP_Tools::fail( 'La fiche « ' . $e['name'] . ' » contient aussi un bloc ' . $bn . ' (liste, image…) qui serait effacé par une nouvelle description ou un changement d’url. Corrigez ses liens un par un (old_url + new_url, ou remove_url), ou ajoutez replace_body: true pour tout remplacer.' );
				}
			}
		}

		if ( ! empty( $changes['old_url'] ) && ! empty( $changes['new_url'] ) ) {
			$old = $changes['old_url'];
			$new = $changes['new_url'];
			if ( ! PMCPP_Links::is_valid( $new ) ) {
				PMCPP_Tools::fail( 'Nouvelle URL invalide : ' . $new );
			}
			$found = false;
			foreach ( $e['body'] as $i ) {
				$b = $this->blocks[ $i ];
				$full = self::full_html( $b );
				if ( false === strpos( $full, $old ) && false === strpos( $full, esc_url( $old ) ) ) {
					continue;
				}
				$found = true;
				$swap  = function ( $html ) use ( $old, $new ) {
					// Remplace le lien et, s'il est affiché, le texte du lien.
					$html = preg_replace_callback(
						'#<a\s([^>]*?)href=(["\'])' . preg_quote( esc_url( $old ), '#' ) . '\2([^>]*)>(.*?)</a>#is',
						function ( $m ) use ( $old, $new ) {
							$text = $m[4];
							$disp_old = untrailingslashit( $old );
							if ( false !== strpos( $text, $disp_old ) || preg_match( '#^\s*https?://#', wp_strip_all_tags( $text ) ) ) {
								$text = esc_html( untrailingslashit( preg_replace( '#^(https?://[^/]+)/$#', '$1', $new ) ) );
							}
							return '<a ' . $m[1] . 'href=' . $m[2] . esc_url( $new ) . $m[2] . $m[3] . '>' . $text . '</a>';
						},
						$html
					);
					return self::replace_rest( $html, $old, $new );
				};
				$this->blocks[ $i ] = self::map_html( $b, $swap );
			}
			if ( ! $found ) {
				PMCPP_Tools::fail( 'Lien « ' . $old . ' » absent de la fiche « ' . $e['name'] . ' ».' );
			}
		}

		if ( isset( $changes['description'] ) || isset( $changes['url'] ) ) {
			$desc = isset( $changes['description'] ) ? $changes['description'] : $before['html'];
			if ( isset( $changes['url'] ) && ! isset( $changes['description'] ) ) {
				// Retire les anciens liens externes avant d'ajouter le nouveau.
				$desc = preg_replace( '#\s*<a\s[^>]*href=["\']https?://[^"\']+["\'][^>]*>.*?</a>#is', '', $desc );
			}
			$new_body = self::body_blocks( $desc, isset( $changes['url'] ) ? $changes['url'] : '' );
			$anchor   = $e['heading'];
			$this->remove_indices( $e['body'] );
			$this->insert_after( $anchor, $new_body );
		}

		if ( ! empty( $changes['name'] ) ) {
			$this->blocks[ $e['heading'] ] = $this->retitle( $this->blocks[ $e['heading'] ], $changes['name'] );
		}
		return $before;
	}

	private function retitle( array $block, $text ) {
		$text  = esc_html( wp_strip_all_tags( $text ) );
		$level = self::heading_level( $block );
		$swap  = function ( $html ) use ( $level, $text ) {
			return preg_replace( '#(<h' . $level . '[^>]*>).*?(</h' . $level . '>)#is', '${1}' . str_replace( '$', '\$', $text ) . '${2}', $html );
		};
		$block['innerHTML']    = $swap( $block['innerHTML'] );
		$block['innerContent'] = array_map( function ( $c ) use ( $swap ) {
			return is_string( $c ) ? $swap( $c ) : $c;
		}, $block['innerContent'] );
		return $block;
	}

	/**
	 * Ajoute une fiche dans un département (créé s'il n'existe pas).
	 *
	 * @return string Message décrivant l'emplacement.
	 */
	public function add_entry( $department, $name, array $body_blocks, $section_query = null, $after_key = null ) {
		$s       = $this->analyse();
		$section = $this->find_section( $s, $section_query );
		$heading = $this->heading_block( 4, $name );

		if ( $after_key ) {
			list( $e ) = $this->find_entry( $after_key );
			$last      = $e['body'] ? end( $e['body'] ) : $e['heading'];
			$this->insert_after( $last, array_merge( array( $heading ), $body_blocks ) );
			return 'après la fiche « ' . $e['name'] . ' »';
		}

		$d = $this->find_department( $s, $department, $section );
		if ( null !== $d ) {
			$this->insert_after( $s['departments'][ $d ]['last'], array_merge( array( $heading ), $body_blocks ) );
			return 'à la fin du département « ' . $s['departments'][ $d ]['name'] . ' »';
		}

		// Nouveau département : on l'insère dans l'ordre des codes, sinon en fin de rubrique.
		if ( null === $section && $s['sections'] ) {
			PMCPP_Tools::fail( 'Département « ' . $department . ' » absent : précisez la rubrique (section) où le créer. Rubriques : ' . implode( ' | ', wp_list_pluck( $s['sections'], 'title' ) ) );
		}
		$code  = self::code( $department );
		$after = null !== $section ? $s['sections'][ $section ]['index'] : -1;
		foreach ( $s['departments'] as $dep ) {
			if ( $dep['section'] !== $section ) {
				continue;
			}
			if ( $code && $dep['code'] && strnatcasecmp( $dep['code'], $code ) > 0 ) {
				break;
			}
			$after = $dep['last'];
		}
		$this->insert_after( $after, array_merge( array( $this->heading_block( 3, $department ), $heading ), $body_blocks ) );
		return 'dans le nouveau département « ' . $department . ' »';
	}

	/** Supprime une fiche ; supprime aussi le titre du département s'il devient vide. */
	public function remove_entry( $key, $remove_empty_department = true ) {
		list( $e, $s ) = $this->find_entry( $key );
		$before        = $this->describe_entry( $e, $s );
		$indices       = array_merge( array( $e['heading'] ), $e['body'] );
		$dept_removed  = null;
		if ( $remove_empty_department && null !== $e['dept'] ) {
			$d = $s['departments'][ $e['dept'] ];
			if ( 1 === $d['entries'] && $d['last'] === ( $e['body'] ? end( $e['body'] ) : $e['heading'] ) ) {
				$indices[]    = $d['index'];
				$dept_removed = $d['name'];
				// Texte d'introduction éventuel du département.
				for ( $i = $d['index'] + 1; $i < $e['heading']; $i++ ) {
					if ( ! self::is_separator( $this->blocks[ $i ] ) ) {
						$indices[] = $i;
					}
				}
			}
		}
		$this->remove_indices( $indices );
		return array( $before, $dept_removed );
	}

	/** Déplace une fiche vers un autre département (en conservant son contenu). */
	public function move_entry( $key, $department, $section_query = null ) {
		list( $e ) = $this->find_entry( $key );
		$heading   = $this->blocks[ $e['heading'] ];
		$body      = array();
		foreach ( $e['body'] as $i ) {
			$body[] = $this->blocks[ $i ];
		}
		$this->remove_entry( $key );
		$name = self::block_text( $heading );
		$s       = $this->analyse();
		$section = $this->find_section( $s, $section_query );
		$d       = $this->find_department( $s, $department, $section );
		if ( null !== $d ) {
			$this->insert_after( $s['departments'][ $d ]['last'], array_merge( array( $heading ), $body ) );
			return $s['departments'][ $d ]['name'];
		}
		$this->add_entry( $department, $name, $body, $section_query );
		return $department . ' (créé)';
	}

	public function serialize() {
		return serialize_blocks( $this->blocks );
	}
}
