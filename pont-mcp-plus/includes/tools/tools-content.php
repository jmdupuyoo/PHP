<?php
/**
 * Outils : contenus (articles, pages, types personnalisés), révisions, taxonomies, métadonnées.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

PMCPP_Tools::register(
	'list_content',
	'Liste les contenus (articles, pages ou autre type public) avec filtres. Renvoie id, titre, statut, adresse, date de modification.',
	array(
		'type'     => array( 'type' => 'string', 'description' => 'post, page ou autre type (défaut : any).' ),
		'status'   => array( 'type' => 'string', 'description' => 'publish, draft, pending, private, future ou any (défaut).' ),
		'search'   => array( 'type' => 'string', 'description' => 'Recherche dans le titre et le texte.' ),
		'category' => array( 'type' => 'string', 'description' => 'Slug de catégorie (articles).' ),
		'parent'   => array( 'type' => 'integer', 'description' => 'Pages enfants de cette page.' ),
		'per_page' => array( 'type' => 'integer', 'description' => 'Défaut 50, maximum 200.' ),
		'page'     => array( 'type' => 'integer' ),
		'orderby'  => array( 'type' => 'string', 'description' => 'modified (défaut), date, title, menu_order.' ),
	),
	array(),
	function ( $a ) {
		$q = array(
			'post_type'      => PMCPP_Tools::arg( $a, 'type', 'any' ),
			'post_status'    => PMCPP_Tools::arg( $a, 'status', 'any' ),
			'posts_per_page' => min( 200, max( 1, (int) PMCPP_Tools::arg( $a, 'per_page', 50 ) ) ),
			'paged'          => max( 1, (int) PMCPP_Tools::arg( $a, 'page', 1 ) ),
			'orderby'        => PMCPP_Tools::arg( $a, 'orderby', 'modified' ),
			'order'          => 'title' === PMCPP_Tools::arg( $a, 'orderby' ) ? 'ASC' : 'DESC',
		);
		if ( ! empty( $a['search'] ) ) {
			$q['s'] = $a['search'];
		}
		if ( ! empty( $a['category'] ) ) {
			$q['category_name'] = $a['category'];
		}
		if ( isset( $a['parent'] ) ) {
			$q['post_parent'] = (int) $a['parent'];
		}
		$query = new WP_Query( $q );
		return array(
			'total' => (int) $query->found_posts,
			'pages' => (int) $query->max_num_pages,
			'items' => array_map( array( 'PMCPP_Tools', 'summarize_post' ), $query->posts ),
		);
	}
);

PMCPP_Tools::register(
	'get_content',
	'Lit un contenu complet : titre, extrait, statut, contenu brut (balisage des blocs Gutenberg), catégories, étiquettes, image mise en avant, modèle. Option « format » : raw (défaut), text (texte seul) ou outline (plan des titres).',
	array(
		'id'     => array( 'type' => 'integer' ),
		'format' => array( 'type' => 'string', 'enum' => array( 'raw', 'text', 'outline' ) ),
	),
	array( 'id' ),
	function ( $a ) {
		$p   = PMCPP_Tools::get_post( $a['id'] );
		$out = PMCPP_Tools::summarize_post( $p );
		$out += array(
			'excerpt'        => $p->post_excerpt,
			'date'           => $p->post_date,
			'author'         => get_the_author_meta( 'display_name', $p->post_author ),
			'template'       => get_page_template_slug( $p ),
			'featured_media' => (int) get_post_thumbnail_id( $p ),
			'categories'     => wp_get_post_terms( $p->ID, 'category', array( 'fields' => 'names' ) ),
			'tags'           => wp_get_post_terms( $p->ID, 'post_tag', array( 'fields' => 'names' ) ),
		);
		$format = PMCPP_Tools::arg( $a, 'format', 'raw' );
		if ( 'text' === $format ) {
			$out['text'] = trim( preg_replace( '/\n\s*\n+/', "\n\n", html_entity_decode( wp_strip_all_tags( preg_replace( '#</(p|h\d|li)>#', "\n\n", $p->post_content ) ), ENT_QUOTES, 'UTF-8' ) ) );
		} elseif ( 'outline' === $format ) {
			preg_match_all( '#<h([1-6])[^>]*>(.*?)</h\1>#is', $p->post_content, $m, PREG_SET_ORDER );
			$out['outline'] = array_map( function ( $h ) {
				return str_repeat( '  ', (int) $h[1] - 1 ) . 'h' . $h[1] . ' ' . html_entity_decode( wp_strip_all_tags( $h[2] ), ENT_QUOTES, 'UTF-8' );
			}, $m );
		} else {
			$out['content'] = $p->post_content;
		}
		$out['words'] = str_word_count( wp_strip_all_tags( $p->post_content ) );
		return $out;
	}
);

/** Applique les champs communs de création/modification. */
function pmcpp_content_fields( array $a, $is_update ) {
	$data = array();
	if ( isset( $a['title'] ) ) {
		$data['post_title'] = $a['title'];
	}
	if ( isset( $a['content'] ) ) {
		$data['post_content'] = PMCPP_Blocks::prepare( $a['content'], PMCPP_Tools::arg( $a, 'format', 'html' ) );
	}
	if ( isset( $a['excerpt'] ) ) {
		$data['post_excerpt'] = $a['excerpt'];
	}
	if ( isset( $a['slug'] ) ) {
		$data['post_name'] = sanitize_title( $a['slug'] );
	}
	if ( isset( $a['parent'] ) ) {
		$data['post_parent'] = (int) $a['parent'];
	}
	if ( isset( $a['menu_order'] ) ) {
		$data['menu_order'] = (int) $a['menu_order'];
	}
	if ( isset( $a['date'] ) ) {
		$data['post_date'] = get_date_from_gmt( gmdate( 'Y-m-d H:i:s', strtotime( $a['date'] ) ) );
		$data['edit_date'] = true;
	}
	if ( isset( $a['status'] ) || ! $is_update ) {
		$data['post_status'] = PMCPP_Tools::allowed_status( PMCPP_Tools::arg( $a, 'status', 'draft' ) );
	}
	return $data;
}

