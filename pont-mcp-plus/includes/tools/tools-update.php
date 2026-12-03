<?php
/**
 * Outils : version du connecteur, mise à jour et retour arrière.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function pmcpp_require_self_update() {
	if ( ! PMCPP_Settings::get( 'allow_self_update' ) ) {
		PMCPP_Tools::fail( 'Les mises à jour pilotées par Claude sont désactivées (Réglages › Pont MCP+). La mise à jour reste possible depuis Tableau de bord › Mises à jour.' );
	}
	if ( ! current_user_can( 'update_plugins' ) ) {
		PMCPP_Tools::fail( 'Droits insuffisants pour mettre à jour les extensions.' );
	}
}

PMCPP_Tools::register(
	'connector_version',
	'Version installée de Pont MCP+, dernière version disponible (source de mise à jour configurée), nouveautés, versions publiées et sauvegardes disponibles pour un retour arrière.',
	array( 'refresh' => array( 'type' => 'boolean', 'description' => 'Ignorer le cache et interroger la source maintenant.' ) ),
	array(),
	function ( $a ) {
		$latest = PMCPP_Updater::latest( ! empty( $a['refresh'] ) );
		$out    = array(
			'installed'          => PMCPP_VERSION,
			'source'             => PMCPP_Settings::get( 'update_source' ),
			'repository'         => PMCPP_Settings::get( 'update_repo' ),
			'claude_can_update'  => (bool) PMCPP_Settings::get( 'allow_self_update' ),
			'wp_auto_update'     => in_array( PMCPP_Updater::basename(), (array) get_site_option( 'auto_update_plugins', array() ), true ),
			'backups'            => array_map( function ( $b ) {
				return array( 'file' => $b['file'], 'version' => $b['version'], 'date' => $b['date'] );
			}, PMCPP_Updater::backups() ),
		);
		if ( is_wp_error( $latest ) ) {
			$out['error'] = $latest->get_error_message();
		} else {
			$out['latest']           = $latest['version'];
			$out['update_available'] = version_compare( $latest['version'], PMCPP_VERSION, '>' );
			$out['changelog']        = $latest['changelog'];
			$out['published']        = $latest['published'];
			$out['checksum']         = $latest['sha256'] ? 'SHA-256 vérifiée à l’installation' : 'aucune empreinte publiée';
		}
		if ( 'github' === PMCPP_Settings::get( 'update_source' ) ) {
			$rel = PMCPP_Updater::releases();
			if ( ! is_wp_error( $rel ) ) {
				$out['releases'] = array_map( function ( $r ) {
					return $r['version'] . ( $r['prerelease'] ? ' (préversion)' : '' ) . ' — ' . substr( $r['published'], 0, 10 );
				}, $rel );
			}
		}
		return $out;
	}
);

PMCPP_Tools::register(
	'connector_update',
	'Met à jour Pont MCP+ vers la dernière version publiée (ou une version précise de la liste « releases » de connector_version). La version actuelle est sauvegardée avant remplacement ; connector_rollback permet de revenir en arrière. Les outils de la nouvelle version sont disponibles à la connexion suivante.',
	array( 'version' => array( 'type' => 'string', 'description' => 'Version précise (ex. 1.0.2). Défaut : la dernière.' ), 'force' => array( 'type' => 'boolean', 'description' => 'Réinstaller même si la version n’est pas plus récente.' ) ),
	array(),
	function ( $a ) {
		pmcpp_require_self_update();
		$target = null;
		if ( ! empty( $a['version'] ) ) {
			if ( 'github' !== PMCPP_Settings::get( 'update_source' ) ) {
				PMCPP_Tools::fail( 'Le choix d’une version précise n’est possible qu’avec la source GitHub.' );
			}
			$rel = PMCPP_Updater::releases();
			if ( is_wp_error( $rel ) ) {
				PMCPP_Tools::fail( $rel->get_error_message() );
			}
			foreach ( $rel as $r ) {
				if ( ltrim( $a['version'], 'vV' ) === $r['version'] ) {
					$target = $r;
				}
			}
			if ( ! $target ) {
				PMCPP_Tools::fail( 'Version ' . $a['version'] . ' introuvable parmi les versions publiées.' );
			}
		} else {
			$target = PMCPP_Updater::latest( true );
			if ( is_wp_error( $target ) ) {
				PMCPP_Tools::fail( $target->get_error_message() );
			}
		}
		if ( empty( $a['force'] ) && empty( $a['version'] ) && ! version_compare( $target['version'], PMCPP_VERSION, '>' ) ) {
			return 'Pont MCP+ est déjà à jour (version ' . PMCPP_VERSION . ').';
		}
		$res = PMCPP_Updater::install( $target['package'], $target['sha256'] );
		if ( is_wp_error( $res ) ) {
			PMCPP_Tools::fail( $res->get_error_message() );
		}
		PMCPP_Log::add( 'connector_update', 'Pont MCP+ mis à jour : ' . $res['previous'] . ' → ' . $res['installed'], $res );
		$res['message'] = 'Mise à jour installée. Les nouveaux outils seront visibles à la prochaine connexion (nouvelle conversation).';
		return $res;
	},
	'full'
);

PMCPP_Tools::register(
	'connector_rollback',
	'Revient à une version précédente de Pont MCP+ à partir des sauvegardes faites avant chaque mise à jour (la plus récente par défaut).',
	array( 'file' => array( 'type' => 'string', 'description' => 'Nom du fichier de sauvegarde (voir connector_version).' ) ),
	array(),
	function ( $a ) {
		pmcpp_require_self_update();
		$backups = PMCPP_Updater::backups();
		if ( ! $backups ) {
			PMCPP_Tools::fail( 'Aucune sauvegarde disponible.' );
		}
		$chosen = $backups[0];
		if ( ! empty( $a['file'] ) ) {
			$chosen = null;
			foreach ( $backups as $b ) {
				if ( $b['file'] === basename( $a['file'] ) ) {
					$chosen = $b;
				}
			}
			if ( ! $chosen ) {
				PMCPP_Tools::fail( 'Sauvegarde introuvable : ' . $a['file'] );
			}
		}
		// On copie la sauvegarde : l'installation archive à son tour la version actuelle.
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$copy = wp_tempnam( 'pont-mcp-plus-rollback.zip' );
		copy( PMCPP_Updater::backup_dir() . '/' . $chosen['file'], $copy );
		$res = PMCPP_Updater::install( $copy );
		@unlink( $copy );
		if ( is_wp_error( $res ) ) {
			PMCPP_Tools::fail( $res->get_error_message() );
		}
		PMCPP_Log::add( 'connector_rollback', 'Pont MCP+ ramené de ' . $res['previous'] . ' à ' . $res['installed'], $res );
		return $res;
	},
	'full'
);
