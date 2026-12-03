<?php
/**
 * Plugin Name:       Pont MCP+
 * Description:       Connecteur MCP (Model Context Protocol) pour Claude : rédaction, pages, médias, SEO, CSS, plus des outils d'annuaire (fiches de formations, vérification des liens), un journal des actions, la restauration des versions et des redirections d'adresses.
 * Version:           1.4.0
 * Requires at least: 5.6
 * Requires PHP:      7.2
 * Author:            IDLWT
 * License:           GPL-2.0-or-later
 * Text Domain:       pont-mcp-plus
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PMCPP_VERSION', '1.4.0' );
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
require_once PMCPP_DIR . 'includes/class-pmcpp-admin.php';

PMCPP_OAuth::init();
PMCPP_Server::init();
PMCPP_SEO_Output::init();
PMCPP_Admin::init();
PMCPP_Updater::init();
PMCPP_Redirects::init();

register_activation_hook( __FILE__, array( 'PMCPP_Settings', 'activate' ) );