function pmcpp_content_terms( $id, array $a ) {
	foreach ( array( 'categories' => 'category', 'tags' => 'post_tag' ) as $key => $tax ) {
		if ( ! isset( $a[ $key ] ) ) {
			continue;
		}
		$ids = array();
		foreach ( (array) $a[ $key ] as $term ) {
			if ( is_numeric( $term ) ) {
				$ids[] = (int) $term;
				continue;
			}
			$found = get_term_by( 'name', $term, $tax );
			if ( ! $found ) {
				$found = get_term_by( 'slug', sanitize_title( $term ), $tax );
			}
			if ( ! $found ) {
				$new = wp_insert_term( $term, $tax );
				if ( is_wp_error( $new ) ) {
					continue;
				}
				$ids[] = (int) $new['term_id'];
			} else {
				$ids[] = (int) $found->term_id;
			}
		}
		wp_set_post_terms( $id, $ids, $tax );
	}
	if ( isset( $a['featured_media'] ) ) {
		$a['featured_media'] ? set_post_thumbnail( $id, (int) $a['featured_media'] ) : delete_post_thumbnail( $id );
	}
	if ( ! empty( $a['template'] ) ) {
		update_post_meta( $id, '_wp_page_template', sanitize_text_field( $a['template'] ) );
	}
}

