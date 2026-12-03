<?php
/**
 * Outils : annuaires de formations (fiches par département / région / pays) et vérification des liens.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

PMCPP_Tools::register(
	'directory_list_pages',
	'Liste les pages « annuaire » (pages dont l’adresse contient le motif réglé, par défaut « formation », et qui contiennent des fiches h4) avec leur nombre de départements, de fiches et de liens.',
	array(
		'pattern' => array( 'type' => 'string', 'description' => 'Motifs d’adresse séparés par des virgules (défaut : réglage du site).' ),
		'all'     => array( 'type' => 'boolean', 'description' => 'Ignorer le motif et analyser toutes les pages.' ),
	),
	array(),
	function ( $a ) {
		$patterns = array_filter( array_map( 'trim', explode( ',', (string) PMCPP_Tools::arg( $a, 'pattern', PMCPP_Settings::get( 'directory_pattern' ) ) ) ) );
		$out      = array();
		foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => array( 'publish', 'draft', 'private' ), 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) ) as $p ) {
			if ( empty( $a['all'] ) && $patterns ) {
				$match = false;
				foreach ( $patterns as $pat ) {
					if ( false !== strpos( $p->post_name, $pat ) ) {
						$match = true;
					}
				}
				if ( ! $match ) {
					continue;
				}
			}
			if ( ! has_blocks( $p->post_content ) ) {
				continue;
			}
			$dir = new PMCPP_Directory( $p );
			$s   = $dir->analyse();
			if ( ! $s['entries'] ) {
				continue;
			}
			$links = 0;
			foreach ( $s['entries'] as $e ) {
				$links += count( $dir->describe_entry( $e, $s, false )['links'] );
			}
			$out[] = array(
				'id'          => $p->ID,
				'title'       => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
				'link'        => get_permalink( $p ),
				'status'      => $p->post_status,
				'modified'    => $p->post_modified,
				'sections'    => wp_list_pluck( $s['sections'], 'title' ),
				'departments' => count( $s['departments'] ),
				'entries'     => count( $s['entries'] ),
				'links'       => $links,
			);
		}
		return $out;
	}
);

PMCPP_Tools::register(
	'directory_get_entries',
	'Lit les fiches d’une page annuaire : pour chacune, clé (à réutiliser pour modifier), rubrique (h2), département (h3), nom de l’organisme (h4), description, liens. Filtrable par département ou par texte.',
	array(
		'id'           => array( 'type' => 'integer' ),
		'department'   => array( 'type' => 'string', 'description' => 'Nom ou code du département (ex. « Var » ou « 83 »).' ),
		'search'       => array( 'type' => 'string', 'description' => 'Filtre sur le nom ou la description.' ),
		'include_html' => array( 'type' => 'boolean', 'description' => 'Inclure le HTML du corps de chaque fiche.' ),
	),
	array( 'id' ),
	function ( $a ) {
		$dir  = new PMCPP_Directory( PMCPP_Tools::get_post( $a['id'] ) );
		$s    = $dir->analyse();
		$dept = null;
		if ( ! empty( $a['department'] ) ) {
			$dept = $dir->find_department( $s, $a['department'] );
			if ( null === $dept ) {
				PMCPP_Tools::fail( 'Département introuvable. Départements : ' . implode( ' | ', wp_list_pluck( $s['departments'], 'name' ) ) );
			}
		}
		$q       = ! empty( $a['search'] ) ? PMCPP_Directory::normalize( $a['search'] ) : '';
		$entries = array();
		foreach ( $s['entries'] as $e ) {
			if ( null !== $dept && $e['dept'] !== $dept ) {
				continue;
			}
			$d = $dir->describe_entry( $e, $s, ! empty( $a['include_html'] ) );
			if ( $q && false === strpos( PMCPP_Directory::normalize( $d['name'] . ' ' . $d['description'] ), $q ) ) {
				continue;
			}
			$entries[] = $d;
		}
		return array(
			'page'        => PMCPP_Tools::summarize_post( $dir->post ),
			'sections'    => wp_list_pluck( $s['sections'], 'title' ),
			'departments' => array_map( function ( $d ) use ( $s ) {
				return array( 'name' => $d['name'], 'section' => null !== $d['section'] ? $s['sections'][ $d['section'] ]['title'] : null, 'entries' => $d['entries'] );
			}, $s['departments'] ),
			'count'       => count( $entries ),
			'entries'     => $entries,
		);
	}
);

PMCPP_Tools::register(
	'check_links',
	'Vérifie des liens depuis le serveur du site (requêtes en parallèle, redirections suivies). Le titre de chaque page est renvoyé : lisez-le, il révèle les sites repris. Verdicts : ok, redirige (même site), redirige_ailleurs (autre domaine), suspect (domaine parqué, à vendre, expiré ou site vide), detourne (domaine racheté pour un casino, des paris…), domaine_inexistant (le domaine ne répond plus), certificat_invalide (site en ligne mais HTTPS expiré), erreur_serveur (la page s’affiche mais le serveur renvoie un code 5xx : lien à garder), a_verifier (le site bloque les robots, réseau social ou page de connexion), casse, injoignable. Donnez « urls », ou « id » pour vérifier tous les liens externes d’un contenu (par tranches avec offset/limit, 40 maximum).',
	array(
		'urls'   => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
		'id'     => array( 'type' => 'integer', 'description' => 'Contenu dont on vérifie les liens externes.' ),
		'offset' => array( 'type' => 'integer' ),
		'limit'  => array( 'type' => 'integer', 'description' => 'Défaut 40.' ),
		'only_problems' => array( 'type' => 'boolean', 'description' => 'Ne renvoyer que les liens qui ne sont pas « ok ».' ),
	),
	array(),
	function ( $a ) {
		$urls  = isset( $a['urls'] ) ? (array) $a['urls'] : array();
		$total = count( $urls );
		if ( ! empty( $a['id'] ) ) {
			$post  = PMCPP_Tools::get_post( $a['id'] );
			$urls  = array_values( array_unique( wp_list_pluck( PMCPP_Links::extract( $post->post_content ), 'url' ) ) );
			$total = count( $urls );
			$urls  = array_slice( $urls, (int) PMCPP_Tools::arg( $a, 'offset', 0 ), min( PMCPP_Links::MAX_PER_CALL, (int) PMCPP_Tools::arg( $a, 'limit', PMCPP_Links::MAX_PER_CALL ) ) );
		}
		if ( ! $urls ) {
			PMCPP_Tools::fail( 'Aucun lien à vérifier.' );
		}
		$results = PMCPP_Links::check( $urls );
		$summary = array_count_values( wp_list_pluck( $results, 'verdict' ) );
		if ( ! empty( $a['only_problems'] ) ) {
			$results = array_values( array_filter( $results, function ( $r ) {
				return 'ok' !== $r['verdict'];
			} ) );
		}
		$offset = (int) PMCPP_Tools::arg( $a, 'offset', 0 );
		return array(
			'total_links' => $total,
			'checked'     => count( $urls ),
			'next_offset' => ! empty( $a['id'] ) && $offset + count( $urls ) < $total ? $offset + count( $urls ) : null,
			'summary'     => $summary,
			'results'     => $results,
		);
	}
);

PMCPP_Tools::register(
	'directory_audit',
	'Audit d’une page annuaire : vérifie le lien de chaque fiche et signale les fiches sans lien, aux liens cassés, redirigés, suspects (domaine à vendre, site vide), detourne (domaine racheté : casino, paris…) ou hors_sujet (la page ne cite jamais l’organisme). Les fiches groupées sous un bloc « Groupe » sont prises en compte. À traiter par tranches (offset/limit sur les fiches, 30 par défaut). Ensuite : rechercher sur le web la nouvelle adresse ou la confirmation de fermeture, puis corriger.',
	array(
		'id'            => array( 'type' => 'integer' ),
		'offset'        => array( 'type' => 'integer' ),
		'limit'         => array( 'type' => 'integer', 'description' => 'Nombre de fiches (défaut 30).' ),
		'only_problems' => array( 'type' => 'boolean', 'description' => 'Défaut true.' ),
	),
	array( 'id' ),
	function ( $a ) {
		$dir     = new PMCPP_Directory( PMCPP_Tools::get_post( $a['id'] ) );
		$s       = $dir->analyse();
		$offset  = max( 0, (int) PMCPP_Tools::arg( $a, 'offset', 0 ) );
		$limit   = max( 1, min( 40, (int) PMCPP_Tools::arg( $a, 'limit', 30 ) ) );
		$slice   = array_slice( $s['entries'], $offset, $limit );
		$entries = array();
		$urls    = array();
		$expect  = array();
		foreach ( $slice as $e ) {
			$d         = $dir->describe_entry( $e, $s, false );
			$entries[] = $d;
			// Une fiche à lien unique : la page liée doit parler de l'organisme (sinon « hors_sujet »).
			$kw = 1 === count( $d['links'] ) ? PMCPP_Links::keywords( $d['name'] ) : array();
			foreach ( $d['links'] as $u ) {
				if ( 0 !== strpos( $u, home_url() ) ) {
					$urls[] = $u;
					if ( $kw ) {
						$expect[ $u ] = isset( $expect[ $u ] ) ? array_values( array_unique( array_merge( $expect[ $u ], $kw ) ) ) : $kw;
					}
				}
			}
		}
		$urls    = array_values( array_unique( $urls ) );
		$checked = array();
		foreach ( array_chunk( $urls, PMCPP_Links::MAX_PER_CALL ) as $chunk ) {
			foreach ( PMCPP_Links::check( $chunk, $expect ) as $r ) {
				$checked[ $r['url'] ] = $r;
			}
		}
		$report  = array();
		$summary = array();
		foreach ( $entries as $d ) {
			$links   = array();
			$verdict = 'ok';
			foreach ( $d['links'] as $u ) {
				if ( isset( $checked[ $u ] ) ) {
					$links[] = $checked[ $u ];
					if ( 'ok' !== $checked[ $u ]['verdict'] ) {
						$verdict = $checked[ $u ]['verdict'];
					}
				}
			}
			if ( ! $d['links'] ) {
				$verdict = 'sans_lien';
			}
			$summary[ $verdict ] = isset( $summary[ $verdict ] ) ? $summary[ $verdict ] + 1 : 1;
			if ( 'ok' === $verdict && false !== PMCPP_Tools::arg( $a, 'only_problems', true ) ) {
				continue;
			}
			$report[] = array(
				'key'         => $d['key'],
				'name'        => $d['name'],
				'department'  => $d['department'],
				'section'     => $d['section'],
				'verdict'     => $verdict,
				'description' => mb_substr( $d['description'], 0, 300 ),
				'links'       => $links,
			);
		}
		return array(
			'page'        => get_the_title( $dir->post ),
			'entries'     => count( $s['entries'] ),
			'range'       => array( $offset, $offset + count( $slice ) ),
			'next_offset' => $offset + count( $slice ) < count( $s['entries'] ) ? $offset + count( $slice ) : null,
			'summary'     => $summary,
			'problems'    => $report,
		);
	}
);

/**
 * Applique une série d'opérations sur une page annuaire, en un seul enregistrement (une seule révision).
 */
