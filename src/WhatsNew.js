/**
 * The "What's new" panel.
 *
 * Shown once after the plugin is updated to a version that has release notes
 * (see includes/class-wtut-whats-new.php). It lives on this plugin's own
 * screen only, and closing it is remembered.
 */
import { Button, Icon } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { check, closeSmall } from '@wordpress/icons';

/**
 * @param {Object}     props           Component props.
 * @param {Object}     props.whatsNew  Keys version, title and items.
 * @param {() => void} props.onDismiss Called when the panel is closed.
 * @return {Element} The panel.
 */
export default function WhatsNew( { whatsNew, onDismiss } ) {
	return (
		<section
			className="wtut-whatsnew"
			aria-label={ __( 'What’s new', 'tested-up-to' ) }
		>
			<div className="wtut-whatsnew__header">
				<div>
					<span className="wtut-whatsnew__badge">
						{ sprintf(
							/* translators: %s: plugin version number. */
							__( 'New in %s', 'tested-up-to' ),
							whatsNew.version
						) }
					</span>
					<h2>{ whatsNew.title }</h2>
				</div>
				<Button
					icon={ closeSmall }
					label={ __( 'Close', 'tested-up-to' ) }
					onClick={ onDismiss }
				/>
			</div>
			<ul className="wtut-whatsnew__list">
				{ whatsNew.items.map( ( item ) => (
					<li key={ item.title }>
						<Icon icon={ check } />
						<div>
							<strong>{ item.title }</strong>
							<p>{ item.text }</p>
						</div>
					</li>
				) ) }
			</ul>
			<Button variant="primary" onClick={ onDismiss }>
				{ __( 'Got it', 'tested-up-to' ) }
			</Button>
		</section>
	);
}