$pmcpp_content_props = array(
	'title'          => array( 'type' => 'string' ),
	'content'        => array( 'type' => 'string', 'description' => 'Corps du texte. Converti automatiquement en blocs Gutenberg (titres, paragraphes, listes, citations, images…).' ),
	'format'         => array( 'type' => 'string', 'enum' => array( 'html', 'markdown', 'blocks' ), 'description' => 'Format de « content » : html (défaut), markdown ou blocks (balisage Gutenberg déjà prêt).' ),
	'excerpt'        => array( 'type' => 'string' ),
	'status'         => array( 'type' => 'string', 'description' => 'draft (défaut), pending, publish, private, future (avec date).' ),
	'slug'           => array( 'type' => 'string' ),
	'parent'         => array( 'type' => 'integer', 'description' => 'Page parente.' ),
	'menu_order'     => array( 'type' => 'integer' ),
	'date'           => array( 'type' => 'string', 'description' => 'Date de publication (ISO 8601), pour programmer.' ),
	'categories'     => array( 'type' => 'array', 'items' => array( 'type' => array( 'string', 'integer' ) ), 'description' => 'Noms ou identifiants (créées si besoin).' ),
	'tags'           => array( 'type' => 'array', 'items' => array( 'type' => array( 'string', 'integer' ) ) ),
	'featured_media' => array( 'type' => 'integer', 'description' => 'Identifiant de l’image mise en avant (0 pour retirer).' ),
	'template'       => array( 'type' => 'string', 'description' => 'Modèle de page.' ),
);

PMCPP_Tools::register(
	'create_content',
	'Crée un article, une page ou un autre type de contenu (brouillon par défaut). Le texte peut être fourni en HTML ou en Markdown : il est converti en blocs Gutenberg.',
	array_merge( array( 'type' => array( 'type' => 'string', 'description' => 'post (défaut), page ou autre type public.' ) ), $pmcpp_content_props ),
	array( 'title' ),
	function ( $a ) {
		$type = PMCPP_Tools::arg( $a, 'type', 'post' );
		if ( ! post_type_exists( $type ) ) {
			PMCPP_Tools::fail( 'Type de contenu inconnu : ' . $type );
		}
		$data              = pmcpp_content_fields( $a, false );
		$data['post_type'] = $type;
		$id                = wp_insert_post( wp_slash( $data ), true );
		if ( is_wp_error( $id ) ) {
			PMCPP_Tools::fail( $id->get_error_message() );
		}
		pmcpp_content_terms( $id, $a );
		PMCPP_Log::add( 'create_content', 'Création : ' . $data['post_title'] . ' (' . $data['post_status'] . ')', array( 'id' => $id, 'title' => $data['post_title'] ) );
		$out            = PMCPP_Tools::summarize_post( get_post( $id ) );
		$out['preview'] = get_preview_post_link( $id );
		$out['edit']    = admin_url( 'post.php?post=' . $id . '&action=edit' );
		return $out;
	},
	'draft'
);

PMCPP_Tools::register(
	'update_content',
	'Modifie un contenu existant (seuls les champs fournis changent). Une révision de l’état précédent est conservée.',
	array_merge( array( 'id' => array( 'type' => 'integer' ) ), $pmcpp_content_props ),
	array( 'id' ),
	function ( $a ) {
		$post       = PMCPP_Tools::get_writable_post( $a['id'] );
		$data       = pmcpp_content_fields( $a, true );
		$data['ID'] = $post->ID;
		PMCPP_Tools::ensure_revision( $post );
		$res = wp_update_post( wp_slash( $data ), true );
		if ( is_wp_error( $res ) ) {
			PMCPP_Tools::fail( $res->get_error_message() );
		}
		pmcpp_content_terms( $post->ID, $a );
		$fields = array_diff( array_keys( $a ), array( 'id', 'format' ) );
		PMCPP_Log::add( 'update_content', 'Modification (' . implode( ', ', $fields ) . ') : ' . get_the_title( $post->ID ), array( 'id' => $post->ID, 'title' => get_the_title( $post->ID ) ) );
		return PMCPP_Tools::summarize_post( get_post( $post->ID ) );
	},
	'draft'
);

