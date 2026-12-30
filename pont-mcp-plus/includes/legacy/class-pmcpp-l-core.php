<?php
/**
 * Modules repris de Pont MCP 1.2.x : suivi d'audience (GA4 / Tag Manager + consentement),
 * menus, widgets, options du thème, formulaires Brevo, extraits Code Snippets,
 * liens affiliés Amazon, Polylang.
 *
 * Ce fichier fournit aux modules repris ce qu'ils attendaient de l'ancienne extension
 * (réglages, niveaux d'accès, erreurs, fonctions utilitaires) et les inscrit dans le
 * registre d'outils de Pont MCP+.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PMCPP_L_Tool_Error extends PMCPP_Tool_Error {}

/**
 * Réglages propres aux modules repris (Amazon, extraits de code).
 * Les niveaux d'accès sont ceux de Pont MCP+.
 */
class PMCPP_L_Settings {

	const OPTION        = 'pmcpp_legacy_settings';
	const LEVEL_READ    = 'read';
	const LEVEL_DRAFTS  = 'draft';
	const LEVEL_FULL    = 'full';

	public static function get() {
		$saved = get_option( self::OPTION, null );
		if ( null === $saved ) {
			$saved = self::migrate();
		}
		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'amazon_tag'        => '',
				'amazon_domain'     => 'amazon.fr',
				'amazon_disclosure' => '',
				'allow_snippets'    => false,
			)
		);
	}

	public static function update( array $changes ) {
		update_option( self::OPTION, array_merge( self::get(), $changes ), false );
	}

	public static function allows( $level ) {
		return PMCPP_Tools::allowed( $level );
	}

	/** Reprend les réglages de l'ancienne extension Pont MCP, s'ils existent encore. */
	private static function migrate() {
		$old  = get_option( 'pont_mcp_settings', array() );
		$keep = array();
		if ( is_array( $old ) ) {
			foreach ( array( 'amazon_tag', 'amazon_domain', 'amazon_disclosure', 'allow_snippets' ) as $k ) {
				if ( isset( $old[ $k ] ) ) {
					$keep[ $k ] = $old[ $k ];
				}
			}
		}
		update_option( self::OPTION, $keep, false );
		return $keep;
	}
}

class PMCPP_L_Tools {

	public static function require_live_access_for_post( WP_Post $post ) {
		if ( in_array( $post->post_status, array( 'publish', 'future', 'private' ), true ) && ! PMCPP_Tools::allowed( 'full' ) ) {
			throw new PMCPP_L_Tool_Error( 'Ce contenu est en ligne : le niveau « Brouillons » ne permet pas de le modifier. Passez au niveau « Complet » dans Réglages › Pont MCP+.' );
		}
	}
}

class PMCPP_L_Tools_Media {

