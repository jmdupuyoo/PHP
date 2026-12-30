<?php
/**
 * Registre des outils MCP et fonctions utilitaires communes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PMCPP_Tool_Error extends Exception {}

class PMCPP_Tools {

	private static $tools = array();

	const RANK = array( 'read' => 0, 'draft' => 1, 'full' => 2 );

	/**
	 * Déclare un outil.
	 *
	 * @param string   $name        Nom de l'outil.
	 * @param string   $description Description (en français, lue par Claude).
	 * @param array    $properties  Propriétés du schéma JSON des arguments.
	 * @param array    $required    Arguments obligatoires.
	 * @param callable $callback    Reçoit le tableau d'arguments, renvoie un tableau ou une chaîne.
	 * @param string   $level       Niveau d'accès minimal : read, draft ou full.
	 */
	public static function register( $name, $description, array $properties, array $required, $callback, $level = 'read' ) {
		self::$tools[ $name ] = array(
			'name'        => $name,
			'description' => $description,
			'properties'  => $properties,
			'required'    => $required,
			'callback'    => $callback,
			'level'       => $level,
		);
	}

	public static function exists( $name ) {
		return isset( self::$tools[ $name ] );
	}

	public static function allowed( $level ) {
		return self::RANK[ PMCPP_Settings::access_level() ] >= self::RANK[ $level ];
	}

	public static function definitions() {
		$out = array();
		foreach ( self::$tools as $t ) {
			if ( ! self::allowed( $t['level'] ) ) {
				continue;
			}
			$schema = array( 'type' => 'object', 'properties' => empty( $t['properties'] ) ? new stdClass() : $t['properties'] );
			if ( ! empty( $t['required'] ) ) {
				$schema['required'] = $t['required'];
			}
			$out[] = array(
				'name'        => $t['name'],
				'description' => $t['description'],
				'inputSchema' => $schema,
				'annotations' => array(
					'readOnlyHint'    => 'read' === $t['level'],
					'destructiveHint' => false !== strpos( $t['name'], 'trash' ) || false !== strpos( $t['name'], 'remove' ) || false !== strpos( $t['name'], 'delete' ),
				),
			);
		}
		return $out;
	}

	public static function call( $name, array $args ) {
		if ( ! isset( self::$tools[ $name ] ) ) {
			return self::error_result( 'Outil inconnu : ' . $name );
		}
		$tool = self::$tools[ $name ];
		if ( ! self::allowed( $tool['level'] ) ) {
			return self::error_result( 'Cet outil demande le niveau d’accès « ' . $tool['level'] . ' ». Niveau actuel : ' . PMCPP_Settings::access_level() . '. Modifiable dans Réglages > Pont MCP+.' );
		}
		foreach ( $tool['required'] as $req ) {
			if ( ! isset( $args[ $req ] ) || '' === $args[ $req ] ) {
				return self::error_result( 'Argument obligatoire manquant : ' . $req );
			}
		}
		try {
			$result = call_user_func( $tool['callback'], $args );
		} catch ( PMCPP_Tool_Error $e ) {
			return self::error_result( $e->getMessage() );
		} catch ( Throwable $e ) {
			return self::error_result( 'Erreur interne : ' . $e->getMessage() );
		}
		if ( is_wp_error( $result ) ) {
			return self::error_result( $result->get_error_message() );
		}
		$text = is_string( $result ) ? $result : wp_json_encode( $result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
		return array( 'content' => array( array( 'type' => 'text', 'text' => (string) $text ) ) );
	}

	private static function error_result( $message ) {
		return array( 'content' => array( array( 'type' => 'text', 'text' => $message ) ), 'isError' => true );
	}

	/* ------------------------------------------------------------------ */
	/* Utilitaires                                                         */
	/* ------------------------------------------------------------------ */

	public static function fail( $message ) {
		throw new PMCPP_Tool_Error( $message );
	}

	public static function arg( array $args, $key, $default = null ) {
		return isset( $args[ $key ] ) ? $args[ $key ] : $default;
	}

	/** Récupère un contenu et vérifie qu'il est lisible. */
	public static function get_post( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post ) {
			self::fail( 'Contenu introuvable : ' . $id );
		}
		return $post;
	}

	/** Récupère un contenu et vérifie qu'il peut être modifié au niveau d'accès actuel. */
	public static function get_writable_post( $id ) {
		$post = self::get_post( $id );
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			self::fail( 'Droits insuffisants pour modifier ce contenu.' );
		}
		if ( 'full' !== PMCPP_Settings::access_level() && ! in_array( $post->post_status, array( 'draft', 'pending', 'auto-draft' ), true ) ) {
			self::fail( 'Niveau d’accès « Brouillons » : seuls les brouillons peuvent être modifiés (statut actuel : ' . $post->post_status . ').' );
		}
		return $post;
	}

	/** Statut autorisé pour une création/modification. */
	public static function allowed_status( $status ) {
		$status = $status ? (string) $status : 'draft';
		if ( ! in_array( $status, array( 'draft', 'pending', 'publish', 'private', 'future' ), true ) ) {
			self::fail( 'Statut invalide : ' . $status );
		}
		if ( 'full' !== PMCPP_Settings::access_level() && ! in_array( $status, array( 'draft', 'pending' ), true ) ) {
			self::fail( 'Niveau d’accès « Brouillons » : publication impossible.' );
		}
		return $status;
	}

	/**
	 * Met à jour le contenu d'un article/page en garantissant une révision de l'état précédent.
	 */
	public static function save_post_content( WP_Post $post, $new_content, $tool, $summary, array $extra = array() ) {
		self::ensure_revision( $post );
		$data = array_merge( array( 'ID' => $post->ID, 'post_content' => $new_content ), $extra );
		$res  = wp_update_post( wp_slash( $data ), true );
		if ( is_wp_error( $res ) ) {
			self::fail( $res->get_error_message() );
		}
		PMCPP_Log::add( $tool, $summary, array( 'id' => $post->ID, 'title' => get_the_title( $post->ID ) ) );
		return $res;
	}

	/** S'assure que l'état actuel est conservé en révision avant modification. */
	public static function ensure_revision( WP_Post $post ) {
		if ( ! wp_revisions_enabled( $post ) ) {
			return;
		}
		$revisions = wp_get_post_revisions( $post->ID, array( 'numberposts' => 1 ) );
		$latest    = $revisions ? reset( $revisions ) : null;
		if ( ! $latest || $latest->post_content !== $post->post_content || $latest->post_title !== $post->post_title ) {
			_wp_put_post_revision( $post );
		}
	}

	public static function summarize_post( WP_Post $p ) {
		return array(
			'id'       => $p->ID,
			'type'     => $p->post_type,
			'status'   => $p->post_status,
			'title'    => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
			'slug'     => $p->post_name,
			'link'     => get_permalink( $p ),
			'modified' => $p->post_modified,
			'parent'   => $p->post_parent,
		);
	}
}
