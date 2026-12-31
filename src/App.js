/**
 * The admin screen.
 *
 * This holds the data and the three things the screen can be doing (loading,
 * showing the report, or showing an error). The visible parts are separate
 * components: the scan form, the summary and the results table.
 */
import { useCallback, useEffect, useState } from '@wordpress/element';
import { Button, Notice, Spinner } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import ExportButtons from './ExportButtons';
import ProTab from './ProTab';
import ResultsTable from './ResultsTable';
import ReviewBanner from './ReviewBanner';
import ScanForm from './ScanForm';
import StatusLegend from './StatusLegend';
import Summary from './Summary';
import WhatsNew from './WhatsNew';
import UpdateConfirm from './UpdateConfirm';
import UpdateNews from './UpdateNews';
import {
	dismissNotice,
	dismissWhatsNew,
	getErrorMessage,
	getReport,
	getUpdateErrorMessage,
	isOutcomeUnknown,
	runScan,
	updatePlugin,
} from './api';

export default function App() {
	const [ report, setReport ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ notice, setNotice ] = useState( '' );
	const [ isLoading, setIsLoading ] = useState( true );
	const [ isScanning, setIsScanning ] = useState( false );
	const [ confirmRow, setConfirmRow ] = useState( null );
	const [ isUpdating, setIsUpdating ] = useState( false );
	// Set when we lost contact mid-update: no more updates until a reload.
	const [ isLocked, setIsLocked ] = useState( false );
	// Hides the review banner the moment a button is pressed.
	const [ reviewHidden, setReviewHidden ] = useState( false );
	const [ whatsNewHidden, setWhatsNewHidden ] = useState( false );
	// Which tab is showing. Both tabs stay mounted, so the scan form keeps what was typed.
	const [ tab, setTab ] = useState( 'results' );

	const load = useCallback( () => {
		setIsLoading( true );
		setError( '' );

		return getReport()
			.then( setReport )
			.catch( ( e ) => setError( getErrorMessage( e ) ) )
			.finally( () => setIsLoading( false ) );
	}, [] );

	const scan = useCallback( ( options ) => {
		setIsScanning( true );
		setError( '' );
		setNotice( '' );

		return runScan( options )
			.then( ( result ) => {
				setReport( result );
				setNotice( __( 'Scan complete.', 'tested-up-to' ) );
			} )
			.catch( ( e ) => setError( getErrorMessage( e ) ) )
			.finally( () => setIsScanning( false ) );
	}, [] );

	const update = useCallback( ( row ) => {
		setIsUpdating( true );
		setError( '' );
		setNotice( '' );

		return updatePlugin( { plugin: row.file, acknowledged: true } )
			.then( ( result ) => {
				setReport( result.report );
				setNotice(
					result.update.warning ||
						sprintf(
							/* translators: 1: plugin name, 2: new version. */
							__( '%1$s was updated to %2$s.', 'tested-up-to' ),
							row.plugin,
							result.update.new_version
						)
				);
			} )
			.catch( ( e ) => {
				if ( isOutcomeUnknown( e ) ) {
					setIsLocked( true );
				}
				setError( getUpdateErrorMessage( e ) );
			} )
			.finally( () => {
				setIsUpdating( false );
				setConfirmRow( null );
			} );
	}, [] );

	const chooseReview = useCallback( ( action ) => {
		setReviewHidden( true );

		// If saving fails the banner simply comes back on the next visit.
		return dismissNotice( action ).catch( () => {} );
	}, [] );

	const closeWhatsNew = useCallback( () => {
		setWhatsNewHidden( true );

		// If saving fails the panel simply shows once more on the next visit.
		return dismissWhatsNew().catch( () => {} );
	}, [] );

	useEffect( () => {
		load();
	}, [ load ] );

	// Warn the browser if the person tries to leave mid-update.
	useEffect( () => {
		if ( ! isUpdating ) {
			return undefined;
		}

		const guard = ( event ) => {
			event.preventDefault();
			event.returnValue = '';
		};

		window.addEventListener( 'beforeunload', guard );

		return () => window.removeEventListener( 'beforeunload', guard );
	}, [ isUpdating ] );

	const tabs = [
		{ id: 'results', label: __( 'Scan results', 'tested-up-to' ) },
		{ id: 'pro', label: __( 'Pro', 'tested-up-to' ) },
	];

	// Left and right arrows, Home and End move between the tabs.
	const onTabKeyDown = ( event ) => {
		const index = tabs.findIndex( ( item ) => item.id === tab );
		let next = null;

		if ( 'ArrowRight' === event.key ) {
			next = tabs[ ( index + 1 ) % tabs.length ];
		} else if ( 'ArrowLeft' === event.key ) {
			next = tabs[ ( index - 1 + tabs.length ) % tabs.length ];
		} else if ( 'Home' === event.key ) {
			next = tabs[ 0 ];
		} else if ( 'End' === event.key ) {
			next = tabs[ tabs.length - 1 ];
		}

		if ( null === next ) {
			return;
		}

		event.preventDefault();
		setTab( next.id );

		const button = document.getElementById( `wtut-tab-${ next.id }` );

		if ( button ) {
			button.focus();
		}
	};

	if ( isLoading ) {
		return (
			<p>
				<Spinner /> { __( 'Loading…', 'tested-up-to' ) }
			</p>
		);
	}

	return (
		<div className="wtut-app">
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }{ ' ' }
					<Button variant="link" onClick={ load }>
						{ __( 'Try again', 'tested-up-to' ) }
					</Button>
				</Notice>
			) }

			{ notice && (
				<Notice status="success" onRemove={ () => setNotice( '' ) }>
					{ notice }
				</Notice>
			) }

			{ report && report.update_running && ! isUpdating && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'An update is already running on this site. Updates are paused here until it finishes. Reload the page in a minute.',
						'tested-up-to'
					) }
				</Notice>
			) }

			{ report?.whats_new?.show && ! whatsNewHidden && (
				<WhatsNew
					whatsNew={ report.whats_new }
					onDismiss={ closeWhatsNew }
				/>
			) }

			{ report?.review?.show && ! reviewHidden && (
				<ReviewBanner
					url={ report.review.url }
					onChoose={ chooseReview }
				/>
			) }

			<div
				className="nav-tab-wrapper wtut-tabs"
				role="tablist"
				aria-label={ __( 'Tested Up To sections', 'tested-up-to' ) }
			>
				{ tabs.map( ( item ) => (
					<button
						key={ item.id }
						type="button"
						role="tab"
						id={ `wtut-tab-${ item.id }` }
						aria-selected={ tab === item.id }
						aria-controls={ `wtut-panel-${ item.id }` }
						tabIndex={ tab === item.id ? 0 : -1 }
						className={
							tab === item.id
								? 'nav-tab nav-tab-active'
								: 'nav-tab'
						}
						onClick={ () => setTab( item.id ) }
						onKeyDown={ onTabKeyDown }
					>
						{ item.label }
					</button>
				) ) }
			</div>

			<div
				role="tabpanel"
				id="wtut-panel-results"
				aria-labelledby="wtut-tab-results"
				hidden={ 'results' !== tab }
			>
				<ScanForm
					targetOptions={ report?.target_options }
					onScan={ scan }
					isScanning={ isScanning || isUpdating }
				/>

				{ report && ! report.has_scan && (
					<div className="wtut-first-scan">
						<h2>
							{ __(
								'Find out which plugins are ready',
								'tested-up-to'
							) }
						</h2>
						<p>
							{ __(
								'Run a scan to see which of your plugins have not been tested with the next WordPress release. It only reads information, and it changes nothing on your site.',
								'tested-up-to'
							) }
						</p>
						<Button
							variant="primary"
							__next40pxDefaultSize
							isBusy={ isScanning }
							disabled={ isScanning || isUpdating }
							onClick={ () =>
								scan( {
									target: '',
									includeMu: false,
									refresh: false,
								} )
							}
						>
							{ __( 'Run your first scan', 'tested-up-to' ) }
						</Button>
					</div>
				) }

				{ report && report.has_scan && <Summary report={ report } /> }

				{ report && report.has_scan && (
					<UpdateNews news={ report.news } />
				) }

				{ report && report.has_scan && <StatusLegend /> }

				{ report && report.has_scan && (
					<ExportButtons report={ report } />
				) }

				{ report && report.has_scan && (
					<ResultsTable
						plugins={ report.plugins }
						canUpdate={
							report.can_update &&
							! report.update_running &&
							! isLocked &&
							! isScanning &&
							! isUpdating
						}
						onUpdate={ setConfirmRow }
					/>
				) }
			</div>

			<div
				role="tabpanel"
				id="wtut-panel-pro"
				aria-labelledby="wtut-tab-pro"
				hidden={ 'pro' !== tab }
			>
				<ProTab pro={ report?.pro } />
			</div>

			{ confirmRow && (
				<UpdateConfirm
					row={ confirmRow }
					isUpdating={ isUpdating }
					onConfirm={ () => update( confirmRow ) }
					onCancel={ () => setConfirmRow( null ) }
				/>
			) }
		</div>
	);
}
