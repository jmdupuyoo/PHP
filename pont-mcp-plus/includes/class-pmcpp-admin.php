<?php
/**
 * Page Réglages > Pont MCP+.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PMCPP_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_pmcpp_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_pmcpp_revoke', array( __CLASS__, 'revoke' ) );
		add_action( 'admin_post_pmcpp_htaccess', array( __CLASS__, 'htaccess' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PMCPP_FILE ), function ( $links ) {
			array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=pont-mcp-plus' ) ) . '">Réglages</a>' );
			return $links;
		} );
	}

	public static function menu() {
		add_options_page( 'Pont MCP+', 'Pont MCP+', 'manage_options', 'pont-mcp-plus', array( __CLASS__, 'page' ) );
	}

	private static function back( $msg ) {
		wp_safe_redirect( add_query_arg( 'pmcpp_msg', rawurlencode( $msg ), admin_url( 'options-general.php?page=pont-mcp-plus' ) ) );
		exit;
	}

	public static function save() {
		check_admin_referer( 'pmcpp_save' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Accès refusé' );
		}
		$level = isset( $_POST['access_level'] ) ? sanitize_key( $_POST['access_level'] ) : 'read';
		PMCPP_Settings::update( array(
			'access_level'       => isset( PMCPP_Settings::LEVELS[ $level ] ) ? $level : 'read',
			'redirect_hosts'     => isset( $_POST['redirect_hosts'] ) ? sanitize_textarea_field( wp_unslash( $_POST['redirect_hosts'] ) ) : '',
			'directory_pattern'  => isset( $_POST['directory_pattern'] ) ? sanitize_text_field( wp_unslash( $_POST['directory_pattern'] ) ) : '',
			'link_timeout'       => isset( $_POST['link_timeout'] ) ? max( 3, min( 30, (int) $_POST['link_timeout'] ) ) : 12,
			'instructions_extra' => isset( $_POST['instructions_extra'] ) ? sanitize_textarea_field( wp_unslash( $_POST['instructions_extra'] ) ) : '',
			'update_source'      => isset( $_POST['update_source'] ) && 'manifest' === $_POST['update_source'] ? 'manifest' : 'github',
			'update_repo'        => isset( $_POST['update_repo'] ) ? preg_replace( '#[^\w./-]#', '', wp_unslash( $_POST['update_repo'] ) ) : '',
			'update_branch'      => isset( $_POST['update_branch'] ) ? preg_replace( '#[^\w./-]#', '', wp_unslash( $_POST['update_branch'] ) ) : '',
			'update_manifest'    => isset( $_POST['update_manifest'] ) ? esc_url_raw( wp_unslash( $_POST['update_manifest'] ) ) : '',
			'allow_self_update'  => empty( $_POST['allow_self_update'] ) ? 0 : 1,
		) );
		if ( ! empty( $_POST['update_token_clear'] ) ) {
			PMCPP_Settings::update( array( 'update_token' => '' ) );
		} elseif ( ! empty( $_POST['update_token'] ) ) {
			PMCPP_Settings::update( array( 'update_token' => sanitize_text_field( wp_unslash( $_POST['update_token'] ) ) ) );
		}
		delete_site_transient( PMCPP_Updater::CACHE );
		delete_site_transient( 'update_plugins' );
		self::back( 'Réglages enregistrés.' );
	}

	public static function revoke() {
		check_admin_referer( 'pmcpp_revoke' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Accès refusé' );
		}
		$id = isset( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : '';
		PMCPP_OAuth::revoke_client( $id );
		PMCPP_Log::add( 'oauth', 'Accès révoqué pour le client ' . $id );
		self::back( 'Accès révoqué.' );
	}

	public static function htaccess() {
		check_admin_referer( 'pmcpp_htaccess' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Accès refusé' );
		}
		self::back( PMCPP_OAuth::write_htaccess_rule() ? 'Règle ajoutée au fichier .htaccess.' : 'Impossible d’écrire dans .htaccess (droits du fichier ou serveur non Apache/LiteSpeed).' );
	}

	public static function page() {
		$s       = PMCPP_Settings::all();
		$clients = PMCPP_OAuth::clients();
		$tokens  = PMCPP_OAuth::tokens();
		$active  = array();
		foreach ( $tokens as $t ) {
			if ( 'refresh' === $t['type'] && $t['expires'] > time() ) {
				$active[ $t['client_id'] ] = max( isset( $active[ $t['client_id'] ] ) ? $active[ $t['client_id'] ] : 0, $t['created'] );
			}
		}
		?>
		<div class="wrap">
			<h1>Pont MCP+ <small style="font-weight:normal">v<?php echo esc_html( PMCPP_VERSION ); ?></small></h1>
			<?php if ( ! empty( $_GET['pmcpp_msg'] ) ) : ?>
				<div class="notice notice-info is-dismissible"><p><?php echo esc_html( wp_unslash( $_GET['pmcpp_msg'] ) ); ?></p></div>
			<?php endif; ?>

			<h2>Connexion à Claude</h2>
			<p>Dans claude.ai : <strong>Paramètres &gt; Connecteurs &gt; Ajouter un connecteur personnalisé</strong>, puis collez cette adresse :</p>
			<p><input type="text" readonly class="large-text code" value="<?php echo esc_attr( PMCPP_OAuth::mcp_url() ); ?>" onclick="this.select()"></p>
			<p>Claude ouvrira une page de ce site pour que vous autorisiez l’accès (connexion administrateur requise).</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:1em">
				<input type="hidden" name="action" value="pmcpp_htaccess"><?php wp_nonce_field( 'pmcpp_htaccess' ); ?>
				<button class="button">Corriger la transmission de l’en-tête Authorization (.htaccess)</button>
				<span class="description">À utiliser si Claude se connecte mais que chaque appel répond « Authentification requise ».</span>
			</form>

			<h2>Réglages</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="pmcpp_save"><?php wp_nonce_field( 'pmcpp_save' ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row">Niveau d’accès de Claude</th><td>
						<?php foreach ( PMCPP_Settings::LEVELS as $k => $label ) : ?>
							<label style="display:block;margin-bottom:4px"><input type="radio" name="access_level" value="<?php echo esc_attr( $k ); ?>" <?php checked( $s['access_level'], $k ); ?>> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
					</td></tr>
					<tr><th scope="row"><label for="pmcpp_dp">Motif des pages annuaire</label></th><td>
						<input id="pmcpp_dp" type="text" name="directory_pattern" class="regular-text" value="<?php echo esc_attr( $s['directory_pattern'] ); ?>">
						<p class="description">Fragment(s) d’adresse, séparés par des virgules (ex. <code>formation, ruchers</code>).</p>
					</td></tr>
					<tr><th scope="row"><label for="pmcpp_lt">Délai de vérification des liens</label></th><td>
						<input id="pmcpp_lt" type="number" min="3" max="30" name="link_timeout" value="<?php echo esc_attr( $s['link_timeout'] ); ?>"> secondes
					</td></tr>
					<tr><th scope="row"><label for="pmcpp_rh">Domaines de retour OAuth autorisés</label></th><td>
						<textarea id="pmcpp_rh" name="redirect_hosts" rows="4" class="regular-text code"><?php echo esc_textarea( $s['redirect_hosts'] ); ?></textarea>
						<p class="description">Un par ligne. Laissez claude.ai et claude.com.</p>
					</td></tr>
					<tr><th scope="row">Mises à jour de Pont MCP+</th><td>
						<p><strong>Version installée : <?php echo esc_html( PMCPP_VERSION ); ?></strong>
						<?php
						$latest = PMCPP_Updater::latest();
						if ( is_wp_error( $latest ) ) {
							echo ' — <span style="color:#b32d2e">' . esc_html( $latest->get_error_message() ) . '</span>';
						} elseif ( version_compare( $latest['version'], PMCPP_VERSION, '>' ) ) {
							echo ' — <strong style="color:#00a32a">version ' . esc_html( $latest['version'] ) . ' disponible</strong> (<a href="' . esc_url( admin_url( 'update-core.php' ) ) . '">mettre à jour</a>)';
						} else {
							echo ' — à jour';
						}
						?></p>
						<label><input type="radio" name="update_source" value="github" <?php checked( $s['update_source'], 'github' ); ?>> Releases GitHub du dépôt</label>
						<input type="text" name="update_repo" class="regular-text code" value="<?php echo esc_attr( $s['update_repo'] ); ?>" placeholder="propriétaire/dépôt">
						branche <input type="text" name="update_branch" class="regular-text code" style="width:16em" value="<?php echo esc_attr( $s['update_branch'] ); ?>" placeholder="branche par défaut"><br>
						<span class="description" style="margin-left:24px">Releases GitHub en priorité ; à défaut, fichiers <code>dist/pont-mcp-plus.json</code> et <code>.zip</code> de la branche.</span><br>
						<label style="display:inline-block;margin:6px 0 0 24px">Jeton GitHub (dépôt privé, lecture seule) :
							<input type="password" name="update_token" class="regular-text" autocomplete="new-password" placeholder="<?php echo $s['update_token'] ? '•••••••• enregistré — laisser vide pour le conserver' : 'github_pat_…'; ?>"></label>
						<?php if ( $s['update_token'] ) : ?><label><input type="checkbox" name="update_token_clear" value="1"> effacer</label><?php endif; ?><br>
						<label style="display:block;margin-top:8px"><input type="radio" name="update_source" value="manifest" <?php checked( $s['update_source'], 'manifest' ); ?>> Manifeste JSON</label>
						<input type="url" name="update_manifest" class="regular-text code" value="<?php echo esc_attr( $s['update_manifest'] ); ?>" placeholder="https://…/pont-mcp-plus.json">
						<label style="display:block;margin-top:8px"><input type="checkbox" name="allow_self_update" value="1" <?php checked( ! empty( $s['allow_self_update'] ) ); ?>> Autoriser Claude à installer les mises à jour et à revenir à une version précédente</label>
						<p class="description">Les nouvelles versions apparaissent aussi dans Tableau de bord › Mises à jour ; la mise à jour automatique peut être activée dans la liste des extensions. Une sauvegarde de la version remplacée est conservée (5 dernières).</p>
					</td></tr>
					<tr><th scope="row"><label for="pmcpp_ie">Consignes supplémentaires pour Claude</label></th><td>
						<textarea id="pmcpp_ie" name="instructions_extra" rows="4" class="large-text"><?php echo esc_textarea( $s['instructions_extra'] ); ?></textarea>
						<p class="description">Ex. ton éditorial, règles de mise en forme, public visé. Transmis à Claude à chaque connexion.</p>
					</td></tr>
				</table>
				<?php submit_button( 'Enregistrer' ); ?>
			</form>

			<h2>Clients connectés</h2>
			<?php if ( ! $clients ) : ?>
				<p>Aucun client enregistré.</p>
			<?php else : ?>
				<table class="widefat striped"><thead><tr><th>Client</th><th>Adresse de retour</th><th>Enregistré le</th><th>Dernière autorisation</th><th></th></tr></thead><tbody>
				<?php foreach ( $clients as $c ) : ?>
					<tr>
						<td><?php echo esc_html( $c['client_name'] ); ?></td>
						<td><code><?php echo esc_html( implode( ', ', $c['redirect_uris'] ) ); ?></code></td>
						<td><?php echo esc_html( wp_date( 'd/m/Y H:i', $c['created'] ) ); ?></td>
						<td><?php echo isset( $active[ $c['client_id'] ] ) ? esc_html( wp_date( 'd/m/Y H:i', $active[ $c['client_id'] ] ) ) : '—'; ?></td>
						<td><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="pmcpp_revoke"><input type="hidden" name="client_id" value="<?php echo esc_attr( $c['client_id'] ); ?>">
							<?php wp_nonce_field( 'pmcpp_revoke' ); ?><button class="button button-link-delete">Révoquer</button></form></td>
					</tr>
				<?php endforeach; ?>
				</tbody></table>
			<?php endif; ?>

			<h2>Redirections</h2>
			<?php $redirects = PMCPP_Redirects::listing(); ?>
			<?php if ( ! $redirects ) : ?>
				<p>Aucune redirection. Claude peut en créer avec l’outil <code>create_redirect</code>.</p>
			<?php else : ?>
				<table class="widefat striped"><thead><tr><th>Adresse</th><th>Destination</th><th style="width:60px">Code</th><th>Note</th><th style="width:90px">Visites</th></tr></thead><tbody>
				<?php foreach ( $redirects as $r ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( $r['url'] ); ?>"><code><?php echo esc_html( $r['source'] ); ?></code></a></td>
						<td><?php echo $r['target'] ? '<a href="' . esc_url( $r['target'] ) . '">' . esc_html( $r['target'] ) . '</a>' : '— (page retirée)'; ?></td>
						<td><?php echo esc_html( $r['code'] ); ?></td>
						<td><?php echo esc_html( $r['note'] ); ?></td>
						<td><?php echo esc_html( $r['hits'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody></table>
			<?php endif; ?>

			<?php PMCPP_Legacy::admin_section(); ?>

			<h2>Journal des actions de Claude</h2>
			<table class="widefat striped"><thead><tr><th style="width:140px">Date</th><th style="width:180px">Outil</th><th>Action</th></tr></thead><tbody>
			<?php foreach ( PMCPP_Log::recent( 60 ) as $row ) : ?>
				<tr>
					<td><?php echo esc_html( $row['time'] ); ?></td>
					<td><code><?php echo esc_html( $row['tool'] ); ?></code></td>
					<td><?php
					echo esc_html( $row['summary'] );
					if ( ! empty( $row['data']['id'] ) && get_post( $row['data']['id'] ) ) {
						echo ' — <a href="' . esc_url( admin_url( 'revision.php?revision=' . self::latest_revision( $row['data']['id'] ) ) ) . '">révisions</a>';
					}
					?></td>
				</tr>
			<?php endforeach; ?>
			</tbody></table>
		</div>
		<?php
	}

	private static function latest_revision( $post_id ) {
		$r = wp_get_post_revisions( $post_id, array( 'numberposts' => 1 ) );
		return $r ? key( $r ) : 0;
	}
}
