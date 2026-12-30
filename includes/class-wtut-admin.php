<?php
/**
 * Admin screen class.
 *
 * @package TestedUpTo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the Tools > Tested Up To screen.
 *
 * The screen only reads the newest stored scan, so opening it never makes a
 * network request. A scan runs when the person presses "Scan now", through
 * the same WTUT_Scanner the WP-CLI command uses.
 */
class WTUT_Admin {

	public const PAGE_SLUG = 'tested-up-to';
	public const ACTION    = 'wtut_scan';

	/**
	 * Hook suffix of the screen, used to load styles only there.
	 *
	 * @var string
	 */
	private static $hook_suffix = '';

	/**
	 * Connect the screen to WordPress.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_scan' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . WTUT_PLUGIN_BASENAME, array( __CLASS__, 'add_action_link' ) );
	}

	/**
	 * Get the capability needed to see the screen and run a scan.
	 *
	 * @return string Capability name.
	 */
	public static function capability(): string {
		/**
		 * Filters the capability needed to use the Tested Up To screen.
		 *
		 * @param string $capability Default update_plugins.
		 */
		return (string) apply_filters( 'wtut_capability', 'update_plugins' );
	}

	/**
	 * Get the URL of the screen.
	 *
	 * @param array $args Extra query arguments.
	 * @return string URL.
	 */
	public static function page_url( array $args = array() ): string {
		return add_query_arg(
			array_merge( array( 'page' => self::PAGE_SLUG ), $args ),
			admin_url( 'tools.php' )
		);
	}

	/**
	 * Add the menu item under Tools.
	 */
	public static function add_menu(): void {
		$suffix = add_management_page(
			__( 'Tested Up To', 'tested-up-to' ),
			__( 'Tested Up To', 'tested-up-to' ),
			self::capability(),
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);

		self::$hook_suffix = is_string( $suffix ) ? $suffix : '';
	}

	/**
	 * Add a "Report" link to the plugin's row on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array Links with the report link first.
	 */
	public static function add_action_link( $links ): array {
		$links = is_array( $links ) ? $links : array();

		if ( current_user_can( self::capability() ) ) {
			array_unshift(
				$links,
				'<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Report', 'tested-up-to' ) . '</a>'
			);
		}

