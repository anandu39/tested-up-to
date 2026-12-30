<?php
/**
 * Removes the data Tested Up To stores when the plugin is deleted.
 *
 * WordPress runs this file only when the plugin is deleted from the Plugins
 * screen. Deactivating the plugin does not run it, so scan results and settings
 * survive a deactivate and activate.
 *
 * The plugin stores only disposable data: the last scan result, locks, cached
 * WordPress release information, and the state of its notices. It creates no
 * tables, no files and no user meta.
 *
 * @package TestedUpTo
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! function_exists( 'wtut_uninstall_current_site' ) ) {
	/**
	 * Delete the plugin's options and transients from the current site.
	 *
	 * @return void
	 */
	function wtut_uninstall_current_site(): void {
		$options = array(
			'wtut_last_scan',               // Result of the last scan.
			'wtut_scan_lock',               // Stops two scans running at once.
			'wtut_update_lock',             // Stops two plugin updates running at once.
			'wtut_release_history_backup',  // Backup copy of the WordPress release list.
			'wtut_review_notice',           // State of the review banner.
			'wtut_whats_new',               // Last version whose "What's new" panel was shown.
		);

		foreach ( $options as $option ) {
			delete_option( $option );
		}

		$transients = array(
			'wtut_release_history', // Cached list of WordPress releases.
			'wtut_prerelease',      // Cached beta or release candidate lookup.
		);

		foreach ( $transients as $transient ) {
			delete_transient( $transient );
		}
	}
}

if ( is_multisite() ) {
	// Each site keeps its own copy of these options, so clean every site,
	// a hundred at a time so a large network does not run out of memory.
	$wtut_batch  = 100;
	$wtut_offset = 0;

	do {
		$wtut_site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => $wtut_batch,
				'offset' => $wtut_offset,
			)
		);
		$wtut_found    = count( $wtut_site_ids );

		foreach ( $wtut_site_ids as $wtut_site_id ) {
			switch_to_blog( (int) $wtut_site_id );
			wtut_uninstall_current_site();
			restore_current_blog();
		}

		$wtut_offset += $wtut_batch;
	} while ( $wtut_found === $wtut_batch );
} else {
	wtut_uninstall_current_site();
}
