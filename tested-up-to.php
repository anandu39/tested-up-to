<?php
/**
 * Plugin Name:       Tested Up To
 * Description:       Checks which active plugins have not been tested with the next WordPress release, from the WordPress admin or WP-CLI.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            Anandu Ravikumar
 * Author URI:        https://anandu39.github.io/Anandu-Ravikumar/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tested-up-to
 * Domain Path:       /languages
 *
 * @package TestedUpTo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Current plugin version.
 *
 * @var string
 */
define( 'WTUT_VERSION', '1.0.0' );

/**
 * Absolute path to the plugin's main directory.
 *
 * @var string
 */
define( 'WTUT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

/**
 * Plugin basename, used for WordPress plugin APIs.
 *
 * @var string
 */
define( 'WTUT_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Load the classes every part of the plugin shares.
 *
 * The WP-CLI command, the admin screen and the REST routes all need these. The
 * scanner is the single place a scan is run, so every one of them produces the
 * same results. The extensions class is loaded before the scanner because the
 * scanner tells add-ons when a scan has finished.
 */
function wtut_load_core() {
	require_once WTUT_PLUGIN_DIR . 'includes/class-wtut-extensions.php';
	require_once WTUT_PLUGIN_DIR . 'includes/class-wtut-notices.php';
	require_once WTUT_PLUGIN_DIR . 'includes/class-wtut-whats-new.php';
	require_once WTUT_PLUGIN_DIR . 'includes/class-wtut-news.php';
	require_once WTUT_PLUGIN_DIR . 'includes/class-wtut-next-step.php';
	require_once WTUT_PLUGIN_DIR . 'includes/class-wtut-checker.php';
	require_once WTUT_PLUGIN_DIR . 'includes/class-wtut-release-provider.php';
	require_once WTUT_PLUGIN_DIR . 'includes/class-wtut-plugin-discovery.php';
	require_once WTUT_PLUGIN_DIR . 'includes/class-wtut-scanner.php';
}

/**
 * Register the WP-CLI command.
 *
 * The plugin can be activated on a normal WordPress site without WP-CLI.
 * The command classes are only loaded when WP-CLI is available.
 */
function wtut_register_cli_command() {
	if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
		return;
	}

	wtut_load_core();
	require_once WTUT_PLUGIN_DIR . 'includes/class-wtut-command.php';

	\WP_CLI::add_command( 'tested-up-to', 'WTUT_Command' );
}
add_action( 'plugins_loaded', 'wtut_register_cli_command', 20 );

/**
 * Register the admin screen.
 *
 * Only loaded in the admin area, so front-end requests do not pay for it.
 */
function wtut_register_admin() {
	if ( ! is_admin() ) {
		return;
	}

	wtut_load_core();
	require_once WTUT_PLUGIN_DIR . 'includes/class-wtut-admin.php';

	WTUT_Admin::register();
}
add_action( 'plugins_loaded', 'wtut_register_admin', 20 );

/**
 * Add the Tested Up To check to Tools > Site Health.
 *
 * Hooked directly so it also works when WordPress runs its scheduled health
 * check from WP-Cron. The class is only loaded when Site Health asks for it.
 *
 * @param array $tests The Site Health tests.
 * @return array The tests, with ours added.
 */
function wtut_register_site_health( $tests ) {
	require_once WTUT_PLUGIN_DIR . 'includes/class-wtut-site-health.php';

	return WTUT_Site_Health::register( $tests );
}
add_filter( 'site_status_tests', 'wtut_register_site_health' );

/**
 * Register the REST API routes used by the admin screen.
 *
 * Hooked straight onto rest_api_init, so ordinary page loads never load these
 * classes. A REST request is not an "admin" request, so the admin class is
 * loaded here too: the routes reuse its labels and wording, which keeps the
 * React screen, the PHP screen and the WP-CLI report saying the same thing.
 *
 * The routes are registered directly because this already runs inside
 * rest_api_init. Calling WTUT_REST::register() here would only add a second,
 * unnecessary hook.
 */
function wtut_register_rest() {
	wtut_load_core();
	require_once WTUT_PLUGIN_DIR . 'includes/class-wtut-admin.php';
	require_once WTUT_PLUGIN_DIR . 'includes/class-wtut-rest.php';

	WTUT_REST::register_routes();
}
add_action( 'rest_api_init', 'wtut_register_rest' );
