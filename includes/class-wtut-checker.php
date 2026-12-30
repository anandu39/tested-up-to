<?php
/**
 * Checker class.
 *
 * @package TestedUpTo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Compares a plugin's declared "Tested up to" version with a target release.
 *
 * This class contains no network calls and does not discover plugins. The
 * command layer supplies plugin data, the update_plugins transient, and the
 * ordered list of WordPress releases.
 */
class WTUT_Checker {

	public const STATUS_OK       = 'ok';
	public const STATUS_UNTESTED = 'untested';
	public const STATUS_AT_RISK  = 'at-risk';
	public const STATUS_UNKNOWN  = 'unknown';

	public const SOURCE_README    = 'readme';
	public const SOURCE_TRANSIENT = 'transient';
	public const SOURCE_NONE      = 'none';

	public const REASON_TESTED           = 'tested';
	public const REASON_ONE_BEHIND       = 'one-behind';
	public const REASON_ONE_BEHIND_STALE = 'one-behind-stale';
	public const REASON_BEHIND           = 'behind';
	public const REASON_NO_DECLARATION   = 'no-declaration';
	public const REASON_NO_HISTORY       = 'no-history';

	/**
	 * Maximum number of bytes read from a plugin readme.txt file.
	 *
	 * @var int
	 */
	public const README_BYTES = 8192;

	/**
	 * Age after which an out-of-date plugin is considered at risk (two years).
	 *
	 * @var int
	 */
	public const STALE_AFTER = 63072000;

	/**
	 * Target WordPress version, normalized to major.minor.
	 *
	 * @var string
	 */
	private $target;

	/**
	 * Known WordPress releases, normalized and sorted oldest to newest.
	 *
	 * @var string[]
	 */
	private $releases;

	/**
	 * Current Unix timestamp. Injectable to make age checks testable.
	 *
	 * @var int
	 */
	private $now;

	/**
	 * Constructor.
	 *
	 * @param string   $target   Target WordPress version, for example 7.3 or 7.2-RC3.
	 * @param string[] $releases Known WordPress releases. Supply a complete release
	 *                           list so release distance can be calculated reliably.
	 * @param int|null $now      Current Unix timestamp. Defaults to time().
	 *
	 * @throws \InvalidArgumentException When the target is not a valid version.
	 */
	public function __construct( string $target, array $releases = array(), ?int $now = null ) {
		$normalized_target = self::normalize_version( $target );

		if ( null === $normalized_target ) {
			throw new \InvalidArgumentException( 'The target version must be a valid major.minor version.' );
		}

		$this->target   = $normalized_target;
		$this->releases = self::prepare_releases( $releases );
		$this->now      = null === $now ? time() : $now;
	}

	/**
	 * Get the normalized target version.
	 *
	 * @return string Target version as major.minor.
	 */
	public function get_target(): string {
		return $this->target;
	}

	/**
	 * Normalize a WordPress version to major.minor.
	 *
	 * Accepts versions such as 6.9.1, 7.2-RC3, and 7.0-beta2. It rejects
	 * partial or malformed values rather than extracting a version prefix.
	 *
	 * @param string $version Raw version string.
	 * @return string|null Normalized version, or null when invalid.
	 */
	public static function normalize_version( string $version ): ?string {
		$version = trim( $version );

		if ( 1 !== preg_match( '/^v?(\d+)\.(\d+)(?:\.\d+)*(?:[-+][0-9A-Za-z.-]+)?$/i', $version, $matches ) ) {
			return null;
		}

		return (int) $matches[1] . '.' . (int) $matches[2];
	}

	/**
	 * Extract the "Tested up to" value from readme.txt contents.
	 *
	 * Only the first 8 KB is examined. A UTF-8 BOM and Markdown emphasis
	 * around the header are supported.
	 *
	 * @param string $contents Readme contents.
	 * @return string|null Tested version as major.minor, or null when absent/invalid.
	 */
	public static function parse_readme_tested( string $contents ): ?string {
		$contents = substr( $contents, 0, self::README_BYTES );
		$contents = (string) preg_replace( '/^\xEF\xBB\xBF/', '', $contents );

		$pattern = '/^[\h>*#_-]*tested\s+up\s+to\h*[*_]*\h*:\h*[*_]*\h*([^\r\n]+)/im';

		if ( 1 !== preg_match( $pattern, $contents, $matches ) ) {
			return null;
		}

		return self::normalize_version( trim( $matches[1], " \t*_`" ) );
	}

