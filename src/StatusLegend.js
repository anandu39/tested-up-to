/**
 * A short "what do the statuses mean?" guide.
 *
 * Collapsed by default so it does not crowd the screen, but one click away for
 * anyone who is not sure what "Untested" or "At risk" means. The wording
 * matches how the checker decides each status (includes/class-wtut-checker.php).
 */
import { __ } from '@wordpress/i18n';

/**
 * @return {Element} The collapsible legend.
 */
export default function StatusLegend() {
	const items = [
		{
			status: 'ok',
			label: __( 'OK', 'tested-up-to' ),
			text: __(
				'The plugin author says it works with this WordPress version.',
				'tested-up-to'
			),
		},
		{
			status: 'untested',
			label: __( 'Untested', 'tested-up-to' ),
			text: __(
				'The author tested it with the previous WordPress version but has not confirmed this one yet. Usually fine, but worth watching.',
				'tested-up-to'
			),
		},
		{
			status: 'at-risk',
			label: __( 'At risk', 'tested-up-to' ),
			text: __(
				'It was last tested two or more WordPress versions ago, or it has not been updated for over two years. It is the most likely to cause problems.',
				'tested-up-to'
			),
		},
		{
			status: 'unknown',
			label: __( 'Unknown', 'tested-up-to' ),
			text: __(
				'No tested version could be found, so there is nothing to compare.',
				'tested-up-to'
			),
		},
	];

	return (
		<details className="wtut-legend">
			<summary>
				{ __( 'What do the statuses mean?', 'tested-up-to' ) }
			</summary>
			<dl>
				{ items.map( ( item ) => (
					<div key={ item.status } className="wtut-legend__row">
						<dt>
							<span
								className={ `wtut-badge wtut-badge--${ item.status }` }
							>
								{ item.label }
							</span>
						</dt>
						<dd>{ item.text }</dd>
					</div>
				) ) }
			</dl>
			<p className="wtut-muted">
				{ __(
					'"Tested up to" is what the plugin author declares. It is a guide, not proof that a plugin works or fails.',
					'tested-up-to'
				) }
			</p>
		</details>
	);
}
