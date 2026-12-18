<?php
/**
 * Tests for the WTUT_Release_Provider class.
 *
 * @package TestedUpTo
 */

use PHPUnit\Framework\TestCase;

/**
 * Tests the release provider's deterministic parsing and target-selection logic.
 *
 * These are unit tests and do not boot WordPress or make network requests.
 * The methods that use HTTP requests, transients, or site transients require
 * separate WordPress integration tests and are not covered by this class.
 */
class WTUT_Release_Provider_Test extends TestCase {

	/**
	 * Build a decoded version-check response from a list of offered versions.
	 *
	 * @param string[] $versions Offered version strings.
	 * @return array Decoded response with an "offers" list.
	 */
	private function offers_body( array $versions ): array {
		$offers = array();

		foreach ( $versions as $version ) {
			$offers[] = array(
				'response' => 'development',
				'version'  => $version,
			);
		}

		return array( 'offers' => $offers );
	}

	/**
	 * Test reading the response shape verified against WordPress.org.
	 */
	public function test_parse_prerelease_offer_reads_the_verified_response_shape(): void {
		$body = array(
			'offers' => array(
				array(
					'response' => 'development',
					'version'  => '7.2-RC4',
					'current'  => '7.2-RC4',
				),
				array(
					'response' => 'autoupdate',
					'version'  => '7.2-RC4',
					'current'  => '7.2-RC4',
				),
				array(
					'response' => 'latest',
					'version'  => '7.1.5',
					'current'  => '7.1.5',
				),
			),
		);

		$this->assertSame(
			array(
				'version' => '7.2',
				'stage'   => 'rc',
				'number'  => 4,
				'raw'     => '7.2-RC4',
			),
			WTUT_Release_Provider::parse_prerelease_offer( $body, '7.1.5' )
		);
	}

	/**
	 * Test that stable offers are not treated as pre-releases.
	 */
	public function test_parse_prerelease_offer_ignores_stable_offers(): void {
		$body = $this->offers_body( array( '7.1.5', '7.2' ) );

		$this->assertNull( WTUT_Release_Provider::parse_prerelease_offer( $body, '7.1.5' ) );
	}

	/**
	 * Test that a release candidate outranks a beta of the same release.
	 */
	public function test_parse_prerelease_offer_prefers_rc_over_beta(): void {
		$body   = $this->offers_body( array( '7.2-RC1', '7.2-beta3', '7.2-alpha-61234' ) );
		$result = WTUT_Release_Provider::parse_prerelease_offer( $body, '7.1.5' );

		$this->assertSame( 'rc', $result['stage'] );
		$this->assertSame( 1, $result['number'] );
	}

	/**
	 * Test that RC numbers are compared as numbers, not as text.
	 */
	public function test_parse_prerelease_offer_compares_rc_numbers_numerically(): void {
		$body   = $this->offers_body( array( '7.2-RC4', '7.2-RC10', '7.2-RC9' ) );
		$result = WTUT_Release_Provider::parse_prerelease_offer( $body, '7.1.5' );

		$this->assertSame( 10, $result['number'] );
	}

	/**
	 * Test that a pre-release of a newer release outranks a later stage of an older one.
	 */
	public function test_parse_prerelease_offer_prefers_the_newer_release_cycle(): void {
		$body   = $this->offers_body( array( '7.2-RC4', '7.3-beta1' ) );
		$result = WTUT_Release_Provider::parse_prerelease_offer( $body, '7.1.5' );

		$this->assertSame( '7.3', $result['version'] );
		$this->assertSame( 'beta', $result['stage'] );
	}

	/**
	 * Test that pre-releases of the installed or older releases are ignored.
	 */
	public function test_parse_prerelease_offer_ignores_prereleases_not_newer_than_installed(): void {
		$body = $this->offers_body( array( '7.1-RC1', '7.0-RC2' ) );

		$this->assertNull( WTUT_Release_Provider::parse_prerelease_offer( $body, '7.1.5' ) );
	}

	/**
	 * Test that unusable responses return null instead of failing.
	 *
	 * @dataProvider unusable_body_provider
	 *
	 * @param array $body Decoded response.
	 */
	public function test_parse_prerelease_offer_returns_null_for_unusable_responses( array $body ): void {
		$this->assertNull( WTUT_Release_Provider::parse_prerelease_offer( $body, '7.1.5' ) );
	}

	/**
	 * Provide responses that cannot contain a usable pre-release.
	 *
	 * @return array[]
	 */
	public function unusable_body_provider(): array {
		return array(
			'empty'       => array( array() ),
			'not a list'  => array( array( 'offers' => 'none' ) ),
			'empty list'  => array( array( 'offers' => array() ) ),
			'bad entries' => array(
				array(
					'offers' => array(
						'text',
						array( 'response' => 'latest' ),
						array( 'version' => 123 ),
					),
				),
			),
		);
	}

	/**
	 * Test that an invalid installed version returns null.
	 */
	public function test_parse_prerelease_offer_returns_null_for_invalid_installed_version(): void {
		$body = $this->offers_body( array( '7.2-RC4' ) );

		$this->assertNull( WTUT_Release_Provider::parse_prerelease_offer( $body, 'soon' ) );
	}

	/**
	 * Test development builds that carry no stage number.
	 */
	public function test_parse_prerelease_offer_handles_versions_without_a_number(): void {
		$body   = $this->offers_body( array( '7.3-alpha-61234' ) );
		$result = WTUT_Release_Provider::parse_prerelease_offer( $body, '7.2' );

		$this->assertSame( '7.3', $result['version'] );
		$this->assertSame( 'alpha', $result['stage'] );
		$this->assertSame( 0, $result['number'] );
	}

