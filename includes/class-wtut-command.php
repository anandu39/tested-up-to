<?php
/**
 * WP-CLI command class.
 *
 * @package TestedUpTo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the `wp tested-up-to check` command behavior.
 */
class WTUT_Command {

	/**
	 * Supported status identifiers.
	 *
	 * @var string[]
	 */
	private const STATUSES = array(
		WTUT_Checker::STATUS_OK,
		WTUT_Checker::STATUS_UNTESTED,
		WTUT_Checker::STATUS_AT_RISK,
		WTUT_Checker::STATUS_UNKNOWN,
	);

	/**
	 * Fields the report can be sorted by, with the way each one is compared.
	 *
	 * @var string[]
	 */
	private const SORT_FIELDS = array(
		'plugin',
		'slug',
		'version',
		'tested_up_to',
		'status',
		'scope',
	);

	/**
	 * How serious each status is. The worst come first when sorting by status.
	 *
	 * @var int[]
	 */
	private const STATUS_RANK = array(
		WTUT_Checker::STATUS_AT_RISK  => 0,
		WTUT_Checker::STATUS_UNTESTED => 1,
		WTUT_Checker::STATUS_UNKNOWN  => 2,
		WTUT_Checker::STATUS_OK       => 3,
	);

	/**
	 * Default fields shown in the report.
	 *
	 * @var string[]
	 */
	private const DEFAULT_FIELDS = array(
		'plugin',
		'version',
		'tested_up_to',
		'status',
		'scope',
	);

	/**
	 * All available report fields.
	 *
	 * @var string[]
	 */
	private const AVAILABLE_FIELDS = array(
		'plugin',
		'slug',
		'version',
		'tested_up_to',
		'status',
		'source',
		'update',
		'scope',
	);

	/**
	 * Check active plugins against an upcoming WordPress release.
	 *
	 * ## OPTIONS
	 *
	 * [--target=<version>]
	 * : Target WordPress version. When omitted, the command uses the newest
	 *   available pre-release offer or an explicitly labelled estimate.
	 *
	 * [--check-updates]
	 * : Refresh plugin update information and include the available update column.
	 *
	 * [--status=<status>]
	 * : Only display plugins with this status: ok, untested, at-risk, or unknown.
	 *
	 * [--orderby=<field>]
	 * : Sort the report by this field: plugin, slug, version, tested_up_to,
	 *   status, or scope. The default is status, so the plugins most at risk
	 *   come first.
	 *
	 * [--order=<order>]
	 * : Sort direction: asc or desc. Default: asc. With --orderby=status, asc
	 *   puts at-risk plugins first.
	 *
	 * [--fields=<fields>]
	 * : Comma-separated report fields. Available: plugin, slug, version,
	 *   tested_up_to, status, source, update, scope.
	 *
	 * [--format=<format>]
	 * : Output format: table, json, csv, or yaml. Default: table.
	 *
	 * [--fail-on=<status>]
	 * : Exit with a non-zero status if any displayed plugin has this status.
	 *
	 * [--include-mu]
	 * : Include must-use plugins in the report.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tested-up-to check
	 *     wp tested-up-to check --target=7.2
	 *     wp tested-up-to check --check-updates
	 *     wp tested-up-to check --orderby=plugin
	 *     wp tested-up-to check --orderby=tested_up_to --order=desc
	 *     wp tested-up-to check --status=at-risk --format=json
	 *     wp tested-up-to check --fail-on=at-risk
	 *
	 * @param string[] $args       Positional arguments.
	 * @param array    $assoc_args Associative command arguments.
	 */
	public function check( $args, $assoc_args ) {
		unset( $args );

		// Check the sort options first, so a typo fails before the slow scan.
		$sort = $this->get_sort_options( $assoc_args );

		$target_info = $this->get_target_version( $assoc_args );

		if ( null === $target_info ) {
			\WP_CLI::error(
				__( 'Could not determine the target WordPress version. Please provide a valid --target=<version>.', 'tested-up-to' )
			);
		}

		$target            = $target_info['version'];
		$installed_version = WTUT_Checker::normalize_version( get_bloginfo( 'version' ) );

		if ( null === $installed_version ) {
			\WP_CLI::error(
				__( 'Could not determine the installed WordPress version.', 'tested-up-to' )
			);
		}

		if ( WTUT_Release_Provider::TARGET_ESTIMATED === $target_info['source'] ) {
			\WP_CLI::log(
				sprintf(
					/* translators: %s: estimated WordPress version. */
					__( 'Target WordPress version: %s (estimated).', 'tested-up-to' ),
					$target
				)
			);
		} elseif ( WTUT_Release_Provider::TARGET_RELEASED === $target_info['source'] ) {
			\WP_CLI::log(
				sprintf(
					/* translators: %s: released WordPress version. */
					__( 'Target WordPress version: %s (already released).', 'tested-up-to' ),
					$target
				)
			);
		}

		try {
			$result = ( new WTUT_Scanner() )->scan(
				$target,
				(bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'include-mu', false ),
				(bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'check-updates', false ),
				$target_info['source']
			);
		} catch ( \RuntimeException $e ) {
			\WP_CLI::error( $e->getMessage() );
		}

		$rows = self::sort_rows(
			$this->filter_rows( $result['plugins'], $assoc_args ),
			$sort['orderby'],
			$sort['order']
		);

		if ( empty( $rows ) ) {
			\WP_CLI::log( __( 'No plugins matched the requested criteria.', 'tested-up-to' ) );
		} else {
			$this->display_rows( $rows, $assoc_args );
		}

		\WP_CLI::log(
			__( 'Note: "Tested up to" is the version declared by the plugin author. It is not proof of compatibility.', 'tested-up-to' )
		);

		$this->maybe_fail( $rows, $assoc_args );
	}

