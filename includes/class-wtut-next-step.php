<?php
/**
 * "What to do next": a plain-words suggestion for each plugin that needs attention.
 *
 * For plugins that are at risk, untested or unknown, this gives one short
 * sentence about what to do, and a link to the plugin's WordPress.org support
 * page when the plugin is hosted there. It makes no requests: whether a plugin
 * is hosted on WordPress.org is read from the update data WordPress already holds.
 *
 * @package TestedUpTo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the next-step suggestion shown under a plugin's explanation.
 */
class WTUT_Next_Step {

	/**
	 * Work out the suggestion for one report row.
	 *
	 * @param string                  $status        The row's status (a WTUT_Checker::STATUS_* value).
	 * @param string                  $update_action The row's update action (WTUT_Updater::ACTION_* value).
	 * @param string                  $plugin_file   Plugin basename, such as akismet/akismet.php.
	 * @param object|array|false|null $transient     The update_plugins site transient.
	 * @return array|null Keys text (string) and links (list of label and url), or null when nothing is needed.
	 */
	public static function build( string $status, string $update_action, string $plugin_file, $transient ): ?array {
		return self::describe( $status, $update_action, self::find_wporg_slug( $transient, $plugin_file ) );
	}

	/**
	 * Choose the wording and links.
	 *
	 * @param string $status        The row's status.
	 * @param string $update_action The row's update action.
	 * @param string $wporg_slug    The plugin's WordPress.org slug, or an empty string when it is not hosted there.
	 * @return array|null Keys text and links, or null when nothing is needed.
	 */
	public static function describe( string $status, string $update_action, string $wporg_slug ): ?array {
		if ( WTUT_Checker::STATUS_OK === $status ) {
			return null;
		}

		$links = array();

		if ( '' !== $wporg_slug ) {
			$links[] = array(
				'label' => __( 'Open the support page', 'tested-up-to' ),
				'url'   => 'https://wordpress.org/support/plugin/' . $wporg_slug . '/',
			);
		}

		// A newer version that is already declared ready is the best answer.
		if ( WTUT_Updater::ACTION_UPDATE === $update_action ) {
			return array(
				'text'  => __( 'A newer version says it works with this release. Back up your site, then use the Update button.', 'tested-up-to' ),
				'links' => array(),
			);
		}

		if ( WTUT_Checker::STATUS_AT_RISK === $status ) {
			$text = '' !== $wporg_slug
				? __( 'Ask the author on the support page whether it works with this release. If it has not been updated for a long time, look for an alternative.', 'tested-up-to' )
				: __( 'Contact the plugin’s developer to ask whether it works with this release. If it has not been updated for a long time, look for an alternative.', 'tested-up-to' );

			return array(
				'text'  => $text,
				'links' => $links,
			);
		}

		if ( WTUT_Checker::STATUS_UNTESTED === $status ) {
			$text = '' !== $wporg_slug
				? __( 'The author has not confirmed this release yet. Look at the support page for news, and check again after the next plugin update.', 'tested-up-to' )
				: __( 'The author has not confirmed this release yet. Check the developer’s website for news, and check again after the next plugin update.', 'tested-up-to' );

			return array(
				'text'  => $text,
				'links' => $links,
			);
		}

		if ( '' !== $wporg_slug ) {
			$links = array(
				array(
					'label' => __( 'Open the plugin page', 'tested-up-to' ),
					'url'   => 'https://wordpress.org/plugins/' . $wporg_slug . '/',
				),
			);
		}

		return array(
			'text'  => __( 'No tested version could be found. Check whether the plugin is still maintained before you rely on it.', 'tested-up-to' ),
			'links' => $links,
		);
	}

	/**
	 * Find the plugin's WordPress.org slug from the update data, if it has one.
	 *
	 * WordPress marks plugins it found on WordPress.org with an id that starts
	 * with "w.org/". Plugins from elsewhere, including most paid ones, do not
	 * have that, so they get no support link.
	 *
	 * @param object|array|false|null $transient   The update_plugins site transient.
	 * @param string                  $plugin_file Plugin basename.
	 * @return string The slug, or an empty string when the plugin is not hosted on WordPress.org.
	 */
	public static function find_wporg_slug( $transient, string $plugin_file ): string {
		foreach ( array( 'response', 'no_update' ) as $bucket ) {
			$entry = self::read( self::read( $transient, $bucket ), $plugin_file );
			$id    = self::read( $entry, 'id' );

			if ( ! is_string( $id ) || 0 !== strpos( $id, 'w.org/' ) ) {
				continue;
			}

			$slug = self::read( $entry, 'slug' );
			$slug = is_string( $slug ) && '' !== $slug ? $slug : substr( (string) strrchr( $id, '/' ), 1 );

			return preg_match( '/^[a-z0-9-]+$/D', $slug ) ? $slug : '';
		}

		return '';
	}

	/**
	 * Read a field from an array or an object.
	 *
	 * @param mixed  $container An array or object, or anything else.
	 * @param string $key       Field name.
	 * @return mixed|null The value, or null when it is not there.
	 */
	private static function read( $container, string $key ) {
		if ( is_array( $container ) && array_key_exists( $key, $container ) ) {
			return $container[ $key ];
		}

		if ( is_object( $container ) && isset( $container->$key ) ) {
			return $container->$key;
		}

		return null;
	}
}
