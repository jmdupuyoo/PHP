<?php
/**
 * Outils : informations sur le site, extensions, thème, menus, journal.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

PMCPP_Tools::register(
	'site_overview',
	'Nom, adresse, version de WordPress et de PHP, thème actif, extensions actives, nombre de contenus par type et statut, niveau d’accès accordé à Claude.',
	array(),
	array(),
	function () {
		$counts = array();
		foreach ( get_post_types( array( 'public' => true ), 'names' ) as $type ) {
			if ( 'attachment' === $type ) {
				$att = (array) wp_count_attachments();
				unset( $att['trash'] );
				$counts[ $type ] = (int) array_sum( $att );
				continue;
			}
			$c = (array) wp_count_posts( $type );
			$counts[ $type ] = array_filter( array_map( 'intval', array_intersect_key( $c, array_flip( array( 'publish', 'draft', 'pending', 'private', 'future' ) ) ) ) );
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active = array();
		foreach ( get_plugins() as $file => $data ) {
			if ( is_plugin_active( $file ) ) {
				$active[] = $data['Name'] . ' ' . $data['Version'];
			}
		}
		$theme = wp_get_theme();
		return array(
			'name'         => get_bloginfo( 'name' ),
			'description'  => get_bloginfo( 'description' ),
			'url'          => home_url( '/' ),
			'language'     => get_locale(),
			'wordpress'    => get_bloginfo( 'version' ),
			'php'          => PHP_VERSION,
			'theme'        => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) . ( $theme->parent() ? ' (enfant de ' . $theme->parent()->get( 'Name' ) . ')' : '' ),
			'block_theme'  => function_exists( 'wp_is_block_theme' ) ? wp_is_block_theme() : false,
			'plugins'      => $active,
			'content'      => $counts,
			'seo_plugin'   => PMCPP_SEO::provider(),
			'access_level' => PMCPP_Settings::access_label(),
			'connector'    => 'Pont MCP+ ' . PMCPP_VERSION,
		);
	}
);

PMCPP_Tools::register(
	'list_plugins',
	'Extensions installées, version et état (active ou non).',
	array(),
	array(),
	function () {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$out = array();
		foreach ( get_plugins() as $file => $data ) {
			$out[] = array( 'file' => $file, 'name' => $data['Name'], 'version' => $data['Version'], 'active' => is_plugin_active( $file ) );
		}
		return $out;
	}
);

PMCPP_Tools::register(
	'theme_info',
	'Thème actif : nom, version, thème parent, feuilles de style, réglages de personnalisation principaux, zones de menus et de widgets.',
	array(),
	array(),
	function () {
		$theme = wp_get_theme();
		return array(
			'name'           => $theme->get( 'Name' ),
			'version'        => $theme->get( 'Version' ),
			'parent'         => $theme->parent() ? $theme->parent()->get( 'Name' ) : null,
			'stylesheet_uri' => get_stylesheet_uri(),
			'template'       => get_template(),
			'menu_locations' => get_registered_nav_menus(),
			'sidebars'       => array_map( function ( $s ) {
				return $s['name'];
			}, isset( $GLOBALS['wp_registered_sidebars'] ) ? $GLOBALS['wp_registered_sidebars'] : array() ),
			'theme_mods'     => array_filter( (array) get_theme_mods(), 'is_scalar' ),
		);
	}
);

PMCPP_Tools::register(
	'fetch_site_url',
	'Récupère le HTML réel d’une page du site (classes CSS, feuilles de style chargées, rendu final). Limité aux adresses du site. Option « text » pour obtenir seulement le texte visible.',
	array(
		'url'       => array( 'type' => 'string', 'description' => 'Adresse complète ou chemin (ex. /formation-apiculture-paca/).' ),
		'text_only' => array( 'type' => 'boolean', 'description' => 'Renvoie le texte visible plutôt que le HTML.' ),
		'max_chars' => array( 'type' => 'integer', 'description' => 'Longueur maximale (défaut 60000).' ),
	),
	array( 'url' ),
	function ( $a ) {
		$url = $a['url'];
		if ( 0 === strpos( $url, '/' ) ) {
			$url = home_url( $url );
		}
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( wp_parse_url( $url, PHP_URL_HOST ) !== $home ) {
			PMCPP_Tools::fail( 'Seules les adresses du site (' . $home . ') sont autorisées. Pour un site externe, utilisez check_links.' );
		}
		$resp = wp_remote_get( $url, array( 'timeout' => 20, 'redirection' => 5, 'sslverify' => false ) );
		if ( is_wp_error( $resp ) ) {
			PMCPP_Tools::fail( $resp->get_error_message() );
		}
		$body = wp_remote_retrieve_body( $resp );
		if ( ! empty( $a['text_only'] ) ) {
			$body = preg_replace( '#<(script|style|noscript)[^>]*>.*?</\1>#is', '', $body );
			$body = trim( preg_replace( '/\n\s*\n+/', "\n\n", html_entity_decode( wp_strip_all_tags( $body ), ENT_QUOTES, 'UTF-8' ) ) );
		}
		$max = isset( $a['max_chars'] ) ? max( 1000, (int) $a['max_chars'] ) : 60000;
		return array(
			'status'    => wp_remote_retrieve_response_code( $resp ),
			'length'    => strlen( $body ),
			'truncated' => strlen( $body ) > $max,
			'content'   => mb_substr( $body, 0, $max ),
		);
	}
);

PMCPP_Tools::register(
	'activity_log',
	'Journal des actions effectuées par Claude via ce connecteur (plus récentes d’abord). Filtrable par outil ou par contenu.',
	array(
		'limit' => array( 'type' => 'integer', 'description' => 'Nombre de lignes (défaut 30).' ),
		'tool'  => array( 'type' => 'string', 'description' => 'Ne garder qu’un outil (ex. directory_update_entry).' ),
		'id'    => array( 'type' => 'integer', 'description' => 'Ne garder que les actions sur ce contenu.' ),
	),
	array(),
	function ( $a ) {
		return PMCPP_Log::recent( isset( $a['limit'] ) ? (int) $a['limit'] : 30, isset( $a['tool'] ) ? $a['tool'] : '', isset( $a['id'] ) ? (int) $a['id'] : 0 );
	}
);

PMCPP_Tools::register(
	'list_menus',
	'Menus de navigation, leur emplacement et leurs éléments.',
	array(),
	array(),
	function () {
		$locations = get_nav_menu_locations();
		$out       = array();
		foreach ( wp_get_nav_menus() as $menu ) {
			$items = array();
			foreach ( (array) wp_get_nav_menu_items( $menu->term_id ) as $it ) {
				$items[] = array( 'id' => $it->ID, 'title' => $it->title, 'url' => $it->url, 'parent' => (int) $it->menu_item_parent, 'object_id' => (int) $it->object_id, 'type' => $it->object );
			}
			$out[] = array( 'id' => $menu->term_id, 'name' => $menu->name, 'locations' => array_keys( $locations, $menu->term_id, true ), 'items' => $items );
		}
		return $out;
	}
);

PMCPP_Tools::register(
	'add_menu_item',
	'Ajoute un élément à un menu : un contenu existant (object_id) ou un lien personnalisé (url).',
	array(
		'menu_id'   => array( 'type' => 'integer' ),
		'title'     => array( 'type' => 'string', 'description' => 'Libellé (facultatif pour un contenu : son titre est utilisé).' ),
		'object_id' => array( 'type' => 'integer', 'description' => 'Identifiant de la page ou de l’article.' ),
		'url'       => array( 'type' => 'string', 'description' => 'Lien personnalisé.' ),
		'parent_id' => array( 'type' => 'integer', 'description' => 'Élément parent (sous-menu).' ),
		'position'  => array( 'type' => 'integer' ),
	),
	array( 'menu_id' ),
	function ( $a ) {
		$data = array( 'menu-item-status' => 'publish', 'menu-item-title' => isset( $a['title'] ) ? $a['title'] : '', 'menu-item-parent-id' => isset( $a['parent_id'] ) ? (int) $a['parent_id'] : 0 );
		if ( isset( $a['position'] ) ) {
			$data['menu-item-position'] = (int) $a['position'];
		}
		if ( ! empty( $a['object_id'] ) ) {
			$p = PMCPP_Tools::get_post( $a['object_id'] );
			$data += array( 'menu-item-object-id' => $p->ID, 'menu-item-object' => $p->post_type, 'menu-item-type' => 'post_type' );
		} elseif ( ! empty( $a['url'] ) ) {
			$data += array( 'menu-item-url' => esc_url_raw( $a['url'] ), 'menu-item-type' => 'custom' );
		} else {
			PMCPP_Tools::fail( 'Indiquez object_id ou url.' );
		}
		$id = wp_update_nav_menu_item( (int) $a['menu_id'], 0, $data );
		if ( is_wp_error( $id ) ) {
			PMCPP_Tools::fail( $id->get_error_message() );
		}
		PMCPP_Log::add( 'add_menu_item', 'Élément ajouté au menu ' . (int) $a['menu_id'], array( 'menu_item' => $id ) );
		return array( 'menu_item_id' => $id );
	},
	'full'
);

PMCPP_Tools::register(
	'delete_menu_item',
	'Supprime un élément de menu.',
	array( 'menu_item_id' => array( 'type' => 'integer' ) ),
	array( 'menu_item_id' ),
	function ( $a ) {
		$item = get_post( (int) $a['menu_item_id'] );
		if ( ! $item || 'nav_menu_item' !== $item->post_type ) {
			PMCPP_Tools::fail( 'Élément de menu introuvable.' );
		}
		wp_delete_post( $item->ID, true );
		PMCPP_Log::add( 'delete_menu_item', 'Élément de menu supprimé : ' . $item->post_title, array( 'menu_item' => $item->ID ) );
		return 'Élément supprimé.';
	},
	'full'
);