	/**
	 * Read and check --orderby and --order.
	 *
	 * @param array $assoc_args Command arguments.
	 * @return array Keys orderby and order.
	 */
	private function get_sort_options( array $assoc_args ): array {
		$orderby = \WP_CLI\Utils\get_flag_value( $assoc_args, 'orderby', 'status' );
		$order   = \WP_CLI\Utils\get_flag_value( $assoc_args, 'order', 'asc' );

		if ( ! is_string( $orderby ) || ! in_array( $orderby, self::SORT_FIELDS, true ) ) {
			\WP_CLI::error(
				sprintf(
					/* translators: %s: comma-separated list of fields the report can be sorted by. */
					__( 'Invalid --orderby field. Supported values: %s.', 'tested-up-to' ),
					implode( ', ', self::SORT_FIELDS )
				)
			);
		}

		$order = is_string( $order ) ? strtolower( $order ) : '';

		if ( ! in_array( $order, array( 'asc', 'desc' ), true ) ) {
			\WP_CLI::error(
				__( 'Invalid --order value. Use asc or desc.', 'tested-up-to' )
			);
		}

		return array(
			'orderby' => $orderby,
			'order'   => $order,
		);
	}

	/**
	 * Sort report rows so the output is always in a predictable order.
	 *
	 * Rows that tie on the chosen field are ordered by plugin name, so two runs
	 * of the same scan always print the same list. An empty version always sorts
	 * last, whichever direction is chosen, so plugins without a declared value
	 * do not crowd the top.
	 *
	 * @param array  $rows    Report rows.
	 * @param string $orderby One of SORT_FIELDS.
	 * @param string $order   Either asc or desc.
	 * @return array The sorted rows, re-indexed from zero.
	 */
	public static function sort_rows( array $rows, string $orderby = 'status', string $order = 'asc' ): array {
		$direction = 'desc' === $order ? -1 : 1;

		usort(
			$rows,
			static function ( $a, $b ) use ( $orderby, $direction ) {
				$left  = isset( $a[ $orderby ] ) ? (string) $a[ $orderby ] : '';
				$right = isset( $b[ $orderby ] ) ? (string) $b[ $orderby ] : '';

				if ( in_array( $orderby, array( 'version', 'tested_up_to' ), true ) ) {
					if ( '' === $left && '' === $right ) {
						$result = 0;
					} elseif ( '' === $left ) {
						return 1;
					} elseif ( '' === $right ) {
						return -1;
					} else {
						$result = version_compare( $left, $right ) * $direction;
					}
				} elseif ( 'status' === $orderby ) {
					$rank_left  = self::STATUS_RANK[ $left ] ?? 99;
					$rank_right = self::STATUS_RANK[ $right ] ?? 99;
					$result     = ( $rank_left <=> $rank_right ) * $direction;
				} else {
					$result = strnatcasecmp( $left, $right ) * $direction;
				}

				if ( 0 !== $result ) {
					return $result;
				}

				$name_left  = isset( $a['plugin'] ) ? (string) $a['plugin'] : '';
				$name_right = isset( $b['plugin'] ) ? (string) $b['plugin'] : '';

				return strnatcasecmp( $name_left, $name_right );
			}
		);

		return $rows;
	}

