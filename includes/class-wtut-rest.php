<?php
/**
 * REST API class.
 *
 * @package TestedUpTo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once WTUT_PLUGIN_DIR . 'includes/class-wtut-updater.php';

/**
 * Exposes the stored report and a "scan now" action over the REST API.
 *
 * The admin screen's React app talks to these routes. They use WordPress's
 * normal cookie authentication, so every request needs the REST nonce, and
 * every route checks the same capability as the screen itself.
 *
 * Routes (namespace tested-up-to/v1):
 *
 * - GET  /report  The newest stored scan, with counts and labels. Makes no network request.
 * - POST /scan    Runs a scan, then returns the same data as /report.
 * - POST /update  Updates one plugin that the newest scan lists and that is low
 *                 risk, then scans again and returns the new report. It takes
 *                 one plugin per request, so there is no bulk update.
 */
class WTUT_REST {

	public const NAMESPACE_V1 = 'tested-up-to/v1';

	/**
	 * Connect the routes to WordPress.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Get the capability needed to use the routes.
	 *
	 * This is the same capability, and the same filter, as the admin screen.
	 *
	 * @return string Capability name.
	 */
	public static function capability(): string {
		/** This filter is documented in includes/class-wtut-admin.php */
		return (string) apply_filters( 'wtut_capability', 'update_plugins' );
	}