function pmcpp_directory_apply( $page_id, array $operations, $dry_run, $tool ) {
	$post    = PMCPP_Tools::get_writable_post( $page_id );
	$dir     = new PMCPP_Directory( $post );
	$done    = array();
	foreach ( $operations as $n => $op ) {
		$action = isset( $op['action'] ) ? $op['action'] : '';
		$label  = '#' . ( $n + 1 ) . ' ' . $action;
		switch ( $action ) {
			case 'update':
				if ( empty( $op['key'] ) ) {
					PMCPP_Tools::fail( $label . ' : « key » obligatoire.' );
				}
				$changes = array_intersect_key( $op, array_flip( array( 'name', 'description', 'url', 'old_url', 'new_url', 'remove_url', 'replace_body' ) ) );
				if ( ! $changes ) {
					PMCPP_Tools::fail( $label . ' : rien à modifier (name, description, url, old_url + new_url, ou remove_url).' );
				}
				$before = $dir->update_entry( $op['key'], $changes );
				$done[] = 'Fiche « ' . $before['name'] . ' » modifiée (' . implode( ', ', array_keys( $changes ) ) . ')' . ( ! empty( $op['note'] ) ? ' — ' . $op['note'] : '' );
				break;
			case 'add':
				foreach ( array( 'name', 'department' ) as $req ) {
					if ( empty( $op[ $req ] ) ) {
						PMCPP_Tools::fail( $label . ' : « ' . $req . ' » obligatoire.' );
					}
				}
				$body   = PMCPP_Directory::body_blocks( isset( $op['description'] ) ? $op['description'] : '', isset( $op['url'] ) ? $op['url'] : '' );
				$where  = $dir->add_entry( $op['department'], $op['name'], $body, isset( $op['section'] ) ? $op['section'] : null, isset( $op['after_key'] ) ? $op['after_key'] : null );
				$done[] = 'Fiche « ' . $op['name'] . ' » ajoutée ' . $where . ( ! empty( $op['note'] ) ? ' — ' . $op['note'] : '' );
				break;
			case 'remove':
				if ( empty( $op['key'] ) ) {
					PMCPP_Tools::fail( $label . ' : « key » obligatoire.' );
				}
				list( $before, $dept ) = $dir->remove_entry( $op['key'], ! isset( $op['remove_empty_department'] ) || $op['remove_empty_department'] );
				$done[] = 'Fiche « ' . $before['name'] . ' » supprimée' . ( $dept ? ' (département « ' . $dept . ' » retiré car vide)' : '' ) . ( ! empty( $op['note'] ) ? ' — ' . $op['note'] : '' );
				break;
			case 'move':
				if ( empty( $op['key'] ) || empty( $op['department'] ) ) {
					PMCPP_Tools::fail( $label . ' : « key » et « department » obligatoires.' );
				}
				$to     = $dir->move_entry( $op['key'], $op['department'], isset( $op['section'] ) ? $op['section'] : null );
				$done[] = 'Fiche « ' . $op['key'] . ' » déplacée vers ' . $to;
				break;
			default:
				PMCPP_Tools::fail( $label . ' : action inconnue (update, add, remove, move).' );
		}
	}
	$new = $dir->serialize();
	if ( $dry_run ) {
		return array( 'dry_run' => true, 'would_do' => $done, 'new_length' => strlen( $new ), 'old_length' => strlen( $post->post_content ) );
	}
	if ( $new === $post->post_content ) {
		return array( 'changed' => false, 'done' => $done );
	}
	PMCPP_Tools::save_post_content( $post, $new, $tool, get_the_title( $post ) . ' : ' . implode( ' ; ', $done ) );
	return array( 'changed' => true, 'done' => $done, 'link' => get_permalink( $post ), 'hint' => 'list_revisions / restore_revision permettent d’annuler.' );
}

