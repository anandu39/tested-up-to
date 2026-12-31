/**
 * The results table.
 *
 * Shows one row per scanned plugin. Search, the status filter and sorting all
 * work on the data already in the page, so they are instant and never contact
 * the server. A row opens to show the plain-words reason for its status.
 *
 * The labels and reasons come ready-translated from the REST route, so this
 * screen says exactly what the WP-CLI report says.
 */
import { useMemo, useState } from '@wordpress/element';
import { Button } from '@wordpress/components';
import { Icon, arrowDown, arrowUp } from '@wordpress/icons';
import { __, sprintf } from '@wordpress/i18n';

/**
 * How serious each status is. The worst come first when sorting by status.
 */
const STATUS_RANK = {
	'at-risk': 0,
	untested: 1,
	unknown: 2,
	ok: 3,
};

/**
 * Compare two version strings such as "6.9" and "7.1.5".
 *
 * An empty version always sorts after a real one, so plugins with no
 * "Tested up to" value do not crowd the top of an ascending list.
 *
 * @param {string} a First version.
 * @param {string} b Second version.
 * @return {number} Negative, zero or positive, like Array.sort expects.
 */
function compareVersions( a, b ) {
	if ( ! a && ! b ) {
		return 0;
	}
	if ( ! a ) {
		return 1;
	}
	if ( ! b ) {
		return -1;
	}

	const pa = a.split( /[.-]/ );
	const pb = b.split( /[.-]/ );
	const length = Math.max( pa.length, pb.length );

	for ( let i = 0; i < length; i++ ) {
		const na = parseInt( pa[ i ], 10 );
		const nb = parseInt( pb[ i ], 10 );

		if ( Number.isNaN( na ) || Number.isNaN( nb ) ) {
			const text = ( pa[ i ] || '' ).localeCompare( pb[ i ] || '' );
			if ( text !== 0 ) {
				return text;
			}
			continue;
		}

		if ( na !== nb ) {
			return na - nb;
		}
	}

	return 0;
}

/**
 * Compare two rows for one sort column.
 *
 * @param {Object} a   First row.
 * @param {Object} b   Second row.
 * @param {string} key Column key.
 * @return {number} Sort order.
 */
function compareRows( a, b, key ) {
	switch ( key ) {
		case 'status':
			return (
				( STATUS_RANK[ a.status ] ?? 9 ) -
				( STATUS_RANK[ b.status ] ?? 9 )
			);
		case 'version':
			return compareVersions( a.version, b.version );
		case 'tested_up_to':
			return compareVersions( a.tested_up_to, b.tested_up_to );
		default:
			return a.plugin.localeCompare( b.plugin );
	}
}

/**
 * Get a key that is unique to one row.
 *
 * A file name alone is not enough: a must-use plugin and a regular plugin
 * can share one (both can be called hello.php), and two rows with the same
 * key make React keep stale rows on the screen.
 *
 * @param {Object} row A row from the report.
 * @return {string} The key.
 */
function getRowKey( row ) {
	return `${ row.scope }|${ row.file || row.slug || row.plugin }`;
}

/**
 * A column heading that sorts the table when pressed.
 *
 * @param {Object}                   props
 * @param {string}                   props.label  Heading text.
 * @param {string}                   props.column Sort key of this column.
 * @param {Object}                   props.sort   Current sort: { key, direction }.
 * @param {(column: string) => void} props.onSort Called with the column key.
 * @return {Element} The heading cell.
 */
function SortableHeading( { label, column, sort, onSort } ) {
	const isActive = sort.key === column;
	let ariaSort = 'none';

	if ( isActive ) {
		ariaSort = sort.direction === 'asc' ? 'ascending' : 'descending';
	}

	return (
		<th scope="col" aria-sort={ ariaSort }>
			<Button variant="link" onClick={ () => onSort( column ) }>
				<strong>{ label }</strong>
				{ isActive && (
					<Icon
						className="wtut-sort-icon"
						icon={ sort.direction === 'asc' ? arrowUp : arrowDown }
						size={ 16 }
					/>
				) }
			</Button>
		</th>
	);
}

