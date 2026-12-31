/**
 * Tests for the report text and CSV builders.
 *
 * Only the builders are tested here. The clipboard and download helpers need
 * a real browser.
 */
import { describe, expect, it } from 'vitest';

import { buildCsv, buildCsvFilename, buildReportText } from '../reportExport';

/**
 * Make a report row with sensible defaults.
 *
 * @param {Object} overrides Values to change.
 * @return {Object} A row.
 */
function makeRow( overrides = {} ) {
	return {
		plugin: 'Akismet',
		version: '5.7.2',
		tested_up_to: '7.1',
		status: 'ok',
		status_label: 'OK',
		update: '',
		details: 'Declares support for WordPress 7.1 or newer.',
		...overrides,
	};
}

/**
 * Make a report with sensible defaults.
 *
 * @param {Object} overrides Values to change.
 * @return {Object} A report.
 */
function makeReport( overrides = {} ) {
	const plugins = overrides.plugins ?? [ makeRow() ];

	return {
		scan: {
			target: '7.1',
			source_text: '',
			scanned_at: '2026-12-18T05:56:22+00:00',
		},
		counts: { 'at-risk': 0, untested: 0, unknown: 0, ok: plugins.length },
		plugins,
		...overrides,
	};
}

/**
 * Split CSV text into its lines.
 *
 * @param {string} csv CSV text.
 * @return {string[]} Lines, without the final empty one.
 */
function csvLines( csv ) {
	return csv.split( '\r\n' ).slice( 0, -1 );
}