$pmcpp_entry_props = array(
	'description' => array( 'type' => 'string', 'description' => 'Texte de la fiche (HTML simple autorisé : <a>, <strong>, <em>, <br>, plusieurs <p>).' ),
	'url'         => array( 'type' => 'string', 'description' => 'Site de l’organisme : ajouté en fin de description au format habituel des pages.' ),
	'note'        => array( 'type' => 'string', 'description' => 'Justification (source consultée…), conservée dans le journal.' ),
);

PMCPP_Tools::register(
	'directory_update_entry',
	'Modifie une fiche d’annuaire : remplacer un lien (old_url + new_url, le texte du lien suit ; marche aussi dans les listes), retirer un seul lien (remove_url : une adresse affichée disparaît, un nom lié reste sans lien), changer le nom (name), réécrire la description (description, et url facultative), ou seulement changer le site (url seule : les anciens liens externes de la fiche sont remplacés ; url vide = retirer tous les liens). Pour une fiche qui contient une liste, utilisez old_url/new_url ou remove_url : description et url refusent d’effacer la liste sauf replace_body: true.',
	array_merge(
		array(
			'id'      => array( 'type' => 'integer', 'description' => 'Page annuaire.' ),
			'key'     => array( 'type' => 'string', 'description' => 'Clé de la fiche (directory_get_entries).' ),
			'name'    => array( 'type' => 'string' ),
			'old_url' => array( 'type' => 'string' ),
			'new_url' => array( 'type' => 'string' ),
			'remove_url'   => array( 'type' => 'string', 'description' => 'Lien à retirer de la fiche (les autres liens restent).' ),
			'replace_body' => array( 'type' => 'boolean', 'description' => 'Autoriser description/url à remplacer tout le corps, listes comprises.' ),
			'dry_run' => array( 'type' => 'boolean', 'description' => 'Simuler sans enregistrer.' ),
		),
		$pmcpp_entry_props
	),
	array( 'id', 'key' ),
	function ( $a ) {
		$a['action'] = 'update';
		return pmcpp_directory_apply( $a['id'], array( $a ), ! empty( $a['dry_run'] ), 'directory_update_entry' );
	},
	'draft'
);

