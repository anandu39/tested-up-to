<?php
/**
 * Tests for the Plugin_Discovery class.
 *
 * @package TestedUpTo
 */

use PHPUnit\Framework\TestCase;

/**
 * Tests the parts of plugin discovery that need no WordPress.
 *
 * Reading the real options, get_plugins() and get_mu_plugins() is checked
 * against a running WordPress site instead.
 */
class WTUT_Plugin_Discovery_Test extends TestCase {

	/**
	 * Test reading the list stored for the current site.
	 */
	public function test_list_active_files_reads_the_site_list(): void {
		$files = WTUT_Plugin_Discovery::list_active_files( array( 'a/a.php', 'b/b.php' ), array() );

		$this->assertSame(
			array(
				'a/a.php' => WTUT_Plugin_Discovery::SCOPE_SITE,
				'b/b.php' => WTUT_Plugin_Discovery::SCOPE_SITE,
			),
			$files
		);
	}

	/**
	 * Test that network-activated plugins are read from the array keys.
	 */
	public function test_list_active_files_reads_network_plugins_from_array_keys(): void {
		$files = WTUT_Plugin_Discovery::list_active_files(
			array(),
			array(
				'n/n.php' => 1700000000,
				'm/m.php' => 1700000001,
			)
		);

		$this->assertSame(
			array(
				'n/n.php' => WTUT_Plugin_Discovery::SCOPE_NETWORK,
				'm/m.php' => WTUT_Plugin_Discovery::SCOPE_NETWORK,
			),
			$files
		);
	}

	/**
	 * Test that a plugin listed for the site and the network counts as network.
	 */
	public function test_list_active_files_reports_a_plugin_in_both_lists_as_network(): void {
		$files = WTUT_Plugin_Discovery::list_active_files(
			array( 'a/a.php', 'b/b.php' ),
			array( 'a/a.php' => 1700000000 )
		);

		$this->assertSame(
			array(
				'a/a.php' => WTUT_Plugin_Discovery::SCOPE_NETWORK,
				'b/b.php' => WTUT_Plugin_Discovery::SCOPE_SITE,
			),
			$files
		);
	}

	/**
	 * Test that empty and non-string entries in the site list are ignored.
	 */
	public function test_list_active_files_ignores_invalid_site_entries(): void {
		$files = WTUT_Plugin_Discovery::list_active_files(
			array( '', 5, null, array( 'a/a.php' ), 'a/a.php' ),
			array()
		);

		$this->assertSame( array( 'a/a.php' => WTUT_Plugin_Discovery::SCOPE_SITE ), $files );
	}

	/**
	 * Test that numeric keys in the network list are ignored.
	 */
	public function test_list_active_files_ignores_numeric_network_keys(): void {
		$files = WTUT_Plugin_Discovery::list_active_files(
			array(),
			array(
				7         => 1700000000,
				'n/n.php' => 1700000000,
			)
		);

		$this->assertSame( array( 'n/n.php' => WTUT_Plugin_Discovery::SCOPE_NETWORK ), $files );
	}

	/**
	 * Test that option values which are not arrays produce an empty result.
	 *
	 * @dataProvider unusable_options_provider
	 *
	 * @param mixed $site    Site option value.
	 * @param mixed $network Network option value.
	 */
	public function test_list_active_files_returns_nothing_for_unusable_options( $site, $network ): void {
		$this->assertSame( array(), WTUT_Plugin_Discovery::list_active_files( $site, $network ) );
	}

	/**
	 * Provide option values that cannot contain plugin files.
	 *
	 * @return array[]
	 */
	public function unusable_options_provider(): array {
		return array(
			'false'        => array( false, false ),
			'null'         => array( null, null ),
			'strings'      => array( 'a/a.php', 'n/n.php' ),
			'empty arrays' => array( array(), array() ),
		);
	}

	/**
	 * Test that entries follow the installed order, not the listed order.
	 */
	public function test_build_entries_returns_listed_plugins_in_installed_order(): void {
		$installed = array(
			'a/a.php' => array( 'Name' => 'A' ),
			'b/b.php' => array( 'Name' => 'B' ),
			'c/c.php' => array( 'Name' => 'C' ),
		);

		$files = array(
			'c/c.php' => 'site',
			'a/a.php' => 'site',
		);

		$entries = WTUT_Plugin_Discovery::build_entries( $installed, $files, '/plugins' );

		$this->assertSame( array( 'a/a.php', 'c/c.php' ), array_column( $entries, 'file' ) );
	}

