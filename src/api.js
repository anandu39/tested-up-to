/**
 * Talks to the plugin's REST routes (see includes/class-wtut-rest.php).
 *
 * WordPress sets up the REST address and the security nonce for apiFetch on
 * its own, so nothing needs to be passed in from PHP.
 */
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

const NAMESPACE = '/tested-up-to/v1';

/**
 * Get the newest stored scan. This never runs a scan or contacts other sites.
 *
 * @return {Promise<Object>} The report.
 */
export function getReport() {
	return apiFetch( { path: `${ NAMESPACE }/report` } );
}

/**
 * Run a scan and get the new report.
 *
 * @param {Object}  options           Scan options.
 * @param {string}  options.target    WordPress version to check against. Empty means automatic.
 * @param {boolean} options.includeMu Also check must-use plugins.
 * @param {boolean} options.refresh   Fetch fresh plugin update data first (slower).
 * @return {Promise<Object>} The report.
 */
export function runScan( {
	target = '',
	includeMu = false,
	refresh = false,
} = {} ) {
	return apiFetch( {
		path: `${ NAMESPACE }/scan`,
		method: 'POST',
		data: {
			target,
			include_mu: includeMu,
			refresh,
		},
	} );
}

/**
 * Update one plugin, then get the new report.
 *
 * Only one plugin can be sent at a time, and the server only accepts a plugin
 * that the newest scan lists and that is low risk. The server also refuses to
 * start unless `acknowledged` is true, which the screen sets only after the
 * person has ticked the backup box.
 *
 * On success the server scans again, so the returned report already shows the
 * plugin's new version and status.
 *
 * @param {Object}  options              Update options.
 * @param {string}  options.plugin       Plugin file, for example akismet/akismet.php.
 * @param {boolean} options.acknowledged The person confirmed they have a backup.
 * @return {Promise<{update: {plugin: string, old_version: string, new_version: string, warning: string}, report: Object}>} What was updated, and the new report.
 */
export function updatePlugin( { plugin, acknowledged = false } ) {
	return apiFetch( {
		path: `${ NAMESPACE }/update`,
		method: 'POST',
		data: {
			plugin,
			acknowledged,
		},
	} );
}

/**
 * Turn a failed request into a sentence a site owner can act on.
 *
 * The plugin's own errors already carry a clear, translated message, so those
 * are shown as they are. Technical failures are replaced with plain advice.
 *
 * @param {Object|Error} error Whatever apiFetch rejected with.
 * @return {string} Message to show.
 */
export function getErrorMessage( error ) {
	const code = error && typeof error === 'object' ? error.code : '';
	const message =
		error && typeof error.message === 'string' ? error.message : '';

	switch ( code ) {
		case 'rest_cookie_invalid_nonce':
			return __(
				'Your session has expired. Reload this page and try again.',
				'tested-up-to'
			);
		case 'fetch_error':
			return __(
				'Could not reach your site. Check your connection and try again.',
				'tested-up-to'
			);
		case 'invalid_json':
			return __(
				'Your site sent back something unexpected. Reload the page, and check the PHP error log if it keeps happening.',
				'tested-up-to'
			);
		default:
			return (
				message ||
				__( 'Something went wrong. Please try again.', 'tested-up-to' )
			);
	}
}

/**
 * Remember what the person chose on the review banner.
 *
 * @param {string} action One of yes, no, skip or never.
 * @return {Promise<Object>} The banner state, which is now hidden.
 */
export function dismissNotice( action ) {
	return apiFetch( {
		path: `${ NAMESPACE }/notice`,
		method: 'POST',
		data: { action },
	} );
}

/**
 * Remember that this version's "What's new" panel has been seen.
 *
 * @return {Promise<Object>} The panel state, which is now hidden.
 */
export function dismissWhatsNew() {
	return apiFetch( { path: `${ NAMESPACE }/whats-new`, method: 'POST' } );
}

/**
 * Tell whether a failed request leaves the outcome unknown.
 *
 * When the connection drops or the server sends back something that is not
 * JSON, the request may have failed before the update began, or the update may
 * still be running on the server. The screen must not guess in that case: it
 * keeps the person from starting another update and asks them to check.
 *
 * Errors that the plugin itself sends (for example a refused or failed
 * update) are different. They are a clear answer, so this returns false.
 *
 * @param {Object|Error} error Whatever apiFetch rejected with.
 * @return {boolean} True when it is not known whether the update ran.
 */
export function isOutcomeUnknown( error ) {
	const code = error && typeof error === 'object' ? error.code : '';

	return code === 'fetch_error' || code === 'invalid_json';
}

/**
 * Turn a failed update request into a sentence a site owner can act on.
 *
 * It works like getErrorMessage(), except when the outcome is unknown. Then
 * the person is told the update may still be finishing, and not to start
 * another one.
 *
 * @param {Object|Error} error Whatever apiFetch rejected with.
 * @return {string} Message to show.
 */
export function getUpdateErrorMessage( error ) {
	if ( isOutcomeUnknown( error ) ) {
		return __(
			'We lost contact with your site while the update was running. It may still be finishing, so do not start another update. Wait a minute, then reload this page and check the plugin’s version.',
			'tested-up-to'
		);
	}

	return getErrorMessage( error );
}
