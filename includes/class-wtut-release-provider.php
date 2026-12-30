<?php
/**
 * Release provider class.
 *
 * @package TestedUpTo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Works out which WordPress release to check against and which releases exist.
 *
 * This class is the only place that knows about WordPress.org release data.
 * The parsing methods take decoded API responses and return plain values, so
 * they can be tested without a network. Fetching and caching come later.
 */
class WTUT_Release_Provider {

	/**
	 * Pre-release stages ranked by maturity, used to pick the newest offer.
	 *
	 * @var int[]
	 */
	private const STAGE_RANK = array(
		'alpha' => 1,
		'beta'  => 2,
		'rc'    => 3,
	);

	/**
	 * Endpoint that offers beta and release candidate builds (beta channel).
	 *
	 * @var string
	 */
	private const VERSION_CHECK_URL = 'https://api.wordpress.org/core/version-check/1.7/';

	/**
	 * Endpoint that lists every released WordPress version.
	 *
	 * @var string
	 */
	private const STABLE_CHECK_URL = 'https://api.wordpress.org/core/stable-check/1.0/';

	/**
	 * Transient holding the release history.
	 *
	 * @var string
	 */
	private const HISTORY_TRANSIENT = 'wtut_release_history';

	/**
	 * Option holding the last release history that was fetched successfully.
	 *
	 * @var string
	 */
	private const HISTORY_BACKUP_OPTION = 'wtut_release_history_backup';

	/**
	 * Transient holding the latest pre-release lookup.
	 *
	 * @var string
	 */
	private const PRERELEASE_TRANSIENT = 'wtut_prerelease';

	/**
	 * Where a scan's target version came from. These values are stored with
	 * each scan, so they must not change.
	 *
	 * - explicit:   chosen by the person.
	 * - released:   already out, and offered by WordPress as an update.
	 * - prerelease: a beta or release candidate is available.
	 * - estimated:  nothing is available yet, so the next release is guessed.
	 */
	public const TARGET_EXPLICIT   = 'explicit';
	public const TARGET_RELEASED   = 'released';
	public const TARGET_PRERELEASE = 'prerelease';
	public const TARGET_ESTIMATED  = 'estimated';

	/**
	 * Find the newest pre-release offered by the version-check API.
	 *
	 * Reads the "offers" list of a decoded response from the version-check
	 * endpoint (beta channel) and returns the newest alpha, beta or release
	 * candidate that is newer than the installed version. Stable offers are
	 * ignored. The result has the keys version (major.minor), stage (alpha,
	 * beta or rc), number (beta or RC number, 0 when absent) and raw (as offered).
	 *
	 * @param array  $body      Decoded version-check response.
	 * @param string $installed Installed WordPress version.
	 * @return array|null Pre-release details, or null when none is offered.
	 */
	public static function parse_prerelease_offer( array $body, string $installed ): ?array {
		$installed = WTUT_Checker::normalize_version( $installed );

		if ( null === $installed || empty( $body['offers'] ) || ! is_array( $body['offers'] ) ) {
			return null;
		}

		$best     = null;
		$best_key = '';

		foreach ( $body['offers'] as $offer ) {
			if ( ! is_array( $offer ) || empty( $offer['version'] ) || ! is_string( $offer['version'] ) ) {
				continue;
			}

			if ( 1 !== preg_match( '/^\d+\.\d+(?:\.\d+)?-(alpha|beta|rc)(\d*)/i', $offer['version'], $matches ) ) {
				continue;
			}

			$version = WTUT_Checker::normalize_version( $offer['version'] );

			if ( null === $version || version_compare( $version, $installed, '<=' ) ) {
				continue;
			}

			$stage = strtolower( $matches[1] );
			$key   = $version . '.' . self::STAGE_RANK[ $stage ] . '.' . (int) $matches[2];

			if ( null === $best || version_compare( $key, $best_key, '>' ) ) {
				$best_key = $key;
				$best     = array(
					'version' => $version,
					'stage'   => $stage,
					'number'  => (int) $matches[2],
					'raw'     => $offer['version'],
				);
			}
		}

		return $best;
	}