PMCPP_Tools::register(
	'directory_add_entry',
	'Ajoute une fiche (organisme, rucher école, formation) dans un département. Si le département n’existe pas, il est créé dans la rubrique indiquée (section), à sa place selon le numéro entre parenthèses, ex. « Département du Var (83) ».',
	array_merge(
		array(
			'id'         => array( 'type' => 'integer', 'description' => 'Page annuaire.' ),
			'department' => array( 'type' => 'string', 'description' => 'Département existant (nom ou code) ou titre complet du nouveau département.' ),
			'name'       => array( 'type' => 'string', 'description' => 'Nom de l’organisme (titre h4).' ),
			'section'    => array( 'type' => 'string', 'description' => 'Rubrique h2 (ex. « Ruchers écoles »), obligatoire si le département est à créer et pour lever une ambiguïté.' ),
			'after_key'  => array( 'type' => 'string', 'description' => 'Insérer juste après cette fiche.' ),
			'dry_run'    => array( 'type' => 'boolean' ),
		),
		$pmcpp_entry_props
	),
	array( 'id', 'department', 'name' ),
	function ( $a ) {
		$a['action'] = 'add';
		return pmcpp_directory_apply( $a['id'], array( $a ), ! empty( $a['dry_run'] ), 'directory_add_entry' );
	},
	'draft'
);

