<?php
/**
 * Extension points for add-on plugins.
 *
 * Tested Up To is complete and fully usable on its own. Paid features live in
 * a separate add-on plugin ("Tested Up To Pro") that plugs in through the hooks
 * described here. Nothing in this free plugin is locked, hidden or switched off
 * until a licence is entered.
 *
 * Hooks for add-ons:
 *
 * - `wtut_is_pro` (filter, bool): an add-on returns true once its licence is
 *   valid. Defaults to false.
 * - `wtut_pro_info` (filter, array): lets the add-on describe itself to the
 *   admin screen (see WTUT_Extensions::pro_info()).
 * - `wtut_scan_completed` (action): fires after every finished scan, from the
 *   screen, WP-CLI or an add-on, with the scan result array.
 * - `wtut_report` (filter, array): lets an add-on add data to the report that
 *   the admin screen receives.
 *
 * @package TestedUpTo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Small helper that keeps the add-on hooks in one place.
 */
class WTUT_Extensions {

	/**
	 * Tell whether a valid add-on licence is active.
	 *
	 * @return bool True when an add-on has switched on its features.
	 */
	public static function is_pro(): bool {
		/**
		 * Filters whether the paid add-on is active and licensed.
		 *
		 * @param bool $is_pro Whether the paid features are available.
		 */
		return (bool) apply_filters( 'wtut_is_pro', false );
	}

	/**
	 * The features the paid add-on is planned to offer, for the Pro tab.
	 *
	 * Each one is shown as "Planned" until an add-on reports it as available
	 * through the `wtut_pro_info` filter. Nothing here is locked or switched off
	 * in the free plugin: it is only a list of what is coming.
	 *
	 * @return array[] Items with id, title, text and status (planned or available).
	 */
	public static function get_features(): array {
		return array(
			array(
				'id'     => 'scheduled-scans',
				'title'  => __( 'Scheduled scans and email digest', 'tested-up-to' ),
				'text'   => __( 'Scan on a schedule and get one short email listing the plugins that need attention.', 'tested-up-to' ),
				'status' => 'planned',
			),
			array(
				'id'     => 'update-watch',
				'title'  => __( 'Update watch alerts', 'tested-up-to' ),
				'text'   => __( 'Be told when a plugin has a new update, a test version, or a changed "Tested up to".', 'tested-up-to' ),
				'status' => 'planned',
			),
			array(
				'id'     => 'chat-alerts',
				'title'  => __( 'Slack, Teams and webhook alerts', 'tested-up-to' ),
				'text'   => __( 'Send the same alerts to the chat tool your team already uses.', 'tested-up-to' ),
				'status' => 'planned',
			),
			array(
				'id'     => 'history',
				'title'  => __( 'Scan history and trends', 'tested-up-to' ),
				'text'   => __( 'Keep past scans and see whether your site is getting safer or riskier over time.', 'tested-up-to' ),
				'status' => 'planned',
			),
			array(
				'id'     => 'client-reports',
				'title'  => __( 'Branded client reports', 'tested-up-to' ),
				'text'   => __( 'Download a clean PDF or CSV report with your own name and logo to send to clients.', 'tested-up-to' ),
				'status' => 'planned',
			),
			array(
				'id'     => 'multisite-dashboard',
				'title'  => __( 'Dashboard for many sites', 'tested-up-to' ),
				'text'   => __( 'See every site you manage in one place.', 'tested-up-to' ),
				'status' => 'planned',
			),
		);
	}

	/**
	 * Clean a feature list that came from an add-on.
	 *
	 * @param mixed $features What the add-on returned.
	 * @return array[] Items with id, title, text and status, with anything unusable dropped.
	 */
	private static function clean_features( $features ): array {
		if ( ! is_array( $features ) ) {
			return array();
		}

		$clean = array();

		foreach ( $features as $feature ) {
			if ( ! is_array( $feature ) || empty( $feature['id'] ) || empty( $feature['title'] ) ) {
				continue;
			}

			$clean[] = array(
				'id'     => sanitize_key( (string) $feature['id'] ),
				'title'  => sanitize_text_field( (string) $feature['title'] ),
				'text'   => isset( $feature['text'] ) ? sanitize_text_field( (string) $feature['text'] ) : '',
				'status' => isset( $feature['status'] ) && 'available' === $feature['status'] ? 'available' : 'planned',
			);
		}

		return $clean;
	}

	/**
	 * Describe the add-on state for the admin screen.
	 *
	 * The screen shows a short, non-blocking "Want more?" note when no add-on is
	 * active, and nothing at all when one is.
	 *
	 * @return array {
	 *     @type bool   $active      Whether an add-on is active and licensed.
	 *     @type string $upgrade_url Where to learn about the add-on. Empty hides the note.
	 *     @type array  $features    What the add-on offers: items with id, title, text and status.
	 * }
	 */
	public static function pro_info(): array {
		$info = array(
			'active'      => self::is_pro(),
			'upgrade_url' => '',
			'features'    => self::get_features(),
		);

		/**
		 * Filters the add-on description shown on the admin screen.
		 *
		 * @param array $info Keys active, upgrade_url and features.
		 */
		$filtered = apply_filters( 'wtut_pro_info', $info );

		if ( ! is_array( $filtered ) ) {
			return $info;
		}

		$info['active']      = self::is_pro();
		$info['upgrade_url'] = isset( $filtered['upgrade_url'] ) && is_string( $filtered['upgrade_url'] )
			? esc_url_raw( $filtered['upgrade_url'] )
			: '';
		$features            = self::clean_features( $filtered['features'] ?? null );
		$info['features']    = array() === $features ? $info['features'] : $features;

		return $info;
	}

	/**
	 * Tell add-ons that a scan has finished.
	 *
	 * @param array $result The finished scan result from WTUT_Scanner::scan().
	 * @return void
	 */
	public static function scan_completed( array $result ): void {
		/**
		 * Fires after a scan has finished and been stored.
		 *
		 * @param array $result Scan result with the keys scan_id, scanned_at,
		 *                      target, plugins and total.
		 */
		do_action( 'wtut_scan_completed', $result );
	}

	/**
	 * Let add-ons add to the report sent to the admin screen.
	 *
	 * Add-ons may only add new keys. The keys the screen already relies on are
	 * put back afterwards, so an add-on cannot break the free screen.
	 *
	 * @param array $report The report built by the REST controller.
	 * @return array The report, possibly with extra keys.
	 */
	public static function filter_report( array $report ): array {
		$report['pro'] = self::pro_info();

		/**
		 * Filters the report sent to the admin screen.
		 *
		 * @param array $report The report.
		 */
		$filtered = apply_filters( 'wtut_report', $report );

		if ( ! is_array( $filtered ) ) {
			return $report;
		}

		return array_merge( $filtered, array_diff_key( $report, array( 'pro' => true ) ), array( 'pro' => $report['pro'] ) );
	}
}
