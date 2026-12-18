<?php
/**
 * Tests for the Checker class.
 *
 * @package TestedUpTo
 */

use PHPUnit\Framework\TestCase;

/**
 * Tests version parsing, release distance, source lookup, and status rules.
 */
class WTUT_Checker_Test extends TestCase {

	/**
	 * Test normalization of stable and pre-release versions.
	 *
	 * @dataProvider valid_version_provider
	 *
	 * @param string $input    Input version.
	 * @param string $expected Expected normalized version.
	 */
	public function test_normalize_version( string $input, string $expected ): void {
		$this->assertSame( $expected, WTUT_Checker::normalize_version( $input ) );
	}

	/**
	 * Provide valid version strings.
	 *
	 * @return array[]
	 */
	public function valid_version_provider(): array {
		return array(
			'major minor'       => array( '7.2', '7.2' ),
			'patch version'     => array( '6.9.1', '6.9' ),
			'RC version'        => array( '7.2-RC3', '7.2' ),
			'beta version'      => array( '7.0-beta2', '7.0' ),
			'leading v'         => array( 'v7.1', '7.1' ),
			'whitespace'        => array( ' 7.3 ', '7.3' ),
			'zero padded parts' => array( '07.03', '7.3' ),
		);
	}

	/**
	 * Test malformed version strings are rejected.
	 *
	 * @dataProvider invalid_version_provider
	 *
	 * @param string $input Invalid version.
	 */
	public function test_normalize_version_rejects_invalid_values( string $input ): void {
		$this->assertNull( WTUT_Checker::normalize_version( $input ) );
	}

	/**
	 * Provide invalid version strings.
	 *
	 * @return array[]
	 */
	public function invalid_version_provider(): array {
		return array(
			'empty'            => array( '' ),
			'text'             => array( 'unknown' ),
			'missing minor'    => array( '7' ),
			'trailing letters' => array( '7.3abc' ),
			'missing major'    => array( '.3' ),
			'empty patch'      => array( '7.3.' ),
		);
	}

	/**
	 * Test that the constructor rejects an invalid target.
	 */
	public function test_constructor_rejects_invalid_target(): void {
		$this->expectException( \InvalidArgumentException::class );

		new WTUT_Checker( 'next-release' );
	}

	/**
	 * Test parsing the standard readme header.
	 */
	public function test_parse_readme_tested_value(): void {
		$readme = "=== Example Plugin ===\nRequires at least: 6.0\nTested up to: 7.2\n";

		$this->assertSame( '7.2', WTUT_Checker::parse_readme_tested( $readme ) );
	}

	/**
	 * Test parsing a BOM-prefixed Markdown-bold readme header.
	 */
	public function test_parse_readme_with_bom_and_markdown_bold_header(): void {
		$readme = "\xEF\xBB\xBF# Example Plugin\n**Tested up to:** **7.2-RC3**\n";

		$this->assertSame( '7.2', WTUT_Checker::parse_readme_tested( $readme ) );
	}

	/**
	 * Test parsing a pre-release version from a readme.
	 */
	public function test_parse_readme_pre_release_version(): void {
		$readme = "=== Example Plugin ===\nTested up to: 7.2-RC3\n";

		$this->assertSame( '7.2', WTUT_Checker::parse_readme_tested( $readme ) );
	}

	/**
	 * Test that the parser only examines the first 8 KB.
	 */
	public function test_parse_readme_ignores_header_after_first_eight_kilobytes(): void {
		$readme = str_repeat( 'A', WTUT_Checker::README_BYTES ) . "\nTested up to: 7.2\n";

		$this->assertNull( WTUT_Checker::parse_readme_tested( $readme ) );
	}

	/**
	 * Test a readme without a tested-up-to header.
	 */
	public function test_parse_readme_without_tested_header_returns_null(): void {
		$readme = "=== Example Plugin ===\nRequires at least: 6.0\n";

		$this->assertNull( WTUT_Checker::parse_readme_tested( $readme ) );
	}