		return $links;
	}

	/**
	 * Get the details of the built React screen, when it can run here.
	 *
	 * The build is produced by `npm run build`. The screen is only used when
	 * the build exists and every script it needs is available in this
	 * WordPress. An older WordPress that lacks one of them would otherwise load
	 * the page but never start the app, leaving a blank screen. In those cases
	 * the classic PHP screen is shown instead, so the page always works.
	 *
	 * @return array|null Array with dependencies and version from the build, or
	 *                    null when the classic screen should be used.
	 */
	private static function get_react_assets(): ?array {
		/**
		 * Filters whether to show the classic PHP screen instead of the React screen.
		 *
		 * Useful for debugging, or when another plugin breaks the React screen.
		 *
		 * @param bool $use_classic Default false.
		 */
		if ( apply_filters( 'wtut_use_classic_screen', false ) ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only switches which screen is displayed.
		if ( isset( $_GET['wtut_classic'] ) ) {
			return null;
		}

		if ( ! is_readable( WTUT_PLUGIN_DIR . 'build/index.js' ) || ! is_readable( WTUT_PLUGIN_DIR . 'build/index.asset.php' ) ) {
			return null;
		}

		$asset = include WTUT_PLUGIN_DIR . 'build/index.asset.php';

		if ( ! is_array( $asset ) || ! isset( $asset['dependencies'], $asset['version'] ) || ! is_array( $asset['dependencies'] ) ) {
			return null;
		}

		foreach ( $asset['dependencies'] as $handle ) {
			if ( ! wp_script_is( (string) $handle, 'registered' ) ) {
				return null;
			}
		}

		return $asset;
	}

	/**
	 * Add the screen's scripts and styles, only on the screen itself.
	 *
	 * @param string $hook Hook suffix of the current admin screen.
	 */
	public static function enqueue_assets( $hook ): void {
		if ( '' === self::$hook_suffix || self::$hook_suffix !== $hook ) {
			return;
		}

		$asset = self::get_react_assets();

		if ( null === $asset ) {
			wp_register_style( 'wtut-admin', false, array(), WTUT_VERSION );
			wp_enqueue_style( 'wtut-admin' );
			wp_add_inline_style( 'wtut-admin', self::get_css() );

			return;
		}

		$plugin_file = WTUT_PLUGIN_DIR . 'tested-up-to.php';

		// The standard WordPress component styles, so the screen matches the rest of the admin.
		wp_enqueue_style( 'wp-components' );

		if ( is_readable( WTUT_PLUGIN_DIR . 'build/style-index.css' ) ) {
			wp_enqueue_style(
				'wtut-app',
				plugins_url( 'build/style-index.css', $plugin_file ),
				array( 'wp-components' ),
				(string) $asset['version']
			);
			wp_style_add_data( 'wtut-app', 'rtl', 'replace' );
		}

		wp_enqueue_script(
			'wtut-app',
			plugins_url( 'build/index.js', $plugin_file ),
			$asset['dependencies'],
			(string) $asset['version'],
			true
		);
		wp_set_script_translations( 'wtut-app', 'tested-up-to', WTUT_PLUGIN_DIR . 'languages' );
	}

	/**
	 * Handle the "Scan now" form.
	 */
	public static function handle_scan(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die(
				esc_html__( 'You do not have permission to run a scan.', 'tested-up-to' ),
				'',
				array( 'response' => 403 )
			);
		}

		check_admin_referer( self::ACTION );

		$override   = isset( $_POST['wtut_target'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['wtut_target'] ) ) ) : '';
		$include_mu = ! empty( $_POST['wtut_include_mu'] );
		$refresh    = ! empty( $_POST['wtut_refresh'] );

		if ( '' !== $override && null === WTUT_Checker::normalize_version( $override ) ) {
			self::redirect( 'invalid-target' );
		}

		$target_info = WTUT_Release_Provider::resolve_target( get_bloginfo( 'version' ), $override );

		if ( null === $target_info ) {
			self::redirect( 'no-target' );
		}

		try {
			( new WTUT_Scanner() )->scan( $target_info['version'], $include_mu, $refresh, $target_info['source'] );
		} catch ( \RuntimeException $e ) {
			self::redirect( 'busy' );
		} catch ( \InvalidArgumentException $e ) {
			self::redirect( 'invalid-target' );
		}

		self::redirect( 'scanned' );
	}

	/**
	 * Go back to the screen with a notice code, and stop.
	 *
	 * @param string $code Notice code, one of the keys of get_notices().
	 */
	private static function redirect( string $code ): void {
		wp_safe_redirect( self::page_url( array( 'wtut_notice' => $code ) ) );
		exit;
	}

	/**
	 * Get the notices the screen can show.
	 *
	 * @return array[] Notice text and type, keyed by notice code.
	 */
	private static function get_notices(): array {
		return array(
			'scanned'        => array(
				'type' => 'success',
				'text' => __( 'Scan complete.', 'tested-up-to' ),
			),
			'busy'           => array(
				'type' => 'warning',
				'text' => __( 'A scan is already running. Please try again in a minute.', 'tested-up-to' ),
			),
			'invalid-target' => array(
				'type' => 'error',
				'text' => __( 'That is not a valid WordPress version. Use a version such as 7.2 or 7.2-RC1.', 'tested-up-to' ),
			),
			'no-target'      => array(
				'type' => 'error',
				'text' => __( 'Could not work out which WordPress version to check against. Please enter one.', 'tested-up-to' ),
			),
		);
	}

	/**
	 * Get the label of a status.
	 *
	 * @param string $status One of the WTUT_Checker::STATUS_* values.
	 * @return string Label.
	 */
	public static function status_label( string $status ): string {
		switch ( $status ) {
			case WTUT_Checker::STATUS_OK:
				return __( 'OK', 'tested-up-to' );
			case WTUT_Checker::STATUS_UNTESTED:
				return __( 'Untested', 'tested-up-to' );
			case WTUT_Checker::STATUS_AT_RISK:
				return __( 'At risk', 'tested-up-to' );
			default:
				return __( 'Unknown', 'tested-up-to' );
		}
	}

	/**
	 * Get the label of a plugin scope.
	 *
	 * @param string $scope One of the WTUT_Plugin_Discovery::SCOPE_* values.
	 * @return string Label.
	 */
	public static function scope_label( string $scope ): string {
		switch ( $scope ) {
			case WTUT_Plugin_Discovery::SCOPE_NETWORK:
				return __( 'Network', 'tested-up-to' );
			case WTUT_Plugin_Discovery::SCOPE_MU:
				return __( 'Must-use', 'tested-up-to' );
			default:
				return __( 'Active', 'tested-up-to' );
		}
	}

	/**
	 * Explain a result in plain words.
	 *
	 * @param array  $row    Result row with reason and distance.
	 * @param string $target Target version of the scan.
	 * @return string Explanation.
	 */
	public static function reason_text( array $row, string $target ): string {
		$reason   = isset( $row['reason'] ) ? (string) $row['reason'] : '';
		$distance = isset( $row['distance'] ) ? (int) $row['distance'] : 0;

		switch ( $reason ) {
			case WTUT_Checker::REASON_TESTED:
				/* translators: %s: WordPress version. */
				return sprintf( __( 'Declares support for WordPress %s or newer.', 'tested-up-to' ), $target );
			case WTUT_Checker::REASON_ONE_BEHIND:
				/* translators: %s: WordPress version. */
				return sprintf( __( 'Last tested with the release before %s.', 'tested-up-to' ), $target );
			case WTUT_Checker::REASON_ONE_BEHIND_STALE:
				return __( 'One release behind, and the plugin has not been updated for two years or more.', 'tested-up-to' );
			case WTUT_Checker::REASON_BEHIND:
				return sprintf(
					/* translators: 1: number of releases, 2: WordPress version. */
					_n( '%1$d release behind %2$s.', '%1$d releases behind %2$s.', $distance, 'tested-up-to' ),
					$distance,
					$target
				);
			case WTUT_Checker::REASON_NO_HISTORY:
				return __( 'Behind the target, but the WordPress release list is unavailable, so the distance is unknown.', 'tested-up-to' );
			default:
				return __( 'No "Tested up to" version found in the plugin\'s readme or update data.', 'tested-up-to' );
		}
	}

	/**
	 * Describe where the target version came from.
	 *
	 * @param string $source One of the WTUT_Release_Provider::TARGET_* values, or empty.
	 * @return string Description, or an empty string when the source is not known.
	 */
	public static function target_source_text( string $source ): string {
		switch ( $source ) {
			case WTUT_Release_Provider::TARGET_ESTIMATED:
				return __( 'estimated: no beta or release candidate is available yet', 'tested-up-to' );
			case WTUT_Release_Provider::TARGET_RELEASED:
				return __( 'already released and available as an update', 'tested-up-to' );
			case WTUT_Release_Provider::TARGET_PRERELEASE:
				return __( 'from the current beta or release candidate', 'tested-up-to' );
			case WTUT_Release_Provider::TARGET_EXPLICIT:
				return __( 'chosen by you', 'tested-up-to' );
			default:
				return '';
		}
	}

	/**
	 * Print the screen.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'tested-up-to' ), '', array( 'response' => 403 ) );
		}

		if ( null !== self::get_react_assets() ) {
			self::render_react_page();

			return;
		}

		$result = WTUT_Scanner::get_last_result();

		echo '<div class="wrap wtut-wrap">';
		echo '<h1>' . esc_html__( 'Tested Up To', 'tested-up-to' ) . '</h1>';

		self::render_notice();

		if ( WTUT_Scanner::is_running() ) {
			echo '<div class="notice notice-info"><p>' . esc_html__( 'A scan is running right now.', 'tested-up-to' ) . '</p></div>';
		}

		if ( null === $result ) {
			echo '<p>' . esc_html__( 'No scan has been run yet. Press "Scan now" to check your active plugins against the next WordPress release.', 'tested-up-to' ) . '</p>';
			self::render_scan_form();
			echo '</div>';

			return;
		}

		self::render_summary( $result );
		self::render_cards( $result );
		self::render_scan_form();
		self::render_table( $result );

		echo '<p class="description">' . esc_html__( '"Tested up to" is the version declared by the plugin author. It is not proof that a plugin works or does not work with that release.', 'tested-up-to' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Print the page that the React app takes over.
	 *
	 * The placeholder text is what shows for a moment while the script loads.
	 * The app replaces it once it starts.
	 */
	private static function render_react_page(): void {
		echo '<div class="wrap wtut-wrap">';
		echo '<h1>' . esc_html__( 'Tested Up To', 'tested-up-to' ) . '</h1>';
		echo '<div id="wtut-app"><p>' . esc_html__( 'Loading…', 'tested-up-to' ) . '</p></div>';
		echo '<noscript><p>' . esc_html__( 'This screen needs JavaScript. Turn it on in your browser, or run "wp tested-up-to check" from the command line.', 'tested-up-to' ) . '</p></noscript>';
		echo '</div>';
	}

	/**
	 * Print the notice named in the URL, if it is a known one.
	 */
	private static function render_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks a fixed message to display.
		$code    = isset( $_GET['wtut_notice'] ) ? sanitize_key( wp_unslash( $_GET['wtut_notice'] ) ) : '';
		$notices = self::get_notices();

		if ( '' === $code || ! isset( $notices[ $code ] ) ) {
			return;
		}

		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $notices[ $code ]['type'] ),
			esc_html( $notices[ $code ]['text'] )
		);
	}

	/**
	 * Print the line that says what was scanned and when.
	 *
	 * @param array $result Scan result.
	 */
	private static function render_summary( array $result ): void {
		$source  = self::target_source_text( isset( $result['target_source'] ) ? (string) $result['target_source'] : '' );
		$target  = esc_html( (string) $result['target'] );
		$when_ts = strtotime( $result['scanned_at'] . ' UTC' );
		$when    = false === $when_ts
			? ''
			: sprintf(
				/* translators: 1: date and time, 2: how long ago, such as "5 minutes". */
				__( '%1$s (%2$s ago)', 'tested-up-to' ),
				get_date_from_gmt( $result['scanned_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
				human_time_diff( $when_ts )
			);

		echo '<p class="wtut-summary">';
		printf(
			/* translators: %s: WordPress version, in bold. */
			esc_html__( 'Checked against WordPress %s', 'tested-up-to' ),
			'<strong>' . $target . '</strong>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		);

		if ( '' !== $source ) {
			echo ' <span class="wtut-muted">(' . esc_html( $source ) . ')</span>';
		}

		if ( '' !== $when ) {
			echo '<br /><span class="wtut-muted">' . esc_html(
				sprintf(
					/* translators: %s: date and time of the scan. */
					__( 'Last scan: %s', 'tested-up-to' ),
					$when
				)
			) . '</span>';
		}

		echo '</p>';
	}

	/**
	 * Print the four count cards.
	 *
	 * @param array $result Scan result.
	 */
	private static function render_cards( array $result ): void {
		$counts = WTUT_Scanner::count_by_status( $result );

		echo '<div class="wtut-cards">';

		foreach ( $counts as $status => $count ) {
			printf(
				'<a class="wtut-card wtut-card-%1$s" href="%2$s"><span class="wtut-card-count">%3$d</span><span class="wtut-card-label">%4$s</span></a>',
				esc_attr( $status ),
				esc_url( self::page_url( array( 'status' => $status ) ) ),
				(int) $count,
				esc_html( self::status_label( $status ) )
			);
		}

		echo '</div>';
	}

	/**
	 * Print the "Scan now" form.
	 */
	private static function render_scan_form(): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="wtut-scan-form">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );

		echo '<p>';
		echo '<label for="wtut_target">' . esc_html__( 'WordPress version to check against', 'tested-up-to' ) . '</label> ';
		echo '<input type="text" id="wtut_target" name="wtut_target" class="small-text" placeholder="' . esc_attr__( 'automatic', 'tested-up-to' ) . '" />';
		echo '</p>';

		echo '<p><label><input type="checkbox" name="wtut_include_mu" value="1" /> ' . esc_html__( 'Include must-use plugins', 'tested-up-to' ) . '</label><br />';
		echo '<label><input type="checkbox" name="wtut_refresh" value="1" /> ' . esc_html__( 'Refresh plugin update data first (slower)', 'tested-up-to' ) . '</label></p>';

		submit_button( __( 'Scan now', 'tested-up-to' ), 'primary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Print the results table.
	 *
	 * @param array $result Scan result.
	 */
	private static function render_table( array $result ): void {
		require_once WTUT_PLUGIN_DIR . 'includes/class-wtut-list-table.php';

		$table = new WTUT_List_Table();
		$table->set_result( $result );
		$table->prepare_items();
		$table->render();
	}

	/**
	 * Get the screen's CSS.
	 *
	 * @return string CSS.
	 */
	private static function get_css(): string {
		return '
.wtut-cards{display:flex;flex-wrap:wrap;gap:12px;margin:16px 0}
.wtut-card{background:#fff;border:1px solid #c3c4c7;border-left-width:4px;padding:12px 16px;min-width:110px}
.wtut-card{display:block;color:inherit;text-decoration:none}
.wtut-card:hover,.wtut-card:focus{border-color:#2271b1;box-shadow:0 0 0 1px #2271b1}
.wtut-card-count{display:block;font-size:28px;line-height:1.2;font-weight:600}
.wtut-card-label{color:#50575e}
.wtut-card-ok{border-left-color:#00a32a}
.wtut-card-untested{border-left-color:#dba617}
.wtut-card-at-risk{border-left-color:#d63638}
.wtut-card-unknown{border-left-color:#8c8f94}
.wtut-scan-form{margin:16px 0}
.wtut-wrap .column-version,.wtut-wrap .column-tested_up_to{width:110px}
.wtut-wrap .column-status{width:100px}
.wtut-wrap .column-scope{width:90px}
.wtut-muted{color:#646970}
.wtut-status{display:inline-block;padding:2px 8px;border-radius:3px;font-weight:600;font-size:12px}
.wtut-status-ok{background:#edfaef;color:#00450c}
.wtut-status-untested{background:#fcf9e8;color:#614200}
.wtut-status-at-risk{background:#fcf0f1;color:#8a2424}
.wtut-status-unknown{background:#f0f0f1;color:#3c434a}
';
	}
}
