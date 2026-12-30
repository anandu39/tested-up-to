<?php
/**
 * PHPUnit bootstrap file.
 *
 * Checker logic is pure PHP, so WordPress is not loaded here. If a test ever
 * needs a WordPress function, stub it in this file rather than loading core.
 *
 * @package TestedUpTo
 */

// Every plugin file starts with a guard that exits when ABSPATH is not defined.
// WordPress is not loaded in these tests, so define it here. Without this, the
// first plugin class that gets loaded ends the whole test run silently.
if ( ! defined( 'ABSPATH' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Mirrors the WordPress core constant.
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

if ( ! file_exists( dirname( __DIR__ ) . '/vendor/autoload.php' ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	fwrite( STDERR, "Composer autoloader not found. Run: composer install\n" );
	exit( 1 );
}

require_once dirname( __DIR__ ) . '/vendor/autoload.php';