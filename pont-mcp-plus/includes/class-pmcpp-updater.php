<?php
/**
 * Mises à jour automatiques de Pont MCP+ depuis les « releases » GitHub (dépôt public ou privé)
 * ou depuis un manifeste JSON. Intégré au système de mises à jour de WordPress, et pilotable par Claude.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PMCPP_Updater {

	const CACHE      = 'pmcpp_update_info';
	const ASSET      = 'pont-mcp-plus.zip';
	const BACKUP_DIR = 'pont-mcp-plus-backups';

	public static function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject_update' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'plugin_info' ), 20, 3 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'pre_download' ), 10, 3 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'fix_source_dir' ), 10, 4 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'after_upgrade' ), 10, 2 );
	}

	public static function basename() {
		return plugin_basename( PMCPP_FILE );
	}

	/* ------------------------------------------------------------------ */
	/* Lecture de la source                                                */
	/* ------------------------------------------------------------------ */

	private static function github_headers( $accept = 'application/vnd.github+json' ) {
		$h     = array( 'Accept' => $accept, 'User-Agent' => 'PontMCPPlus/' . PMCPP_VERSION, 'X-GitHub-Api-Version' => '2022-11-28' );
		$token = trim( (string) PMCPP_Settings::get( 'update_token' ) );
		if ( '' !== $token ) {
			$h['Authorization'] = 'Bearer ' . $token;
		}
		return $h;
	}

	/**
	 * Informations sur la dernière version disponible (mises en cache 6 heures).
	 *
	 * @return array|WP_Error { version, package, changelog, published, sha256, source }
	 */
	public static function latest( $force = false ) {
		if ( ! $force ) {
			$cached = get_site_transient( self::CACHE );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$source = PMCPP_Settings::get( 'update_source' );
		$info   = 'manifest' === $source ? self::from_manifest() : self::from_github();
		if ( ! is_wp_error( $info ) ) {
			set_site_transient( self::CACHE, $info, 6 * HOUR_IN_SECONDS );
		}
		return $info;
	}

	/** Liste des versions publiées (GitHub). */
	public static function releases() {
		$repo = trim( (string) PMCPP_Settings::get( 'update_repo' ) );
		$resp = wp_remote_get( 'https://api.github.com/repos/' . $repo . '/releases?per_page=20', array( 'timeout' => 20, 'headers' => self::github_headers() ) );
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		$code = wp_remote_retrieve_response_code( $resp );
		if ( 200 !== $code ) {
			return new WP_Error( 'pmcpp_github', self::github_error( $code ) );
		}
		$out = array();
		foreach ( (array) json_decode( wp_remote_retrieve_body( $resp ), true ) as $rel ) {
			if ( ! empty( $rel['draft'] ) ) {
				continue;
			}
			$info = self::parse_release( $rel );
			if ( $info ) {
				$out[] = $info;
			}
		}
		return $out;
	}

	private static function github_error( $code ) {
		if ( 404 === $code ) {
			return 'Dépôt ou version introuvable (HTTP 404). Pour un dépôt privé, renseignez un jeton GitHub en lecture dans Réglages › Pont MCP+.';
		}
		if ( 401 === $code || 403 === $code ) {
			return 'Accès refusé par GitHub (HTTP ' . $code . ') : jeton absent, expiré, ou sans droit de lecture sur le dépôt.';
		}
		return 'Réponse inattendue de GitHub (HTTP ' . $code . ').';
	}

	private static function parse_release( array $rel ) {
		$asset = null;
		foreach ( isset( $rel['assets'] ) ? $rel['assets'] : array() as $a ) {
			if ( self::ASSET === $a['name'] ) {
				$asset = $a;
			}
		}
		if ( ! $asset ) {
			return null;
		}
		$sha = '';
		if ( ! empty( $rel['body'] ) && preg_match( '/sha256[:\s`]*([a-f0-9]{64})/i', $rel['body'], $m ) ) {
			$sha = strtolower( $m[1] );
		}
		if ( ! $sha && ! empty( $asset['digest'] ) && 0 === strpos( $asset['digest'], 'sha256:' ) ) {
			$sha = substr( $asset['digest'], 7 );
		}
		return array(
			'version'   => ltrim( (string) $rel['tag_name'], 'vV' ),
			'package'   => $asset['url'], // URL d'API : téléchargement authentifié.
			'changelog' => isset( $rel['body'] ) ? trim( preg_replace( '/^.*sha256.*$/im', '', $rel['body'] ) ) : '',
			'published' => isset( $rel['published_at'] ) ? $rel['published_at'] : '',
			'sha256'    => $sha,
			'source'    => 'github',
			'prerelease' => ! empty( $rel['prerelease'] ),
		);
	}

	private static function from_github() {
		$repo = trim( (string) PMCPP_Settings::get( 'update_repo' ) );
		if ( ! preg_match( '#^[\w.-]+/[\w.-]+$#', $repo ) ) {
			return new WP_Error( 'pmcpp_repo', 'Dépôt GitHub non configuré (format propriétaire/dépôt).' );
		}
		$resp = wp_remote_get( 'https://api.github.com/repos/' . $repo . '/releases/latest', array( 'timeout' => 20, 'headers' => self::github_headers() ) );
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		$code = wp_remote_retrieve_response_code( $resp );
		if ( 200 === $code ) {
			$info = self::parse_release( (array) json_decode( wp_remote_retrieve_body( $resp ), true ) );
			if ( $info ) {
				return $info;
			}
		} elseif ( 404 !== $code ) {
			return new WP_Error( 'pmcpp_github', self::github_error( $code ) );
		}
		// Pas de release : version publiée directement dans le dépôt (dist/pont-mcp-plus.json + .zip).
		return self::from_github_branch( $repo );
	}

	public static function contents_url( $repo, $path ) {
		$branch = trim( (string) PMCPP_Settings::get( 'update_branch' ) );
		$url    = 'https://api.github.com/repos/' . $repo . '/contents/' . $path;
		return '' !== $branch ? add_query_arg( 'ref', rawurlencode( $branch ), $url ) : $url;
	}

	private static function from_github_branch( $repo ) {
		$resp = wp_remote_get( self::contents_url( $repo, 'dist/pont-mcp-plus.json' ), array( 'timeout' => 20, 'headers' => self::github_headers( 'application/vnd.github.raw' ) ) );
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		$code = wp_remote_retrieve_response_code( $resp );
		if ( 200 !== $code ) {
			return new WP_Error( 'pmcpp_github', self::github_error( $code ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $resp ), true );
		if ( empty( $data['version'] ) ) {
			return new WP_Error( 'pmcpp_manifest', 'dist/pont-mcp-plus.json invalide dans le dépôt.' );
		}
		return array(
			'version'    => (string) $data['version'],
			'package'    => self::contents_url( $repo, 'dist/' . self::ASSET ),
			'changelog'  => isset( $data['changelog'] ) ? (string) $data['changelog'] : '',
			'published'  => isset( $data['published'] ) ? (string) $data['published'] : '',
			'sha256'     => isset( $data['sha256'] ) ? strtolower( (string) $data['sha256'] ) : '',
			'source'     => 'github-branch',
			'prerelease' => false,
		);
	}

	private static function from_manifest() {
		$url  = trim( (string) PMCPP_Settings::get( 'update_manifest' ) );
		$resp = wp_remote_get( $url, array( 'timeout' => 20 ) );
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		$data = json_decode( wp_remote_retrieve_body( $resp ), true );
		if ( empty( $data['version'] ) || empty( $data['package'] ) ) {
			return new WP_Error( 'pmcpp_manifest', 'Manifeste invalide : champs « version » et « package » attendus.' );
		}
		return array(
			'version'   => (string) $data['version'],
			'package'   => (string) $data['package'],
			'changelog' => isset( $data['changelog'] ) ? (string) $data['changelog'] : '',
			'published' => isset( $data['published'] ) ? (string) $data['published'] : '',
			'sha256'    => isset( $data['sha256'] ) ? strtolower( (string) $data['sha256'] ) : '',
			'source'    => 'manifest',
		);
	}

	/* ------------------------------------------------------------------ */
	/* Intégration au système de mises à jour de WordPress                 */
	/* ------------------------------------------------------------------ */

	public static function inject_update( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}
		$info = self::latest();
		if ( is_wp_error( $info ) ) {
			return $transient;
		}
		$item = (object) array(
			'id'           => 'pont-mcp-plus',
			'slug'         => 'pont-mcp-plus',
			'plugin'       => self::basename(),
			'new_version'  => $info['version'],
			'package'      => $info['package'],
			'url'          => 'https://github.com/' . PMCPP_Settings::get( 'update_repo' ),
			'requires_php' => '7.2',
		);
		if ( version_compare( $info['version'], PMCPP_VERSION, '>' ) ) {
			$transient->response[ self::basename() ] = $item;
		} else {
			$item->new_version = PMCPP_VERSION;
			$transient->no_update[ self::basename() ] = $item;
		}
		return $transient;
	}

	public static function plugin_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || 'pont-mcp-plus' !== $args->slug ) {
			return $result;
		}
		$info = self::latest();
		if ( is_wp_error( $info ) ) {
			return $result;
		}
		return (object) array(
			'name'          => 'Pont MCP+',
			'slug'          => 'pont-mcp-plus',
			'version'       => $info['version'],
			'author'        => 'IDLWT',
			'requires'      => '5.6',
			'requires_php'  => '7.2',
			'last_updated'  => $info['published'],
			'download_link' => $info['package'],
			'sections'      => array(
				'description' => 'Connecteur MCP pour Claude : rédaction, annuaires, vérification des liens, révisions, journal.',
				'changelog'   => wpautop( esc_html( $info['changelog'] ? $info['changelog'] : 'Version ' . $info['version'] ) ),
			),
		);
	}

	/** Télécharge nous-mêmes nos paquets (authentification GitHub, vérification de l'empreinte). */
	public static function pre_download( $reply, $package, $upgrader ) {
		$info = get_site_transient( self::CACHE );
		$prefix = 'https://api.github.com/repos/' . PMCPP_Settings::get( 'update_repo' ) . '/';
		$ours   = ( is_array( $info ) && $package === $info['package'] ) || 0 === strpos( (string) $package, $prefix . 'releases/assets/' ) || 0 === strpos( (string) $package, $prefix . 'contents/dist/' );
		if ( ! $ours ) {
			return $reply;
		}
		$sha = is_array( $info ) && $package === $info['package'] ? $info['sha256'] : '';
		return self::download( $package, $sha );
	}

	/**
	 * Télécharge un paquet dans un fichier temporaire et en vérifie l'empreinte et la structure.
	 *
	 * @return string|WP_Error Chemin du fichier.
	 */
	public static function download( $package, $sha256 = '' ) {
		if ( 0 === strpos( $package, 'https://api.github.com/' ) && false !== strpos( $package, '/contents/' ) ) {
			// Fichier du dépôt : l'API le renvoie directement (jusqu'à 100 Mo).
			$resp = wp_remote_get( $package, array( 'timeout' => 60, 'headers' => self::github_headers( 'application/vnd.github.raw' ) ) );
			if ( is_wp_error( $resp ) ) {
				return $resp;
			}
			$code = wp_remote_retrieve_response_code( $resp );
			if ( 200 !== $code ) {
				return new WP_Error( 'pmcpp_download', self::github_error( $code ) );
			}
			if ( ! function_exists( 'wp_tempnam' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			$tmp = wp_tempnam( self::ASSET );
			file_put_contents( $tmp, wp_remote_retrieve_body( $resp ) );
			return self::verify( $tmp, $sha256 );
		}
		if ( 0 === strpos( $package, 'https://api.github.com/' ) ) {
			// 1) Demande à l'API ; GitHub répond par une redirection vers une adresse signée.
			$resp = wp_remote_get( $package, array( 'timeout' => 30, 'redirection' => 0, 'headers' => self::github_headers( 'application/octet-stream' ) ) );
			if ( is_wp_error( $resp ) ) {
				return $resp;
			}
			$code = wp_remote_retrieve_response_code( $resp );
			if ( in_array( $code, array( 301, 302, 307 ), true ) ) {
				// 2) Adresse signée : on n'y envoie surtout pas le jeton.
				$package = wp_remote_retrieve_header( $resp, 'location' );
			} elseif ( 200 === $code ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				$tmp = wp_tempnam( self::ASSET );
				file_put_contents( $tmp, wp_remote_retrieve_body( $resp ) );
				return self::verify( $tmp, $sha256 );
			} else {
				return new WP_Error( 'pmcpp_download', self::github_error( $code ) );
			}
		}
		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$tmp = download_url( $package, 120 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}
		return self::verify( $tmp, $sha256 );
	}

	private static function verify( $file, $sha256 ) {
		if ( $sha256 && ! hash_equals( $sha256, hash_file( 'sha256', $file ) ) ) {
			@unlink( $file );
			return new WP_Error( 'pmcpp_checksum', 'Empreinte SHA-256 incorrecte : fichier corrompu ou modifié, installation annulée.' );
		}
		if ( class_exists( 'ZipArchive' ) ) {
			$zip = new ZipArchive();
			if ( true !== $zip->open( $file ) ) {
				@unlink( $file );
				return new WP_Error( 'pmcpp_zip', 'Le fichier téléchargé n’est pas une archive ZIP valide.' );
			}
			$main = $zip->getFromName( 'pont-mcp-plus/pont-mcp-plus.php' );
			$zip->close();
			if ( false === $main || false === strpos( $main, 'Plugin Name:       Pont MCP+' ) ) {
				@unlink( $file );
				return new WP_Error( 'pmcpp_zip', 'L’archive ne contient pas l’extension Pont MCP+ (dossier pont-mcp-plus/ attendu).' );
			}
		}
		return $file;
	}

	/** Garantit que le dossier installé s'appelle bien pont-mcp-plus. */
	public static function fix_source_dir( $source, $remote_source, $upgrader, $hook_extra = array() ) {
		if ( empty( $hook_extra['plugin'] ) || self::basename() !== $hook_extra['plugin'] ) {
			return $source;
		}
		global $wp_filesystem;
		$wanted = trailingslashit( $remote_source ) . 'pont-mcp-plus/';
		if ( trailingslashit( $source ) !== $wanted && $wp_filesystem && $wp_filesystem->move( $source, $wanted ) ) {
			return $wanted;
		}
		return $source;
	}

	public static function after_upgrade( $upgrader, $extra ) {
		if ( isset( $extra['type'], $extra['plugins'] ) && 'plugin' === $extra['type'] && in_array( self::basename(), (array) $extra['plugins'], true ) ) {
			delete_site_transient( self::CACHE );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Sauvegarde, installation, retour arrière                            */
	/* ------------------------------------------------------------------ */

	public static function backup_dir() {
		$up = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . self::BACKUP_DIR;
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			file_put_contents( $dir . '/index.php', '<?php // Silence.' );
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" );
		}
		return $dir;
	}

	/** Archive la version installée avant de la remplacer. */
	public static function backup_current() {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'pmcpp_zip', 'ZipArchive indisponible : sauvegarde impossible.' );
		}
		$file = self::backup_dir() . '/pont-mcp-plus-' . PMCPP_VERSION . '-' . gmdate( 'Ymd-His' ) . '-' . wp_generate_password( 6, false ) . '.zip';
		$zip  = new ZipArchive();
		if ( true !== $zip->open( $file, ZipArchive::CREATE ) ) {
			return new WP_Error( 'pmcpp_zip', 'Création de la sauvegarde impossible.' );
		}
		$base = rtrim( PMCPP_DIR, '/\\' );
		$it   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $f ) {
			$zip->addFile( $f->getPathname(), 'pont-mcp-plus/' . ltrim( str_replace( '\\', '/', substr( $f->getPathname(), strlen( $base ) ) ), '/' ) );
		}
		$zip->close();
		// On garde les 5 sauvegardes les plus récentes.
		$all = glob( self::backup_dir() . '/pont-mcp-plus-*.zip' );
		usort( $all, function ( $a, $b ) {
			return filemtime( $b ) - filemtime( $a );
		} );
		foreach ( array_slice( $all, 5 ) as $old ) {
			@unlink( $old );
		}
		return $file;
	}

	public static function backups() {
		$out = array();
		foreach ( (array) glob( self::backup_dir() . '/pont-mcp-plus-*.zip' ) as $f ) {
			if ( preg_match( '/pont-mcp-plus-([\d.]+)-(\d{8}-\d{6})/', basename( $f ), $m ) ) {
				$out[] = array( 'file' => basename( $f ), 'version' => $m[1], 'date' => $m[2], 'mtime' => filemtime( $f ) );
			}
		}
		usort( $out, function ( $a, $b ) {
			return $b['mtime'] - $a['mtime'];
		} );
		return $out;
	}

	/**
	 * Installe un paquet (URL ou fichier local) à la place de la version actuelle.
	 *
	 * @return string|WP_Error Message.
	 */
	public static function install( $package, $sha256 = '' ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		if ( ! WP_Filesystem() || 'direct' !== get_filesystem_method() ) {
			return new WP_Error( 'pmcpp_fs', 'WordPress ne peut pas écrire directement dans le dossier des extensions (identifiants FTP requis). Utilisez Tableau de bord › Mises à jour.' );
		}
		$file = is_file( $package ) ? $package : self::download( $package, $sha256 );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		$backup = self::backup_current();
		if ( is_wp_error( $backup ) ) {
			return $backup;
		}
		$skin     = new WP_Ajax_Upgrader_Skin();
		$upgrader = new Plugin_Upgrader( $skin );
		$result   = $upgrader->run( array(
			'package'           => $file,
			'destination'       => WP_PLUGIN_DIR,
			'clear_destination' => true,
			'clear_working'     => true,
			'hook_extra'        => array( 'plugin' => self::basename(), 'type' => 'plugin', 'action' => 'update', 'temp_backup' => array( 'slug' => 'pont-mcp-plus', 'src' => WP_PLUGIN_DIR, 'dir' => 'plugins' ) ),
		) );
		if ( $file !== $package ) {
			@unlink( $file );
		}
		if ( is_wp_error( $result ) || ! $result ) {
			$errors = $skin->get_errors();
			$msg    = is_wp_error( $result ) ? $result->get_error_message() : ( $errors->has_errors() ? $errors->get_error_message() : 'échec inconnu' );
			return new WP_Error( 'pmcpp_install', 'Installation échouée : ' . $msg . ' (sauvegarde : ' . basename( $backup ) . ')' );
		}
		// L'extension doit rester active.
		if ( ! is_plugin_active( self::basename() ) ) {
			activate_plugin( self::basename(), '', false, true );
		}
		delete_site_transient( self::CACHE );
		wp_clean_plugins_cache( true );
		$data = get_plugin_data( WP_PLUGIN_DIR . '/' . self::basename(), false, false );
		return array( 'installed' => $data['Version'], 'previous' => PMCPP_VERSION, 'backup' => basename( $backup ) );
	}
}
