<?php
/**
 * Tests for the WTUT_Notices class.
 *
 * @package TestedUpTo
 */

use PHPUnit\Framework\TestCase;

/**
 * Tests when the review banner appears and how each button hides it.
 */
class WTUT_Notices_Test extends TestCase {

	/**
	 * A fixed moment to start from.
	 *
	 * @var int
	 */
	private const START = 1800000000;

	/**
	 * Reset the stand-in WordPress functions before each test.
	 */
	protected function setUp(): void {
		parent::setUp();

		wtut_test_reset_stubs();
	}

	/**
	 * Get the days as seconds.
	 *
	 * @param int $days Number of days.
	 * @return int Seconds.
	 */
	private function days( int $days ): int {
		return $days * DAY_IN_SECONDS;
	}

	/**
	 * Test that the install time is saved the first time the state is read.
	 */
	public function test_it_records_the_install_time_on_first_use(): void {
		$state = WTUT_Notices::get_state( self::START );

		$this->assertSame( self::START, $state['installed_at'] );
		$this->assertSame( self::START, get_option( WTUT_Notices::OPTION )['installed_at'] );
	}

	/**
	 * Test that the saved state is not loaded on every page.
	 */
	public function test_it_does_not_load_the_state_on_every_page(): void {
		WTUT_Notices::get_state( self::START );

		$this->assertFalse( $GLOBALS['wtut_test_autoload'][ WTUT_Notices::OPTION ] );
	}

	/**
	 * Test that the install time is not changed by later reads.
	 */
	public function test_it_keeps_the_original_install_time(): void {
		WTUT_Notices::get_state( self::START );
		$state = WTUT_Notices::get_state( self::START + $this->days( 30 ) );

		$this->assertSame( self::START, $state['installed_at'] );
	}

	/**
	 * Test that the banner needs at least one scan.
	 */
	public function test_it_is_hidden_until_a_scan_has_run(): void {
		WTUT_Notices::get_state( self::START );

		$this->assertFalse( WTUT_Notices::should_show( false, self::START + $this->days( 30 ) ) );
	}

	/**
	 * Test that the banner waits a week after install.
	 */
	public function test_it_is_hidden_for_the_first_week(): void {
		WTUT_Notices::get_state( self::START );

		$this->assertFalse( WTUT_Notices::should_show( true, self::START + $this->days( 7 ) - 1 ) );
	}

	/**
	 * Test that the banner appears after a week and a scan.
	 */
	public function test_it_is_shown_after_a_week_and_a_scan(): void {
		WTUT_Notices::get_state( self::START );

		$this->assertTrue( WTUT_Notices::should_show( true, self::START + $this->days( 7 ) ) );
	}

	/**
	 * Test that Skip hides the banner for a week.
	 */
	public function test_skip_hides_the_banner_for_seven_days(): void {
		WTUT_Notices::get_state( self::START );
		$now = self::START + $this->days( 10 );

		$this->assertTrue( WTUT_Notices::dismiss( WTUT_Notices::ACTION_SKIP, $now ) );
		$this->assertFalse( WTUT_Notices::should_show( true, $now + $this->days( 7 ) - 1 ) );
		$this->assertTrue( WTUT_Notices::should_show( true, $now + $this->days( 7 ) ) );
	}

	/**
	 * Test that No hides the banner for ninety days.
	 */
	public function test_no_hides_the_banner_for_ninety_days(): void {
		WTUT_Notices::get_state( self::START );
		$now = self::START + $this->days( 10 );

		$this->assertTrue( WTUT_Notices::dismiss( WTUT_Notices::ACTION_NO, $now ) );
		$this->assertFalse( WTUT_Notices::should_show( true, $now + $this->days( 90 ) - 1 ) );
		$this->assertTrue( WTUT_Notices::should_show( true, $now + $this->days( 90 ) ) );
	}

	/**
	 * Test that Yes and Never hide the banner for good.
	 */
	public function test_yes_and_never_hide_the_banner_for_good(): void {
		foreach ( array( WTUT_Notices::ACTION_YES, WTUT_Notices::ACTION_NEVER ) as $action ) {
			wtut_test_reset_stubs();
			WTUT_Notices::get_state( self::START );

			$this->assertTrue( WTUT_Notices::dismiss( $action, self::START + $this->days( 10 ) ), $action );
			$this->assertFalse( WTUT_Notices::should_show( true, self::START + $this->days( 5000 ) ), $action );
		}
	}

