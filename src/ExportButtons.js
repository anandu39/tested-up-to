/**
 * The "Copy report" and "Download CSV" buttons.
 *
 * Both work on the whole last scan, not on the rows left after filtering or
 * searching the table. Nothing is sent anywhere: the text is copied or the
 * file is saved on the person's own computer.
 */
import { useEffect, useState } from '@wordpress/element';
import { Button } from '@wordpress/components';
import { copy, download } from '@wordpress/icons';
import { __ } from '@wordpress/i18n';

import {
	buildCsv,
	buildCsvFilename,
	buildReportText,
	copyText,
	downloadCsv,
} from './reportExport';

/**
 * @param {Object} props
 * @param {Object} props.report The report from the server, with a scan.
 * @return {Element|null} The buttons, or nothing when there is no scan.
 */
export default function ExportButtons( { report } ) {
	const [ message, setMessage ] = useState( '' );

	// Clear the confirmation after a few seconds.
	useEffect( () => {
		if ( ! message ) {
			return undefined;
		}

		const timer = window.setTimeout( () => setMessage( '' ), 4000 );

		return () => window.clearTimeout( timer );
	}, [ message ] );

	if ( ! report || ! report.scan ) {
		return null;
	}

	const onCopy = async () => {
		const copied = await copyText(
			buildReportText( report, window.location.hostname )
		);

		setMessage(
			copied
				? __(
						'Report copied. You can paste it into an email or message.',
						'tested-up-to'
					)
				: __(
						'The report could not be copied. Please try again.',
						'tested-up-to'
					)
		);
	};

	const onDownload = () => {
		downloadCsv( buildCsvFilename( report ), buildCsv( report.plugins ) );
		setMessage( __( 'The CSV file was saved.', 'tested-up-to' ) );
	};

	return (
		<div className="wtut-export">
			<Button variant="secondary" icon={ copy } onClick={ onCopy }>
				{ __( 'Copy report', 'tested-up-to' ) }
			</Button>
			<Button
				variant="secondary"
				icon={ download }
				onClick={ onDownload }
			>
				{ __( 'Download CSV', 'tested-up-to' ) }
			</Button>
			<span
				className="wtut-export__message"
				role="status"
				aria-live="polite"
			>
				{ message }
			</span>
		</div>
	);
}