PMCPP_Tools::register(
	'directory_remove_entry',
	'Supprime une fiche d’annuaire (organisme ou formation qui n’existe plus — à confirmer par une recherche avant). Le titre du département est retiré s’il devient vide. Indiquez la raison dans « note ».',
	array(
		'id'                      => array( 'type' => 'integer' ),
		'key'                     => array( 'type' => 'string' ),
		'note'                    => array( 'type' => 'string', 'description' => 'Raison de la suppression (conservée dans le journal).' ),
		'remove_empty_department' => array( 'type' => 'boolean', 'description' => 'Défaut true.' ),
		'dry_run'                 => array( 'type' => 'boolean' ),
	),
	array( 'id', 'key' ),
	function ( $a ) {
		$a['action'] = 'remove';
		return pmcpp_directory_apply( $a['id'], array( $a ), ! empty( $a['dry_run'] ), 'directory_remove_entry' );
	},
	'draft'
);

PMCPP_Tools::register(
	'directory_move_entry',
	'Déplace une fiche vers un autre département ou une autre rubrique, sans changer son contenu.',
	array(
		'id'         => array( 'type' => 'integer' ),
		'key'        => array( 'type' => 'string' ),
		'department' => array( 'type' => 'string' ),
		'section'    => array( 'type' => 'string' ),
		'dry_run'    => array( 'type' => 'boolean' ),
	),
	array( 'id', 'key', 'department' ),
	function ( $a ) {
		$a['action'] = 'move';
		return pmcpp_directory_apply( $a['id'], array( $a ), ! empty( $a['dry_run'] ), 'directory_move_entry' );
	},
	'draft'
);

PMCPP_Tools::register(
	'directory_apply_changes',
	'Applique plusieurs modifications à une page annuaire en un seul enregistrement (une seule révision) : liste d’opérations {action: update|add|remove|move, ...mêmes champs que les outils individuels}. Recommandé après un audit complet d’une page.',
	array(
		'id'         => array( 'type' => 'integer' ),
		'operations' => array(
			'type'  => 'array',
			'items' => array(
				'type'       => 'object',
				'properties' => array(
					'action'      => array( 'type' => 'string', 'enum' => array( 'update', 'add', 'remove', 'move' ) ),
					'key'         => array( 'type' => 'string' ),
					'name'        => array( 'type' => 'string' ),
					'department'  => array( 'type' => 'string' ),
					'section'     => array( 'type' => 'string' ),
					'description' => array( 'type' => 'string' ),
					'url'         => array( 'type' => 'string' ),
					'old_url'     => array( 'type' => 'string' ),
					'new_url'     => array( 'type' => 'string' ),
					'remove_url'  => array( 'type' => 'string' ),
					'replace_body' => array( 'type' => 'boolean' ),
					'after_key'   => array( 'type' => 'string' ),
					'note'        => array( 'type' => 'string' ),
				),
				'required'   => array( 'action' ),
			),
		),
		'dry_run'    => array( 'type' => 'boolean' ),
	),
	array( 'id', 'operations' ),
	function ( $a ) {
		return pmcpp_directory_apply( $a['id'], (array) $a['operations'], ! empty( $a['dry_run'] ), 'directory_apply_changes' );
	},
	'draft'
);