	/**
	 * Register the routes.
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::NAMESPACE_V1,
			'/report',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_report' ),
				'permission_callback' => array( __CLASS__, 'check_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/scan',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'run_scan' ),
				'permission_callback' => array( __CLASS__, 'check_permission' ),
				'args'                => array(
					'target'     => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'include_mu' => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'refresh'    => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/update',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'run_update' ),
				'permission_callback' => array( __CLASS__, 'check_permission' ),
				'args'                => array(
					'plugin'       => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'acknowledged' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/notice',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'dismiss_notice' ),
				'permission_callback' => array( __CLASS__, 'check_permission' ),
				'args'                => array(
					'action' => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array(
							WTUT_Notices::ACTION_YES,
							WTUT_Notices::ACTION_NO,
							WTUT_Notices::ACTION_SKIP,
							WTUT_Notices::ACTION_NEVER,
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/whats-new',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'dismiss_whats_new' ),
				'permission_callback' => array( __CLASS__, 'check_permission' ),
			)
		);
	}

	/**
	 * Check that the current user may use the routes.
	 *
	 * @return bool|\WP_Error True when allowed, otherwise an error with the right status code.
	 */
	public static function check_permission() {
		if ( current_user_can( self::capability() ) ) {
			return true;
		}

		return new \WP_Error(
			'wtut_forbidden',
			__( 'You do not have permission to use Tested Up To.', 'tested-up-to' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Handle POST /notice: remember what the person chose on the review banner.
	 *
	 * @param \WP_REST_Request $request The request, with an action of yes, no, skip or never.
	 * @return \WP_REST_Response|\WP_Error The banner state, which is now hidden.
	 */
	public static function dismiss_notice( $request ) {
		if ( ! WTUT_Notices::dismiss( (string) $request->get_param( 'action' ) ) ) {
			return new \WP_Error(
				'wtut_notice_action',
				__( 'That choice is not recognised.', 'tested-up-to' ),
				array( 'status' => 400 )
			);
		}

		return rest_ensure_response(
			array(
				'review' => array(
					'show' => false,
					'url'  => WTUT_Notices::REVIEW_URL,
				),
			)
		);
	}

	/**
	 * Handle POST /whats-new: remember that this version's notes were seen.
	 *
	 * @return \WP_REST_Response The panel state, which is now hidden.
	 */
	public static function dismiss_whats_new() {
		WTUT_Whats_New::dismiss( WTUT_VERSION );

		return rest_ensure_response( array( 'whats_new' => WTUT_Whats_New::for_screen( WTUT_VERSION ) ) );
	}

	/**
	 * Handle GET /report.
	 *
	 * @return \WP_REST_Response The report.
	 */
	public static function get_report() {
		return rest_ensure_response( self::build_report( WTUT_Scanner::get_last_result() ) );
	}

	/**
	 * Handle POST /scan.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return \WP_REST_Response|\WP_Error The new report, or an error.
	 */
	public static function run_scan( $request ) {
		$override = trim( (string) $request->get_param( 'target' ) );

		if ( '' !== $override && null === WTUT_Checker::normalize_version( $override ) ) {
			return new \WP_Error(
				'wtut_invalid_target',
				__( 'That is not a valid WordPress version. Use a version such as 7.2 or 7.2-RC1.', 'tested-up-to' ),
				array( 'status' => 400 )
			);
		}

		$target_info = WTUT_Release_Provider::resolve_target( get_bloginfo( 'version' ), $override );

		if ( null === $target_info ) {
			return new \WP_Error(
				'wtut_no_target',
				__( 'Could not work out which WordPress version to check against. Please enter one.', 'tested-up-to' ),
				array( 'status' => 400 )
			);
		}

		try {
			$result = ( new WTUT_Scanner() )->scan(
				$target_info['version'],
				(bool) $request->get_param( 'include_mu' ),
				(bool) $request->get_param( 'refresh' ),
				$target_info['source']
			);
		} catch ( \RuntimeException $e ) {
			return new \WP_Error(
				'wtut_busy',
				__( 'A scan is already running. Please try again in a minute.', 'tested-up-to' ),
				array( 'status' => 409 )
			);
		} catch ( \InvalidArgumentException $e ) {
			return new \WP_Error(
				'wtut_invalid_target',
				__( 'That is not a valid WordPress version. Use a version such as 7.2 or 7.2-RC1.', 'tested-up-to' ),
				array( 'status' => 400 )
			);
		}

		return rest_ensure_response( self::build_report( $result ) );
	}

	/**
	 * Handle POST /update.
	 *
	 * The target version always comes from the stored scan, never from the
	 * request, and the plugin must be one that scan lists. WTUT_Updater then
	 * works out the risk again from WordPress's current update data, so a
	 * changed request cannot update a plugin that was not allowed.
	 *
	 * When the update works, a new scan is run with the same settings, so the
	 * screen shows the new version and status. If only that scan fails, the
	 * update is still reported as done, with a warning.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return \WP_REST_Response|\WP_Error The update outcome and the new report, or an error.
	 */
	public static function run_update( $request ) {
		if ( true !== (bool) $request->get_param( 'acknowledged' ) ) {
			return new \WP_Error(
				'wtut_not_confirmed',
				__( 'Please confirm that you have a backup before updating.', 'tested-up-to' ),
				array( 'status' => 400 )
			);
		}

		$plugin_file = trim( (string) $request->get_param( 'plugin' ) );
		$last        = WTUT_Scanner::get_last_result();

		if ( null === $last ) {
			return new \WP_Error(
				'wtut_no_scan',
				__( 'Run a scan first.', 'tested-up-to' ),
				array( 'status' => 409 )
			);
		}

		$listed = false;

		foreach ( $last['plugins'] as $row ) {
			if ( is_array( $row ) && isset( $row['file'] ) && $row['file'] === $plugin_file ) {
				$listed = true;
				break;
			}
		}

		if ( '' === $plugin_file || ! $listed ) {
			return new \WP_Error(
				'wtut_update_not_in_scan',
				__( 'That plugin is not in the latest scan. Please scan again.', 'tested-up-to' ),
				array( 'status' => 409 )
			);
		}

		$outcome = WTUT_Updater::update( $plugin_file, (string) $last['target'] );

		if ( is_wp_error( $outcome ) ) {
			return $outcome;
		}

		$rescan_failed = false;

		try {
			// WordPress clears its update data after an update, so ask for it again.
			$result = ( new WTUT_Scanner() )->scan(
				(string) $last['target'],
				! empty( $last['include_mu'] ),
				true,
				isset( $last['target_source'] ) ? (string) $last['target_source'] : ''
			);
		} catch ( \Exception $e ) {
			$result        = WTUT_Scanner::get_last_result();
			$rescan_failed = true;
		}

		if ( $rescan_failed ) {
			$outcome['warning'] = trim(
				$outcome['warning'] . ' ' . __( 'The update finished, but the list could not be refreshed. Please press "Scan now".', 'tested-up-to' )
			);
		}

		return rest_ensure_response(
			array(
				'update' => $outcome,
				'report' => self::build_report( $result ),
			)
		);
	}

	/**
	 * Tell whether this site lets plugins be updated from the screen.
	 *
	 * @return bool True when the person may update plugins and file changes are allowed.
	 */
	public static function can_update_files(): bool {
		if ( ! current_user_can( 'update_plugins' ) ) {
			return false;
		}

		return ! function_exists( 'wp_is_file_mod_allowed' ) || wp_is_file_mod_allowed( 'update_plugins' );
	}

	/**
	 * Turn a stored scan result into the data the screen needs.
	 *
	 * Only known fields are returned, and the labels and explanations are
	 * already translated, so the screen shows exactly the words the rest of
	 * the plugin uses. It also carries the choices for the "WordPress version
	 * to check against" list (target_options).
	 *
	 * @param array|null $result A scan result, or null when no scan has run.
	 * @return array The report.
	 */
	public static function build_report( ?array $result ): array {
		$report = array(
			'has_scan'       => null !== $result,
			'running'        => WTUT_Scanner::is_running(),
			'update_running' => WTUT_Updater::is_running(),
			'can_update'     => self::can_update_files(),
			'wp_version'     => (string) get_bloginfo( 'version' ),
			'scan'           => null,
			'counts'         => WTUT_Scanner::count_by_status( array( 'plugins' => array() ) ),
			'plugins'        => array(),
			'target_options' => self::build_target_options( $result ),
			'review'         => WTUT_Notices::for_screen( null !== $result ),
			'whats_new'      => WTUT_Whats_New::for_screen( WTUT_VERSION ),
			'news'           => array( 'has_news' => false ),
		);

		if ( null === $result ) {
			return WTUT_Extensions::filter_report( $report );
		}

		$target    = (string) $result['target'];
		$source    = isset( $result['target_source'] ) ? (string) $result['target_source'] : '';
		$timestamp = strtotime( $result['scanned_at'] . ' UTC' );

		$report['scan']   = array(
			'scan_id'     => (string) $result['scan_id'],
			'scanned_at'  => false === $timestamp ? '' : gmdate( 'c', $timestamp ),
			'target'      => $target,
			'source'      => $source,
			'source_text' => WTUT_Admin::target_source_text( $source ),
			'include_mu'  => ! empty( $result['include_mu'] ),
			'total'       => count( $result['plugins'] ),
		);
		$report['counts'] = WTUT_Scanner::count_by_status( $result );

		$transient = get_site_transient( 'update_plugins' );

		foreach ( $result['plugins'] as $row ) {
			if ( is_array( $row ) ) {
				$report['plugins'][] = self::format_row( $row, $target, $transient );
			}
		}

		$report['news'] = WTUT_News::build( $report );

		return WTUT_Extensions::filter_report( $report );
	}

	/**
	 * Build the choices for the "WordPress version to check against" list.
	 *
	 * The first choice is always automatic, which is an empty value. The rest
	 * are versions worth checking: a release that is already out and offered
	 * as an update, the beta or release candidate used by the last scan, the
	 * estimated next release, and the installed version itself. A version is
	 * listed once, with the most specific note. Nothing here makes a network
	 * request, so the report route keeps its promise of staying local.
	 *
	 * @param array|null $result The newest scan result, or null when no scan has run.
	 * @return array[] Choices, each with a value (empty for automatic) and a label.
	 */
	public static function build_target_options( ?array $result ): array {
		$installed = (string) get_bloginfo( 'version' );
		$options   = array(
			array(
				'value' => '',
				'label' => __( 'Automatic (recommended)', 'tested-up-to' ),
			),
		);
		$seen      = array();

		$add = static function ( ?string $version, string $note ) use ( &$options, &$seen ): void {
			if ( null === $version || '' === $version || isset( $seen[ $version ] ) ) {
				return;
			}

			$seen[ $version ] = true;
			$options[]        = array(
				'value' => $version,
				'label' => sprintf(
					/* translators: 1: WordPress version, 2: short note such as "released". */
					__( '%1$s (%2$s)', 'tested-up-to' ),
					$version,
					$note
				),
			);
		};

		$add(
			WTUT_Release_Provider::get_released( $installed ),
			__( 'released, available as an update', 'tested-up-to' )
		);

		if (
			is_array( $result ) &&
			isset( $result['target'], $result['target_source'] ) &&
			WTUT_Release_Provider::TARGET_PRERELEASE === $result['target_source']
		) {
			$add( (string) $result['target'], __( 'beta or release candidate', 'tested-up-to' ) );
		}

		$add(
			WTUT_Release_Provider::estimate_next_release( $installed ),
			__( 'estimated next release', 'tested-up-to' )
		);
		$add(
			WTUT_Checker::normalize_version( $installed ),
			__( 'your current version', 'tested-up-to' )
		);

		return $options;
	}

	/**
	 * Format one result row for the screen.
	 *
	 * Besides the scan result, each row says what the screen may offer for its
	 * update: update_action is none (no update), update (low risk, can be run
	 * from the screen) or plugins-page (needs a look on the Plugins page), with
	 * the reason in words and a link to the plugin on the Plugins page.
	 *
	 * @param array                   $row       Result row from the scanner.
	 * @param string                  $target    Target version of the scan.
	 * @param object|array|false|null $transient The update_plugins site transient.
	 * @return array Row with a fixed set of fields.
	 */
	public static function format_row( array $row, string $target, $transient = false ): array {
		$status = isset( $row['status'] ) ? (string) $row['status'] : WTUT_Checker::STATUS_UNKNOWN;
		$scope  = isset( $row['scope'] ) ? (string) $row['scope'] : WTUT_Plugin_Discovery::SCOPE_SITE;
		$update = isset( $row['update'] ) && 'none' !== $row['update'] ? (string) $row['update'] : '';
		$assess = WTUT_Updater::assess( $row, $target, $transient, (string) get_bloginfo( 'version' ), PHP_VERSION );

		return array(
			'file'               => (string) ( $row['file'] ?? '' ),
			'plugin'             => (string) ( $row['plugin'] ?? '' ),
			'slug'               => (string) ( $row['slug'] ?? '' ),
			'version'            => (string) ( $row['version'] ?? '' ),
			'tested_up_to'       => (string) ( $row['tested_up_to'] ?? '' ),
			'update'             => $update,
			'update_action'      => $assess['action'],
			'update_reason'      => $assess['reason'],
			'update_reason_text' => WTUT_Updater::reason_text( $assess['reason'], $target, $assess['update_tested'] ),
			'update_tested'      => $assess['update_tested'],
			'plugins_url'        => WTUT_Updater::plugins_page_url( array_merge( $row, array( 'update' => WTUT_Updater::ACTION_NONE === $assess['action'] ? '' : 'available' ) ) ),
			'status'             => $status,
			'status_label'       => WTUT_Admin::status_label( $status ),
			'reason'             => (string) ( $row['reason'] ?? '' ),
			'details'            => WTUT_Admin::reason_text( $row, $target ),
			'next_step'          => WTUT_Next_Step::build( $status, $assess['action'], (string) ( $row['file'] ?? '' ), $transient ),
			'distance'           => isset( $row['distance'] ) ? (int) $row['distance'] : null,
			'source'             => (string) ( $row['source'] ?? '' ),
			'scope'              => $scope,
			'scope_label'        => WTUT_Admin::scope_label( $scope ),
		);
	}
}
