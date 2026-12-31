<?php
/**
 * Tests for the WTUT_Next_Step class.
 *
 * @package TestedUpTo
 */

use PHPUnit\Framework\TestCase;

/**
 * Tests the "what to do next" suggestions and the WordPress.org links.
 */
class WTUT_Next_Step_Test extends TestCase {

	/**
	 * Reset the stand-in WordPress functions before each test.
	 */
	protected function setUp(): void {
		parent::setUp();

		wtut_test_reset_stubs();
	}

	/**
	 * Test that a plugin that is fine needs no suggestion.
	 */
	public function test_describe_gives_nothing_for_an_ok_plugin(): void {
		$this->assertNull( WTUT_Next_Step::describe( WTUT_Checker::STATUS_OK, WTUT_Updater::ACTION_NONE, 'akismet' ) );
	}

	/**
	 * Provide each non-OK status.
	 *
	 * @return array[] Named cases.
	 */
	public static function provide_statuses_that_need_attention(): array {
		return array(
			'at risk'  => array( WTUT_Checker::STATUS_AT_RISK ),
			'untested' => array( WTUT_Checker::STATUS_UNTESTED ),
			'unknown'  => array( WTUT_Checker::STATUS_UNKNOWN ),
		);
	}

	/**
	 * Test that a ready update is the answer, whatever the status.
	 *
	 * @dataProvider provide_statuses_that_need_attention
	 *
	 * @param string $status Status.
	 */
	public function test_describe_points_to_the_update_button_when_an_update_is_ready( string $status ): void {
		$result = WTUT_Next_Step::describe( $status, WTUT_Updater::ACTION_UPDATE, 'akismet' );

		$this->assertStringContainsString( 'Update button', $result['text'] );
		$this->assertSame( array(), $result['links'] );
	}

	/**
	 * Provide the three statuses with the kind of link each should get.
	 *
	 * @return array[] Named cases: status, slug, and the expected link address or null.
	 */
	public static function provide_links(): array {
		return array(
			'at risk, on WordPress.org'     => array( WTUT_Checker::STATUS_AT_RISK, 'akismet', 'https://wordpress.org/support/plugin/akismet/' ),
			'untested, on WordPress.org'    => array( WTUT_Checker::STATUS_UNTESTED, 'akismet', 'https://wordpress.org/support/plugin/akismet/' ),
			'unknown, on WordPress.org'     => array( WTUT_Checker::STATUS_UNKNOWN, 'akismet', 'https://wordpress.org/plugins/akismet/' ),
			'at risk, not on WordPress.org' => array( WTUT_Checker::STATUS_AT_RISK, '', null ),
			'untested, elsewhere'           => array( WTUT_Checker::STATUS_UNTESTED, '', null ),
			'unknown, elsewhere'            => array( WTUT_Checker::STATUS_UNKNOWN, '', null ),
		);
	}

	/**
	 * Test the link given for each status, and that none is given without a slug.
	 *
	 * @dataProvider provide_links
	 *
	 * @param string      $status   Status.
	 * @param string      $slug     WordPress.org slug.
	 * @param string|null $expected Expected link address, or null for no link.
	 */
	public function test_describe_links_to_wordpress_org_only_when_the_plugin_is_there( string $status, string $slug, ?string $expected ): void {
		$result = WTUT_Next_Step::describe( $status, WTUT_Updater::ACTION_NONE, $slug );

		$this->assertNotEmpty( $result['text'] );

		if ( null === $expected ) {
			$this->assertSame( array(), $result['links'] );
			return;
		}

		$this->assertCount( 1, $result['links'] );
		$this->assertSame( $expected, $result['links'][0]['url'] );
		$this->assertNotEmpty( $result['links'][0]['label'] );
	}

	/**
	 * Test that the wording changes when there is no support page to point to.
	 */
	public function test_describe_does_not_mention_a_support_page_without_one(): void {
		$with    = WTUT_Next_Step::describe( WTUT_Checker::STATUS_AT_RISK, WTUT_Updater::ACTION_NONE, 'akismet' );
		$without = WTUT_Next_Step::describe( WTUT_Checker::STATUS_AT_RISK, WTUT_Updater::ACTION_NONE, '' );

		$this->assertStringContainsString( 'support page', $with['text'] );
		$this->assertStringNotContainsString( 'support page', $without['text'] );
	}

