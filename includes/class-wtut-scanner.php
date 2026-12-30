<?php
/**
 * Scanner class.
 *
 * @package TestedUpTo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coordinates plugin discovery and compatibility checks.
 *
 * This is the single entry point for running a scan. The WP-CLI command and
 * the admin screen both call it, so they always produce the same rows. The
 * newest result is stored, so the admin screen can show it without scanning
 * again on every page load.
 */
class WTUT_Scanner {

	/**
	 * Option used as the atomic scan lock.
	 *
	 * @var string
	 */
	private const LOCK_OPTION = 'wtut_scan_lock';

	/**
	 * Option holding the newest scan result.
	 *
	 * @var string
	 */
	private const RESULT_OPTION = 'wtut_last_scan';

	/**
	 * Age after which a lock is treated as abandoned, in seconds (ten minutes).
	 *
	 * A scan that dies half way (a fatal error or a killed process) never
	 * reaches release_lock(), so without an expiry every later scan would fail.
	 *
	 * @var int
	 */
	private const LOCK_TTL = 600;

	/**
	 * Token identifying the lock acquired by this scanner instance.
	 *
	 * @var string|null
	 */
	private $lock_token;

	/**
	 * Run a compatibility scan for the supplied WordPress target.
	 *
	 * The result is stored as the newest scan (see get_last_result()).
	 *
	 * @param string $target          Target WordPress version.
	 * @param bool   $include_mu      Whether to include must-use plugins.
	 * @param bool   $refresh_updates Whether to refresh plugin update information first.
	 * @param string $target_source   Where the target came from (one of the
	 *                                WTUT_Release_Provider::TARGET_* values), or
	 *                                an empty string when not known.
	 * @return array Scan result with the keys scan_id, scanned_at (UTC), target,
	 *               target_source, include_mu, wp_version, plugins (rows) and total.
	 *
	 * @throws \InvalidArgumentException When the target version is invalid.
	 * @throws \RuntimeException          When another scan is already running.
	 */
	public function scan( string $target, bool $include_mu = false, bool $refresh_updates = false, string $target_source = '' ): array {
		$normalized_target = WTUT_Checker::normalize_version( $target );

		if ( null === $normalized_target ) {
			throw new \InvalidArgumentException( 'The target version must be a valid major.minor version.' );
		}

		if ( ! $this->acquire_lock() ) {
			throw new \RuntimeException( 'A Tested Up To scan is already running.' );
		}

		try {
			if ( $refresh_updates ) {
				if ( ! function_exists( 'wp_update_plugins' ) ) {
					require_once ABSPATH . 'wp-admin/includes/update.php';
				}

				wp_update_plugins();
			}

			$releases  = WTUT_Release_Provider::get_release_history();
			$checker   = new WTUT_Checker( $normalized_target, $releases );
			$plugins   = WTUT_Plugin_Discovery::discover( $include_mu );
			$transient = get_site_transient( 'update_plugins' );
			$rows      = array();

			foreach ( $plugins as $plugin ) {
				// MU plugins do not have regular plugin update-transient entries.
				$plugin_transient = WTUT_Plugin_Discovery::SCOPE_MU === $plugin['scope']
					? null
					: $transient;

				$row = $checker->build_row(
					$plugin['file'],
					$plugin['data'],
					$plugin['base_dir'],
					$plugin_transient
				);

				$row['file']  = $plugin['file'];
				$row['scope'] = $plugin['scope'];
				$rows[]       = $row;
			}

			$result = array(
				'scan_id'       => wp_generate_uuid4(),
				'scanned_at'    => current_time( 'mysql', true ),
				'target'        => $normalized_target,
				'target_source' => $target_source,
				'include_mu'    => $include_mu,
				'wp_version'    => get_bloginfo( 'version' ),
				'plugins'       => $rows,
				'total'         => count( $rows ),
			);

			update_option( self::RESULT_OPTION, $result, false );

			WTUT_Extensions::scan_completed( $result );

			return $result;
		} finally {
			$this->release_lock();
		}
	}

	/**
	 * Get the newest stored scan result.
	 *
	 * @return array|null The result of the last scan() call, or null when no
	 *                    scan has run yet or the stored value is damaged.
	 */
	public static function get_last_result(): ?array {
		$result = get_option( self::RESULT_OPTION, null );

		if (
			! is_array( $result ) ||
			! isset( $result['scan_id'], $result['scanned_at'], $result['target'] ) ||
			! isset( $result['plugins'] ) ||
			! is_array( $result['plugins'] )
		) {
			return null;
		}

		return $result;
	}

	/**
	 * Count the plugins of a result by status.
	 *
	 * @param array $result A scan result.
	 * @return int[] Count for each status, including statuses with no plugins.
	 */
	public static function count_by_status( array $result ): array {
		$counts = array(
			WTUT_Checker::STATUS_OK       => 0,
			WTUT_Checker::STATUS_UNTESTED => 0,
			WTUT_Checker::STATUS_AT_RISK  => 0,
			WTUT_Checker::STATUS_UNKNOWN  => 0,
		);

		$plugins = isset( $result['plugins'] ) && is_array( $result['plugins'] ) ? $result['plugins'] : array();

		foreach ( $plugins as $row ) {
			if ( isset( $row['status'], $counts[ $row['status'] ] ) ) {
				++$counts[ $row['status'] ];
			}
		}

		return $counts;
	}

	/**
	 * Whether a scan is running right now.
	 *
	 * @return bool True when a lock exists that has not expired.
	 */
	public static function is_running(): bool {
		$lock = get_option( self::LOCK_OPTION );

		return is_array( $lock ) && ! self::lock_expired( $lock );
	}

	/**
	 * Acquire the scan lock.
	 *
	 * The lock is taken with WordPress's atomic add_option(). A lock that has
	 * outlived LOCK_TTL is deleted first, and the lock is then taken with
	 * add_option() again. Only one process can win that second call, so two
	 * scans can never run at once, even when both find the same stale lock.
	 *
	 * @return bool True when this instance acquired the lock.
	 */
	private function acquire_lock(): bool {
		$token = wp_generate_uuid4();
		$lock  = array(
			'token' => $token,
			'time'  => time(),
		);

		if ( add_option( self::LOCK_OPTION, $lock, '', 'no' ) ) {
			$this->lock_token = $token;

			return true;
		}

		$existing = get_option( self::LOCK_OPTION );

		// A lock written by an older version of the plugin is a plain string with no time. Treat it as abandoned.
		if ( ! is_array( $existing ) || self::lock_expired( $existing ) ) {
			delete_option( self::LOCK_OPTION );

			if ( add_option( self::LOCK_OPTION, $lock, '', 'no' ) ) {
				$this->lock_token = $token;

				return true;
			}
		}

		return false;
	}

	/**
	 * Release the scan lock only when it is still owned by this instance.
	 */
	private function release_lock(): void {
		if ( null === $this->lock_token ) {
			return;
		}

		$current = get_option( self::LOCK_OPTION );
		$token   = is_array( $current ) && isset( $current['token'] ) ? (string) $current['token'] : '';

		if ( hash_equals( $this->lock_token, $token ) ) {
			delete_option( self::LOCK_OPTION );
		}

		$this->lock_token = null;
	}

	/**
	 * Whether a stored lock is older than LOCK_TTL.
	 *
	 * @param array $lock Stored lock with the keys token and time.
	 * @return bool True when the lock is expired or has no usable time.
	 */
	private static function lock_expired( array $lock ): bool {
		return ! isset( $lock['time'] ) || ( time() - (int) $lock['time'] ) > self::LOCK_TTL;
	}
}