	/**
	 * Test that a plugin listed as active but no longer installed is dropped.
	 */
	public function test_build_entries_drops_listed_plugins_that_are_not_installed(): void {
		$entries = WTUT_Plugin_Discovery::build_entries(
			array( 'a/a.php' => array( 'Name' => 'A' ) ),
			array(
				'a/a.php' => 'site',
				'x/x.php' => 'site',
			),
			'/plugins'
		);

		$this->assertSame( array( 'a/a.php' ), array_column( $entries, 'file' ) );
	}

	/**
	 * Test that installed plugins which are not active are dropped.
	 */
	public function test_build_entries_drops_installed_plugins_that_are_not_listed(): void {
		$entries = WTUT_Plugin_Discovery::build_entries(
			array(
				'a/a.php' => array( 'Name' => 'A' ),
				'b/b.php' => array( 'Name' => 'B' ),
			),
			array( 'b/b.php' => 'site' ),
			'/plugins'
		);

		$this->assertSame( array( 'b/b.php' ), array_column( $entries, 'file' ) );
	}

	/**
	 * Test the exact shape of an entry, because the scanner relies on it.
	 */
	public function test_build_entries_has_a_stable_shape(): void {
		$entries = WTUT_Plugin_Discovery::build_entries(
			array( 'a/a.php' => array( 'Name' => 'A' ) ),
			array( 'a/a.php' => 'site' ),
			'/plugins'
		);

		$this->assertSame(
			array(
				array(
					'file'     => 'a/a.php',
					'data'     => array( 'Name' => 'A' ),
					'base_dir' => '/plugins',
					'scope'    => 'site',
				),
			),
			$entries
		);
	}

	/**
	 * Test that the scope and directory are copied onto the entry.
	 */
	public function test_build_entries_passes_the_scope_and_directory_through(): void {
		$entries = WTUT_Plugin_Discovery::build_entries(
			array( 'a/a.php' => array() ),
			array( 'a/a.php' => WTUT_Plugin_Discovery::SCOPE_NETWORK ),
			'/srv/plugins'
		);

		$this->assertSame( WTUT_Plugin_Discovery::SCOPE_NETWORK, $entries[0]['scope'] );
		$this->assertSame( '/srv/plugins', $entries[0]['base_dir'] );
	}

	/**
	 * Test that paths pointing outside the plugin directory never become entries.
	 */
	public function test_build_entries_ignores_path_traversal_in_the_listed_files(): void {
		$entries = WTUT_Plugin_Discovery::build_entries(
			array( 'a/a.php' => array( 'Name' => 'A' ) ),
			array(
				'../../etc/x.php' => 'site',
				'/etc/y.php'      => 'site',
				'a/a.php'         => 'site',
			),
			'/plugins'
		);

		$this->assertSame( array( 'a/a.php' ), array_column( $entries, 'file' ) );
	}

	/**
	 * Test that empty input produces no entries.
	 */
	public function test_build_entries_returns_nothing_for_empty_input(): void {
		$this->assertSame( array(), WTUT_Plugin_Discovery::build_entries( array(), array( 'a/a.php' => 'site' ), '/plugins' ) );
		$this->assertSame( array(), WTUT_Plugin_Discovery::build_entries( array( 'a/a.php' => array() ), array(), '/plugins' ) );
	}

	/**
	 * Test that a must-use plugin never replaces a regular plugin with the same file name.
	 */
	public function test_regular_and_mu_plugins_with_the_same_file_name_stay_separate(): void {
		$regular = WTUT_Plugin_Discovery::build_entries(
			array( 'hello.php' => array( 'Name' => 'Hello Dolly' ) ),
			array( 'hello.php' => WTUT_Plugin_Discovery::SCOPE_SITE ),
			'/plugins'
		);

		$mu = WTUT_Plugin_Discovery::build_entries(
			array( 'hello.php' => array( 'Name' => 'MU Hello' ) ),
			array( 'hello.php' => WTUT_Plugin_Discovery::SCOPE_MU ),
			'/mu-plugins'
		);

		$entries = array_merge( $regular, $mu );

		$this->assertCount( 2, $entries );
		$this->assertSame( array( 'site', 'mu' ), array_column( $entries, 'scope' ) );
		$this->assertSame( array( '/plugins', '/mu-plugins' ), array_column( $entries, 'base_dir' ) );
	}

	/**
	 * Test that the scope names stay stable, because reports will store them.
	 */
	public function test_scope_names_are_stable(): void {
		$this->assertSame( 'site', WTUT_Plugin_Discovery::SCOPE_SITE );
		$this->assertSame( 'network', WTUT_Plugin_Discovery::SCOPE_NETWORK );
		$this->assertSame( 'mu', WTUT_Plugin_Discovery::SCOPE_MU );
	}
}