	/**
	 * Insère un bloc au début, à la fin (avant la mention des liens affiliés) ou après un intertitre.
	 */
	public static function insert_block( $content, $block, $position, $heading ) {
		$content = (string) $content;
		if ( 'start' === $position ) {
			return $block . "\n\n" . ltrim( $content );
		}
		if ( 'end' === $position ) {
			$marker = '<!-- wp:paragraph {"className":"' . PMCPP_L_Tools_Affiliate::DISCLOSURE_CLASS;
			$pos    = strrpos( $content, $marker );
			if ( false !== $pos ) {
				return rtrim( substr( $content, 0, $pos ) ) . "\n\n" . $block . "\n\n" . substr( $content, $pos );
			}
			return rtrim( $content ) . "\n\n" . $block;
		}

		if ( '' === trim( (string) $heading ) ) {
			throw new PMCPP_L_Tool_Error( 'Indiquez le texte de l’intertitre (heading).' );
		}
		if ( ! preg_match_all( '#<h([1-6])\b[^>]*>(.*?)</h\1>#is', $content, $matches, PREG_OFFSET_CAPTURE ) ) {
			throw new PMCPP_L_Tool_Error( 'Ce contenu ne contient aucun intertitre.' );
		}
		$needle = self::normalize( $heading );
		$found  = null;
		$titles = array();
		foreach ( $matches[0] as $i => $match ) {
			$text     = self::normalize( wp_strip_all_tags( $matches[2][ $i ][0] ) );
			$titles[] = trim( wp_strip_all_tags( $matches[2][ $i ][0] ) );
			if ( null === $found && '' !== $needle && false !== strpos( $text, $needle ) ) {
				$found = $match;
			}
		}
		if ( null === $found ) {
			throw new PMCPP_L_Tool_Error( 'Intertitre introuvable. Intertitres du contenu : « ' . implode( ' », « ', $titles ) . ' ».' );
		}

		list( $tag, $offset ) = $found;
		if ( 'after_heading' === $position ) {
			$end   = $offset + strlen( $tag );
			$close = strpos( $content, '<!-- /wp:heading -->', $end );
			if ( false !== $close && '' === trim( substr( $content, $end, $close - $end ) ) ) {
				$end = $close + strlen( '<!-- /wp:heading -->' );
			}
			return substr( $content, 0, $end ) . "\n\n" . $block . substr( $content, $end );
		}

		$start = $offset;
		$open  = strrpos( substr( $content, 0, $offset ), '<!-- wp:heading' );
		if ( false !== $open && '' === trim( preg_replace( '#^<!-- wp:heading.*?-->#s', '', substr( $content, $open, $offset - $open ) ) ) ) {
			$start = $open;
		}
		return substr( $content, 0, $start ) . $block . "\n\n" . substr( $content, $start );
	}

	private static function normalize( $text ) {
		$text = html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );
		$text = remove_accents( $text );
		$text = preg_replace( '/[\x{2019}\x{2018}`]/u', "'", $text );
		return strtolower( trim( preg_replace( '/\s+/', ' ', $text ) ) );
	}
}

/**
 * Inscription des outils repris et des fonctions côté visiteurs.
 */
class PMCPP_Legacy {

	public static function init() {
		self::migrate_tracking();
		self::register_tools();
		add_action( 'init', array( __CLASS__, 'migrate_seo' ), 5 );
		add_action( 'wp', array( __CLASS__, 'legacy_seo_extras' ) );

		// Le suivi d'audience n'est affiché qu'une fois : si l'ancienne extension Pont MCP
		// est encore active, elle continue de l'afficher et Pont MCP+ s'abstient.
		add_action( 'plugins_loaded', function () {
			if ( ! class_exists( 'Pont_MCP_Tracking' ) ) {
				PMCPP_L_Tracking::init();
			}
		}, 20 );

		add_action( 'admin_post_pmcpp_legacy_save', array( __CLASS__, 'save_settings' ) );
	}

	/** Reprend la configuration de suivi de l'ancienne extension. */
	private static function migrate_tracking() {
		if ( false === get_option( PMCPP_L_Tracking::OPTION, false ) ) {
			$old = get_option( 'pont_mcp_tracking', false );
			if ( is_array( $old ) ) {
				update_option( PMCPP_L_Tracking::OPTION, $old );
			}
		}
	}

