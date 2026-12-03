<?php
/**
 * Réglages de l'extension.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PMCPP_Settings {

	const OPTION = 'pmcpp_settings';

	/** Niveaux d'accès, du plus restreint au plus large. */
	const LEVELS = array(
		'read'  => 'Lecture seule',
		'draft' => 'Brouillons (création et modification de brouillons uniquement)',
		'full'  => 'Complet (publication, contenus en ligne, CSS du site)',
	);

	public static function defaults() {
		return array(
			'access_level'       => 'full',
			'redirect_hosts'     => "claude.ai\nclaude.com\nlocalhost\n127.0.0.1",
			'directory_pattern'  => 'formation',
			'link_timeout'       => 12,
			'instructions_extra' => '',
			'update_source'      => 'github',
			'update_repo'        => 'jmdupuyoo/PHP',
			'update_branch'      => 'claude/elegant-mayer-teguyy',
			'update_token'       => '',
			'update_manifest'    => '',
			'allow_self_update'  => 1,
		);
	}

	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function update( array $values ) {
		update_option( self::OPTION, array_merge( self::all(), $values ), false );
	}

	public static function access_level() {
		$level = self::get( 'access_level' );
		return isset( self::LEVELS[ $level ] ) ? $level : 'read';
	}

	public static function access_label() {
		$parts = explode( ' (', self::LEVELS[ self::access_level() ] );
		return $parts[0];
	}

	/** Hôtes autorisés pour les adresses de retour OAuth. */
	public static function redirect_hosts() {
		$lines = preg_split( '/[\s,]+/', (string) self::get( 'redirect_hosts' ) );
		return array_values( array_filter( array_map( 'strtolower', array_map( 'trim', $lines ) ) ) );
	}

	public static function activate() {
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, self::defaults(), '', false );
		}
		PMCPP_Log::install();
		PMCPP_OAuth::write_htaccess_rule();
	}
}
