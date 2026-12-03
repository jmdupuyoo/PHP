<?php
/**
 * Outils : médiathèque.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function pmcpp_media_summary( $id ) {
	$meta = wp_get_attachment_metadata( $id );
	return array(
		'id'      => $id,
		'title'   => get_the_title( $id ),
		'url'     => wp_get_attachment_url( $id ),
		'alt'     => get_post_meta( $id, '_wp_attachment_image_alt', true ),
		'caption' => wp_get_attachment_caption( $id ),
		'mime'    => get_post_mime_type( $id ),
		'width'   => isset( $meta['width'] ) ? $meta['width'] : null,
		'height'  => isset( $meta['height'] ) ? $meta['height'] : null,
	);
}

PMCPP_Tools::register(
	'list_media',
	'Liste la médiathèque (images et fichiers) : id, adresse, texte alternatif, légende, dimensions.',
	array(
		'search'   => array( 'type' => 'string' ),
		'mime'     => array( 'type' => 'string', 'description' => 'image, application/pdf…' ),
		'per_page' => array( 'type' => 'integer', 'description' => 'Défaut 40.' ),
		'page'     => array( 'type' => 'integer' ),
		'missing_alt' => array( 'type' => 'boolean', 'description' => 'Seulement les images sans texte alternatif.' ),
	),
	array(),
	function ( $a ) {
		$q = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => min( 100, (int) PMCPP_Tools::arg( $a, 'per_page', 40 ) ),
			'paged'          => max( 1, (int) PMCPP_Tools::arg( $a, 'page', 1 ) ),
			's'              => PMCPP_Tools::arg( $a, 'search', '' ),
			'post_mime_type' => PMCPP_Tools::arg( $a, 'mime', '' ),
			'fields'         => 'ids',
		);
		if ( ! empty( $a['missing_alt'] ) ) {
			$q['post_mime_type'] = 'image';
			$q['meta_query']     = array( 'relation' => 'OR', array( 'key' => '_wp_attachment_image_alt', 'compare' => 'NOT EXISTS' ), array( 'key' => '_wp_attachment_image_alt', 'value' => '' ) );
		}
		$query = new WP_Query( $q );
		return array( 'total' => (int) $query->found_posts, 'items' => array_map( 'pmcpp_media_summary', $query->posts ) );
	}
);

PMCPP_Tools::register(
	'upload_media',
	'Ajoute un fichier à la médiathèque à partir d’une URL publique (ex. image libre de droits) ou d’un contenu encodé en base64. Renseignez le texte alternatif.',
	array(
		'url'      => array( 'type' => 'string', 'description' => 'URL du fichier à importer.' ),
		'base64'   => array( 'type' => 'string', 'description' => 'Contenu encodé en base64 (alternative à url).' ),
		'filename' => array( 'type' => 'string', 'description' => 'Nom du fichier (obligatoire avec base64).' ),
		'title'    => array( 'type' => 'string' ),
		'alt'      => array( 'type' => 'string' ),
		'caption'  => array( 'type' => 'string', 'description' => 'Légende (crédit photo par exemple).' ),
		'attach_to' => array( 'type' => 'integer', 'description' => 'Contenu auquel rattacher le média.' ),
		'set_featured' => array( 'type' => 'boolean', 'description' => 'Utiliser comme image mise en avant de attach_to.' ),
	),
	array(),
	function ( $a ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		if ( ! empty( $a['url'] ) ) {
			$tmp = download_url( $a['url'], 60 );
			if ( is_wp_error( $tmp ) ) {
				PMCPP_Tools::fail( 'Téléchargement impossible : ' . $tmp->get_error_message() );
			}
			$name = ! empty( $a['filename'] ) ? $a['filename'] : basename( (string) wp_parse_url( $a['url'], PHP_URL_PATH ) );
		} elseif ( ! empty( $a['base64'] ) && ! empty( $a['filename'] ) ) {
			$bin = base64_decode( preg_replace( '#^data:[^;]+;base64,#', '', $a['base64'] ), true );
			if ( false === $bin ) {
				PMCPP_Tools::fail( 'base64 invalide.' );
			}
			$tmp = wp_tempnam( $a['filename'] );
			file_put_contents( $tmp, $bin );
			$name = $a['filename'];
		} else {
			PMCPP_Tools::fail( 'Indiquez url, ou base64 et filename.' );
		}
		if ( ! pathinfo( $name, PATHINFO_EXTENSION ) ) {
			$type = wp_get_image_mime( $tmp );
			$ext  = $type ? array_search( $type, wp_get_mime_types(), true ) : '';
			$name .= $ext ? '.' . explode( '|', $ext )[0] : '';
		}
		$file = array( 'name' => sanitize_file_name( $name ), 'tmp_name' => $tmp );
		$id   = media_handle_sideload( $file, (int) PMCPP_Tools::arg( $a, 'attach_to', 0 ), PMCPP_Tools::arg( $a, 'title' ) );
		if ( is_wp_error( $id ) ) {
			@unlink( $tmp );
			PMCPP_Tools::fail( $id->get_error_message() );
		}
		if ( isset( $a['alt'] ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $a['alt'] ) );
		}
		if ( isset( $a['caption'] ) ) {
			wp_update_post( array( 'ID' => $id, 'post_excerpt' => wp_kses_post( $a['caption'] ) ) );
		}
		if ( ! empty( $a['set_featured'] ) && ! empty( $a['attach_to'] ) ) {
			PMCPP_Tools::get_writable_post( $a['attach_to'] );
			set_post_thumbnail( (int) $a['attach_to'], $id );
		}
		PMCPP_Log::add( 'upload_media', 'Média ajouté : ' . $name, array( 'media' => $id ) );
		return pmcpp_media_summary( $id );
	},
	'draft'
);

PMCPP_Tools::register(
	'update_media',
	'Modifie le titre, le texte alternatif, la légende ou la description d’un média.',
	array(
		'id'          => array( 'type' => 'integer' ),
		'title'       => array( 'type' => 'string' ),
		'alt'         => array( 'type' => 'string' ),
		'caption'     => array( 'type' => 'string' ),
		'description' => array( 'type' => 'string' ),
	),
	array( 'id' ),
	function ( $a ) {
		$p = get_post( (int) $a['id'] );
		if ( ! $p || 'attachment' !== $p->post_type ) {
			PMCPP_Tools::fail( 'Média introuvable.' );
		}
		$data = array( 'ID' => $p->ID );
		if ( isset( $a['title'] ) ) {
			$data['post_title'] = $a['title'];
		}
		if ( isset( $a['caption'] ) ) {
			$data['post_excerpt'] = $a['caption'];
		}
		if ( isset( $a['description'] ) ) {
			$data['post_content'] = $a['description'];
		}
		wp_update_post( wp_slash( $data ) );
		if ( isset( $a['alt'] ) ) {
			update_post_meta( $p->ID, '_wp_attachment_image_alt', sanitize_text_field( $a['alt'] ) );
		}
		PMCPP_Log::add( 'update_media', 'Média modifié : ' . $p->post_title, array( 'media' => $p->ID ) );
		return pmcpp_media_summary( $p->ID );
	},
	'draft'
);

PMCPP_Tools::register(
	'insert_media',
	'Insère une image de la médiathèque dans un contenu (bloc image Gutenberg), au début, à la fin, ou après le N-ième titre/paragraphe.',
	array(
		'id'       => array( 'type' => 'integer', 'description' => 'Contenu à modifier.' ),
		'media_id' => array( 'type' => 'integer' ),
		'position' => array( 'type' => 'string', 'enum' => array( 'start', 'end', 'after_heading', 'after_paragraph' ), 'description' => 'Défaut : end.' ),
		'index'    => array( 'type' => 'integer', 'description' => 'Pour after_heading / after_paragraph : numéro (1 = premier).' ),
		'size'     => array( 'type' => 'string', 'description' => 'large (défaut), medium, full.' ),
		'caption'  => array( 'type' => 'string' ),
		'align'    => array( 'type' => 'string', 'enum' => array( 'center', 'left', 'right', 'wide', 'full' ) ),
	),
	array( 'id', 'media_id' ),
	function ( $a ) {
		$post  = PMCPP_Tools::get_writable_post( $a['id'] );
		$mid   = (int) $a['media_id'];
		$size  = PMCPP_Tools::arg( $a, 'size', 'large' );
		$src   = wp_get_attachment_image_url( $mid, $size );
		if ( ! $src ) {
			PMCPP_Tools::fail( 'Image introuvable.' );
		}
		$alt     = esc_attr( get_post_meta( $mid, '_wp_attachment_image_alt', true ) );
		$caption = isset( $a['caption'] ) ? $a['caption'] : wp_get_attachment_caption( $mid );
		$attrs   = array( 'id' => $mid, 'sizeSlug' => $size, 'linkDestination' => 'none' );
		$class   = 'wp-block-image size-' . $size;
		if ( ! empty( $a['align'] ) ) {
			$attrs['align'] = $a['align'];
			$class         .= ' align' . $a['align'];
		}
		$block = '<!-- wp:image ' . wp_json_encode( $attrs ) . " -->\n<figure class=\"" . $class . '"><img src="' . esc_url( $src ) . '" alt="' . $alt . '" class="wp-image-' . $mid . '"/>'
			. ( $caption ? '<figcaption>' . wp_kses_post( $caption ) . '</figcaption>' : '' ) . "</figure>\n<!-- /wp:image -->";

		$content  = $post->post_content;
		$position = PMCPP_Tools::arg( $a, 'position', 'end' );
		if ( 'start' === $position ) {
			$content = $block . "\n\n" . $content;
		} elseif ( 'end' === $position ) {
			$content = rtrim( $content ) . "\n\n" . $block;
		} else {
			$closer = 'after_heading' === $position ? '<!-- /wp:heading -->' : '<!-- /wp:paragraph -->';
			$n      = max( 1, (int) PMCPP_Tools::arg( $a, 'index', 1 ) );
			$offset = -1;
			for ( $k = 0; $k < $n; $k++ ) {
				$offset = strpos( $content, $closer, $offset + 1 );
				if ( false === $offset ) {
					PMCPP_Tools::fail( 'Le contenu ne contient pas ' . $n . ' bloc(s) de ce type.' );
				}
			}
			$cut     = $offset + strlen( $closer );
			$content = substr( $content, 0, $cut ) . "\n\n" . $block . substr( $content, $cut );
		}
		PMCPP_Tools::save_post_content( $post, $content, 'insert_media', 'Image ' . $mid . ' insérée dans « ' . $post->post_title . ' »' );
		return 'Image insérée.';
	},
	'draft'
);

PMCPP_Tools::register(
	'search_free_images',
	'Cherche des images libres de droits sur Wikimedia Commons (licence et auteur indiqués). Importez ensuite avec upload_media en mettant le crédit en légende.',
	array( 'query' => array( 'type' => 'string', 'description' => 'Mots-clés (en anglais ou en latin pour les espèces, de préférence).' ), 'limit' => array( 'type' => 'integer', 'description' => 'Défaut 10.' ) ),
	array( 'query' ),
	function ( $a ) {
		$url  = add_query_arg( array(
			'action'       => 'query',
			'format'       => 'json',
			'generator'    => 'search',
			'gsrsearch'    => 'filetype:bitmap ' . $a['query'],
			'gsrnamespace' => 6,
			'gsrlimit'     => min( 30, (int) PMCPP_Tools::arg( $a, 'limit', 10 ) ),
			'prop'         => 'imageinfo',
			'iiprop'       => 'url|size|extmetadata',
			'iiurlwidth'   => 1280,
		), 'https://commons.wikimedia.org/w/api.php' );
		$resp = wp_remote_get( $url, array( 'timeout' => 20, 'user-agent' => 'PontMCPPlus/' . PMCPP_VERSION . ' (WordPress)' ) );
		if ( is_wp_error( $resp ) ) {
			PMCPP_Tools::fail( $resp->get_error_message() );
		}
		$data = json_decode( wp_remote_retrieve_body( $resp ), true );
		$out  = array();
		foreach ( isset( $data['query']['pages'] ) ? $data['query']['pages'] : array() as $p ) {
			if ( empty( $p['imageinfo'][0] ) ) {
				continue;
			}
			$ii    = $p['imageinfo'][0];
			$meta  = isset( $ii['extmetadata'] ) ? $ii['extmetadata'] : array();
			$out[] = array(
				'title'    => $p['title'],
				'url'      => isset( $ii['thumburl'] ) ? $ii['thumburl'] : $ii['url'],
				'original' => $ii['url'],
				'width'    => $ii['width'],
				'height'   => $ii['height'],
				'license'  => isset( $meta['LicenseShortName']['value'] ) ? $meta['LicenseShortName']['value'] : '',
				'author'   => isset( $meta['Artist']['value'] ) ? wp_strip_all_tags( $meta['Artist']['value'] ) : '',
				'page'     => $ii['descriptionurl'],
			);
		}
		return $out;
	}
);