	/**
	 * Turn the stable-check response into an ordered list of releases.
	 *
	 * The stable-check API lists every released version, including point
	 * releases such as 6.9.1, as keys. The security-status values are not used.
	 * Keys are reduced to major.minor, de-duplicated and sorted oldest first.
	 * Keys with a pre-release suffix are skipped.
	 *
	 * @param array $body Decoded stable-check response.
	 * @return string[] Releases as major.minor, oldest first.
	 */
	public static function parse_release_history( array $body ): array {
		$releases = array();

		foreach ( array_keys( $body ) as $version ) {
			$version = (string) $version;

			if ( false !== strpos( $version, '-' ) ) {
				continue;
			}

			$normalized = WTUT_Checker::normalize_version( $version );

			if ( null !== $normalized ) {
				$releases[ $normalized ] = $normalized;
			}
		}

		$releases = array_values( $releases );
		usort( $releases, 'version_compare' );

		return $releases;
	}

	/**
	 * Estimate the next release when WordPress.org offers no pre-release.
	 *
	 * This is an assumption, not data. Since 4.0, WordPress has moved to the
	 * next major version after a .9 release (3.9 to 4.0, 6.9 to 7.0), and the
	 * estimate follows that pattern. Callers must label the result as estimated.
	 *
	 * @param string $installed Installed WordPress version.
	 * @return string|null Estimated next release as major.minor, or null when the installed version is invalid.
	 */
	public static function estimate_next_release( string $installed ): ?string {
		$installed = WTUT_Checker::normalize_version( $installed );

		if ( null === $installed ) {
			return null;
		}

		list( $major, $minor ) = array_map( 'intval', explode( '.', $installed ) );

		if ( 9 === $minor ) {
			return ( $major + 1 ) . '.0';
		}

		return $major . '.' . ( $minor + 1 );
	}

	/**
	 * Get the ordered list of released WordPress versions.
	 *
	 * The list is cached for a week. The last list fetched successfully is also
	 * kept in an option, so release distances keep working while WordPress.org
	 * is unreachable. An empty array means the history is unknown, and callers
	 * must treat distances as unknown instead of guessing.
	 *
	 * @param bool $refresh Skip the cache and fetch fresh data.
	 * @return string[] Releases as major.minor, oldest first.
	 */
	public static function get_release_history( bool $refresh = false ): array {
		$cached = get_transient( self::HISTORY_TRANSIENT );

		if ( ! $refresh && is_array( $cached ) ) {
			return $cached;
		}

		$body    = self::fetch_json( self::STABLE_CHECK_URL );
		$history = null === $body ? array() : self::parse_release_history( $body );

		if ( ! empty( $history ) ) {
			set_transient( self::HISTORY_TRANSIENT, $history, WEEK_IN_SECONDS );
			update_option( self::HISTORY_BACKUP_OPTION, $history, false );

			return $history;
		}

		$backup = get_option( self::HISTORY_BACKUP_OPTION, array() );
		$backup = is_array( $backup ) ? $backup : array();

		// Retry in ten minutes instead of on every request while WordPress.org is unreachable.
		set_transient( self::HISTORY_TRANSIENT, $backup, 10 * MINUTE_IN_SECONDS );

		return $backup;
	}

	/**
	 * Get the newest beta or release candidate offered for the installed version.
	 *
	 * The result is cached for twelve hours, including "nothing offered". A
	 * failed lookup is cached for ten minutes, so an unreachable WordPress.org
	 * does not slow down every request.
	 *
	 * @param string $installed_version Installed WordPress version, for example 7.1.5.
	 * @param bool   $refresh           Skip the cache and fetch fresh data.
	 * @return array|null Pre-release details (see parse_prerelease_offer()), or null when none is offered or the lookup failed.
	 */
	public static function get_prerelease( string $installed_version, bool $refresh = false ): ?array {
		$installed = WTUT_Checker::normalize_version( $installed_version );

		if ( null === $installed ) {
			return null;
		}

		$cached = get_transient( self::PRERELEASE_TRANSIENT );

		if (
			! $refresh &&
			is_array( $cached ) &&
			isset( $cached['installed'] ) &&
			array_key_exists( 'offer', $cached ) &&
			$installed === $cached['installed']
		) {
			return is_array( $cached['offer'] ) ? $cached['offer'] : null;
		}

		$url = add_query_arg(
			array(
				'version' => rawurlencode( $installed_version ),
				'channel' => 'beta',
			),
			self::VERSION_CHECK_URL
		);

		$body  = self::fetch_json( $url );
		$offer = null === $body ? null : self::parse_prerelease_offer( $body, $installed );
		$ttl   = null === $body ? 10 * MINUTE_IN_SECONDS : 12 * HOUR_IN_SECONDS;

		set_transient(
			self::PRERELEASE_TRANSIENT,
			array(
				'installed' => $installed,
				'offer'     => $offer,
			),
			$ttl
		);

		return $offer;
	}