PMCPP_Tools::register(
	'replace_in_content',
	'Remplace un passage exact dans le contenu brut d’un article ou d’une page (idéal pour corriger un lien ou une phrase sans réécrire la page). Indiquez expected_count pour éviter les remplacements involontaires. Une révision est conservée.',
	array(
		'id'             => array( 'type' => 'integer' ),
		'search'         => array( 'type' => 'string', 'description' => 'Texte exact à rechercher (tel qu’il apparaît dans get_content).' ),
		'replace'        => array( 'type' => 'string', 'description' => 'Texte de remplacement ; une chaîne vide supprime le passage.' ),
		'expected_count' => array( 'type' => 'integer', 'description' => 'Nombre d’occurrences attendu (défaut 1). L’opération échoue si le nombre diffère.' ),
		'regex'          => array( 'type' => 'boolean', 'description' => 'Interpréter « search » comme une expression régulière PCRE (sans délimiteurs).' ),
	),
	array( 'id', 'search' ),
	function ( $a ) {
		if ( ! array_key_exists( 'replace', $a ) || ! is_string( $a['replace'] ) ) {
			PMCPP_Tools::fail( 'Argument obligatoire manquant : replace (chaîne vide pour supprimer le passage).' );
		}
		$post     = PMCPP_Tools::get_writable_post( $a['id'] );
		$expected = (int) PMCPP_Tools::arg( $a, 'expected_count', 1 );
		if ( ! empty( $a['regex'] ) ) {
			$pattern = '#' . str_replace( '#', '\#', $a['search'] ) . '#u';
			$count   = @preg_match_all( $pattern, $post->post_content );
			if ( false === $count ) {
				PMCPP_Tools::fail( 'Expression régulière invalide.' );
			}
		} else {
			$count = substr_count( $post->post_content, $a['search'] );
		}
		if ( 0 === $count ) {
			PMCPP_Tools::fail( 'Texte introuvable dans le contenu. Vérifiez avec get_content (les apostrophes sont souvent typographiques : ’).' );
		}
		if ( $expected > 0 && $count !== $expected ) {
			PMCPP_Tools::fail( $count . ' occurrence(s) trouvée(s), ' . $expected . ' attendue(s). Précisez le passage ou ajustez expected_count.' );
		}
		$new = ! empty( $a['regex'] ) ? preg_replace( $pattern, $a['replace'], $post->post_content ) : str_replace( $a['search'], $a['replace'], $post->post_content );
		PMCPP_Tools::save_post_content( $post, $new, 'replace_in_content', $count . ' remplacement(s) dans « ' . get_the_title( $post ) . ' » : ' . mb_substr( $a['search'], 0, 80 ) . ' → ' . ( '' === $a['replace'] ? '(supprimé)' : mb_substr( $a['replace'], 0, 80 ) ) );
		return array( 'replaced' => $count, 'id' => $post->ID, 'link' => get_permalink( $post ) );
	},
	'draft'
);

PMCPP_Tools::register(
	'find_in_content',
	'Cherche un texte exact (par exemple une adresse de site) dans tous les contenus, y compris dans le balisage et les liens. Utile pour retrouver toutes les pages qui citent un organisme ou un lien mort.',
	array(
		'search' => array( 'type' => 'string' ),
		'type'   => array( 'type' => 'string', 'description' => 'Limiter à un type (post, page…).' ),
	),
	array( 'search' ),
	function ( $a ) {
		global $wpdb;
		$like  = '%' . $wpdb->esc_like( $a['search'] ) . '%';
		$types = ! empty( $a['type'] ) ? array( $a['type'] ) : array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_status IN ('publish','draft','pending','private','future') AND post_type IN ($in) AND post_content LIKE %s LIMIT 200", array_merge( $types, array( $like ) ) ) ); // phpcs:ignore
		$out   = array();
		foreach ( $rows as $r ) {
			$pos   = strpos( $r->post_content, $a['search'] );
			$item  = PMCPP_Tools::summarize_post( get_post( $r->ID ) );
			$item['occurrences'] = substr_count( $r->post_content, $a['search'] );
			$item['context']     = false !== $pos ? wp_strip_all_tags( substr( $r->post_content, max( 0, $pos - 150 ), 300 + strlen( $a['search'] ) ) ) : '';
			$out[] = $item;
		}
		return $out;
	}
);

