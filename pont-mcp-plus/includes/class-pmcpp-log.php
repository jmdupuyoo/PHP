<?php
/**
 * Journal des actions effectuées par Claude via le connecteur.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PMCPP_Log {

	const OPTION = 'pmcpp_activity_log';
	const MAX    = 500;

	public static function install() {
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, array(), '', false );
		}
	}

	/**
	 * Enregistre une action.
	 *
	 * @param string $tool    Outil appelé.
	 * @param string $summary Résumé lisible.
	 * @param array  $data    Données utiles (identifiants, URL...).
	 */
	public static function add( $tool, $summary, array $data = array() ) {
		$log = get_option( self::OPTION, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		array_unshift(
			$log,
			array(
				'time'    => current_time( 'mysql' ),
				'user'    => get_current_user_id(),
				'tool'    => $tool,
				'summary' => $summary,
				'data'    => $data,
			)
		);
		update_option( self::OPTION, array_slice( $log, 0, self::MAX ), false );
	}

	public static function recent( $limit = 50, $tool = '', $post_id = 0 ) {
		$log = get_option( self::OPTION, array() );
		if ( ! is_array( $log ) ) {
			return array();
		}
		$out = array();
		foreach ( $log as $row ) {
			if ( $tool && $row['tool'] !== $tool ) {
				continue;
			}
			if ( $post_id && ( ! isset( $row['data']['id'] ) || (int) $row['data']['id'] !== (int) $post_id ) ) {
				continue;
			}
			$out[] = $row;
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}
}