/**
 * @param {Object}                props
 * @param {Object[]}              props.plugins   Rows from the report.
 * @param {boolean}               props.canUpdate Whether update buttons may be shown.
 * @param {(row: Object) => void} props.onUpdate  Called with a row when Update is clicked.
 * @return {Element} The table with its search and filter.
 */
export default function ResultsTable( { plugins, canUpdate, onUpdate } ) {
	const [ search, setSearch ] = useState( '' );
	const [ status, setStatus ] = useState( '' );
	const [ sort, setSort ] = useState( { key: 'status', direction: 'asc' } );
	const [ openKeys, setOpenKeys ] = useState( [] );

	const rows = useMemo( () => {
		const term = search.trim().toLowerCase();

		const filtered = plugins.filter( ( row ) => {
			if ( status && row.status !== status ) {
				return false;
			}

			return (
				'' === term ||
				row.plugin.toLowerCase().includes( term ) ||
				row.slug.toLowerCase().includes( term )
			);
		} );

		const direction = sort.direction === 'asc' ? 1 : -1;

		return [ ...filtered ].sort( ( a, b ) => {
			const order = compareRows( a, b, sort.key ) * direction;

			// Keep the order steady for rows that tie: by name.
			return order !== 0 ? order : a.plugin.localeCompare( b.plugin );
		} );
	}, [ plugins, search, status, sort ] );

	const onSort = ( key ) => {
		setSort( ( current ) =>
			current.key === key
				? {
						key,
						direction: current.direction === 'asc' ? 'desc' : 'asc',
					}
				: { key, direction: 'asc' }
		);
	};

	const toggleRow = ( key ) => {
		setOpenKeys( ( current ) =>
			current.includes( key )
				? current.filter( ( k ) => k !== key )
				: [ ...current, key ]
		);
	};

	const statusOptions = [
		{ value: '', label: __( 'All statuses', 'tested-up-to' ) },
		{ value: 'at-risk', label: __( 'At risk', 'tested-up-to' ) },
		{ value: 'untested', label: __( 'Untested', 'tested-up-to' ) },
		{ value: 'unknown', label: __( 'Unknown', 'tested-up-to' ) },
		{ value: 'ok', label: __( 'OK', 'tested-up-to' ) },
	];

	return (
		<div className="wtut-results">
			<div className="wtut-toolbar">
				<label className="screen-reader-text" htmlFor="wtut-status">
					{ __( 'Filter by status', 'tested-up-to' ) }
				</label>
				<select
					id="wtut-status"
					value={ status }
					onChange={ ( e ) => setStatus( e.target.value ) }
				>
					{ statusOptions.map( ( option ) => (
						<option key={ option.value } value={ option.value }>
							{ option.label }
						</option>
					) ) }
				</select>

				<label className="screen-reader-text" htmlFor="wtut-search">
					{ __( 'Search plugins', 'tested-up-to' ) }
				</label>
				<input
					id="wtut-search"
					type="search"
					value={ search }
					placeholder={ __( 'Search plugins…', 'tested-up-to' ) }
					onChange={ ( e ) => setSearch( e.target.value ) }
				/>

				<span className="wtut-muted">
					{ sprintf(
						/* translators: 1: number of plugins shown, 2: total number of plugins. */
						__( 'Showing %1$d of %2$d', 'tested-up-to' ),
						rows.length,
						plugins.length
					) }
				</span>
			</div>

			<div className="wtut-table-wrap">
				<table className="wp-list-table widefat wtut-table">
					<colgroup>
						<col className="wtut-col-plugin" />
						<col className="wtut-col-version" />
						<col className="wtut-col-tested" />
						<col className="wtut-col-status" />
						<col className="wtut-col-actions" />
					</colgroup>
					<thead>
						<tr>
							<SortableHeading
								label={ __( 'Plugin', 'tested-up-to' ) }
								column="plugin"
								sort={ sort }
								onSort={ onSort }
							/>
							<SortableHeading
								label={ __( 'Version', 'tested-up-to' ) }
								column="version"
								sort={ sort }
								onSort={ onSort }
							/>
							<SortableHeading
								label={ __( 'Tested up to', 'tested-up-to' ) }
								column="tested_up_to"
								sort={ sort }
								onSort={ onSort }
							/>
							<SortableHeading
								label={ __( 'Status', 'tested-up-to' ) }
								column="status"
								sort={ sort }
								onSort={ onSort }
							/>
							<th scope="col">
								<strong>
									{ __( 'Details', 'tested-up-to' ) }
								</strong>
							</th>
						</tr>
					</thead>
					{ rows.length === 0 && (
						<tbody>
							<tr>
								<td colSpan="5">
									{ __(
										'No plugins match your search.',
										'tested-up-to'
									) }
								</td>
							</tr>
						</tbody>
					) }

					{ rows.map( ( row ) => {
						const key = getRowKey( row );
						const isOpen = openKeys.includes( key );

						// One tbody per plugin keeps a row and its explanation
						// together, so the alternating background never splits them.
						return (
							<tbody key={ key }>
								<tr>
									<td className="wtut-cell-plugin">
										<strong>{ row.plugin }</strong>
										{ row.scope !== 'site' && (
											<span className="wtut-muted">
												{ ' · ' + row.scope_label }
											</span>
										) }
									</td>
									<td>
										{ row.version }
										{ row.update && (
											<div className="wtut-muted">
												{ sprintf(
													/* translators: %s: new plugin version. */
													__(
														'Update: %s',
														'tested-up-to'
													),
													row.update
												) }
											</div>
										) }
									</td>
									<td>
										{ row.tested_up_to || (
											<span className="wtut-muted">
												—
											</span>
										) }
									</td>
									<td>
										<span
											className={ `wtut-badge wtut-badge--${ row.status }` }
										>
											{ row.status_label }
										</span>
									</td>
									<td className="wtut-cell-actions">
										<div className="wtut-actions">
											{ canUpdate &&
												'update' ===
													row.update_action && (
													<Button
														variant="secondary"
														size="small"
														onClick={ () =>
															onUpdate( row )
														}
													>
														{ __(
															'Update',
															'tested-up-to'
														) }
													</Button>
												) }
											{ 'plugins-page' ===
												row.update_action && (
												<a
													className="button button-small"
													href={ row.plugins_url }
												>
													{ __(
														'Open on Plugins page',
														'tested-up-to'
													) }
												</a>
											) }
											<Button
												variant="link"
												aria-expanded={ isOpen }
												onClick={ () =>
													toggleRow( key )
												}
											>
												{ isOpen
													? __(
															'Hide',
															'tested-up-to'
														)
													: __(
															'Why?',
															'tested-up-to'
														) }
											</Button>
										</div>
									</td>
								</tr>
								{ isOpen && (
									<tr
										className={ `wtut-reason-row wtut-reason-row--${ row.status }` }
									>
										<td colSpan="5">
											<p>{ row.details }</p>
											{ row.update &&
												row.update_reason_text && (
													<p
														className={ `wtut-update-note wtut-update-note--${
															'update' ===
															row.update_action
																? 'safe'
																: 'caution'
														}` }
													>
														<strong>
															{ __(
																'About the update:',
																'tested-up-to'
															) }
														</strong>{ ' ' }
														{
															row.update_reason_text
														}
													</p>
												) }
											{ row.next_step && (
												<p className="wtut-next-step">
													<strong>
														{ __(
															'What to do next:',
															'tested-up-to'
														) }
													</strong>{ ' ' }
													{ row.next_step.text }
													{ row.next_step.links.map(
														( link ) => (
															<span
																key={ link.url }
															>
																{ ' ' }
																<a
																	href={
																		link.url
																	}
																	target="_blank"
																	rel="noopener noreferrer"
																>
																	{
																		link.label
																	}
																</a>
															</span>
														)
													) }
												</p>
											) }
										</td>
									</tr>
								) }
							</tbody>
						);
					} ) }
				</table>
			</div>

			<p className="description">
				{ __(
					'"Tested up to" is the version declared by the plugin author. It is not proof that a plugin works or does not work with that release.',
					'tested-up-to'
				) }
			</p>
		</div>
	);
}
