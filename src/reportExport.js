/**
 * Turns a scan report into text and CSV.
 *
 * The builders at the top only work on the data they are given, so they can
 * be tested without a browser. The helpers at the bottom copy to the clipboard
 * and save a file, and those need the browser.
 */
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Status keys, worst first. This is the order they are listed in the report.
 */
const STATUS_ORDER = [ 'at-risk', 'untested', 'unknown', 'ok' ];

/**
 * Get the heading used for a status in the written report.
 *
 * @param {string} status Status key.
 * @return {string} Translated heading.
 */
function getStatusHeading( status ) {
	switch ( status ) {
		case 'at-risk':
			return __( 'At risk', 'tested-up-to' );
		case 'untested':
			return __( 'Untested', 'tested-up-to' );
		case 'ok':
			return __( 'OK', 'tested-up-to' );
		default:
			return __( 'Unknown', 'tested-up-to' );
	}
}

/**
 * Write one plugin as a line of the report.
 *
 * @param {Object} row A row from the report.
 * @return {string} The line, starting with a dash.
 */
function buildRowLine( row ) {
	const facts = [];

	if ( row.version ) {
		facts.push(
			/* translators: %s: plugin version. */
			sprintf( __( 'version %s', 'tested-up-to' ), row.version )
		);
	}

	facts.push(
		row.tested_up_to
			? sprintf(
					/* translators: %s: WordPress version. */
					__( 'tested up to %s', 'tested-up-to' ),
					row.tested_up_to
				)
			: __( 'no tested version found', 'tested-up-to' )
	);

	if ( row.update ) {
		facts.push(
			/* translators: %s: new plugin version. */
			sprintf( __( 'update available: %s', 'tested-up-to' ), row.update )
		);
	}

	const line = `- ${ row.plugin } (${ facts.join( ', ' ) })`;

	return row.details ? `${ line }: ${ row.details }` : line;
}

/**
 * Write the whole report as plain text, ready to paste into an email.
 *
 * @param {Object} report   The report from the server, with a scan.
 * @param {string} siteName Name of the site, or an empty string.
 * @return {string} The report.
 */
export function buildReportText( report, siteName = '' ) {
	const { scan, counts, plugins } = report;
	const lines = [];

	lines.push(
		siteName
			? sprintf(
					/* translators: %s: site address. */
					__( 'Plugin compatibility report for %s', 'tested-up-to' ),
					siteName
				)
			: __( 'Plugin compatibility report', 'tested-up-to' )
	);

	lines.push(
		scan.source_text
			? sprintf(
					/* translators: 1: WordPress version, 2: where that version came from. */
					__(
						'Checked against WordPress %1$s (%2$s).',
						'tested-up-to'
					),
					scan.target,
					scan.source_text
				)
			: sprintf(
					/* translators: %s: WordPress version. */
					__( 'Checked against WordPress %s.', 'tested-up-to' ),
					scan.target
				)
	);

	const date = new Date( scan.scanned_at );

	if ( scan.scanned_at && ! Number.isNaN( date.getTime() ) ) {
		lines.push(
			sprintf(
				/* translators: %s: date and time of the scan. */
				__( 'Scan date: %s', 'tested-up-to' ),
				date.toLocaleString( undefined, {
					dateStyle: 'medium',
					timeStyle: 'short',
				} )
			)
		);
	}

	lines.push( '' );
	lines.push(
		sprintf(
			/* translators: 1: at risk count, 2: untested count, 3: unknown count, 4: OK count, 5: number of plugins. */
			_n(
				'Result: %1$d at risk, %2$d untested, %3$d unknown, %4$d OK (%5$d plugin checked).',
				'Result: %1$d at risk, %2$d untested, %3$d unknown, %4$d OK (%5$d plugins checked).',
				plugins.length,
				'tested-up-to'
			),
			counts?.[ 'at-risk' ] ?? 0,
			counts?.untested ?? 0,
			counts?.unknown ?? 0,
			counts?.ok ?? 0,
			plugins.length
		)
	);

	STATUS_ORDER.forEach( ( status ) => {
		const group = plugins.filter( ( row ) => row.status === status );

		if ( 0 === group.length ) {
			return;
		}

		lines.push( '' );
		lines.push( `${ getStatusHeading( status ) } (${ group.length })` );
		group.forEach( ( row ) => lines.push( buildRowLine( row ) ) );
	} );

	lines.push( '' );
	lines.push(
		__(
			'Note: "Tested up to" is the version a plugin\'s author says it was tested with. It is not proof that a plugin works, or does not work, with that release.',
			'tested-up-to'
		)
	);

	return lines.join( '\n' );
}

