<?php
/**
 * PHPUnit bootstrap file.
 *
 * Checker logic is pure PHP, so WordPress is not loaded here. If a test ever
 * needs a WordPress function, stub it in this file rather than loading core.
 *
 * @package TestedUpTo
 */

if ( ! file_exists( dirname( __DIR__ ) . '/vendor/autoload.php' ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	fwrite( STDERR, "Composer autoloader not found. Run: composer install\n" );
	exit( 1 );
}

require_once dirname( __DIR__ ) . '/vendor/autoload.php';
