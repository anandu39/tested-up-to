<?php
/**
 * Tests for the WTUT_Whats_New class.
 *
 * @package TestedUpTo
 */

use PHPUnit\Framework\TestCase;

/**
 * Tests when the "What's new" panel appears.
 */
class WTUT_Whats_New_Test extends TestCase {

	/**
	 * A version that has release notes.
	 *
	 * @var string
	 */
	private const WITH_NOTES = '1.0.0';

	/**
	 * Reset the stand-in WordPress functions before each test.
	 */
	protected function setUp(): void {
		parent::setUp();

		wtut_test_reset_stubs();
	}

	/**
	 * Test that a new install does not show the panel.
	 */
	public function test_a_fresh_install_does_not_show_the_panel(): void {
		$this->assertFalse( WTUT_Whats_New::should_show( self::WITH_NOTES ) );
	}

	/**
	 * Test that a new install records the running version straight away.
	 */
	public function test_a_fresh_install_records_the_running_version(): void {
		WTUT_Whats_New::should_show( self::WITH_NOTES );

		$this->assertSame( self::WITH_NOTES, get_option( WTUT_Whats_New::OPTION ) );
		$this->assertFalse( $GLOBALS['wtut_test_autoload'][ WTUT_Whats_New::OPTION ] );
	}

	/**
	 * Test that updating from an older version shows the panel.
	 */
	public function test_updating_from_an_older_version_shows_the_panel(): void {
		update_option( WTUT_Whats_New::OPTION, '0.9.0' );

		$this->assertTrue( WTUT_Whats_New::should_show( self::WITH_NOTES ) );
	}

	/**
	 * Test that closing the panel hides it.
	 */
	public function test_closing_the_panel_hides_it(): void {
		update_option( WTUT_Whats_New::OPTION, '0.9.0' );
		WTUT_Whats_New::dismiss( self::WITH_NOTES );

		$this->assertFalse( WTUT_Whats_New::should_show( self::WITH_NOTES ) );
		$this->assertSame( self::WITH_NOTES, get_option( WTUT_Whats_New::OPTION ) );
	}

	/**
	 * Test that a version without notes does not show the panel.
	 */
	public function test_a_version_without_notes_does_not_show_the_panel(): void {
		update_option( WTUT_Whats_New::OPTION, self::WITH_NOTES );

		$this->assertFalse( WTUT_Whats_New::should_show( '9.9.9' ) );
	}

	/**
	 * Test that a damaged saved value is treated as a fresh install.
	 */
	public function test_a_damaged_saved_value_is_treated_as_a_fresh_install(): void {
		update_option( WTUT_Whats_New::OPTION, array( 'broken' ) );

		$this->assertFalse( WTUT_Whats_New::should_show( self::WITH_NOTES ) );
		$this->assertSame( self::WITH_NOTES, get_option( WTUT_Whats_New::OPTION ) );
	}

	/**
	 * Test that the filter can switch the panel off.
	 */
	public function test_the_filter_can_hide_the_panel(): void {
		update_option( WTUT_Whats_New::OPTION, '0.9.0' );
		add_filter(
			'wtut_show_whats_new',
			function () {
				return false;
			}
		);

		$this->assertFalse( WTUT_Whats_New::should_show( self::WITH_NOTES ) );
	}

	/**
	 * Test that the filter can show the panel again for testing.
	 */
	public function test_the_filter_can_show_the_panel(): void {
		update_option( WTUT_Whats_New::OPTION, self::WITH_NOTES );
		add_filter(
			'wtut_show_whats_new',
			function () {
				return true;
			}
		);

		$this->assertTrue( WTUT_Whats_New::should_show( self::WITH_NOTES ) );
	}

	/**
	 * Test the details given to the admin screen when the panel is due.
	 */
	public function test_for_screen_describes_the_panel(): void {
		update_option( WTUT_Whats_New::OPTION, '0.9.0' );

		$screen = WTUT_Whats_New::for_screen( self::WITH_NOTES );

		$this->assertTrue( $screen['show'] );
		$this->assertSame( self::WITH_NOTES, $screen['version'] );
		$this->assertNotEmpty( $screen['title'] );
		$this->assertNotEmpty( $screen['items'] );
	}

	/**
	 * Test the details given to the admin screen when there are no notes.
	 */
	public function test_for_screen_is_empty_for_a_version_without_notes(): void {
		update_option( WTUT_Whats_New::OPTION, '0.9.0' );

		$screen = WTUT_Whats_New::for_screen( '9.9.9' );

		$this->assertFalse( $screen['show'] );
		$this->assertSame( '', $screen['title'] );
		$this->assertSame( array(), $screen['items'] );
	}

	/**
	 * Test that every release note is complete.
	 */
	public function test_every_release_note_has_a_title_and_items_with_text(): void {
		foreach ( WTUT_Whats_New::get_notes() as $version => $note ) {
			$this->assertNotEmpty( $note['title'], $version );
			$this->assertNotEmpty( $note['items'], $version );

			foreach ( $note['items'] as $item ) {
				$this->assertNotEmpty( $item['title'], $version );
				$this->assertNotEmpty( $item['text'], $version );
			}
		}
	}

	/**
	 * Test that the running version always has notes, so an update is explained.
	 */
	public function test_notes_exist_for_the_first_release(): void {
		$this->assertArrayHasKey( '1.0.0', WTUT_Whats_New::get_notes() );
	}

	/**
	 * Test that deleting removes the saved version.
	 */
	public function test_delete_removes_the_saved_version(): void {
		update_option( WTUT_Whats_New::OPTION, self::WITH_NOTES );
		WTUT_Whats_New::delete();

		$this->assertFalse( get_option( WTUT_Whats_New::OPTION ) );
	}
}