PMCPP_Tools::register(
	'trash_content',
	'Met un contenu à la corbeille (récupérable depuis l’administration pendant 30 jours).',
	array( 'id' => array( 'type' => 'integer' ) ),
	array( 'id' ),
	function ( $a ) {
		$post = PMCPP_Tools::get_writable_post( $a['id'] );
		if ( ! wp_trash_post( $post->ID ) ) {
			PMCPP_Tools::fail( 'Mise à la corbeille impossible.' );
		}
		PMCPP_Log::add( 'trash_content', 'Corbeille : ' . $post->post_title, array( 'id' => $post->ID, 'title' => $post->post_title ) );
		return 'Contenu « ' . $post->post_title . ' » mis à la corbeille.';
	},
	'full'
);

PMCPP_Tools::register(
	'list_revisions',
	'Liste les révisions d’un contenu (date, auteur, taille, extrait des différences) pour pouvoir revenir en arrière.',
	array( 'id' => array( 'type' => 'integer' ), 'limit' => array( 'type' => 'integer', 'description' => 'Défaut 15.' ) ),
	array( 'id' ),
	function ( $a ) {
		$post = PMCPP_Tools::get_post( $a['id'] );
		$revs = wp_get_post_revisions( $post->ID, array( 'numberposts' => (int) PMCPP_Tools::arg( $a, 'limit', 15 ) ) );
		$out  = array();
		foreach ( $revs as $r ) {
			$out[] = array(
				'revision_id' => $r->ID,
				'date'        => $r->post_modified,
				'author'      => get_the_author_meta( 'display_name', $r->post_author ),
				'title'       => $r->post_title,
				'length'      => strlen( $r->post_content ),
				'same_as_current' => $r->post_content === $post->post_content,
			);
		}
		return array( 'current_length' => strlen( $post->post_content ), 'revisions' => $out );
	}
);

PMCPP_Tools::register(
	'restore_revision',
	'Restaure une révision (le contenu actuel est lui-même conservé en révision avant restauration).',
	array( 'revision_id' => array( 'type' => 'integer' ) ),
	array( 'revision_id' ),
	function ( $a ) {
		$rev_id = (int) $a['revision_id']; // Variable obligatoire : wp_get_post_revision() reçoit son argument par référence.
		$rev    = wp_get_post_revision( $rev_id );
		if ( ! $rev ) {
			PMCPP_Tools::fail( 'Révision introuvable.' );
		}
		if ( 'custom_css' === get_post_type( $rev->post_parent ) ) {
			PMCPP_Tools::fail( 'Cette révision est celle du CSS additionnel : utilisez restore_custom_css.' );
		}
		$post = PMCPP_Tools::get_writable_post( $rev->post_parent );
		PMCPP_Tools::ensure_revision( $post );
		if ( ! wp_restore_post_revision( $rev->ID ) ) {
			PMCPP_Tools::fail( 'Restauration impossible.' );
		}
		PMCPP_Log::add( 'restore_revision', 'Révision du ' . $rev->post_modified . ' restaurée : ' . $post->post_title, array( 'id' => $post->ID, 'revision' => $rev->ID ) );
		return 'Révision du ' . $rev->post_modified . ' restaurée pour « ' . $post->post_title . ' ».';
	},
	'draft'
);