describe( 'buildCsv', () => {
	it( 'writes a quoted header and one line per plugin', () => {
		const lines = csvLines( buildCsv( [ makeRow() ] ) );

		expect( lines ).toHaveLength( 2 );
		expect( lines[ 0 ] ).toBe(
			'"Plugin","Version","Tested up to","Status","Update available","Details"'
		);
		expect( lines[ 1 ] ).toBe(
			'"Akismet","5.7.2","7.1","OK","","Declares support for WordPress 7.1 or newer."'
		);
	} );

	it( 'uses Windows line breaks and ends with one', () => {
		const csv = buildCsv( [ makeRow(), makeRow( { plugin: 'Other' } ) ] );

		expect( csv.endsWith( '\r\n' ) ).toBe( true );
		expect( csv.split( '\r\n' ) ).toHaveLength( 4 );
		expect( csv.replace( /\r\n/g, '' ) ).not.toMatch( /[\r\n]/ );
	} );

	it( 'writes only the header for an empty list', () => {
		expect( csvLines( buildCsv( [] ) ) ).toHaveLength( 1 );
	} );

	describe( 'formula injection', () => {
		const dangerous = [
			[ 'equals sign', '=HYPERLINK("http://evil.example","Click")' ],
			[ 'plus sign', "+cmd|' /C calc'!A0" ],
			[ 'minus sign', '-2+3' ],
			[ 'at sign', '@SUM(1+1)' ],
			[ 'leading tab', '\t=1+1' ],
			[ 'leading carriage return', '\r=1+1' ],
		];

		it.each( dangerous )(
			'neutralises a plugin name that begins with: %s',
			( label, name ) => {
				const line = csvLines(
					buildCsv( [ makeRow( { plugin: name } ) ] )
				)[ 1 ];

				// The cell must start with a quote mark, so a spreadsheet reads it as text.
				expect(
					line.startsWith( `"'${ name.replace( /"/g, '""' ) }"` )
				).toBe( true );
			}
		);

		it.each( [
			[ 'plugin', 'plugin' ],
			[ 'version', 'version' ],
			[ 'tested_up_to', 'tested_up_to' ],
			[ 'status_label', 'status_label' ],
			[ 'update', 'update' ],
			[ 'details', 'details' ],
		] )( 'guards the %s column as well', ( key ) => {
			const line = csvLines(
				buildCsv( [ makeRow( { [ key ]: '=1+1' } ) ] )
			)[ 1 ];

			expect( line ).toContain( `"'=1+1"` );
			expect( line ).not.toContain( `,"=1+1"` );
			expect( line.startsWith( `"=1+1"` ) ).toBe( false );
		} );

		it( 'guards the header cells too', () => {
			// Headers are fixed words, so none may start with a formula character.
			const header = csvLines( buildCsv( [] ) )[ 0 ];

			expect( header ).not.toMatch( /(^|,)"[=+\-@\t\r]/ );
		} );

		it( 'leaves ordinary values alone', () => {
			const line = csvLines(
				buildCsv( [
					makeRow( {
						plugin: 'WP Crontrol',
						version: '2.0.1',
						update: '2.0.2',
					} ),
				] )
			)[ 1 ];

			expect( line ).toBe(
				'"WP Crontrol","2.0.1","7.1","OK","2.0.2","Declares support for WordPress 7.1 or newer."'
			);
		} );

		it( 'does not touch a formula character in the middle of a value', () => {
			const line = csvLines(
				buildCsv( [ makeRow( { plugin: 'A=B+C-D@E' } ) ] )
			)[ 1 ];

			expect( line.startsWith( '"A=B+C-D@E"' ) ).toBe( true );
		} );
	} );

	describe( 'quoting', () => {
		it( 'doubles quote marks inside a value', () => {
			const line = csvLines(
				buildCsv( [ makeRow( { plugin: 'The "Best" Plugin' } ) ] )
			)[ 1 ];

			expect( line.startsWith( '"The ""Best"" Plugin"' ) ).toBe( true );
		} );

		it( 'keeps commas inside one cell', () => {
			const line = csvLines(
				buildCsv( [ makeRow( { plugin: 'Forms, Pages, Posts' } ) ] )
			)[ 1 ];

			expect( line.startsWith( '"Forms, Pages, Posts",' ) ).toBe( true );
		} );

		it( 'keeps a line break inside one quoted cell', () => {
			const csv = buildCsv( [ makeRow( { details: 'one\ntwo' } ) ] );

			expect( csv ).toContain( '"one\ntwo"' );
		} );

		it( 'cannot be broken out of by a quote followed by a formula', () => {
			const line = csvLines(
				buildCsv( [ makeRow( { plugin: 'x","=1+1' } ) ] )
			)[ 1 ];

			// The quote is doubled, so the rest stays inside the same cell.
			expect( line.startsWith( '"x"",""=1+1",' ) ).toBe( true );
		} );

		it.each( [ [ null ], [ undefined ] ] )(
			'writes an empty cell for %s',
			( value ) => {
				const line = csvLines(
					buildCsv( [ makeRow( { tested_up_to: value } ) ] )
				)[ 1 ];

				expect( line ).toContain( '"5.7.2","","OK"' );
			}
		);

		it( 'writes a number as text', () => {
			const line = csvLines(
				buildCsv( [ makeRow( { version: 2 } ) ] )
			)[ 1 ];

			expect( line ).toContain( '"Akismet","2","7.1"' );
		} );

		it( 'keeps accents and other non-English text as they are', () => {
			const line = csvLines(
				buildCsv( [ makeRow( { plugin: 'Überprüfung 日本語' } ) ] )
			)[ 1 ];

			expect( line.startsWith( '"Überprüfung 日本語"' ) ).toBe( true );
		} );
	} );
} );

describe( 'buildCsvFilename', () => {
	it( 'uses the target version and the scan date', () => {
		expect( buildCsvFilename( makeReport() ) ).toBe(
			'tested-up-to-wp-7.1-2026-12-18.csv'
		);
	} );

	it( 'removes characters that are not safe in a file name', () => {
		const report = makeReport();
		report.scan.target = '7.2-RC1/../<b>"x"';

		const name = buildCsvFilename( report );

		expect( name ).toMatch( /^[0-9a-z.-]+$/i );
		expect( name ).not.toMatch( /[/\\<>":]/ );
		expect( name.endsWith( '.csv' ) ).toBe( true );
	} );

	it( 'still gives a name when the target and date are missing', () => {
		const report = makeReport();
		report.scan.target = '';
		report.scan.scanned_at = '';

		expect( buildCsvFilename( report ) ).toBe( 'tested-up-to.csv' );
	} );
} );

describe( 'buildReportText', () => {
	it( 'starts with the site name when it is known', () => {
		const text = buildReportText( makeReport(), 'example.com' );

		expect( text.split( '\n' )[ 0 ] ).toBe(
			'Plugin compatibility report for example.com'
		);
	} );

	it( 'starts with a plain title when the site name is empty', () => {
		const text = buildReportText( makeReport(), '' );

		expect( text.split( '\n' )[ 0 ] ).toBe( 'Plugin compatibility report' );
	} );

	it( 'says which WordPress version was checked, with or without a source', () => {
		expect( buildReportText( makeReport() ) ).toContain(
			'Checked against WordPress 7.1.'
		);

		const report = makeReport();
		report.scan.source_text = 'chosen by you';

		expect( buildReportText( report ) ).toContain(
			'Checked against WordPress 7.1 (chosen by you).'
		);
	} );

	it( 'includes the scan date only when it can be read', () => {
		expect( buildReportText( makeReport() ) ).toContain( 'Scan date: ' );

		const bad = makeReport();
		bad.scan.scanned_at = 'garbage';
		expect( buildReportText( bad ) ).not.toContain( 'Scan date' );

		const missing = makeReport();
		missing.scan.scanned_at = '';
		expect( buildReportText( missing ) ).not.toContain( 'Scan date' );
	} );

	it( 'lists the worst plugins first and leaves out empty groups', () => {
		const plugins = [
			makeRow( { plugin: 'Fine', status: 'ok' } ),
			makeRow( { plugin: 'Risky', status: 'at-risk' } ),
			makeRow( { plugin: 'Mystery', status: 'unknown' } ),
		];
		const text = buildReportText( makeReport( { plugins } ) );

		expect( text.indexOf( 'At risk (1)' ) ).toBeGreaterThan( -1 );
		expect( text.indexOf( 'At risk (1)' ) ).toBeLessThan(
			text.indexOf( 'Unknown (1)' )
		);
		expect( text.indexOf( 'Unknown (1)' ) ).toBeLessThan(
			text.indexOf( 'OK (1)' )
		);
		expect( text ).not.toContain( 'Untested (' );
	} );

	it( 'describes each plugin on one line', () => {
		const plugins = [
			makeRow( {
				plugin: 'Akismet',
				status: 'untested',
				version: '5.7.2',
				tested_up_to: '7.1',
				update: '5.7.3',
				details: 'Last tested with the release before 7.2.',
			} ),
		];
		const text = buildReportText( makeReport( { plugins } ) );

		expect( text ).toContain(
			'- Akismet (version 5.7.2, tested up to 7.1, update available: 5.7.3): Last tested with the release before 7.2.'
		);
	} );

	it( 'says so when a plugin has no tested version', () => {
		const plugins = [
			makeRow( {
				plugin: 'Hello Dolly',
				status: 'unknown',
				tested_up_to: '',
				details: '',
			} ),
		];
		const text = buildReportText( makeReport( { plugins } ) );

		expect( text ).toContain(
			'- Hello Dolly (version 5.7.2, no tested version found)'
		);
	} );

	it( 'writes the counts, and uses the singular for one plugin', () => {
		const one = buildReportText( makeReport() );

		expect( one ).toContain(
			'Result: 0 at risk, 0 untested, 0 unknown, 1 OK (1 plugin checked).'
		);

		const two = buildReportText(
			makeReport( { plugins: [ makeRow(), makeRow( { plugin: 'B' } ) ] } )
		);

		expect( two ).toContain( '(2 plugins checked)' );
	} );

	it( 'copes with missing counts', () => {
		const report = makeReport();
		delete report.counts;

		expect( () => buildReportText( report ) ).not.toThrow();
		expect( buildReportText( report ) ).toContain(
			'0 at risk, 0 untested'
		);
	} );

	it( 'copes with no plugins', () => {
		const text = buildReportText( makeReport( { plugins: [] } ) );

		expect( text ).toContain( '(0 plugins checked)' );
	} );

	it( 'ends with the reminder that "Tested up to" is not proof', () => {
		const text = buildReportText( makeReport() );
		const last = text.split( '\n' ).pop();

		expect( last ).toMatch( /^Note: "Tested up to" is the version/ );
		expect( last ).toContain( 'not proof' );
	} );

	it( 'never prints the words undefined or null', () => {
		const plugins = [
			makeRow( { version: undefined, update: null, details: undefined } ),
		];
		const text = buildReportText( makeReport( { plugins } ) );

		expect( text ).not.toMatch( /undefined|null/ );
	} );
} );
