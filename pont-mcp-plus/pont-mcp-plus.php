<?php
/**
 * Plugin Name:       Pont MCP+
 * Description:       Connecteur MCP (Model Context Protocol) pour Claude : rédaction, pages, médias, SEO, CSS, plus des outils d'annuaire (fiches de formations, vérification des liens), un journal des actions, la restauration des versions, des redirections d'adresses, le suivi d'audience (Google Analytics avec consentement), les menus, widgets et options du thème, les formulaires Brevo, les extraits Code Snippets, les liens affiliés Amazon et Polylang.
 * Version:           1.5.3
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            IDLWT
 * License:           GPL-2.0-or-later
 * Text Domain:       pont-mcp-plus
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PMCPP_VERSION', '1.5.3' );
define( 'PMCPP_FILE', __FILE__ );
define( 'PMCPP_DIR', plugin_dir_path( __FILE__ ) );
define( 'PMCPP_REST_NS', 'pont-mcp-plus/v1' );

require_once PMCPP_DIR . 'includes/class-pmcpp-settings.php';
require_once PMCPP_DIR . 'includes/class-pmcpp-log.php';
require_once PMCPP_DIR . 'includes/class-pmcpp-oauth.php';
require_once PMCPP_DIR . 'includes/class-pmcpp-server.php';
require_once PMCPP_DIR . 'includes/class-pmcpp-tools.php';
require_once PMCPP_DIR . 'includes/class-pmcpp-links.php';
require_once PMCPP_DIR . 'includes/class-pmcpp-blocks.php';
require_once PMCPP_DIR . 'includes/class-pmcpp-updater.php';
require_once PMCPP_DIR . 'includes/class-pmcpp-directory.php';
require_once PMCPP_DIR . 'includes/class-pmcpp-redirects.php';
require_once PMCPP_DIR . 'includes/tools/tools-site.php';
require_once PMCPP_DIR . 'includes/tools/tools-content.php';
require_once PMCPP_DIR . 'includes/tools/tools-media.php';
require_once PMCPP_DIR . 'includes/tools/tools-seo.php';
require_once PMCPP_DIR . 'includes/tools/tools-design.php';
require_once PMCPP_DIR . 'includes/tools/tools-directory.php';
require_once PMCPP_DIR . 'includes/tools/tools-update.php';
require_once PMCPP_DIR . 'includes/tools/tools-redirects.php';
require_once PMCPP_DIR . 'includes/legacy/class-pmcpp-l-core.php';
require_once PMCPP_DIR . 'includes/legacy/class-pmcpp-l-polylang.php';
require_once PMCPP_DIR . 'includes/legacy/class-pmcpp-l-tracking.php';
require_once PMCPP_DIR . 'includes/legacy/class-pmcpp-l-appearance.php';
require_once PMCPP_DIR . 'includes/legacy/class-pmcpp-l-extensions.php';
require_once PMCPP_DIR . 'includes/legacy/class-pmcpp-l-affiliate.php';
require_once PMCPP_DIR . 'includes/class-pmcpp-admin.php';

PMCPP_OAuth::init();
PMCPP_Server::init();
PMCPP_SEO_Output::init();
PMCPP_Admin::init();
PMCPP_Updater::init();
PMCPP_Redirects::init();
PMCPP_Legacy::init();

register_activation_hook( __FILE__, array( 'PMCPP_Settings', 'activate' ) );
