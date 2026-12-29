<?php
/**
 * The "What's new" panel: release notes and when to show them.
 *
 * After the plugin is updated, its own screen shows a short list of what the
 * new version adds. It shows once per version and can be closed. A fresh
 * install never shows it, because nothing is new to someone who just installed
 * the plugin.
 *
 * To add notes for a release, add a block to WTUT_Whats_New::get_notes() under
 * that version number. A version with no block shows nothing.
 *
 * For testing, set the remembered version to something old, which makes the
 * panel appear again: `wp option update wtut_whats_new 0.0.0`. The filter
 * `wtut_show_whats_new` can also force it on or off.
 *
 * @package TestedUpTo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores the last version whose notes were seen, and supplies the notes.
 */
class WTUT_Whats_New {

	/**
	 * Option that holds the last version whose notes were seen.
	 *
	 * @var string
	 */
	const OPTION = 'wtut_whats_new';

	/**
	 * Release notes, newest last. Each item has a short title and one sentence.
	 *
	 * Keep the wording plain: these are read by site owners, not developers.
	 *
	 * @return array[] Notes keyed by version, each with a title and items.
	 */
	public static function get_notes(): array {
		return array(
			'1.0.0' => array(
				'title' => __( 'Welcome to Tested Up To', 'tested-up-to' ),
				'items' => array(
					array(
						'title' => __( 'See which plugins are at risk', 'tested-up-to' ),
						'text'  => __( 'Every plugin gets a status, so you know what to check before a WordPress update.', 'tested-up-to' ),
					),
					array(
						'title' => __( 'Update safe plugins from here', 'tested-up-to' ),
						'text'  => __( 'Plugins whose update is declared ready for the next WordPress release can be updated one at a time, after you confirm you have a backup.', 'tested-up-to' ),
					),
					array(
						'title' => __( 'Sort the WP-CLI report', 'tested-up-to' ),
						'text'  => __( 'Use --orderby and --order to sort the command-line report by plugin, version, tested version or status.', 'tested-up-to' ),
					),
				),
			),
		);
	}

	/**
	 * Read the version whose notes were last seen.
	 *
	 * On a fresh install nothing is stored yet, so the current version is
	 * recorded straight away. That is what keeps the panel hidden for new
	 * installs while still showing it after a later update.
	 *
	 * @param string $current The running plugin version.
	 * @return string The last version seen.
	 */
	public static function get_seen_version( string $current ): string {
		$seen = get_option( self::OPTION, '' );

		if ( ! is_string( $seen ) || '' === $seen ) {
			update_option( self::OPTION, $current, false );

			return $current;
		}

		return $seen;
	}

	/**
	 * Tell whether the panel is due.
	 *
	 * @param string $current The running plugin version.
	 * @return bool True when the notes for this version have not been seen yet.
	 */
	public static function should_show( string $current ): bool {
		$notes = self::get_notes();
		$show  = isset( $notes[ $current ] ) && self::get_seen_version( $current ) !== $current;

		/**
		 * Filters whether the "What's new" panel is shown.
		 *
		 * @param bool   $show    Whether the panel would be shown.
		 * @param string $current The running plugin version.
		 */
		return (bool) apply_filters( 'wtut_show_whats_new', $show, $current );
	}

	/**
	 * Describe the panel for the admin screen.
	 *
	 * @param string $current The running plugin version.
	 * @return array Keys show (bool), version, title and items.
	 */
	public static function for_screen( string $current ): array {
		$notes = self::get_notes();
		$show  = self::should_show( $current );
		$entry = $notes[ $current ] ?? null;

		return array(
			'show'    => $show && null !== $entry,
			'version' => $current,
			'title'   => null === $entry ? '' : (string) $entry['title'],
			'items'   => null === $entry ? array() : array_values( $entry['items'] ),
		);
	}

	/**
	 * Remember that the notes for this version have been seen.
	 *
	 * @param string $current The running plugin version.
	 * @return void
	 */
	public static function dismiss( string $current ): void {
		update_option( self::OPTION, $current, false );
	}

	/**
	 * Remove the saved version. Used when the plugin is uninstalled.
	 *
	 * @return void
	 */
	public static function delete(): void {
		delete_option( self::OPTION );
	}
}
