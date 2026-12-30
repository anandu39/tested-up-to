/**
 * The summary above the table.
 *
 * Says which WordPress version the scan checked against (and where that
 * version came from), when the scan ran, and how many plugins fall into each
 * status. It only displays the report it is given.
 *
 * The "where the version came from" wording is written by the REST route, so
 * it reads the same as the WP-CLI report. It says "already released" once the
 * release is out, instead of calling it an estimate.
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * The cards, worst first. Colours come from the stylesheet.
 */
const STATUSES = [ 'at-risk', 'untested', 'unknown', 'ok' ];

/**
 * Get the label of a status. These are the same words the PHP side uses.
 *
 * @param {string} status Status key.
 * @return {string} Translated label.
 */
function getStatusLabel( status ) {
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
 * Describe how long ago a time was, such as "5 minutes ago".
 *
 * Uses the browser's own language support, so no extra package is needed.
 *
 * @param {Date} date The time to describe.
 * @return {string} Text, or an empty string when the browser cannot do it.
 */
function getTimeAgo( date ) {
	if ( typeof Intl === 'undefined' || ! Intl.RelativeTimeFormat ) {
		return '';
	}

	const seconds = Math.round( ( date.getTime() - Date.now() ) / 1000 );
	const units = [
		[ 'day', 86400 ],
		[ 'hour', 3600 ],
		[ 'minute', 60 ],
	];
	const formatter = new Intl.RelativeTimeFormat( undefined, {
		numeric: 'auto',
	} );

	for ( const [ unit, size ] of units ) {
		if ( Math.abs( seconds ) >= size ) {
			return formatter.format( Math.round( seconds / size ), unit );
		}
	}

	return formatter.format( 0, 'second' );
}

/**
 * Format the "Last scan" line.
 *
 * @param {string} scannedAt ISO date of the scan.
 * @return {string} Text, or an empty string when the date cannot be read.
 */
function getLastScanText( scannedAt ) {
	const date = new Date( scannedAt );

	if ( ! scannedAt || Number.isNaN( date.getTime() ) ) {
		return '';
	}

	const when = date.toLocaleString( undefined, {
		dateStyle: 'medium',
		timeStyle: 'short',
	} );
	const ago = getTimeAgo( date );

	return sprintf(
		/* translators: %s: date and time of the scan, and how long ago it was. */
		__( 'Last scan: %s', 'tested-up-to' ),
		ago ? `${ when } (${ ago })` : when
	);
}

/**
 * @param {Object} props
 * @param {Object} props.report The report from the REST route, with a scan.
 * @return {Element|null} The summary.
 */
export default function Summary( { report } ) {
	const { scan, counts } = report;

	if ( ! scan ) {
		return null;
	}

	const lastScan = getLastScanText( scan.scanned_at );

	return (
		<div className="wtut-summary">
			<p className="wtut-summary__text">
				{ sprintf(
					/* translators: %s: WordPress version. */
					__( 'Checked against WordPress %s', 'tested-up-to' ),
					scan.target
				) }
				{ scan.source_text && (
					<span className="wtut-muted">
						{ ' (' + scan.source_text + ')' }
					</span>
				) }
				{ lastScan && (
					<>
						<br />
						<span className="wtut-muted">{ lastScan }</span>
					</>
				) }
			</p>

			<div className="wtut-cards">
				{ STATUSES.map( ( status ) => (
					<div
						key={ status }
						className={ `wtut-card wtut-card--${ status }` }
					>
						<span className="wtut-card__count">
							{ counts?.[ status ] ?? 0 }
						</span>
						<span className="wtut-card__label">
							{ getStatusLabel( status ) }
						</span>
					</div>
				) ) }
			</div>
		</div>
	);
}
