<?php
/**
 * REST API class.
 *
 * @package TestedUpTo
 */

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
	 * Turn a stored scan result into the data the screen needs.
	 *
	 * Only known fields are returned, and the labels and explanations are
	 * already translated, so the screen shows exactly the words the rest of
	 * the plugin uses.
	 *
	 * @param array|null $result A scan result, or null when no scan has run.
	 * @return array The report.
	 */
	public static function build_report( ?array $result ): array {
		$report = array(
			'has_scan'   => null !== $result,
			'running'    => WTUT_Scanner::is_running(),
			'wp_version' => (string) get_bloginfo( 'version' ),
			'scan'       => null,
			'counts'     => WTUT_Scanner::count_by_status( array( 'plugins' => array() ) ),
			'plugins'    => array(),
		);

		if ( null === $result ) {
			return $report;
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

		foreach ( $result['plugins'] as $row ) {
			if ( is_array( $row ) ) {
				$report['plugins'][] = self::format_row( $row, $target );
			}
		}

		return $report;
	}

	/**
	 * Format one result row for the screen.
	 *
	 * @param array  $row    Result row from the scanner.
	 * @param string $target Target version of the scan.
	 * @return array Row with a fixed set of fields.
	 */
	public static function format_row( array $row, string $target ): array {
		$status = isset( $row['status'] ) ? (string) $row['status'] : WTUT_Checker::STATUS_UNKNOWN;
		$scope  = isset( $row['scope'] ) ? (string) $row['scope'] : WTUT_Plugin_Discovery::SCOPE_SITE;
		$update = isset( $row['update'] ) && 'none' !== $row['update'] ? (string) $row['update'] : '';

		return array(
			'file'         => (string) ( $row['file'] ?? '' ),
			'plugin'       => (string) ( $row['plugin'] ?? '' ),
			'slug'         => (string) ( $row['slug'] ?? '' ),
			'version'      => (string) ( $row['version'] ?? '' ),
			'tested_up_to' => (string) ( $row['tested_up_to'] ?? '' ),
			'update'       => $update,
			'status'       => $status,
			'status_label' => WTUT_Admin::status_label( $status ),
			'reason'       => (string) ( $row['reason'] ?? '' ),
			'details'      => WTUT_Admin::reason_text( $row, $target ),
			'distance'     => isset( $row['distance'] ) ? (int) $row['distance'] : null,
			'source'       => (string) ( $row['source'] ?? '' ),
			'scope'        => $scope,
			'scope_label'  => WTUT_Admin::scope_label( $scope ),
		);
	}
}