	/**
	 * Test that an unknown choice is refused and saves nothing new.
	 */
	public function test_an_unknown_choice_is_refused(): void {
		WTUT_Notices::get_state( self::START );
		$before = get_option( WTUT_Notices::OPTION );

		$this->assertFalse( WTUT_Notices::dismiss( 'later', self::START ) );
		$this->assertSame( $before, get_option( WTUT_Notices::OPTION ) );
	}

	/**
	 * Test that making a choice keeps the install time.
	 */
	public function test_a_choice_keeps_the_install_time(): void {
		WTUT_Notices::get_state( self::START );
		WTUT_Notices::dismiss( WTUT_Notices::ACTION_SKIP, self::START + $this->days( 9 ) );

		$this->assertSame( self::START, get_option( WTUT_Notices::OPTION )['installed_at'] );
	}

	/**
	 * Test that a damaged saved value is ignored.
	 */
	public function test_a_damaged_saved_value_is_ignored(): void {
		update_option( WTUT_Notices::OPTION, 'not an array' );

		$state = WTUT_Notices::get_state( self::START );

		$this->assertSame( self::START, $state['installed_at'] );
		$this->assertFalse( $state['dismissed'] );
	}

	/**
	 * Test that the filter can switch the banner off.
	 */
	public function test_the_show_filter_can_hide_the_banner(): void {
		WTUT_Notices::get_state( self::START );
		add_filter(
			'wtut_show_review_notice',
			function () {
				return false;
			}
		);

		$this->assertFalse( WTUT_Notices::should_show( true, self::START + $this->days( 30 ) ) );
	}

	/**
	 * Test that the filter is given the saved state.
	 */
	public function test_the_show_filter_receives_the_saved_state(): void {
		WTUT_Notices::get_state( self::START );
		$received = null;

		add_filter(
			'wtut_show_review_notice',
			function ( $show, $state ) use ( &$received ) {
				$received = $state;

				return $show;
			}
		);

		WTUT_Notices::should_show( true, self::START + $this->days( 30 ) );

		$this->assertSame( self::START, $received['installed_at'] );
	}

	/**
	 * Test that the days filter can show the banner straight after a scan.
	 */
	public function test_the_days_filter_can_remove_the_wait(): void {
		WTUT_Notices::get_state( self::START );
		add_filter(
			'wtut_review_notice_days',
			function () {
				return 0;
			}
		);

		$this->assertTrue( WTUT_Notices::should_show( true, self::START ) );
	}

	/**
	 * Test that a negative number of days is treated as none.
	 */
	public function test_a_negative_days_value_is_treated_as_zero(): void {
		WTUT_Notices::get_state( self::START );
		add_filter(
			'wtut_review_notice_days',
			function () {
				return -30;
			}
		);

		$this->assertTrue( WTUT_Notices::should_show( true, self::START ) );
		$this->assertFalse( WTUT_Notices::should_show( false, self::START ) );
	}

	/**
	 * Test the details given to the admin screen.
	 */
	public function test_for_screen_gives_the_review_address(): void {
		$screen = WTUT_Notices::for_screen( true );

		$this->assertSame( WTUT_Notices::REVIEW_URL, $screen['url'] );
		$this->assertFalse( $screen['show'] );
	}

	/**
	 * Test that the review address points at this plugin's review form on WordPress.org.
	 */
	public function test_the_review_address_is_on_wordpress_org(): void {
		$this->assertStringStartsWith( 'https://wordpress.org/support/plugin/tested-up-to/reviews/', WTUT_Notices::REVIEW_URL );
	}

	/**
	 * Test that deleting removes the saved state.
	 */
	public function test_delete_removes_the_saved_state(): void {
		WTUT_Notices::get_state( self::START );
		WTUT_Notices::delete();

		$this->assertFalse( get_option( WTUT_Notices::OPTION ) );
	}
}
