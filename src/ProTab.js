/**
 * The Pro tab.
 *
 * Lists what the separate "Tested Up To Pro" add-on is planned to offer. The
 * list comes from the server (see includes/class-wtut-extensions.php), so an
 * add-on can mark its features as available without changing this screen.
 * Nothing in the free plugin is locked: this tab only describes what is coming.
 * There is no buy button, and the "Learn more" link only appears once an
 * add-on supplies a real address.
 */
import { Icon } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import {
	bell,
	calendar,
	chartBar,
	comment,
	download,
	external,
	globe,
	info,
} from '@wordpress/icons';

const ICONS = {
	'scheduled-scans': calendar,
	'update-watch': bell,
	'chat-alerts': comment,
	history: chartBar,
	'client-reports': download,
	'multisite-dashboard': globe,
};

/**
 * @param {Object} props     Component props.
 * @param {Object} props.pro Keys active, upgrade_url and features.
 * @return {Element} The tab content.
 */
export default function ProTab( { pro } ) {
	const features = pro && Array.isArray( pro.features ) ? pro.features : [];

	return (
		<div className="wtut-pro">
			<h2>{ __( 'Tested Up To Pro', 'tested-up-to' ) }</h2>
			<p className="wtut-pro__intro">
				{ pro?.active
					? __(
							'Thank you for supporting Tested Up To. Your extra features are listed below.',
							'tested-up-to'
						)
					: __(
							'A separate add-on is planned for people who look after many sites. Everything you see in this plugin stays free and keeps working.',
							'tested-up-to'
						) }
			</p>

			<ul className="wtut-pro__list">
				{ features.map( ( feature ) => (
					<li key={ feature.id } className="wtut-pro__card">
						<Icon icon={ ICONS[ feature.id ] || info } />
						<div>
							<div className="wtut-pro__title">
								<strong>{ feature.title }</strong>
								<span
									className={ `wtut-pro__badge wtut-pro__badge--${ feature.status }` }
								>
									{ 'available' === feature.status
										? __( 'Available', 'tested-up-to' )
										: __( 'Planned', 'tested-up-to' ) }
								</span>
							</div>
							<p>{ feature.text }</p>
						</div>
					</li>
				) ) }
			</ul>

			{ pro?.upgrade_url && (
				<p>
					<a
						href={ pro.upgrade_url }
						target="_blank"
						rel="noopener noreferrer"
					>
						{ __( 'Learn more', 'tested-up-to' ) }
						<Icon icon={ external } size={ 16 } />
					</a>
				</p>
			) }
		</div>
	);
}
