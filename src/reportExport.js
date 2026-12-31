/**
 * Builds and exports plugin compatibility reports.
 *
 * @package
 */

/**
 * Convert a value to a safe CSV cell.
 *
 * @param {unknown} value Cell value.
 * @return {string} Quoted CSV cell.
 */
function csvCell( value ) {
	let text = value === null || value === undefined ? '' : String( value );

	// Prevent spreadsheet formula injection, including after leading whitespace.
	if ( /^[\s]*[=+\-@]/u.test( text ) ) {
		text = `'${ text }`;
	}

	return `"${ text.replace( /"/g, '""' ) }"`;
}

/**
 * Build a CSV report.
 *
 * @param {Array} rows Report plugin rows.
 * @return {string} CSV content using CRLF line endings.
 */
export function buildCsv( rows ) {
	const headers = [
		'Plugin',
		'Version',
		'Tested up to',
		'Status',
		'Update available',
		'Details',
	];

	const lines = [ headers.map( csvCell ).join( ',' ) ];

	( Array.isArray( rows ) ? rows : [] ).forEach( ( row ) => {
		const values = [
			row?.plugin,
			row?.version,
			row?.tested_up_to,
			row?.status_label || row?.status,
			row?.update,
			row?.details,
		];

		lines.push( values.map( csvCell ).join( ',' ) );
	} );

	return `${ lines.join( '\r\n' ) }\r\n`;
}

/**
 * Build a safe CSV filename from a report.
 *
 * @param {Object} report Scan report.
 * @return {string} Download filename.
 */
export function buildCsvFilename( report ) {
	const target = String( report?.scan?.target || '' )
		.toLowerCase()
		.replace( /[^a-z0-9.-]+/g, '-' )
		.replace( /^[-.]+|[-.]+$/g, '' );

	const scannedAt = report?.scan?.scanned_at || '';
	const date = scannedAt ? new Date( scannedAt ) : null;
	const datePart =
		date && ! Number.isNaN( date.getTime() )
			? date.toISOString().slice( 0, 10 )
			: '';

	const parts = [ 'tested-up-to' ];

	if ( target ) {
		parts.push( `wp-${ target }` );
	}

	if ( datePart ) {
		parts.push( datePart );
	}

	return `${ parts.join( '-' ) }.csv`;
}

/**
 * Format a plugin row for the plain-text report.
 *
 * @param {Object} row Plugin report row.
 * @return {string} One-line plugin description.
 */
function formatPlugin( row ) {
	const plugin = String( row?.plugin || 'Unknown plugin' );
	const version = row?.version ? String( row.version ) : '';
	const tested = row?.tested_up_to ? String( row.tested_up_to ) : '';
	const update = row?.update ? String( row.update ) : '';
	const details = row?.details ? String( row.details ) : '';

	const parts = [];

	if ( version ) {
		parts.push( `version ${ version }` );
	}

	if ( tested ) {
		parts.push( `tested up to ${ tested }` );
	} else {
		parts.push( 'no tested version found' );
	}

	if ( update ) {
		parts.push( `update available: ${ update }` );
	}

	const description = parts.length ? ` (${ parts.join( ', ' ) })` : '';

	return `- ${ plugin }${ description }${ details ? `: ${ details }` : '' }`;
}

/**
 * Build a readable plain-text compatibility report.
 *
 * @param {Object} report   Scan report.
 * @param {string} siteName Optional site name.
 * @return {string} Plain-text report.
 */
export function buildReportText( report, siteName = '' ) {
	const scan = report?.scan || {};
	const plugins = Array.isArray( report?.plugins ) ? report.plugins : [];
	const counts = report?.counts || {};

	const title = siteName
		? `Plugin compatibility report for ${ siteName }`
		: 'Plugin compatibility report';

	const target = scan.target ? String( scan.target ) : 'unknown';
	const source = scan.source_text ? ` (${ scan.source_text })` : '';

	const lines = [
		title,
		'',
		`Checked against WordPress ${ target }${ source }.`,
	];

	const scannedAt = scan.scanned_at ? new Date( scan.scanned_at ) : null;

	if ( scannedAt && ! Number.isNaN( scannedAt.getTime() ) ) {
		lines.push( `Scan date: ${ scannedAt.toISOString() }` );
	}

	lines.push( '' );

	const groups = [
		{
			key: 'at-risk',
			title: 'At risk',
			rows: plugins.filter( ( row ) => row?.status === 'at-risk' ),
		},
		{
			key: 'untested',
			title: 'Untested',
			rows: plugins.filter( ( row ) => row?.status === 'untested' ),
		},
		{
			key: 'unknown',
			title: 'Unknown',
			rows: plugins.filter( ( row ) => row?.status === 'unknown' ),
		},
		{
			key: 'ok',
			title: 'OK',
			rows: plugins.filter( ( row ) => row?.status === 'ok' ),
		},
	];

	groups.forEach( ( group ) => {
		if ( ! group.rows.length ) {
			return;
		}

		lines.push( `${ group.title } (${ group.rows.length })` );

		group.rows.forEach( ( row ) => {
			lines.push( formatPlugin( row ) );
		} );

		lines.push( '' );
	} );

	const atRisk = Number.isFinite( Number( counts[ 'at-risk' ] ) )
		? Number( counts[ 'at-risk' ] )
		: 0;
	const untested = Number.isFinite( Number( counts.untested ) )
		? Number( counts.untested )
		: 0;
	const unknown = Number.isFinite( Number( counts.unknown ) )
		? Number( counts.unknown )
		: 0;
	const ok = Number.isFinite( Number( counts.ok ) ) ? Number( counts.ok ) : 0;

	const checked = plugins.length;
	const pluginWord = checked === 1 ? 'plugin' : 'plugins';

	lines.push(
		`Result: ${ atRisk } at risk, ${ untested } untested, ${ unknown } unknown, ${ ok } OK (${ checked } ${ pluginWord } checked).`,
		'',
		'Note: "Tested up to" is the version a plugin author declares it has tested. It is not proof that the plugin works or does not work with a particular WordPress release.'
	);

	return lines.join( '\n' );
}

/**
 * Copy text to the clipboard, with a fallback for older browsers.
 *
 * @param {string} text Text to copy.
 * @return {Promise<boolean>} Whether the copy succeeded.
 */
export async function copyText( text ) {
	if ( navigator.clipboard?.writeText ) {
		try {
			await navigator.clipboard.writeText( text );
			return true;
		} catch {
			// Continue with the fallback.
		}
	}

	const textarea = document.createElement( 'textarea' );

	textarea.value = text;
	textarea.setAttribute( 'readonly', '' );
	textarea.style.position = 'absolute';
	textarea.style.left = '-9999px';

	document.body.appendChild( textarea );
	textarea.select();

	let copied = false;

	try {
		copied = document.execCommand( 'copy' );
	} catch {
		copied = false;
	}

	document.body.removeChild( textarea );

	return copied;
}

/**
 * Download CSV content as a file in the browser.
 *
 * @param {string} filename Download filename.
 * @param {string} csv      CSV content.
 * @return {void}
 */
export function downloadCsv( filename, csv ) {
	const blob = new Blob( [ '\uFEFF', csv ], {
		type: 'text/csv;charset=utf-8;',
	} );

	const url = URL.createObjectURL( blob );
	const link = document.createElement( 'a' );

	link.href = url;
	link.download = filename;
	link.style.display = 'none';

	document.body.appendChild( link );
	link.click();
	document.body.removeChild( link );

	// Allow the browser to begin reading the Blob before releasing its URL.
	window.setTimeout( () => URL.revokeObjectURL( url ), 1000 );
}
