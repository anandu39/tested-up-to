/**
 * The "Update news" card.
 *
 * Says in plain words where the next WordPress release stands and which plugin
 * updates are waiting. The text is written by the server (see
 * includes/class-wtut-news.php); this component only lays it out.
 */
import { Icon } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { caution, check, info } from '@wordpress/icons';

/**
 * One plugin in a list.
 *
 * @param {Object}  props         Component props.
 * @param {Object}  props.item    Keys plugin, version, update, text and plugins_url.
 * @param {boolean} props.isReady Whether the update is ready (otherwise it needs a closer look).
 * @return {Element} The list item.
 */
function NewsItem( { item, isReady } ) {
	return (
		<li className="wtut-news__item">
			<Icon icon={ isReady ? check : caution } />
			<div>
				<strong>{ item.plugin }</strong>{ ' ' }
				<span className="wtut-muted">
					{ sprintf(
						/* translators: 1: installed plugin version, 2: new plugin version. */
						__( '%1$s to %2$s', 'tested-up-to' ),
						item.version,
						item.update
					) }
				</span>
				{ ! isReady && item.text && <p>{ item.text }</p> }
				{ ! isReady && item.plugins_url && (
					<a href={ item.plugins_url }>
						{ __( 'Open on Plugins page', 'tested-up-to' ) }
					</a>
				) }
			</div>
		</li>
	);
}

/**
 * @param {Object} props      Component props.
 * @param {Object} props.news Keys has_news, wordpress and plugins.
 * @return {Element|null} The card, or nothing when there is no news.
 */
export default function UpdateNews( { news } ) {
	if ( ! news || ! news.has_news ) {
		return null;
	}

	const { wordpress, plugins } = news;

	// The summary line already names a single group, so headings are only
	// needed when both groups are listed.
	const showHeadings = plugins.ready.length > 0 && plugins.check.length > 0;

	return (
		<section
			className="wtut-news"
			aria-label={ __( 'Update news', 'tested-up-to' ) }
		>
			<h2>{ __( 'Update news', 'tested-up-to' ) }</h2>

			<div
				className={ `wtut-news__block wtut-news__block--${ wordpress.tone }` }
			>
				<Icon icon={ 'warning' === wordpress.tone ? caution : info } />
				<div>
					<strong>{ wordpress.title }</strong>
					<p>{ wordpress.text }</p>
				</div>
			</div>

			<div className="wtut-news__block wtut-news__block--plugins">
				<div>
					<strong>{ plugins.summary }</strong>

					{ plugins.ready.length > 0 && (
						<>
							{ showHeadings && (
								<h3>
									{ __( 'Ready to update', 'tested-up-to' ) }
								</h3>
							) }
							<ul className="wtut-news__list wtut-news__list--ready">
								{ plugins.ready.map( ( item ) => (
									<NewsItem
										key={ item.plugin }
										item={ item }
										isReady
									/>
								) ) }
							</ul>
						</>
					) }

					{ plugins.check.length > 0 && (
						<>
							{ showHeadings && (
								<h3>
									{ __(
										'Needs a closer look',
										'tested-up-to'
									) }
								</h3>
							) }
							<ul className="wtut-news__list wtut-news__list--check">
								{ plugins.check.map( ( item ) => (
									<NewsItem
										key={ item.plugin }
										item={ item }
										isReady={ false }
									/>
								) ) }
							</ul>
						</>
					) }
				</div>
			</div>
		</section>
	);
}
