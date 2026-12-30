<?php
/**
 * Plugin discovery class.
 *
 * @package TestedUpTo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds the plugins that a scan should look at.
 *
 * Each plugin is returned as an entry with its file, its header data, the
 * directory it lives in and its scope. Entries are kept in a list instead of
 * being keyed by file name, so a must-use plugin can never overwrite a regular
 * plugin that happens to share its file name.
 */
class WTUT_Plugin_Discovery {

	public const SCOPE_SITE    = 'site';
	public const SCOPE_NETWORK = 'network';
	public const SCOPE_MU      = 'mu';

	/**
	 * Combine the site and network active plugin lists.
	 *
	 * WordPress stores the plugins active on one site as a list of plugin files
	 * (the active_plugins option) and the network-activated plugins as an array
	 * keyed by plugin file (active_sitewide_plugins). Both are normalized here.
	 * A plugin listed in both is reported as network-activated. Anything that is
	 * not a non-empty string is ignored.
	 *
	 * @param mixed $site_active    Value of the active_plugins option.
	 * @param mixed $network_active Value of the active_sitewide_plugins option.
	 * @return string[] Scope (SCOPE_SITE or SCOPE_NETWORK) keyed by plugin file.
	 */
	public static function list_active_files( $site_active, $network_active ): array {
		$files = array();

		if ( is_array( $site_active ) ) {
			foreach ( $site_active as $file ) {
				if ( is_string( $file ) && '' !== $file ) {
					$files[ $file ] = self::SCOPE_SITE;
				}
			}
		}

		if ( is_array( $network_active ) ) {
			foreach ( array_keys( $network_active ) as $file ) {
				if ( is_string( $file ) && '' !== $file ) {
					$files[ $file ] = self::SCOPE_NETWORK;
				}
			}
		}

		return $files;
	}

	/**
	 * Build scan entries for the plugins that are both listed and installed.
	 *
	 * Listed files that are not installed (for example a plugin deleted while
	 * still marked active) are dropped. Because only installed plugins are
	 * returned, a damaged or unexpected option value can never point a scan at a
	 * path outside the plugin directory. Entries follow the order of the
	 * installed list.
	 *
	 * @param array  $installed Plugin header data keyed by plugin file, in the shape get_plugins() returns.
	 * @param array  $files     Scope keyed by plugin file.
	 * @param string $base_dir  Absolute path of the directory the plugins live in.
	 * @return array[] Entries with the keys file, data, base_dir and scope.
	 */
	public static function build_entries( array $installed, array $files, string $base_dir ): array {
		$entries = array();

		foreach ( $installed as $file => $data ) {
			if ( ! isset( $files[ $file ] ) ) {
				continue;
			}

			$entries[] = array(
				'file'     => (string) $file,
				'data'     => (array) $data,
				'base_dir' => $base_dir,
				'scope'    => $files[ $file ],
			);
		}

		return $entries;
	}

	/**
	 * Get the active plugins of the current site, including network-activated ones.
	 *
	 * On multisite, plugins activated for the whole network are included and
	 * reported with the network scope.
	 *
	 * @return array[] Entries with the keys file, data, base_dir and scope.
	 */
	public static function get_active_plugins(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$network_active = is_multisite() ? get_site_option( 'active_sitewide_plugins', array() ) : array();

		return self::build_entries(
			get_plugins(),
			self::list_active_files( get_option( 'active_plugins', array() ), $network_active ),
			WP_PLUGIN_DIR
		);
	}

	/**
	 * Get the installed must-use plugins.
	 *
	 * WordPress loads every file in the mu-plugins directory, so all of them
	 * count as active. The global get_mu_plugins() function is called with a
	 * leading backslash to make clear that it is not this method.
	 *
	 * @return array[] Entries with the keys file, data, base_dir and scope.
	 */
	public static function get_mu_plugins(): array {
		if ( ! defined( 'WPMU_PLUGIN_DIR' ) ) {
			return array();
		}

		if ( ! function_exists( 'get_mu_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$installed = \get_mu_plugins();

		return self::build_entries(
			$installed,
			array_fill_keys( array_keys( $installed ), self::SCOPE_MU ),
			WPMU_PLUGIN_DIR
		);
	}

	/**
	 * Get every plugin a scan should look at.
	 *
	 * This is the entry point the scanner uses. Regular and network-activated
	 * plugins come first. Must-use plugins are added only when asked for, after
	 * the others, and are never merged with them, even when a file name matches.
	 *
	 * @param bool $include_mu Whether to include must-use plugins.
	 * @return array[] Entries with the keys file, data, base_dir and scope.
	 */
	public static function discover( bool $include_mu = false ): array {
		$entries = self::get_active_plugins();

		if ( $include_mu ) {
			$entries = array_merge( $entries, self::get_mu_plugins() );
		}

		return $entries;
	}
}