	/**
	 * Test that the slug is read from a pending update.
	 */
	public function test_find_wporg_slug_reads_a_pending_update(): void {
		$transient = (object) array(
			'response' => array(
				'akismet/akismet.php' => (object) array(
					'id'   => 'w.org/plugins/akismet',
					'slug' => 'akismet',
				),
			),
		);

		$this->assertSame( 'akismet', WTUT_Next_Step::find_wporg_slug( $transient, 'akismet/akismet.php' ) );
	}

	/**
	 * Test that the slug is read from the list of plugins with no update.
	 */
	public function test_find_wporg_slug_reads_the_no_update_list(): void {
		$transient = array(
			'no_update' => array(
				'hello.php' => array(
					'id'   => 'w.org/plugins/hello-dolly',
					'slug' => 'hello-dolly',
				),
			),
		);

		$this->assertSame( 'hello-dolly', WTUT_Next_Step::find_wporg_slug( $transient, 'hello.php' ) );
	}

	/**
	 * Test that the slug is taken from the id when no slug field is given.
	 */
	public function test_find_wporg_slug_falls_back_to_the_id(): void {
		$transient = array(
			'response' => array(
				'a/a.php' => array( 'id' => 'w.org/some-plugin' ),
			),
		);

		$this->assertSame( 'some-plugin', WTUT_Next_Step::find_wporg_slug( $transient, 'a/a.php' ) );
	}

	/**
	 * Provide update data that must give no slug.
	 *
	 * @return array[] Named cases.
	 */
	public static function provide_data_without_a_slug(): array {
		return array(
			'no data at all'               => array( false ),
			'null'                         => array( null ),
			'plugin not listed'            => array( array( 'response' => array() ) ),
			'plugin from outside the repo' => array(
				array(
					'response' => array(
						'p/p.php' => array(
							'id'   => 'example.com/p',
							'slug' => 'p',
						),
					),
				),
			),
			'entry with no id'             => array( array( 'response' => array( 'p/p.php' => array( 'slug' => 'p' ) ) ) ),
			'slug with a path in it'       => array(
				array(
					'response' => array(
						'p/p.php' => array(
							'id'   => 'w.org/plugins/p',
							'slug' => '../../admin',
						),
					),
				),
			),
			'slug with a space'            => array(
				array(
					'response' => array(
						'p/p.php' => array(
							'id'   => 'w.org/plugins/p',
							'slug' => 'bad slug',
						),
					),
				),
			),
			'slug in capitals'             => array(
				array(
					'response' => array(
						'p/p.php' => array(
							'id'   => 'w.org/plugins/p',
							'slug' => 'Bad',
						),
					),
				),
			),
			'slug ending in a new line'    => array(
				array(
					'response' => array(
						'p/p.php' => array(
							'id'   => 'w.org/plugins/p',
							'slug' => "akismet\n",
						),
					),
				),
			),
		);
	}

	/**
	 * Test that no slug is given when the data is missing or the slug is not safe for a link.
	 *
	 * @dataProvider provide_data_without_a_slug
	 *
	 * @param mixed $transient Update data.
	 */
	public function test_find_wporg_slug_gives_nothing_for_missing_or_unsafe_data( $transient ): void {
		$this->assertSame( '', WTUT_Next_Step::find_wporg_slug( $transient, 'p/p.php' ) );
	}

	/**
	 * Test that a pending update takes precedence over the no-update list.
	 */
	public function test_find_wporg_slug_prefers_the_pending_update(): void {
		$transient = array(
			'response'  => array( 'p/p.php' => array( 'id' => 'w.org/plugins/from-response' ) ),
			'no_update' => array( 'p/p.php' => array( 'id' => 'w.org/plugins/from-no-update' ) ),
		);

		$this->assertSame( 'from-response', WTUT_Next_Step::find_wporg_slug( $transient, 'p/p.php' ) );
	}

	/**
	 * Test that build() joins the slug lookup and the wording.
	 */
	public function test_build_uses_the_slug_found_in_the_update_data(): void {
		$transient = array(
			'no_update' => array( 'akismet/akismet.php' => array( 'id' => 'w.org/plugins/akismet' ) ),
		);

		$result = WTUT_Next_Step::build( WTUT_Checker::STATUS_UNTESTED, WTUT_Updater::ACTION_NONE, 'akismet/akismet.php', $transient );

		$this->assertSame( 'https://wordpress.org/support/plugin/akismet/', $result['links'][0]['url'] );
	}
}
