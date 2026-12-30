<?php
/**
 * Plugin updater class.
 *
 * @package TestedUpTo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decides whether a plugin update is safe to run from the Tested Up To screen,
 * and runs it.
 *
 * Two rules shape this class:
 *
 * - Only a low-risk update can be started from this screen. Anything else is
 *   sent to the Plugins page, where WordPress shows its own update controls.
 * - Only one plugin is ever updated at a time. There is no bulk update, and a
 *   lock stops a second update from starting while one is running.
 *
 * The decision is made here, on the server, every time. The screen only shows
 * what this class says, so a changed request cannot update a plugin that was
 * not allowed.
 */
class WTUT_Updater {

	/**
	 * No update is available.
	 */
	public const ACTION_NONE = 'none';

	/**
	 * The update is low risk and can be run from this screen.
	 */
	public const ACTION_UPDATE = 'update';

	/**
	 * The update needs more care. The person is sent to the Plugins page.
	 */
	public const ACTION_PLUGINS_PAGE = 'plugins-page';

	public const REASON_NO_UPDATE      = 'no-update';
	public const REASON_SAFE           = 'safe';
	public const REASON_NOT_TESTED     = 'not-tested';
	public const REASON_NO_DECLARATION = 'no-declaration';
	public const REASON_MAJOR_JUMP     = 'major-jump';
	public const REASON_NO_PACKAGE     = 'no-package';
	public const REASON_REQUIREMENTS   = 'requirements';
	public const REASON_NETWORK        = 'network';
	public const REASON_MUST_USE       = 'mu';
	public const REASON_SELF           = 'self';

	/**
	 * Name of the option that holds the update lock.
	 */
	private const LOCK_OPTION = 'wtut_update_lock';

	/**
	 * Seconds after which a lock is treated as left over from a crashed update.
	 */
	private const LOCK_SECONDS = 300;

	/**
	 * Decide what the screen may offer for one plugin.
	 *
	 * This is pure: it reads only what it is given, so it can be tested without
	 * WordPress. An update counts as low risk only when all of these are true:
	 *
	 * - the plugin is a regular site plugin and not this plugin itself;
	 * - WordPress offers an update with a download;
	 * - the update fits this site's WordPress and PHP versions;
	 * - the new version declares it was tested with the scan target or newer;
	 * - the update does not change the plugin's major version (for a 0.x plugin,
	 *   the second number counts as the major one, as in 0.9 to 0.10).
	 *
	 * @param array                   $row         A scan row with at least file, scope and version.
	 * @param string                  $target      Target WordPress version of the scan, as major.minor.
	 * @param object|array|false|null $transient   The update_plugins site transient.
	 * @param string                  $wp_version  WordPress version of this site.
	 * @param string                  $php_version PHP version of this site.
	 * @return array Array with action (an ACTION_* constant), reason (a REASON_* constant) and update_tested (the new version's tested value, or an empty string).
	 */
	public static function assess( array $row, string $target, $transient, string $wp_version, string $php_version ): array {
		$file    = (string) ( $row['file'] ?? '' );
		$scope   = (string) ( $row['scope'] ?? WTUT_Plugin_Discovery::SCOPE_SITE );
		$entry   = self::read_field( self::read_field( $transient, 'response' ), $file );
		$new     = self::read_field( $entry, 'new_version' );
		$tested  = self::read_field( $entry, 'tested' );
		$tested  = is_string( $tested ) ? WTUT_Checker::normalize_version( $tested ) : null;
		$shown   = null === $tested ? '' : $tested;
		$current = (string) ( $row['version'] ?? '' );

		if ( '' === $file || ! is_string( $new ) || '' === $new ) {
			return self::result( self::ACTION_NONE, self::REASON_NO_UPDATE, $shown );
		}

		if ( WTUT_Plugin_Discovery::SCOPE_MU === $scope ) {
			return self::result( self::ACTION_PLUGINS_PAGE, self::REASON_MUST_USE, $shown );
		}

		if ( WTUT_Plugin_Discovery::SCOPE_NETWORK === $scope ) {
			return self::result( self::ACTION_PLUGINS_PAGE, self::REASON_NETWORK, $shown );
		}

		if ( defined( 'WTUT_PLUGIN_BASENAME' ) && WTUT_PLUGIN_BASENAME === $file ) {
			return self::result( self::ACTION_PLUGINS_PAGE, self::REASON_SELF, $shown );
		}

		$package = self::read_field( $entry, 'package' );

		if ( ! is_string( $package ) || '' === $package ) {
			return self::result( self::ACTION_PLUGINS_PAGE, self::REASON_NO_PACKAGE, $shown );
		}

		$requires     = self::read_field( $entry, 'requires' );
		$requires_php = self::read_field( $entry, 'requires_php' );

		if (
			( is_string( $requires ) && '' !== $requires && version_compare( $wp_version, $requires, '<' ) ) ||
			( is_string( $requires_php ) && '' !== $requires_php && version_compare( $php_version, $requires_php, '<' ) )
		) {
			return self::result( self::ACTION_PLUGINS_PAGE, self::REASON_REQUIREMENTS, $shown );
		}

		if ( null === $tested ) {
			return self::result( self::ACTION_PLUGINS_PAGE, self::REASON_NO_DECLARATION, $shown );
		}

		if ( version_compare( $tested, $target, '<' ) ) {
			return self::result( self::ACTION_PLUGINS_PAGE, self::REASON_NOT_TESTED, $shown );
		}

		if ( self::is_major_change( $current, $new ) ) {
			return self::result( self::ACTION_PLUGINS_PAGE, self::REASON_MAJOR_JUMP, $shown );
		}

		return self::result( self::ACTION_UPDATE, self::REASON_SAFE, $shown );
	}

