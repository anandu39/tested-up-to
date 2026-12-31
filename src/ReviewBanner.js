/**
 * The "please leave a review" banner.
 *
 * It shows only on this plugin's own screen, and only when the server says it
 * is due (see includes/class-wtut-notices.php). Every choice hides it at once:
 * Yes opens the review page and never asks again, No asks again in three
 * months, Skip asks again in a week, and Never stops it for good.
 */
import { Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { next, thumbsDown, thumbsUp, unseen } from '@wordpress/icons';

/**
 * @param {Object}                   props          Component props.
 * @param {string}                   props.url      The review page on WordPress.org.
 * @param {(action: string) => void} props.onChoose Called with yes, no, skip or never.
 * @return {Element} The banner.
 */
export default function ReviewBanner( { url, onChoose } ) {
	const choose = ( action ) => () => {
		if ( 'yes' === action ) {
			// Open the tab straight from the click so browsers allow it.
			window.open( url, '_blank', 'noopener,noreferrer' );
		}

		onChoose( action );
	};

	return (
		<section
			className="wtut-review"
			aria-label={ __( 'Review Tested Up To', 'tested-up-to' ) }
		>
			<div className="wtut-review__text">
				<strong>
					{ __( 'Is Tested Up To useful to you?', 'tested-up-to' ) }
				</strong>
				<p>
					{ __(
						'A short review on WordPress.org helps other site owners find it. It takes about a minute.',
						'tested-up-to'
					) }
				</p>
			</div>
			<div className="wtut-review__actions">
				<Button
					variant="primary"
					icon={ thumbsUp }
					onClick={ choose( 'yes' ) }
				>
					{ __( 'Yes, review it', 'tested-up-to' ) }
				</Button>
				<Button
					variant="secondary"
					icon={ thumbsDown }
					onClick={ choose( 'no' ) }
				>
					{ __( 'No', 'tested-up-to' ) }
				</Button>
				<Button
					variant="secondary"
					icon={ next }
					onClick={ choose( 'skip' ) }
				>
					{ __( 'Skip', 'tested-up-to' ) }
				</Button>
				<Button
					variant="tertiary"
					icon={ unseen }
					onClick={ choose( 'never' ) }
				>
					{ __( 'Never ask again', 'tested-up-to' ) }
				</Button>
			</div>
		</section>
	);
}
