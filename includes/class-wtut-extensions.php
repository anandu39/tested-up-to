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
	 * Describe the add-on state for the admin screen.
	 *
	 * The screen shows a short, non-blocking "Want more?" note when no add-on is
	 * active, and nothing at all when one is.
	 *
	 * @return array {
	 *     @type bool   $active      Whether an add-on is active and licensed.
	 *     @type string $upgrade_url Where to learn about the add-on. Empty hides the note.
	 *     @type array  $features    Short plain-words list of what the add-on adds.
	 * }
	 */
	public static function pro_info(): array {
		$info = array(
			'active'      => self::is_pro(),
			'upgrade_url' => '',
			'features'    => array(),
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
		$info['features']    = isset( $filtered['features'] ) && is_array( $filtered['features'] )
			? array_values( array_filter( array_map( 'sanitize_text_field', array_filter( $filtered['features'], 'is_string' ) ) ) )
			: array();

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