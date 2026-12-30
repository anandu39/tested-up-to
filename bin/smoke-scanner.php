<?php
/**
 * Smoke test for WTUT_Scanner, run inside a real WordPress install.
 *
 * Usage (from the project folder):
 *
 *     docker compose run --rm cli eval-file wp-content/plugins/tested-up-to/bin/smoke-scanner.php
 *
 * This is a development tool. Leave the bin/ folder out of release builds.
 *
 * @package TestedUpTo
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

require_once WTUT_PLUGIN_DIR . 'includes/class-wtut-scanner.php';

$wtut_failed = false;

/**
 * Print one result line and remember failures.
 *
 * @param string $label Check description.
 * @param bool   $ok    Whether the check passed.
 */
$wtut_check = static function ( string $label, bool $ok ) use ( &$wtut_failed ): void {
	WP_CLI::log( ( $ok ? 'PASS  ' : 'FAIL  ' ) . $label );

	if ( ! $ok ) {
		$wtut_failed = true;
	}
};

$wtut_target = WTUT_Release_Provider::estimate_next_release( get_bloginfo( 'version' ) );

delete_option( 'wtut_scan_lock' );
delete_option( 'wtut_last_scan' );

WP_CLI::log( 'Installed WordPress: ' . get_bloginfo( 'version' ) . ', scanning against ' . $wtut_target );

// 1. A normal scan.
$wtut_result = ( new WTUT_Scanner() )->scan( $wtut_target );
$wtut_last   = WTUT_Scanner::get_last_result();

$wtut_check( 'scan returns a row for every plugin', count( $wtut_result['plugins'] ) === $wtut_result['total'] );
$wtut_check(
	'every row has file and scope',
	0 === count(
		array_filter(
			$wtut_result['plugins'],
			static function ( $row ) {
				return empty( $row['file'] ) || empty( $row['scope'] );
			}
		)
	)
);
$wtut_check( 'result is stored', null !== $wtut_last && $wtut_last['scan_id'] === $wtut_result['scan_id'] );
$wtut_check( 'status counts add up to the total', array_sum( WTUT_Scanner::count_by_status( $wtut_result ) ) === $wtut_result['total'] );
$wtut_check( 'lock is released after a scan', false === get_option( 'wtut_scan_lock' ) && ! WTUT_Scanner::is_running() );

// 2. A live lock blocks a second scan and is left alone.
update_option(
	'wtut_scan_lock',
	array(
		'token' => 'other',
		'time'  => time(),
	)
);
$wtut_blocked = false;

try {
	( new WTUT_Scanner() )->scan( $wtut_target );
} catch ( \RuntimeException $e ) {
	$wtut_blocked = true;
}

$wtut_lock = get_option( 'wtut_scan_lock' );
$wtut_check( 'a live lock blocks a second scan', $wtut_blocked );
$wtut_check( 'a live lock is not taken over', is_array( $wtut_lock ) && 'other' === $wtut_lock['token'] );

// 3. A stale lock is taken over.
update_option(
	'wtut_scan_lock',
	array(
		'token' => 'other',
		'time'  => time() - 601,
	)
);
$wtut_taken = true;

try {
	( new WTUT_Scanner() )->scan( $wtut_target );
} catch ( \RuntimeException $e ) {
	$wtut_taken = false;
}

$wtut_check( 'a stale lock is taken over', $wtut_taken && false === get_option( 'wtut_scan_lock' ) );

// 4. A lock in the old plain-string format is treated as abandoned.
update_option( 'wtut_scan_lock', 'old-token' );
$wtut_taken = true;

try {
	( new WTUT_Scanner() )->scan( $wtut_target );
} catch ( \RuntimeException $e ) {
	$wtut_taken = false;
}

$wtut_check( 'an old-format lock is taken over', $wtut_taken );

// 5. An invalid target is rejected before any lock is taken.
$wtut_rejected = false;

try {
	( new WTUT_Scanner() )->scan( 'not-a-version' );
} catch ( \InvalidArgumentException $e ) {
	$wtut_rejected = true;
}

$wtut_check( 'an invalid target is rejected', $wtut_rejected && false === get_option( 'wtut_scan_lock' ) );

WP_CLI::log( '' );
\WP_CLI\Utils\format_items( 'table', $wtut_result['plugins'], array( 'plugin', 'version', 'tested_up_to', 'status', 'scope' ) );

if ( $wtut_failed ) {
	WP_CLI::error( 'Some checks failed.' );
}

WP_CLI::success( 'All scanner checks passed.' );
