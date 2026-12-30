<?php
/**
 * Update news: what is coming for WordPress and for the site's plugins.
 *
 * This turns a finished scan into a few plain sentences for the admin screen:
 * where the next WordPress release stands, and which plugin updates are waiting
 * and whether they are ready for that release. It makes no requests of its own.
 * Everything comes from data the scan has already collected.
 *
 * @package TestedUpTo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the "Update news" section of the report.
 */
class WTUT_News {

	/**
	 * Build the news from a report.
	 *
	 * @param array $report The report built by WTUT_REST::build_report(), after
	 *                      the plugin rows have been added. Uses the keys scan,
	 *                      wp_version and plugins.
	 * @return array Empty when there is no scan. Otherwise the keys has_news,
	 *               WordPress (tone, title, text) and plugins (summary, ready, check).
	 */
	public static function build( array $report ): array {
		if ( empty( $report['scan'] ) || ! is_array( $report['scan'] ) ) {
			return array( 'has_news' => false );
		}

		$plugins = self::plugin_news( isset( $report['plugins'] ) && is_array( $report['plugins'] ) ? $report['plugins'] : array() );

		return array(
			'has_news'  => true,
			'wordpress' => self::wordpress_news(
				(string) ( $report['scan']['target'] ?? '' ),
				(string) ( $report['scan']['source'] ?? '' ),
				(string) ( $report['wp_version'] ?? '' )
			),
			'plugins'   => $plugins,
		);
	}

	/**
	 * Describe where the WordPress release being checked against stands.
	 *
	 * @param string $target     Version the scan checked against.
	 * @param string $source     How that version was chosen (a WTUT_Release_Provider::TARGET_* value).
	 * @param string $wp_version The version this site runs.
	 * @return array Keys tone (good, info or warning), title and text.
	 */
	public static function wordpress_news( string $target, string $source, string $wp_version ): array {
		switch ( $source ) {
			case WTUT_Release_Provider::TARGET_RELEASED:
				$already = '' !== $wp_version && version_compare( $wp_version, $target, '>=' );

				return array(
					'tone'  => 'info',
					/* translators: %s: WordPress version. */
					'title' => sprintf( __( 'WordPress %s is out', 'tested-up-to' ), $target ),
					'text'  => $already
						? __( 'Your site already runs this version. The list below shows which plugins have declared they work with it.', 'tested-up-to' )
						: sprintf(
							/* translators: 1: the version the site runs, 2: the newer WordPress version. */
							__( 'Your site runs %1$s. Before you update to %2$s, check the plugins below.', 'tested-up-to' ),
							$wp_version,
							$target
						),
				);

			case WTUT_Release_Provider::TARGET_PRERELEASE:
				return array(
					'tone'  => 'warning',
					/* translators: %s: WordPress version. */
					'title' => sprintf( __( 'WordPress %s is on its way', 'tested-up-to' ), $target ),
					'text'  => __( 'A test version is out, but the final release is not. Plugin authors are still updating their plugins, so use this list as an early warning and check it again later.', 'tested-up-to' ),
				);

			case WTUT_Release_Provider::TARGET_ESTIMATED:
				return array(
					'tone'  => 'info',
					/* translators: %s: WordPress version. */
					'title' => sprintf( __( 'WordPress %s is expected next', 'tested-up-to' ), $target ),
					'text'  => __( 'No test version is out yet, so this is our best guess at the next release. Check again when a beta appears.', 'tested-up-to' ),
				);

			default:
				return array(
					'tone'  => 'info',
					/* translators: %s: WordPress version. */
					'title' => sprintf( __( 'Checking against WordPress %s', 'tested-up-to' ), $target ),
					'text'  => __( 'You chose this version yourself.', 'tested-up-to' ),
				);
		}
	}

	/**
	 * Sort the waiting plugin updates into "ready" and "take a closer look".
	 *
	 * Ready means the plugin author's new version has declared support for the
	 * release and the update passes every safety rule. Anything else that has an
	 * update waiting is listed with the plain-words reason it needs a closer look.
	 *
	 * @param array $rows Formatted report rows.
	 * @return array Keys summary (string), ready and check (lists of items).
	 */
	public static function plugin_news( array $rows ): array {
		$ready = array();
		$check = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || empty( $row['update'] ) ) {
				continue;
			}

			$item = array(
				'plugin'      => (string) ( $row['plugin'] ?? '' ),
				'version'     => (string) ( $row['version'] ?? '' ),
				'update'      => (string) $row['update'],
				'text'        => (string) ( $row['update_reason_text'] ?? '' ),
				'plugins_url' => (string) ( $row['plugins_url'] ?? '' ),
			);

			$action = (string) ( $row['update_action'] ?? '' );

			if ( 'update' === $action ) {
				$ready[] = $item;
			} elseif ( 'plugins-page' === $action ) {
				$check[] = $item;
			}
		}

		return array(
			'summary' => self::summary( count( $ready ), count( $check ) ),
			'ready'   => $ready,
			'check'   => $check,
		);
	}

	/**
	 * Write the one-line summary of the plugin updates.
	 *
	 * @param int $ready Number of updates that are ready.
	 * @param int $check Number of updates that need a closer look.
	 * @return string The sentence.
	 */
	private static function summary( int $ready, int $check ): string {
		if ( 0 === $ready && 0 === $check ) {
			return __( 'No plugin updates are waiting.', 'tested-up-to' );
		}

		$parts = array();

		if ( $ready > 0 ) {
			$parts[] = sprintf(
				/* translators: %d: number of plugin updates. */
				_n( '%d plugin update is ready', '%d plugin updates are ready', $ready, 'tested-up-to' ),
				$ready
			);
		}

		if ( $check > 0 ) {
			$parts[] = sprintf(
				/* translators: %d: number of plugin updates. */
				_n( '%d needs a closer look', '%d need a closer look', $check, 'tested-up-to' ),
				$check
			);
		}

		return implode( ', ', $parts ) . '.';
	}
}