	/**
	 * Read the tested version from a plugin directory's readme.txt.
	 *
	 * @param string $plugin_dir Absolute plugin directory path.
	 * @return string|null Tested version, or null when the file cannot be read.
	 */
	public static function read_readme_tested( string $plugin_dir ): ?string {
		foreach ( array( 'readme.txt', 'README.txt' ) as $filename ) {
			$path = rtrim( $plugin_dir, '/\\' ) . DIRECTORY_SEPARATOR . $filename;

			if ( ! is_file( $path ) || ! is_readable( $path ) ) {
				continue;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a local plugin readme file.
			$contents = file_get_contents( $path, false, null, 0, self::README_BYTES );

			if ( false === $contents ) {
				continue;
			}

			return self::parse_readme_tested( $contents );
		}

		return null;
	}

	/**
	 * Get the tested version stored in the update_plugins transient.
	 *
	 * @param object|array|false|null $transient   update_plugins site transient.
	 * @param string                  $plugin_file Plugin basename.
	 * @return string|null Tested version, or null when unavailable.
	 */
	public static function transient_tested( $transient, string $plugin_file ): ?string {
		foreach ( array( 'response', 'no_update' ) as $bucket ) {
			$entry  = self::read_field( self::read_field( $transient, $bucket ), $plugin_file );
			$tested = self::read_field( $entry, 'tested' );

			if ( is_string( $tested ) ) {
				$version = self::normalize_version( $tested );

				if ( null !== $version ) {
					return $version;
				}
			}
		}

		return null;
	}

	/**
	 * Get an available update version from the update_plugins transient.
	 *
	 * @param object|array|false|null $transient   update_plugins site transient.
	 * @param string                  $plugin_file Plugin basename.
	 * @return string New version, or "none" when no update is listed.
	 */
	public static function transient_update( $transient, string $plugin_file ): string {
		$entry   = self::read_field( self::read_field( $transient, 'response' ), $plugin_file );
		$version = self::read_field( $entry, 'new_version' );

		return is_string( $version ) && '' !== $version ? $version : 'none';
	}

	/**
	 * Count releases between a plugin's tested version and the target.
	 *
	 * The release list is treated as the authoritative ordered release history.
	 * If no release history is supplied, the distance is unknown and null is
	 * returned; this method deliberately does not guess by subtracting minors.
	 *
	 * @param string $tested Plugin tested version.
	 * @return int|null Number of releases behind, or null when it cannot be determined.
	 */
	public function releases_behind( string $tested ): ?int {
		$tested = self::normalize_version( $tested );

		if ( null === $tested || version_compare( $tested, $this->target, '>=' ) ) {
			return 0;
		}

		if ( empty( $this->releases ) ) {
			return null;
		}

		$releases = $this->releases;

		// The target may be a beta/RC release not present in the stable release list.
		if ( ! in_array( $this->target, $releases, true ) ) {
			$releases[] = $this->target;
			usort( $releases, 'version_compare' );
		}

		$count = 0;

		foreach ( $releases as $release ) {
			if (
				version_compare( $release, $tested, '>' ) &&
				version_compare( $release, $this->target, '<=' )
			) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Work out the status for a tested version and the reason behind it.
	 *
	 * This is the single place where the classification rules live. The status
	 * is one of the STATUS_* constants and the reason one of the REASON_*
	 * constants, so screens can explain a result without repeating the rules.
	 * The distance is the number of releases between the tested version and the
	 * target, or null when it does not apply or cannot be known.
	 *
	 * @param string|null $tested       Tested version, or null when unavailable.
	 * @param int|null    $last_updated Unix timestamp of last update, when known.
	 * @return array Array with the keys status, reason and distance.
	 */
	public function explain( ?string $tested, ?int $last_updated = null ): array {
		$tested = null === $tested ? null : self::normalize_version( $tested );

		if ( null === $tested ) {
			return array(
				'status'   => self::STATUS_UNKNOWN,
				'reason'   => self::REASON_NO_DECLARATION,
				'distance' => null,
			);
		}

		if ( version_compare( $tested, $this->target, '>=' ) ) {
			return array(
				'status'   => self::STATUS_OK,
				'reason'   => self::REASON_TESTED,
				'distance' => 0,
			);
		}

		$distance = $this->releases_behind( $tested );

		if ( null === $distance || $distance < 1 ) {
			return array(
				'status'   => self::STATUS_UNKNOWN,
				'reason'   => self::REASON_NO_HISTORY,
				'distance' => null,
			);
		}

		if ( $distance >= 2 ) {
			return array(
				'status'   => self::STATUS_AT_RISK,
				'reason'   => self::REASON_BEHIND,
				'distance' => $distance,
			);
		}

		if ( null !== $last_updated && ( $this->now - $last_updated ) >= self::STALE_AFTER ) {
			return array(
				'status'   => self::STATUS_AT_RISK,
				'reason'   => self::REASON_ONE_BEHIND_STALE,
				'distance' => 1,
			);
		}

		return array(
			'status'   => self::STATUS_UNTESTED,
			'reason'   => self::REASON_ONE_BEHIND,
			'distance' => 1,
		);
	}

	/**
	 * Determine the status for a plugin's tested version.
	 *
	 * When the tested version is older than the target but release history is
	 * unavailable, status is unknown because the one-release/two-release
	 * distinction cannot be established reliably. The rules live in explain().
	 *
	 * @param string|null $tested       Tested version, or null when unavailable.
	 * @param int|null    $last_updated Unix timestamp of last update, when known.
	 * @return string One of the STATUS_* constants.
	 */
	public function classify( ?string $tested, ?int $last_updated = null ): string {
		return $this->explain( $tested, $last_updated )['status'];
	}

	/**
	 * Build one result row for a plugin.
	 *
	 * The readme.txt value takes priority over the update_plugins transient.
	 * The plugin file is expected to be relative to the plugins directory.
	 *
	 * @param string                  $plugin_file      Plugin basename.
	 * @param array                   $data             Plugin header data.
	 * @param string                  $base_dir         Absolute plugins directory path.
	 * @param object|array|false|null $update_transient update_plugins site transient.
	 * @return array Result row.
	 */
	public function build_row( string $plugin_file, array $data, string $base_dir, $update_transient = null ): array {
		$slug   = self::slug_from_file( $plugin_file );
		$tested = null;
		$source = self::SOURCE_NONE;

		// A readme in the plugin's own directory is unambiguous for directory plugins.
		if ( false !== strpos( $plugin_file, '/' ) ) {
			$plugin_dir = rtrim( $base_dir, '/\\' ) . DIRECTORY_SEPARATOR . $slug;
			$tested     = self::read_readme_tested( $plugin_dir );

			if ( null !== $tested ) {
				$source = self::SOURCE_README;
			}
		}

		if ( null === $tested ) {
			$tested = self::transient_tested( $update_transient, $plugin_file );

			if ( null !== $tested ) {
				$source = self::SOURCE_TRANSIENT;
			}
		}

		$name    = isset( $data['Name'] ) ? (string) $data['Name'] : '';
		$version = isset( $data['Version'] ) ? (string) $data['Version'] : '';

		if ( '' === $name ) {
			$name = $slug;
		}

		$last_updated = $this->get_last_updated( $data, $update_transient, $plugin_file );
		$verdict      = $this->explain( $tested, $last_updated );

		return array(
			'plugin'       => $name,
			'slug'         => $slug,
			'version'      => $version,
			'tested_up_to' => null === $tested ? '' : $tested,
			'update'       => self::transient_update( $update_transient, $plugin_file ),
			'status'       => $verdict['status'],
			'reason'       => $verdict['reason'],
			'distance'     => $verdict['distance'],
			'source'       => $source,
		);
	}

	/**
	 * Build result rows for a set of plugins.
	 *
	 * @param array                   $plugins          Plugin data keyed by plugin basename.
	 * @param string                  $base_dir         Absolute plugins directory path.
	 * @param object|array|false|null $update_transient update_plugins site transient.
	 * @return array[] Result rows.
	 */
	public function scan( array $plugins, string $base_dir, $update_transient = null ): array {
		$rows = array();

		foreach ( $plugins as $plugin_file => $data ) {
			$rows[] = $this->build_row( (string) $plugin_file, (array) $data, $base_dir, $update_transient );
		}

		return $rows;
	}

	/**
	 * Normalize, de-duplicate and sort a release list.
	 *
	 * @param array $releases Raw release versions.
	 * @return string[] Normalized releases, oldest first.
	 */
	private static function prepare_releases( array $releases ): array {
		$clean = array();

		foreach ( $releases as $release ) {
			$version = self::normalize_version( (string) $release );

			if ( null !== $version ) {
				$clean[ $version ] = $version;
			}
		}

		$clean = array_values( $clean );
		usort( $clean, 'version_compare' );

		return $clean;
	}

	/**
	 * Get a plugin slug from its basename.
	 *
	 * @param string $plugin_file Plugin basename.
	 * @return string Plugin directory or single-file plugin name.
	 */
	private static function slug_from_file( string $plugin_file ): string {
		$position = strpos( $plugin_file, '/' );

		if ( false !== $position ) {
			return substr( $plugin_file, 0, $position );
		}

		return basename( $plugin_file, '.php' );
	}

	/**
	 * Get a plugin's last-updated timestamp when available.
	 *
	 * @param array                   $data      Plugin header data.
	 * @param object|array|false|null $transient Update transient.
	 * @param string                  $plugin_file Plugin basename.
	 * @return int|null Unix timestamp, or null when unavailable.
	 */
	private function get_last_updated( array $data, $transient, string $plugin_file ): ?int {
		$last_updated = isset( $data['last_updated'] ) ? $data['last_updated'] : null;

		if ( null === $last_updated ) {
			$entry        = self::read_field( self::read_field( $transient, 'response' ), $plugin_file );
			$last_updated = self::read_field( $entry, 'last_updated' );
		}

		if ( is_numeric( $last_updated ) ) {
			return (int) $last_updated;
		}

		if ( is_string( $last_updated ) && '' !== $last_updated ) {
			$timestamp = strtotime( $last_updated );

			return false === $timestamp ? null : $timestamp;
		}

		return null;
	}

	/**
	 * Read a value from an array or object.
	 *
	 * @param mixed  $container Array, object, or another value.
	 * @param string $key       Array key or object property.
	 * @return mixed|null Value, or null when unavailable.
	 */
	private static function read_field( $container, string $key ) {
		if ( is_array( $container ) && array_key_exists( $key, $container ) ) {
			return $container[ $key ];
		}

		if ( is_object( $container ) && isset( $container->$key ) ) {
			return $container->$key;
		}

		return null;
	}
}