	/**
	 * Fetch a WordPress.org API endpoint and decode its JSON response.
	 *
	 * The User-Agent names the plugin only. WordPress's default User-Agent
	 * includes the site URL, which these requests do not need.
	 *
	 * @param string $url Endpoint URL.
	 * @return array|null Decoded response, or null on any failure.
	 */
	private static function fetch_json( string $url ): ?array {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 5,
				'redirection' => 2,
				'user-agent'  => 'Tested-Up-To/' . ( defined( 'WTUT_VERSION' ) ? WTUT_VERSION : 'dev' ),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		return is_array( $body ) ? $body : null;
	}

	/**
	 * Find a newer WordPress release that is already out.
	 *
	 * Reads the "updates" list of the update_core site transient, which is the
	 * same data behind the "WordPress 7.2 is available" notice. Only stable
	 * upgrade offers count, and only when they are a new major.minor release:
	 * a maintenance release of the installed version (7.1.5 to 7.1.6) is not
	 * the "next WordPress release" that plugins are tested against.
	 *
	 * @param object|array|false|null $core_updates   The update_core site transient.
	 * @param string                  $installed_version Installed WordPress version, for example 7.1.5.
	 * @return string|null The newest released major.minor version above the installed one, or null when there is none.
	 */
	public static function parse_released_offer( $core_updates, string $installed_version ): ?string {
		$installed = WTUT_Checker::normalize_version( $installed_version );
		$updates   = self::field( $core_updates, 'updates' );

		if ( null === $installed || ! is_array( $updates ) ) {
			return null;
		}

		$best = null;

		foreach ( $updates as $offer ) {
			$response = self::field( $offer, 'response' );
			$current  = self::field( $offer, 'current' );

			// Betas and release candidates are offered with another response type, and are handled elsewhere.
			if ( 'upgrade' !== $response || ! is_string( $current ) || 1 !== preg_match( '/^\d+\.\d+(?:\.\d+)*$/', $current ) ) {
				continue;
			}

			$version = WTUT_Checker::normalize_version( $current );

			if ( null === $version || version_compare( $version, $installed, '<=' ) ) {
				continue;
			}

			if ( null === $best || version_compare( $version, $best, '>' ) ) {
				$best = $version;
			}
		}

		return $best;
	}

	/**
	 * Get the newest WordPress release that is already out and offered to this site.
	 *
	 * WordPress checks for core updates on its own schedule and keeps the
	 * answer, so this makes no network request.
	 *
	 * @param string $installed_version Installed WordPress version.
	 * @return string|null Version (major.minor), or null when no newer release is offered.
	 */
	public static function get_released( string $installed_version ): ?string {
		return self::parse_released_offer( get_site_transient( 'update_core' ), $installed_version );
	}

	/**
	 * Read a field from an object or an array.
	 *
	 * WordPress stores update data as objects, but the same data is often
	 * passed around as arrays, so both are accepted.
	 *
	 * @param mixed  $container Object or array.
	 * @param string $key       Field name.
	 * @return mixed The value, or null when it is missing.
	 */
	private static function field( $container, string $key ) {
		if ( is_array( $container ) ) {
			return $container[ $key ] ?? null;
		}

		if ( is_object( $container ) ) {
			return $container->$key ?? null;
		}

		return null;
	}