	/**
	 * Test that point releases collapse into one entry and the list is sorted.
	 */
	public function test_parse_release_history_reduces_deduplicates_and_sorts(): void {
		$body = array(
			'7.1.2' => 'latest',
			'6.9'   => 'outdated',
			'7.0'   => 'outdated',
			'6.9.1' => 'outdated',
			'7.1'   => 'latest',
			'6.9.2' => 'insecure',
		);

		$this->assertSame(
			array( '6.9', '7.0', '7.1' ),
			WTUT_Release_Provider::parse_release_history( $body )
		);
	}

	/**
	 * Test that releases are ordered by number, not alphabetically.
	 */
	public function test_parse_release_history_sorts_numerically(): void {
		$body = array(
			'10.0' => 'latest',
			'9.9'  => 'outdated',
			'9.10' => 'outdated',
		);

		$this->assertSame(
			array( '9.9', '9.10', '10.0' ),
			WTUT_Release_Provider::parse_release_history( $body )
		);
	}

	/**
	 * Test that pre-release and malformed keys are skipped.
	 */
	public function test_parse_release_history_skips_prereleases_and_invalid_keys(): void {
		$body = array(
			'7.1'     => 'latest',
			'7.2-RC4' => 'development',
			'nightly' => 'unknown',
			'7'       => 'broken',
		);

		$this->assertSame( array( '7.1' ), WTUT_Release_Provider::parse_release_history( $body ) );
	}

	/**
	 * Test that an empty response gives an empty list, meaning unknown history.
	 */
	public function test_parse_release_history_returns_an_empty_list_for_an_empty_response(): void {
		$this->assertSame( array(), WTUT_Release_Provider::parse_release_history( array() ) );
	}

	/**
	 * Test the estimated next release.
	 *
	 * @dataProvider estimate_provider
	 *
	 * @param string      $installed Installed version.
	 * @param string|null $expected  Expected estimate.
	 */
	public function test_estimate_next_release( string $installed, ?string $expected ): void {
		$this->assertSame( $expected, WTUT_Release_Provider::estimate_next_release( $installed ) );
	}

	/**
	 * Provide installed versions and their estimated next release.
	 *
	 * @return array[]
	 */
	public function estimate_provider(): array {
		return array(
			'minor'           => array( '7.1', '7.2' ),
			'patch release'   => array( '7.1.5', '7.2' ),
			'rollover at .9'  => array( '6.9', '7.0' ),
			'older rollover'  => array( '4.9.8', '5.0' ),
			'future rollover' => array( '7.9', '8.0' ),
			'invalid'         => array( 'soon', null ),
			'empty'           => array( '', null ),
		);
	}

	/**
	 * Test building the development cycle link.
	 */
	public function test_get_schedule_url_builds_the_development_cycle_link(): void {
		$this->assertSame( 'https://make.wordpress.org/core/7-2/', WTUT_Release_Provider::get_schedule_url( '7.2' ) );
		$this->assertSame( 'https://make.wordpress.org/core/7-2/', WTUT_Release_Provider::get_schedule_url( '7.2-RC4' ) );
		$this->assertSame( 'https://make.wordpress.org/core/7-0/', WTUT_Release_Provider::get_schedule_url( '7.0' ) );
	}

	/**
	 * Test the general link used when no release cycle is in progress.
	 */
	public function test_get_schedule_url_falls_back_to_the_core_blog(): void {
		$this->assertSame( 'https://make.wordpress.org/core/', WTUT_Release_Provider::get_schedule_url() );
		$this->assertSame( 'https://make.wordpress.org/core/', WTUT_Release_Provider::get_schedule_url( 'soon' ) );
	}

	/**
	 * Test that an explicit override wins and is labelled as explicit.
	 */
	public function test_resolve_target_uses_an_explicit_override(): void {
		$this->assertSame(
			array(
				'version'    => '7.3',
				'source'     => WTUT_Release_Provider::TARGET_EXPLICIT,
				'prerelease' => null,
			),
			WTUT_Release_Provider::resolve_target( '7.1.5', '7.3' )
		);
	}

	/**
	 * Test that an override is trimmed and reduced to major.minor.
	 */
	public function test_resolve_target_normalizes_and_trims_the_override(): void {
		$result = WTUT_Release_Provider::resolve_target( '7.1.5', ' 7.2-RC1 ' );

		$this->assertSame( '7.2', $result['version'] );
		$this->assertSame( WTUT_Release_Provider::TARGET_EXPLICIT, $result['source'] );
	}

	/**
	 * Test that checking against the current or an older release is allowed.
	 */
	public function test_resolve_target_allows_an_override_at_or_below_the_installed_version(): void {
		$this->assertSame( '7.1', WTUT_Release_Provider::resolve_target( '7.1.5', '7.1' )['version'] );
		$this->assertSame( '6.9', WTUT_Release_Provider::resolve_target( '7.1.5', '6.9' )['version'] );
	}

	/**
	 * Test that an invalid override is rejected instead of silently ignored.
	 */
	public function test_resolve_target_rejects_an_invalid_override(): void {
		$this->assertNull( WTUT_Release_Provider::resolve_target( '7.1.5', 'soon' ) );
	}

	/**
	 * Test that the target source names stay stable, because reports will store them.
	 */
	public function test_target_source_names_are_stable(): void {
		$this->assertSame( 'explicit', WTUT_Release_Provider::TARGET_EXPLICIT );
		$this->assertSame( 'prerelease', WTUT_Release_Provider::TARGET_PRERELEASE );
		$this->assertSame( 'estimated', WTUT_Release_Provider::TARGET_ESTIMATED );
	}
}
