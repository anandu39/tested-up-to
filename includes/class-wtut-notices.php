<?php
/**
 * The "please leave a review" banner: when to show it and how it is dismissed.
 *
 * One small option remembers the state for the whole site, so the banner does
 * not nag every administrator separately. It is shown only after the plugin has
 * been installed for a week and a scan has been run. Four choices: Yes (opens the
 * review page, and the banner never returns), Skip (asks again in 7 days),
 * No (asks again in 90 days) and Never (never asks again).
 *
 * For testing, two filters help: `wtut_review_notice_days` changes the wait
 * before the banner first appears (0 shows it straight away) and
 * `wtut_show_review_notice` can force it on or off.
 *
 * @package TestedUpTo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores and reads the review banner state.
 */
class WTUT_Notices {

	/**
	 * Option that holds the banner state.
	 *
	 * @var string
	 */
	const OPTION = 'wtut_review_notice';

	/**
	 * Days the plugin must be installed before the banner can appear.
	 *
	 * @var int
	 */
	const DAYS_BEFORE_SHOWING = 7;

	/**
	 * Days the banner stays hidden after each choice.
	 *
	 * @var int
	 */
	const DAYS_SKIP = 7;
	const DAYS_NO   = 90;

	/**
	 * The four choices a person can make.
	 *
	 * Yes means they will leave a review, so the banner never returns. Skip asks
	 * again soon, No asks again much later, and Never stops it for good.
	 *
	 * @var string
	 */
	const ACTION_YES   = 'yes';
	const ACTION_NO    = 'no';
	const ACTION_SKIP  = 'skip';
	const ACTION_NEVER = 'never';

	/**
	 * Where the review is written.
	 *
	 * @var string
	 */
	const REVIEW_URL = 'https://wordpress.org/support/plugin/tested-up-to/reviews/#new-post';

	/**
	 * Read the saved state, filling in anything missing.
	 *
	 * The install time is recorded the first time this runs, so no activation
	 * hook is needed.
	 *
	 * @param int|null $now Current Unix time. Only tests pass this.
	 * @return array Keys installed_at (int), hidden_until (int), dismissed (bool).
	 */
	public static function get_state( ?int $now = null ): array {
		$now   = null === $now ? time() : $now;
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();

		$state = array(
			'installed_at' => isset( $saved['installed_at'] ) ? (int) $saved['installed_at'] : 0,
			'hidden_until' => isset( $saved['hidden_until'] ) ? (int) $saved['hidden_until'] : 0,
			'dismissed'    => ! empty( $saved['dismissed'] ),
		);

		if ( $state['installed_at'] <= 0 ) {
			$state['installed_at'] = $now;
			update_option( self::OPTION, $state, false );
		}

		return $state;
	}

	/**
	 * Tell whether the banner should be on screen now.
	 *
	 * @param bool     $has_scan Whether the site has run at least one scan.
	 * @param int|null $now      Current Unix time. Only tests pass this.
	 * @return bool True to show the banner.
	 */
	public static function should_show( bool $has_scan, ?int $now = null ): bool {
		$now   = null === $now ? time() : $now;
		$state = self::get_state( $now );
		$show  = self::decide( $state, $has_scan, $now );

		/**
		 * Filters whether the review banner is shown. Return false to hide it
		 * for everyone, for example while testing.
		 *
		 * @param bool  $show  Whether the banner would be shown.
		 * @param array $state The saved state.
		 */
		return (bool) apply_filters( 'wtut_show_review_notice', $show, $state );
	}

	/**
	 * Work out whether the banner is due, from the saved state alone.
	 *
	 * @param array $state    Saved state from get_state().
	 * @param bool  $has_scan Whether the site has run at least one scan.
	 * @param int   $now      Current Unix time.
	 * @return bool True when the banner is due.
	 */
	private static function decide( array $state, bool $has_scan, int $now ): bool {

		if ( ! $has_scan || $state['dismissed'] ) {
			return false;
		}

		if ( $now < $state['hidden_until'] ) {
			return false;
		}

		/**
		 * Filters how many days the plugin must be installed before the banner shows.
		 *
		 * @param int $days Days to wait. Use 0 to show it straight away.
		 */
		$days = max( 0, (int) apply_filters( 'wtut_review_notice_days', self::DAYS_BEFORE_SHOWING ) );

		return $now >= $state['installed_at'] + $days * DAY_IN_SECONDS;
	}

	/**
	 * Record what the person chose.
	 *
	 * @param string   $action One of the four ACTION_ constants.
	 * @param int|null $now    Current Unix time. Only tests pass this.
	 * @return bool True when the choice was saved, false for an unknown action.
	 */
	public static function dismiss( string $action, ?int $now = null ): bool {
		$now   = null === $now ? time() : $now;
		$state = self::get_state( $now );

		if ( self::ACTION_SKIP === $action ) {
			$state['hidden_until'] = $now + self::DAYS_SKIP * DAY_IN_SECONDS;
		} elseif ( self::ACTION_NO === $action ) {
			$state['hidden_until'] = $now + self::DAYS_NO * DAY_IN_SECONDS;
		} elseif ( self::ACTION_YES === $action || self::ACTION_NEVER === $action ) {
			$state['dismissed'] = true;
		} else {
			return false;
		}

		update_option( self::OPTION, $state, false );

		return true;
	}

	/**
	 * Describe the banner for the admin screen.
	 *
	 * @param bool $has_scan Whether the site has run at least one scan.
	 * @return array Keys show (bool) and url (string).
	 */
	public static function for_screen( bool $has_scan ): array {
		return array(
			'show' => self::should_show( $has_scan ),
			'url'  => self::REVIEW_URL,
		);
	}

	/**
	 * Remove the saved state. Used when the plugin is uninstalled.
	 *
	 * @return void
	 */
	public static function delete(): void {
		delete_option( self::OPTION );
	}
}
