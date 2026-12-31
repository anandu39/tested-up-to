<?php
/**
 * The Site Health check: "Are my plugins ready for the next WordPress release?"
 *
 * Adds one test to Tools > Site Health, using the result of the latest scan.
 * It never scans by itself and makes no requests, so Site Health stays fast.
 * It only reports what the last scan found, and points people to the scan
 * screen when there is no scan or it has gone out of date.
 *
 * @package TestedUpTo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and runs the Site Health test.
 */
class WTUT_Site_Health {

	/**
	 * Days after which a scan is considered out of date.
	 *
	 * @var int
	 */
	const STALE_AFTER_DAYS = 30;

	/**
	 * Add the test to Site Health. Hooked to `site_status_tests`.
	 *
	 * @param array $tests The Site Health tests.
	 * @return array The tests with this one added.
	 */
	public static function register( $tests ) {
		if ( ! is_array( $tests ) ) {
			return $tests;
		}

		$tests['direct']['wtut_plugins_tested'] = array(
			'label' => __( 'Plugins are ready for the next WordPress release', 'tested-up-to' ),
			'test'  => array( __CLASS__, 'run' ),
		);

		return $tests;
	}

	/**
	 * Run the test.
	 *
	 * @return array Site Health result: label, status, badge, description, actions and test.
	 */
	public static function run(): array {
		// Site Health also runs from WP-Cron, where the plugin has not loaded its classes.
		if ( function_exists( 'wtut_load_core' ) ) {
			wtut_load_core();
		}

		$verdict = self::evaluate( WTUT_Scanner::get_last_result(), time() );

		$colours = array(
			'good'        => 'green',
			'recommended' => 'orange',
		);

		$url = add_query_arg( array( 'page' => 'tested-up-to' ), admin_url( 'tools.php' ) );

		return array(
			'label'       => $verdict['label'],
			'status'      => $verdict['status'],
			'badge'       => array(
				'label' => __( 'Plugins', 'tested-up-to' ),
				'color' => $colours[ $verdict['status'] ] ?? 'blue',
			),
			'description' => '<p>' . esc_html( $verdict['text'] ) . '</p>',
			'actions'     => sprintf(
				'<p><a href="%s">%s</a></p>',
				esc_url( $url ),
				esc_html__( 'Open Tested Up To', 'tested-up-to' )
			),
			'test'        => 'wtut_plugins_tested',
		);
	}

	/**
	 * Decide what to tell the person, from the latest scan alone.
	 *
	 * @param array|null $result The latest scan result, or null when there is none.
	 * @param int        $now    Current Unix time.
	 * @return array Keys status (good or recommended), label and text.
	 */
	public static function evaluate( ?array $result, int $now ): array {
		if ( null === $result ) {
			return array(
				'status' => 'recommended',
				'label'  => __( 'Check your plugins before the next WordPress release', 'tested-up-to' ),
				'text'   => __( 'No scan has been run yet, so it is not known whether your plugins are ready for the next WordPress release.', 'tested-up-to' ),
			);
		}

		$target = (string) ( $result['target'] ?? '' );
		$counts = WTUT_Scanner::count_by_status( $result );
		$needs  = $counts[ WTUT_Checker::STATUS_AT_RISK ] + $counts[ WTUT_Checker::STATUS_UNTESTED ];
		$time   = strtotime( (string) ( $result['scanned_at'] ?? '' ) . ' UTC' );
		$stale  = false === $time || ( $now - $time ) > self::STALE_AFTER_DAYS * DAY_IN_SECONDS;

		if ( $needs > 0 ) {
			return array(
				'status' => 'recommended',
				'label'  => sprintf(
					/* translators: 1: number of plugins, 2: WordPress version. */
					_n(
						'%1$d plugin may not be ready for WordPress %2$s',
						'%1$d plugins may not be ready for WordPress %2$s',
						$needs,
						'tested-up-to'
					),
					$needs,
					$target
				),
				'text'   => sprintf(
					/* translators: 1: number of at-risk plugins, 2: number of untested plugins, 3: WordPress version. */
					__( 'The last scan found %1$d at risk and %2$d untested plugins for WordPress %3$s. Open Tested Up To to see which ones and what to do next.', 'tested-up-to' ),
					$counts[ WTUT_Checker::STATUS_AT_RISK ],
					$counts[ WTUT_Checker::STATUS_UNTESTED ],
					$target
				),
			);
		}

		if ( $stale ) {
			return array(
				'status' => 'recommended',
				'label'  => __( 'Your plugin check is out of date', 'tested-up-to' ),
				'text'   => sprintf(
					/* translators: %d: number of days. */
					__( 'The last scan is more than %d days old. Run a new one to see where your plugins stand.', 'tested-up-to' ),
					self::STALE_AFTER_DAYS
				),
			);
		}

		return array(
			'status' => 'good',
			'label'  => sprintf(
				/* translators: %s: WordPress version. */
				__( 'Your plugins are ready for WordPress %s', 'tested-up-to' ),
				$target
			),
			'text'   => __( 'The last scan found no plugins that are at risk or untested.', 'tested-up-to' ),
		);
	}
}