/**
 * Make one value safe to put in a CSV file.
 *
 * Plugin names come from outside, and a spreadsheet treats a cell that starts
 * with =, +, - or @ as a formula. A leading quote mark stops that.
 *
 * @param {string|number|null|undefined} value The value.
 * @return {string} The value as a quoted CSV cell.
 */
function toCsvCell( value ) {
	let text = null === value || undefined === value ? '' : String( value );

	if ( /^[=+\-@\t\r]/.test( text ) ) {
		text = `'${ text }`;
	}

	return `"${ text.replace( /"/g, '""' ) }"`;
}

/**
 * Write the plugins as a CSV file.
 *
 * @param {Object[]} rows The plugin rows from the report.
 * @return {string} The CSV text, with Windows-style line breaks.
 */
export function buildCsv( rows ) {
	const header = [
		__( 'Plugin', 'tested-up-to' ),
		__( 'Version', 'tested-up-to' ),
		__( 'Tested up to', 'tested-up-to' ),
		__( 'Status', 'tested-up-to' ),
		__( 'Update available', 'tested-up-to' ),
		__( 'Details', 'tested-up-to' ),
	];

	const lines = [ header.map( toCsvCell ).join( ',' ) ];

	rows.forEach( ( row ) => {
		lines.push(
			[
				row.plugin,
				row.version,
				row.tested_up_to,
				row.status_label,
				row.update,
				row.details,
			]
				.map( toCsvCell )
				.join( ',' )
		);
	} );

	return lines.join( '\r\n' ) + '\r\n';
}

/**
 * Build a file name for the CSV, such as tested-up-to-wp-7.2-2026-12-18.csv.
 *
 * @param {Object} report The report from the server, with a scan.
 * @return {string} The file name.
 */
export function buildCsvFilename( report ) {
	const target = String( report.scan.target || '' ).replace(
		/[^0-9a-z.-]/gi,
		''
	);
	const date = String( report.scan.scanned_at || '' ).slice( 0, 10 );

	return [ 'tested-up-to', target && `wp-${ target }`, date ]
		.filter( Boolean )
		.join( '-' )
		.concat( '.csv' );
}

/**
 * Copy text to the clipboard.
 *
 * Browsers only allow the modern clipboard on secure (https or localhost)
 * pages, so an older method is used as a fallback for plain http sites.
 *
 * @param {string} text The text to copy.
 * @return {Promise<boolean>} True when the text was copied.
 */
export async function copyText( text ) {
	if ( window.navigator.clipboard && window.isSecureContext ) {
		try {
			await window.navigator.clipboard.writeText( text );
			return true;
		} catch {
			// Fall through to the older method.
		}
	}

	const field = document.createElement( 'textarea' );
	field.value = text;
	field.setAttribute( 'readonly', '' );
	field.style.position = 'fixed';
	field.style.top = '0';
	field.style.opacity = '0';
	document.body.appendChild( field );
	field.select();

	let copied = false;

	try {
		copied = document.execCommand( 'copy' );
	} catch {
		copied = false;
	}

	document.body.removeChild( field );

	return copied;
}

/**
 * Save text as a CSV file through the browser.
 *
 * A byte order mark is added so Excel reads accents and other non-English
 * characters correctly.
 *
 * @param {string} filename File name.
 * @param {string} csv      CSV text.
 */
export function downloadCsv( filename, csv ) {
	const blob = new window.Blob( [ '\uFEFF' + csv ], {
		type: 'text/csv;charset=utf-8',
	} );
	const url = window.URL.createObjectURL( blob );
	const link = document.createElement( 'a' );

	link.href = url;
	link.download = filename;
	document.body.appendChild( link );
	link.click();
	document.body.removeChild( link );
	window.URL.revokeObjectURL( url );
}