	/**
	 * Work out which WordPress release to check plugins against.
	 *
	 * Priority: an explicit override, then a release that is already out and
	 * offered as an update, then a beta or release candidate offered by
	 * WordPress.org, then an estimate of the next release. The result says
	 * which one was used, so screens and reports can say whether the version
	 * is released, in testing, or only an estimate. An override at or below the
	 * installed version is allowed.
	 *
	 * @param string $installed_version Installed WordPress version, for example 7.1.5.
	 * @param string $override          Explicit target such as 7.3 or 7.2-RC1. Empty for automatic.
	 * @param bool   $refresh           Skip the cache when looking for a pre-release.
	 * @return array|null Array with version (major.minor), source (one of the TARGET_* constants) and prerelease (details or null). Null when the override is invalid or the installed version is unknown.
	 */
	public static function resolve_target( string $installed_version, string $override = '', bool $refresh = false ): ?array {
		$override = trim( $override );

		if ( '' !== $override ) {
			$version = WTUT_Checker::normalize_version( $override );

			if ( null === $version ) {
				return null;
			}

			return array(
				'version'    => $version,
				'source'     => self::TARGET_EXPLICIT,
				'prerelease' => null,
			);
		}

		$released = self::get_released( $installed_version );

		if ( null !== $released ) {
			return array(
				'version'    => $released,
				'source'     => self::TARGET_RELEASED,
				'prerelease' => null,
			);
		}

		$prerelease = self::get_prerelease( $installed_version, $refresh );

		if ( null !== $prerelease ) {
			return array(
				'version'    => $prerelease['version'],
				'source'     => self::TARGET_PRERELEASE,
				'prerelease' => $prerelease,
			);
		}

		$estimate = self::estimate_next_release( $installed_version );

		if ( null === $estimate ) {
			return null;
		}

		return array(
			'version'    => $estimate,
			'source'     => self::TARGET_ESTIMATED,
			'prerelease' => null,
		);
	}

	/**
	 * Get the link to the official WordPress release schedule.
	 *
	 * WordPress publishes each release's schedule on its development cycle page
	 * on make.wordpress.org. Dates are not read or stored here, so nothing goes
	 * stale. Without a version, the general Make WordPress Core blog is returned.
	 *
	 * @param string|null $version Release as major.minor, or null when no release cycle is in progress.
	 * @return string URL.
	 */
	public static function get_schedule_url( ?string $version = null ): string {
		$version = null === $version ? null : WTUT_Checker::normalize_version( $version );

		if ( null === $version ) {
			return 'https://make.wordpress.org/core/';
		}

		return 'https://make.wordpress.org/core/' . str_replace( '.', '-', $version ) . '/';
	}

	/**
	 * Collect the data for the release outlook panel.
	 *
	 * Returns the installed version, a stable core update WordPress already
	 * knows about (read from the update_core transient, so no request is made
	 * for it), the current pre-release when one is offered, and the link to the
	 * official schedule.
	 *
	 * @param string $installed_version Installed WordPress version, for example 7.1.5.
	 * @param bool   $refresh           Skip the cache when looking for a pre-release.
	 * @return array Array with installed, core_update (version or null), prerelease (details or null) and schedule_url.
	 */
	public static function get_outlook( string $installed_version, bool $refresh = false ): array {
		$prerelease  = self::get_prerelease( $installed_version, $refresh );
		$core_update = null;
		$transient   = get_site_transient( 'update_core' );
		$offers      = is_object( $transient ) && isset( $transient->updates ) && is_array( $transient->updates ) ? $transient->updates : array();

		foreach ( $offers as $offer ) {
			if (
				! is_object( $offer ) ||
				! isset( $offer->response, $offer->current ) ||
				'upgrade' !== $offer->response ||
				version_compare( (string) $offer->current, $installed_version, '<=' )
			) {
				continue;
			}

			if ( null === $core_update || version_compare( (string) $offer->current, $core_update, '>' ) ) {
				$core_update = (string) $offer->current;
			}
		}

		return array(
			'installed'    => $installed_version,
			'core_update'  => $core_update,
			'prerelease'   => $prerelease,
			'schedule_url' => self::get_schedule_url( null === $prerelease ? null : $prerelease['version'] ),
		);
	}
}