PMCPP_Tools::register(
	'list_terms',
	'Liste les termes d’une taxonomie (catégories par défaut) avec nombre de contenus.',
	array( 'taxonomy' => array( 'type' => 'string', 'description' => 'category (défaut), post_tag…' ), 'search' => array( 'type' => 'string' ) ),
	array(),
	function ( $a ) {
		$terms = get_terms( array( 'taxonomy' => PMCPP_Tools::arg( $a, 'taxonomy', 'category' ), 'hide_empty' => false, 'search' => PMCPP_Tools::arg( $a, 'search', '' ) ) );
		if ( is_wp_error( $terms ) ) {
			PMCPP_Tools::fail( $terms->get_error_message() );
		}
		return array_map( function ( $t ) {
			return array( 'id' => $t->term_id, 'name' => $t->name, 'slug' => $t->slug, 'parent' => $t->parent, 'count' => $t->count, 'description' => $t->description );
		}, $terms );
	}
);

PMCPP_Tools::register(
	'create_term',
	'Crée une catégorie, une étiquette ou un terme d’une autre taxonomie.',
	array(
		'name'        => array( 'type' => 'string' ),
		'taxonomy'    => array( 'type' => 'string', 'description' => 'category (défaut), post_tag…' ),
		'slug'        => array( 'type' => 'string' ),
		'parent'      => array( 'type' => 'integer' ),
		'description' => array( 'type' => 'string' ),
	),
	array( 'name' ),
	function ( $a ) {
		$tax = PMCPP_Tools::arg( $a, 'taxonomy', 'category' );
		$res = wp_insert_term( $a['name'], $tax, array_filter( array( 'slug' => PMCPP_Tools::arg( $a, 'slug' ), 'parent' => PMCPP_Tools::arg( $a, 'parent' ), 'description' => PMCPP_Tools::arg( $a, 'description' ) ) ) );
		if ( is_wp_error( $res ) ) {
			PMCPP_Tools::fail( $res->get_error_message() );
		}
		PMCPP_Log::add( 'create_term', 'Terme créé : ' . $a['name'] . ' (' . $tax . ')', array( 'term_id' => $res['term_id'] ) );
		return array( 'term_id' => $res['term_id'] );
	},
	'draft'
);

PMCPP_Tools::register(
	'get_meta',
	'Lit les métadonnées d’un contenu (toutes, ou une clé précise). Les clés internes commençant par « _ » sont incluses.',
	array( 'id' => array( 'type' => 'integer' ), 'key' => array( 'type' => 'string' ) ),
	array( 'id' ),
	function ( $a ) {
		$post = PMCPP_Tools::get_post( $a['id'] );
		if ( ! empty( $a['key'] ) ) {
			return array( $a['key'] => get_post_meta( $post->ID, $a['key'], true ) );
		}
		$all = array();
		foreach ( get_post_meta( $post->ID ) as $k => $v ) {
			$all[ $k ] = 1 === count( $v ) ? maybe_unserialize( $v[0] ) : array_map( 'maybe_unserialize', $v );
		}
		return $all;
	}
);

PMCPP_Tools::register(
	'update_meta',
	'Écrit (ou supprime avec delete=true) une métadonnée d’un contenu.',
	array( 'id' => array( 'type' => 'integer' ), 'key' => array( 'type' => 'string' ), 'value' => array( 'description' => 'Valeur (texte, nombre, tableau ou objet).' ), 'delete' => array( 'type' => 'boolean' ) ),
	array( 'id', 'key' ),
	function ( $a ) {
		$post = PMCPP_Tools::get_writable_post( $a['id'] );
		if ( ! empty( $a['delete'] ) ) {
			delete_post_meta( $post->ID, $a['key'] );
		} else {
			update_post_meta( $post->ID, $a['key'], wp_slash( PMCPP_Tools::arg( $a, 'value', '' ) ) );
		}
		PMCPP_Log::add( 'update_meta', 'Métadonnée ' . $a['key'] . ( ! empty( $a['delete'] ) ? ' supprimée' : ' modifiée' ) . ' : ' . $post->post_title, array( 'id' => $post->ID ) );
		return 'OK';
	},
	'draft'
);