	/**
	 * Explain an assessment in plain words.
	 *
	 * @param string $reason        A REASON_* constant.
	 * @param string $target        Target WordPress version of the scan.
	 * @param string $update_tested The new version's tested value, or an empty string.
	 * @return string Translated text, or an empty string when there is nothing to say.
	 */
	public static function reason_text( string $reason, string $target, string $update_tested ): string {
		switch ( $reason ) {
			case self::REASON_SAFE:
				return sprintf(
					/* translators: %s: WordPress version. */
					__( 'The new version says it was tested with WordPress %s.', 'tested-up-to' ),
					$update_tested
				);
			case self::REASON_NOT_TESTED:
				return sprintf(
					/* translators: 1: version the new plugin release was tested with, 2: WordPress version of the scan. */
					__( 'The new version was only tested up to WordPress %1$s, and this scan checks against %2$s.', 'tested-up-to' ),
					$update_tested,
					$target
				);
			case self::REASON_NO_DECLARATION:
				return __( 'The new version does not say which WordPress version it was tested with.', 'tested-up-to' );
			case self::REASON_MAJOR_JUMP:
				return __( 'This is a major version change, which is more likely to change how the plugin works.', 'tested-up-to' );
			case self::REASON_NO_PACKAGE:
				return __( 'WordPress has no download for this update. It may need a license or a manual update.', 'tested-up-to' );
			case self::REASON_REQUIREMENTS:
				return __( 'This update needs a newer WordPress or PHP version than this site has.', 'tested-up-to' );
			case self::REASON_NETWORK:
				return __( 'This plugin is network-activated, so it is updated from the Network Admin.', 'tested-up-to' );
			case self::REASON_MUST_USE:
				return __( 'Must-use plugins are updated by hand.', 'tested-up-to' );
			case self::REASON_SELF:
				return __( 'This plugin is updated from the Plugins page, because this screen is part of it.', 'tested-up-to' );
			default:
				return '';
		}
	}

