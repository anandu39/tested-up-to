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

/*
 * Stand-ins for the few WordPress functions the plugin classes call.
 *
 * WordPress is not loaded in these tests. Each stand-in does the same job as the
 * real function, but keeps its data in memory, so a test can set up a state, run
 * the code and look at what changed. Call wtut_test_reset_stubs() in setUp() to
 * start every test from a clean slate.
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound, WordPress.NamingConventions.PrefixAllGlobals.DeprecatedWhitelistCommentFound -- These mirror WordPress core names on purpose.
// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed, Squiz.Commenting.FunctionComment.Missing, Squiz.Commenting.FunctionComment.MissingParamTag, Generic.Commenting.DocComment.MissingShort, Generic.CodeAnalysis.UnusedFunctionParameter -- Small test helpers that mirror WordPress signatures.

if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

/**
 * Clear the saved options, the autoload flags and the registered filters.
 *
 * @return void
 */
function wtut_test_reset_stubs(): void {
	$GLOBALS['wtut_test_options']  = array();
	$GLOBALS['wtut_test_autoload'] = array();
	$GLOBALS['wtut_test_filters']  = array();
}

wtut_test_reset_stubs();

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default_value = false ) {
		return array_key_exists( $name, $GLOBALS['wtut_test_options'] ) ? $GLOBALS['wtut_test_options'][ $name ] : $default_value;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	function update_option( $name, $value, $autoload = null ) {
		$GLOBALS['wtut_test_options'][ $name ] = $value;

		if ( null !== $autoload ) {
			$GLOBALS['wtut_test_autoload'][ $name ] = $autoload;
		}

		return true;
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( $name ) {
		unset( $GLOBALS['wtut_test_options'][ $name ], $GLOBALS['wtut_test_autoload'][ $name ] );

		return true;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
		$GLOBALS['wtut_test_filters'][ $hook ][ $priority ][] = $callback;

		return true;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value, ...$args ) {
		if ( empty( $GLOBALS['wtut_test_filters'][ $hook ] ) ) {
			return $value;
		}

		ksort( $GLOBALS['wtut_test_filters'][ $hook ] );

		foreach ( $GLOBALS['wtut_test_filters'][ $hook ] as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$value = $callback( $value, ...$args );
			}
		}

		return $value;
	}
}

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}

if ( ! function_exists( '_n' ) ) {
	function _n( $single, $plural, $number, $domain = 'default' ) {
		return 1 === (int) $number ? $single : $plural;
	}
}
