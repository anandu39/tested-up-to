/**
 * The scan form.
 *
 * One compact row: the WordPress version to check against, two options, and
 * the "Scan now" button. It does not talk to the server itself. It hands the
 * chosen options to the screen through onScan, so the screen stays the single
 * place that runs scans.
 *
 * The version is a drop-down. Its choices come from the server (the report's
 * target_options). The first choice, "Automatic", is an empty value, which
 * tells the plugin to work out the target itself. "Other version…" is added
 * here and reveals a small text box for any version that is not in the list.
 * The server still checks whatever is typed in.
 */
import { useState } from '@wordpress/element';
import { Button, SelectControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * Value of the "Other version…" choice. It is never sent to the server.
 */
const CUSTOM = '__custom';

/**
 * Used until the server's list arrives, so the form always has a choice.
 */
const FALLBACK_OPTIONS = [
	{ value: '', label: __( 'Automatic (recommended)', 'tested-up-to' ) },
];

/**
 * @param {Object}                    props
 * @param {Object[]}                  props.targetOptions Choices from the server: { value, label }.
 * @param {(options: Object) => void} props.onScan        Called with { target, includeMu, refresh }.
 * @param {boolean}                   props.isScanning    Whether a scan is running right now.
 * @return {Element} The form.
 */
export default function ScanForm( { targetOptions, onScan, isScanning } ) {
	const [ choice, setChoice ] = useState( '' );
	const [ custom, setCustom ] = useState( '' );
	const [ includeMu, setIncludeMu ] = useState( false );
	const [ refresh, setRefresh ] = useState( false );

	const isCustom = CUSTOM === choice;
	const options = [
		...( targetOptions && targetOptions.length
			? targetOptions
			: FALLBACK_OPTIONS ),
		{ value: CUSTOM, label: __( 'Other version…', 'tested-up-to' ) },
	];

	// "Other version…" needs a version typed in before a scan makes sense.
	const canScan = ! isScanning && ( ! isCustom || '' !== custom.trim() );

	const submit = ( event ) => {
		event.preventDefault();

		if ( ! canScan ) {
			return;
		}

		onScan( {
			target: isCustom ? custom.trim() : choice,
			includeMu,
			refresh,
		} );
	};

	return (
		<form onSubmit={ submit } className="wtut-scan-form">
			<SelectControl
				label={ __(
					'WordPress version to check against',
					'tested-up-to'
				) }
				value={ choice }
				options={ options }
				onChange={ setChoice }
				__nextHasNoMarginBottom
				__next40pxDefaultSize
			/>

			{ isCustom && (
				<span>
					<label className="screen-reader-text" htmlFor="wtut-custom">
						{ __( 'Version to check against', 'tested-up-to' ) }
					</label>
					<input
						id="wtut-custom"
						type="text"
						value={ custom }
						placeholder={ __( 'for example 7.3', 'tested-up-to' ) }
						onChange={ ( e ) => setCustom( e.target.value ) }
						className="wtut-scan-form__custom"
					/>
				</span>
			) }

			<label className="wtut-scan-form__check" htmlFor="wtut-include-mu">
				<input
					id="wtut-include-mu"
					type="checkbox"
					checked={ includeMu }
					onChange={ ( e ) => setIncludeMu( e.target.checked ) }
				/>
				{ __( 'Include must-use plugins', 'tested-up-to' ) }
			</label>

			<label
				className="wtut-scan-form__check"
				htmlFor="wtut-refresh-data"
			>
				<input
					id="wtut-refresh-data"
					type="checkbox"
					checked={ refresh }
					onChange={ ( e ) => setRefresh( e.target.checked ) }
				/>
				{ __(
					'Refresh plugin update data first (slower)',
					'tested-up-to'
				) }
			</label>

			<Button
				variant="primary"
				type="submit"
				__next40pxDefaultSize
				isBusy={ isScanning }
				disabled={ ! canScan }
			>
				{ isScanning
					? __( 'Scanning…', 'tested-up-to' )
					: __( 'Scan now', 'tested-up-to' ) }
			</Button>
		</form>
	);
}