	/**
	 * Update one plugin.
	 *
	 * The plugin must be a regular installed plugin, and the assessment is run
	 * again here against the current update data. If it is no longer low risk
	 * the update does not start. Only one update can run at a time.
	 *
	 * @param string $plugin_file Plugin basename, for example akismet/akismet.php.
	 * @param string $target      Target WordPress version of the last scan.
	 * @return array|\WP_Error Array with plugin, old_version, new_version and warning on success, otherwise an error.
	 */
	public static function update( string $plugin_file, string $target ) {
		if ( ! current_user_can( 'update_plugins' ) ) {
			return new \WP_Error(
				'wtut_update_forbidden',
				__( 'You do not have permission to update plugins.', 'tested-up-to' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		if ( function_exists( 'wp_is_file_mod_allowed' ) && ! wp_is_file_mod_allowed( 'update_plugins' ) ) {
			return new \WP_Error(
				'wtut_update_disabled',
				__( 'File changes are turned off on this site, so plugins cannot be updated here.', 'tested-up-to' ),
				array( 'status' => 403 )
			);
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/update.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

		if ( ! class_exists( 'WP_Ajax_Upgrader_Skin' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';
		}

		$installed = get_plugins();

		if ( 0 !== validate_file( $plugin_file ) || ! isset( $installed[ $plugin_file ] ) ) {
			return new \WP_Error(
				'wtut_update_unknown',
				__( 'That plugin is not installed.', 'tested-up-to' ),
				array( 'status' => 404 )
			);
		}

		$old_version = (string) $installed[ $plugin_file ]['Version'];
		$name        = (string) $installed[ $plugin_file ]['Name'];
		$assessment  = self::assess(
			array(
				'file'    => $plugin_file,
				'scope'   => WTUT_Plugin_Discovery::SCOPE_SITE,
				'version' => $old_version,
			),
			$target,
			get_site_transient( 'update_plugins' ),
			(string) get_bloginfo( 'version' ),
			PHP_VERSION
		);

		if ( self::ACTION_UPDATE !== $assessment['action'] ) {
			return new \WP_Error(
				'wtut_update_not_allowed',
				__( 'This update cannot be started from here. Please use the Plugins page.', 'tested-up-to' ),
				array( 'status' => 409 )
			);
		}

		if ( ! self::acquire_lock() ) {
			return new \WP_Error(
				'wtut_update_busy',
				__( 'Another update is already running. Please wait for it to finish.', 'tested-up-to' ),
				array( 'status' => 409 )
			);
		}

		try {
			return self::run_upgrade( $plugin_file, $name, $old_version );
		} finally {
			self::release_lock();
		}
	}

	/**
	 * Run WordPress's own plugin upgrader for one plugin.
	 *
	 * This follows the same steps as the Plugins page: the site goes into
	 * maintenance mode while files are replaced, and the plugin is kept active.
	 *
	 * @param string $plugin_file Plugin basename.
	 * @param string $name        Plugin name.
	 * @param string $old_version Version before the update.
	 * @return array|\WP_Error Result array on success, otherwise an error.
	 */
	private static function run_upgrade( string $plugin_file, string $name, string $old_version ) {
		// A refresh or a closed tab must not cut an update in half. This makes the server finish the update whatever the browser does.
		ignore_user_abort( true );

		if ( function_exists( 'set_time_limit' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
			@set_time_limit( 300 );
		}

		$was_active = is_plugin_active( $plugin_file );
		$skin       = new \WP_Ajax_Upgrader_Skin();
		$upgrader   = new \Plugin_Upgrader( $skin );
		$result     = $upgrader->bulk_upgrade( array( $plugin_file ) );

		if ( is_array( $result ) && empty( $result[ $plugin_file ] ) && is_wp_error( $skin->result ) ) {
			$result = $skin->result;
		}

		if ( is_wp_error( $result ) ) {
			return self::failure( $result->get_error_message() );
		}

		if ( is_wp_error( $skin->result ) ) {
			return self::failure( $skin->result->get_error_message() );
		}

		if ( $skin->get_errors()->has_errors() ) {
			return self::failure( implode( ' ', $skin->get_error_messages() ) );
		}

		if ( false === $result ) {
			return self::failure( __( 'WordPress needs file access details to update plugins on this server. Please update from the Plugins page.', 'tested-up-to' ) );
		}

		if ( ! is_array( $result ) || empty( $result[ $plugin_file ] ) ) {
			return self::failure( __( 'The plugin could not be updated.', 'tested-up-to' ) );
		}

		$warning = '';

		if ( $was_active && ! is_plugin_active( $plugin_file ) ) {
			$activated = activate_plugin( $plugin_file, '', false, true );

			if ( is_wp_error( $activated ) ) {
				$warning = __( 'The plugin was updated, but it could not be switched back on. Please activate it from the Plugins page.', 'tested-up-to' );
			}
		}

		$data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin_file, false, false );

		return array(
			'plugin'      => $name,
			'old_version' => $old_version,
			'new_version' => (string) ( $data['Version'] ?? '' ),
			'warning'     => $warning,
		);
	}

	/**
	 * Build the error for a failed update.
	 *
	 * @param string $message What went wrong, as WordPress reported it.
	 * @return \WP_Error The error.
	 */
	private static function failure( string $message ): \WP_Error {
		return new \WP_Error(
			'wtut_update_failed',
			sprintf(
				/* translators: %s: the error message from WordPress. */
				__( 'The update did not finish. %s Please check the Plugins page to see the state of the plugin.', 'tested-up-to' ),
				$message
			),
			array( 'status' => 500 )
		);
	}

	/**
	 * Take the update lock.
	 *
	 * The add_option() function fails when the option already exists, and the
	 * database allows one row per option name, so two requests cannot both
	 * succeed. A lock older than LOCK_SECONDS is treated as left over from a
	 * crash.
	 *
	 * @return bool True when this request now holds the lock.
	 */
	private static function acquire_lock(): bool {
		$now = time();

		if ( add_option( self::LOCK_OPTION, $now, '', 'no' ) ) {
			return true;
		}

		$started = (int) get_option( self::LOCK_OPTION, 0 );

		if ( $started > 0 && ( $now - $started ) < self::LOCK_SECONDS ) {
			return false;
		}

		delete_option( self::LOCK_OPTION );

		return add_option( self::LOCK_OPTION, $now, '', 'no' );
	}

	/**
	 * Release the update lock.
	 */
	private static function release_lock(): void {
		delete_option( self::LOCK_OPTION );
	}

	/**
	 * Tell whether an update is running right now.
	 *
	 * @return bool True when the lock is held and not stale.
	 */
	public static function is_running(): bool {
		$started = (int) get_option( self::LOCK_OPTION, 0 );

		return $started > 0 && ( time() - $started ) < self::LOCK_SECONDS;
	}

	/**
	 * Tell whether an update changes the plugin's major version.
	 *
	 * For a 0.x plugin the second number counts as the major one, because
	 * plugins in 0.x commonly break compatibility between 0.9 and 0.10. When the
	 * current version is not known, any update counts as a major change.
	 *
	 * @param string $current Installed version.
	 * @param string $offered Offered version.
	 * @return bool True when the update should be treated as a major change.
	 */
	private static function is_major_change( string $current, string $offered ): bool {
		$old_parts = explode( '.', $current );
		$new_parts = explode( '.', $offered );

		if ( (int) $old_parts[0] !== (int) $new_parts[0] ) {
			return true;
		}

		if ( 0 === (int) $old_parts[0] ) {
			return (int) ( $old_parts[1] ?? 0 ) !== (int) ( $new_parts[1] ?? 0 );
		}

		return false;
	}

	/**
	 * Get the link to a plugin's entry on the Plugins page.
	 *
	 * The Plugins page is searched for the plugin's name, so the person lands on
	 * that plugin and not on the whole list. A plugin with an update is shown
	 * under "Update Available", where WordPress shows its own update controls
	 * and the plugin's changelog. A must-use plugin is shown under "Must-Use".
	 * A network-activated plugin links to the Network Admin on a multisite.
	 *
	 * The URL is not escaped. Escape it where it is printed.
	 *
	 * @param array $row A scan row with plugin, scope and update.
	 * @return string Absolute URL.
	 */
	public static function plugins_page_url( array $row ): string {
		$scope  = (string) ( $row['scope'] ?? WTUT_Plugin_Discovery::SCOPE_SITE );
		$name   = (string) ( $row['plugin'] ?? '' );
		$update = (string) ( $row['update'] ?? '' );
		$args   = array();

		if ( WTUT_Plugin_Discovery::SCOPE_MU === $scope ) {
			$args['plugin_status'] = 'mustuse';
		} elseif ( '' !== $update && 'none' !== $update ) {
			$args['plugin_status'] = 'upgrade';
		}

		if ( '' !== $name ) {
			$args['s'] = rawurlencode( $name );
		}

		$base = WTUT_Plugin_Discovery::SCOPE_NETWORK === $scope && is_multisite()
			? network_admin_url( 'plugins.php' )
			: admin_url( 'plugins.php' );

		return add_query_arg( $args, $base );
	}

	/**
	 * Build an assessment result.
	 *
	 * @param string $action        An ACTION_* constant.
	 * @param string $reason        A REASON_* constant.
	 * @param string $update_tested The new version's tested value, or an empty string.
	 * @return array The result.
	 */
	private static function result( string $action, string $reason, string $update_tested ): array {
		return array(
			'action'        => $action,
			'reason'        => $reason,
			'update_tested' => $update_tested,
		);
	}

	/**
	 * Read a value from an array or an object.
	 *
	 * @param mixed  $container Array, object, or anything else.
	 * @param string $key       Field name.
	 * @return mixed|null Value, or null when unavailable.
	 */
	private static function read_field( $container, string $key ) {
		if ( is_array( $container ) && array_key_exists( $key, $container ) ) {
			return $container[ $key ];
		}

		if ( is_object( $container ) && isset( $container->$key ) ) {
			return $container->$key;
		}

		return null;
	}
}