	/**
	 * Test that a missing local readme is handled safely.
	 */
	public function test_missing_readme_returns_null(): void {
		$this->assertNull(
			WTUT_Checker::read_readme_tested( sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tested-up-to-missing-plugin' )
		);
	}

	/**
	 * Test reading tested version from the update response transient bucket.
	 */
	public function test_transient_tested_reads_response_bucket(): void {
		$transient = (object) array(
			'response' => array(
				'example/example.php' => (object) array(
					'tested' => '7.2-RC3',
				),
			),
		);

		$this->assertSame( '7.2', WTUT_Checker::transient_tested( $transient, 'example/example.php' ) );
	}

	/**
	 * Test reading tested version from the no-update transient bucket.
	 */
	public function test_transient_tested_reads_no_update_bucket(): void {
		$transient = array(
			'no_update' => array(
				'example/example.php' => array(
					'tested' => '7.1',
				),
			),
		);

		$this->assertSame( '7.1', WTUT_Checker::transient_tested( $transient, 'example/example.php' ) );
	}

	/**
	 * Test that an absent transient value returns null.
	 */
	public function test_transient_tested_returns_null_when_missing(): void {
		$this->assertNull( WTUT_Checker::transient_tested( false, 'example/example.php' ) );
	}

	/**
	 * Test reading an available plugin update version.
	 */
	public function test_transient_update_returns_new_version(): void {
		$transient = (object) array(
			'response' => array(
				'example/example.php' => (object) array(
					'new_version' => '2.4.0',
				),
			),
		);

		$this->assertSame( '2.4.0', WTUT_Checker::transient_update( $transient, 'example/example.php' ) );
	}

	/**
	 * Test that no listed update returns the stable "none" value.
	 */
	public function test_transient_update_returns_none_when_missing(): void {
		$this->assertSame( 'none', WTUT_Checker::transient_update( null, 'example/example.php' ) );
	}

	/**
	 * Test release distance across a major-version boundary.
	 */
	public function test_release_distance_counts_six_nine_to_seven_zero_as_one_release(): void {
		$checker = new WTUT_Checker( '7.0', array( '6.9', '7.0' ) );

		$this->assertSame( 1, $checker->releases_behind( '6.9' ) );
	}

	/**
	 * Test that two intervening releases are counted correctly.
	 */
	public function test_release_distance_counts_two_releases(): void {
		$checker = new WTUT_Checker( '7.2', array( '7.0', '7.1', '7.2' ) );

		$this->assertSame( 2, $checker->releases_behind( '7.0' ) );
	}

	/**
	 * Test that an unlisted target release is included in the distance.
	 */
	public function test_release_distance_includes_target_missing_from_release_list(): void {
		$checker = new WTUT_Checker( '7.2', array( '7.0', '7.1' ) );

		$this->assertSame( 2, $checker->releases_behind( '7.0' ) );
	}

	/**
	 * Test that distance is unknown when release history is unavailable.
	 */
	public function test_release_distance_is_unknown_without_release_list(): void {
		$checker = new WTUT_Checker( '7.2' );

		$this->assertNull( $checker->releases_behind( '7.1' ) );
	}

	/**
	 * Test that a plugin tested against the target is OK.
	 */
	public function test_classify_returns_ok_when_tested_version_meets_target(): void {
		$checker = new WTUT_Checker( '7.2', array( '7.0', '7.1', '7.2' ) );

		$this->assertSame( WTUT_Checker::STATUS_OK, $checker->classify( '7.2' ) );
		$this->assertSame( WTUT_Checker::STATUS_OK, $checker->classify( '7.3' ) );
	}

	/**
	 * Test that a plugin one release behind is untested.
	 */
	public function test_classify_returns_untested_one_release_behind(): void {
		$checker = new WTUT_Checker( '7.2', array( '7.0', '7.1', '7.2' ) );

		$this->assertSame( WTUT_Checker::STATUS_UNTESTED, $checker->classify( '7.1' ) );
	}

	/**
	 * Test that a plugin two or more releases behind is at risk.
	 */
	public function test_classify_returns_at_risk_two_releases_behind(): void {
		$checker = new WTUT_Checker( '7.2', array( '7.0', '7.1', '7.2' ) );

		$this->assertSame( WTUT_Checker::STATUS_AT_RISK, $checker->classify( '7.0' ) );
	}

	/**
	 * Test that a stale plugin one release behind is at risk.
	 */
	public function test_classify_returns_at_risk_when_one_release_behind_and_stale(): void {
		$now     = 1800000000;
		$checker = new WTUT_Checker( '7.2', array( '7.0', '7.1', '7.2' ), $now );

		$this->assertSame(
			WTUT_Checker::STATUS_AT_RISK,
			$checker->classify( '7.1', $now - WTUT_Checker::STALE_AFTER )
		);
	}

	/**
	 * Test that a recently updated plugin one release behind remains untested.
	 */
	public function test_classify_keeps_recently_updated_plugin_untested(): void {
		$now     = 1800000000;
		$checker = new WTUT_Checker( '7.2', array( '7.0', '7.1', '7.2' ), $now );

		$this->assertSame(
			WTUT_Checker::STATUS_UNTESTED,
			$checker->classify( '7.1', $now - 86400 )
		);
	}

	/**
	 * Test that missing tested-up-to data is unknown.
	 */
	public function test_classify_returns_unknown_when_tested_version_is_missing(): void {
		$checker = new WTUT_Checker( '7.2', array( '7.0', '7.1', '7.2' ) );

		$this->assertSame( WTUT_Checker::STATUS_UNKNOWN, $checker->classify( null ) );
	}

	/**
	 * Test that an older version is unknown when release history is unavailable.
	 */
	public function test_classify_returns_unknown_when_release_distance_cannot_be_calculated(): void {
		$checker = new WTUT_Checker( '7.2' );

		$this->assertSame( WTUT_Checker::STATUS_UNKNOWN, $checker->classify( '7.1' ) );
	}

	/**
	 * Test the status, reason and distance returned for each outcome.
	 *
	 * @dataProvider explain_provider
	 *
	 * @param string|null $tested   Tested version.
	 * @param int|null    $updated  Last updated timestamp.
	 * @param array       $expected Expected status, reason and distance.
	 */
	public function test_explain_returns_status_reason_and_distance( ?string $tested, ?int $updated, array $expected ): void {
		$checker = new WTUT_Checker( '7.2', array( '7.0', '7.1' ), 1800000000 );
		$result  = $checker->explain( $tested, $updated );

		$this->assertSame( $expected, array( $result['status'], $result['reason'], $result['distance'] ) );
	}

	/**
	 * Provide tested versions with the status, reason and distance they should produce.
	 *
	 * @return array[]
	 */
	public function explain_provider(): array {
		$stale = 1800000000 - WTUT_Checker::STALE_AFTER;

		return array(
			'meets the target'    => array( '7.2', null, array( WTUT_Checker::STATUS_OK, WTUT_Checker::REASON_TESTED, 0 ) ),
			'newer than target'   => array( '7.3', null, array( WTUT_Checker::STATUS_OK, WTUT_Checker::REASON_TESTED, 0 ) ),
			'one release behind'  => array( '7.1', null, array( WTUT_Checker::STATUS_UNTESTED, WTUT_Checker::REASON_ONE_BEHIND, 1 ) ),
			'one behind and old'  => array( '7.1', $stale, array( WTUT_Checker::STATUS_AT_RISK, WTUT_Checker::REASON_ONE_BEHIND_STALE, 1 ) ),
			'two releases behind' => array( '7.0', null, array( WTUT_Checker::STATUS_AT_RISK, WTUT_Checker::REASON_BEHIND, 2 ) ),
			'older than the list' => array( '6.9', null, array( WTUT_Checker::STATUS_AT_RISK, WTUT_Checker::REASON_BEHIND, 3 ) ),
			'no declaration'      => array( null, null, array( WTUT_Checker::STATUS_UNKNOWN, WTUT_Checker::REASON_NO_DECLARATION, null ) ),
			'invalid declaration' => array( 'soon', null, array( WTUT_Checker::STATUS_UNKNOWN, WTUT_Checker::REASON_NO_DECLARATION, null ) ),
		);
	}

	/**
	 * Test that an older declaration cannot be graded without release history.
	 */
	public function test_explain_is_unknown_without_release_history(): void {
		$checker = new WTUT_Checker( '7.2' );
		$result  = $checker->explain( '7.1' );

		$this->assertSame(
			array( WTUT_Checker::STATUS_UNKNOWN, WTUT_Checker::REASON_NO_HISTORY, null ),
			array( $result['status'], $result['reason'], $result['distance'] )
		);
	}

	/**
	 * Test that a result row carries the reason and distance.
	 */
	public function test_build_row_includes_the_reason_and_distance(): void {
		$transient = (object) array(
			'no_update' => array(
				'hello.php' => (object) array( 'tested' => '7.0' ),
			),
		);

		$checker = new WTUT_Checker( '7.2', array( '7.0', '7.1' ) );

		$row = $checker->build_row(
			'hello.php',
			array(
				'Name'    => 'Hello',
				'Version' => '1.7.2',
			),
			'/nonexistent',
			$transient
		);

		$this->assertSame( WTUT_Checker::STATUS_AT_RISK, $row['status'] );
		$this->assertSame( WTUT_Checker::REASON_BEHIND, $row['reason'] );
		$this->assertSame( 2, $row['distance'] );
		$this->assertSame( WTUT_Checker::SOURCE_TRANSIENT, $row['source'] );
		$this->assertSame( '7.0', $row['tested_up_to'] );
	}

	/**
	 * Test that a plugin without any declaration gets the no-declaration reason.
	 */
	public function test_build_row_without_a_declaration_is_unknown(): void {
		$checker = new WTUT_Checker( '7.2', array( '7.0', '7.1' ) );

		$row = $checker->build_row( 'x/x.php', array( 'Name' => 'X' ), '/nonexistent' );

		$this->assertSame( WTUT_Checker::STATUS_UNKNOWN, $row['status'] );
		$this->assertSame( WTUT_Checker::REASON_NO_DECLARATION, $row['reason'] );
		$this->assertNull( $row['distance'] );
		$this->assertSame( WTUT_Checker::SOURCE_NONE, $row['source'] );
		$this->assertSame( '', $row['tested_up_to'] );
	}
}