	/**
	 * Determine the target version, honoring an explicit --target value.
	 *
	 * @param array $assoc_args Command arguments.
	 * @return array|null Target details containing version, source and prerelease information.
	 */
	private function get_target_version( array $assoc_args ): ?array {
		$override = \WP_CLI\Utils\get_flag_value( $assoc_args, 'target', false );

		if ( false !== $override && null === WTUT_Checker::normalize_version( (string) $override ) ) {
			\WP_CLI::error(
				__( 'Invalid target version. Use a version such as 7.2 or 7.2-RC1.', 'tested-up-to' )
			);
		}

		$installed_version = get_bloginfo( 'version' );

		return WTUT_Release_Provider::resolve_target(
			$installed_version,
			false === $override ? '' : (string) $override
		);
	}

	/**
	 * Filter report rows by the requested status.
	 *
	 * @param array $rows       Report rows.
	 * @param array $assoc_args Command arguments.
	 * @return array Filtered rows.
	 */
	private function filter_rows( array $rows, array $assoc_args ): array {
		$status = \WP_CLI\Utils\get_flag_value( $assoc_args, 'status', false );

		if ( false === $status || '' === $status ) {
			return $rows;
		}

		if ( ! in_array( $status, self::STATUSES, true ) ) {
			\WP_CLI::error(
				sprintf(
					/* translators: %s: comma-separated list of supported status values. */
					__( 'Invalid status. Supported values: %s.', 'tested-up-to' ),
					implode( ', ', self::STATUSES )
				)
			);
		}

		return array_values(
			array_filter(
				$rows,
				static function ( $row ) use ( $status ) {
					return $status === $row['status'];
				}
			)
		);
	}

	/**
	 * Display report rows using WP-CLI's formatter.
	 *
	 * @param array $rows       Report rows.
	 * @param array $assoc_args Command arguments.
	 */
	private function display_rows( array $rows, array $assoc_args ): void {
		$fields = self::DEFAULT_FIELDS;

		if ( \WP_CLI\Utils\get_flag_value( $assoc_args, 'check-updates', false ) ) {
			$fields[] = 'update';
		}

		$requested_fields = \WP_CLI\Utils\get_flag_value( $assoc_args, 'fields', false );

		if ( false !== $requested_fields && '' !== $requested_fields ) {
			$fields = array_map( 'trim', explode( ',', $requested_fields ) );
			$fields = array_values( array_filter( $fields ) );

			$invalid_fields = array_diff( $fields, self::AVAILABLE_FIELDS );

			if ( ! empty( $invalid_fields ) ) {
				\WP_CLI::error(
					sprintf(
						/* translators: %s: comma-separated list of invalid field names. */
						__( 'Unknown report field(s): %s.', 'tested-up-to' ),
						implode( ', ', $invalid_fields )
					)
				);
			}
		}

		$format = \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' );

		if ( ! in_array( $format, array( 'table', 'json', 'csv', 'yaml' ), true ) ) {
			\WP_CLI::error(
				__( 'Invalid format. Use table, json, csv, or yaml.', 'tested-up-to' )
			);
		}

		$formatter = new \WP_CLI\Formatter(
			array_merge(
				$assoc_args,
				array(
					'format' => $format,
					'fields' => implode( ',', $fields ),
				)
			),
			$fields
		);

		$formatter->display_items( $rows );
	}

	/**
	 * Exit with an error when a displayed row matches --fail-on.
	 *
	 * @param array $rows       Filtered report rows.
	 * @param array $assoc_args Command arguments.
	 */
	private function maybe_fail( array $rows, array $assoc_args ): void {
		$fail_on = \WP_CLI\Utils\get_flag_value( $assoc_args, 'fail-on', false );

		if ( false === $fail_on || '' === $fail_on ) {
			return;
		}

		if ( ! in_array( $fail_on, self::STATUSES, true ) ) {
			\WP_CLI::error(
				sprintf(
					/* translators: %s: comma-separated list of supported status values. */
					__( 'Invalid --fail-on status. Supported values: %s.', 'tested-up-to' ),
					implode( ', ', self::STATUSES )
				)
			);
		}

		foreach ( $rows as $row ) {
			if ( $fail_on === $row['status'] ) {
				\WP_CLI::error(
					sprintf(
						/* translators: 1: status name, 2: number of plugins. */
						__( 'CI check failed: found %2$d plugin(s) with status "%1$s".', 'tested-up-to' ),
						$fail_on,
						count(
							array_filter(
								$rows,
								static function ( $item ) use ( $fail_on ) {
									return $fail_on === $item['status'];
								}
							)
						)
					)
				);
				return;
			}
		}
	}
}