	/**
	 * Reprend les titres, descriptions et mots-clés SEO enregistrés par l'ancienne extension
	 * (_pont_mcp_seo_*) dans les champs de Pont MCP+ (_pmcpp_seo_*). Une valeur déjà présente
	 * côté Pont MCP+ n'est jamais écrasée. Exécuté une seule fois.
	 */
	public static function migrate_seo() {
		if ( get_option( 'pmcpp_seo_migrated' ) ) {
			return;
		}
		global $wpdb;
		$map = array(
			'_pont_mcp_seo_title'         => '_pmcpp_seo_title',
			'_pont_mcp_seo_description'   => '_pmcpp_seo_description',
			'_pont_mcp_seo_focus_keyword' => '_pmcpp_seo_keyword',
		);
		$rows = $wpdb->get_results( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ('_pont_mcp_seo_title','_pont_mcp_seo_description','_pont_mcp_seo_focus_keyword') AND meta_value <> ''" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$count = 0;
		foreach ( (array) $rows as $r ) {
			$new = $map[ $r->meta_key ];
			if ( '' === (string) get_post_meta( $r->post_id, $new, true ) ) {
				update_post_meta( $r->post_id, $new, $r->meta_value );
				$count++;
			}
		}
		update_option( 'pmcpp_seo_migrated', time(), false );
		if ( $count ) {
			PMCPP_Log::add( 'migration', $count . ' champs SEO repris de l’ancienne extension Pont MCP' );
		}
	}

	/** noindex et adresse canonique réglés avec l'ancienne extension. */
	public static function legacy_seo_extras() {
		if ( class_exists( 'Pont_MCP_Tools_SEO' ) || 'pontmcp' !== PMCPP_SEO::provider() || ! is_singular() ) {
			return;
		}
		$id = get_queried_object_id();
		if ( get_post_meta( $id, '_pont_mcp_seo_noindex', true ) ) {
			add_filter( 'wp_robots', 'wp_robots_no_robots' );
		}
		$canonical = (string) get_post_meta( $id, '_pont_mcp_seo_canonical', true );
		if ( '' !== $canonical ) {
			remove_action( 'wp_head', 'rel_canonical' );
			add_action( 'wp_head', function () use ( $canonical ) {
				echo '<link rel="canonical" href="' . esc_url( $canonical ) . '">' . "\n";
			}, 1 );
		}
	}

	private static function register_tools() {
		$modules = array(
			array( 'PMCPP_L_Tools_Appearance', 'definitions' ),
			array( 'PMCPP_L_Tools_Extensions', 'definitions' ),
			array( 'PMCPP_L_Tools_Affiliate', 'definitions' ),
			array( 'PMCPP_L_Tracking', 'definitions' ),
			array( 'PMCPP_L_Polylang', 'definitions' ),
		);
		foreach ( $modules as $m ) {
			foreach ( call_user_func( $m ) as $name => $def ) {
				// Les outils que Pont MCP+ possède déjà (ex. add_menu_item) gardent leur version.
				if ( PMCPP_Tools::exists( $name ) ) {
					continue;
				}
				$required = isset( $def['required'] ) ? $def['required'] : array();
				PMCPP_Tools::register(
					$name,
					$def['description'],
					$def['properties'],
					$required,
					function ( $args ) use ( $name, $def ) {
						$args   = self::validate( $args, $def );
						$result = call_user_func( $def['handler'], $args );
						if ( 'read' !== $def['level'] ) {
							PMCPP_Log::add( $name, 'Outil ' . $name . ' exécuté' );
						}
						return $result;
					},
					$def['level']
				);
			}
		}
	}

	/** Contrôle et conversion des arguments, comme dans l'ancienne extension. */
	private static function validate( array $args, array $def ) {
		$clean = array();
		foreach ( $def['properties'] as $key => $schema ) {
			if ( ! array_key_exists( $key, $args ) || null === $args[ $key ] ) {
				continue;
			}
			$value = $args[ $key ];
			$types = isset( $schema['type'] ) ? (array) $schema['type'] : array( 'string' );

			if ( in_array( 'integer', $types, true ) && is_numeric( $value ) && (int) $value == $value ) { // phpcs:ignore Universal.Operators.StrictComparisons
				$value = (int) $value;
			} elseif ( in_array( 'boolean', $types, true ) && is_string( $value ) ) {
				$value = in_array( strtolower( $value ), array( '1', 'true', 'oui', 'yes' ), true );
			}

			$ok = ( in_array( 'string', $types, true ) && is_string( $value ) )
				|| ( in_array( 'integer', $types, true ) && is_int( $value ) )
				|| ( in_array( 'boolean', $types, true ) && is_bool( $value ) )
				|| ( in_array( 'array', $types, true ) && is_array( $value ) )
				|| ( in_array( 'object', $types, true ) && is_array( $value ) );
			if ( ! $ok ) {
				throw new PMCPP_L_Tool_Error( 'Type invalide pour « ' . $key . ' » (attendu : ' . implode( ' ou ', $types ) . ').' );
			}
			if ( isset( $schema['enum'] ) && ! in_array( $value, $schema['enum'], true ) ) {
				throw new PMCPP_L_Tool_Error( 'Valeur invalide pour « ' . $key . ' ». Valeurs possibles : ' . implode( ', ', $schema['enum'] ) . '.' );
			}
			$clean[ $key ] = $value;
		}
		return $clean;
	}

	/* ------------------------------------------------------------------ */
	/* Réglages (affichés dans Réglages › Pont MCP+)                        */
	/* ------------------------------------------------------------------ */

	public static function save_settings() {
		check_admin_referer( 'pmcpp_legacy_save' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Accès refusé' );
		}
		$domain = strtolower( sanitize_text_field( wp_unslash( isset( $_POST['amazon_domain'] ) ? $_POST['amazon_domain'] : 'amazon.fr' ) ) );
		PMCPP_L_Settings::update(
			array(
				'amazon_tag'        => sanitize_text_field( wp_unslash( isset( $_POST['amazon_tag'] ) ? $_POST['amazon_tag'] : '' ) ),
				'amazon_domain'     => preg_match( '/^amazon\.[a-z.]{2,6}$/', $domain ) ? $domain : 'amazon.fr',
				'amazon_disclosure' => sanitize_text_field( wp_unslash( isset( $_POST['amazon_disclosure'] ) ? $_POST['amazon_disclosure'] : '' ) ),
				'allow_snippets'    => ! empty( $_POST['allow_snippets'] ),
			)
		);
		wp_safe_redirect( add_query_arg( 'pmcpp_msg', rawurlencode( 'Réglages enregistrés.' ), admin_url( 'options-general.php?page=pont-mcp-plus' ) ) );
		exit;
	}

	public static function admin_section() {
		$s = PMCPP_L_Settings::get();
		$t = PMCPP_L_Tracking::get();
		?>
		<h2>Suivi d’audience</h2>
		<p>
			<?php if ( $t['ga4_id'] || $t['gtm_id'] ) : ?>
				Actif : <code><?php echo esc_html( trim( $t['ga4_id'] . ' ' . $t['gtm_id'] ) ); ?></code>,
				bandeau de consentement <?php echo $t['consent_banner'] ? 'affiché' : 'désactivé'; ?>.
			<?php else : ?>
				Aucun identifiant Google Analytics ou Tag Manager. Claude peut le configurer avec l’outil <code>set_tracking</code>.
			<?php endif; ?>
			<?php if ( class_exists( 'Pont_MCP_Tracking' ) ) : ?>
				<br><strong>L’ancienne extension Pont MCP est active : c’est elle qui affiche le suivi tant qu’elle n’est pas désactivée.</strong>
			<?php endif; ?>
			Lien « Gérer les cookies » pour les visiteurs : code court <code>[pont_cookies]</code>.
		</p>

		<h2>Liens affiliés et extraits de code</h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="pmcpp_legacy_save">
			<?php wp_nonce_field( 'pmcpp_legacy_save' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="pmcpp_amazon_tag">Identifiant Partenaire Amazon</label></th>
					<td><input type="text" id="pmcpp_amazon_tag" name="amazon_tag" class="regular-text" value="<?php echo esc_attr( $s['amazon_tag'] ); ?>" placeholder="monsite-21"></td>
				</tr>
				<tr>
					<th scope="row"><label for="pmcpp_amazon_domain">Boutique Amazon</label></th>
					<td><input type="text" id="pmcpp_amazon_domain" name="amazon_domain" class="regular-text" value="<?php echo esc_attr( $s['amazon_domain'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="pmcpp_amazon_disclosure">Mention obligatoire</label></th>
					<td><input type="text" id="pmcpp_amazon_disclosure" name="amazon_disclosure" class="large-text" value="<?php echo esc_attr( $s['amazon_disclosure'] ); ?>" placeholder="<?php echo esc_attr( PMCPP_L_Tools_Affiliate::DEFAULT_DISCLOSURE ); ?>"></td>
				</tr>
				<tr>
					<th scope="row">Extraits de code</th>
					<td><label><input type="checkbox" name="allow_snippets" value="1" <?php checked( ! empty( $s['allow_snippets'] ) ); ?>> Autoriser Claude à créer et activer des extraits de code (extension Code Snippets, niveau Complet requis)</label></td>
				</tr>
			</table>
			<?php submit_button( 'Enregistrer' ); ?>
		</form>
		<?php
	}
}
