/**
 * The update confirmation dialog.
 *
 * It does two jobs. Before the update it asks the person to confirm and to
 * tick that they have a backup. Once they confirm, the same dialog stays open
 * and tells them not to refresh or leave the page until the update is done.
 * It cannot be closed while the update is running.
 */
import { useState } from '@wordpress/element';
import { Button, CheckboxControl, Modal, Spinner } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

/**
 * @param {Object}     props            Component props.
 * @param {Object}     props.row        The plugin row being updated.
 * @param {boolean}    props.isUpdating Whether the update is running right now.
 * @param {() => void} props.onConfirm  Called when the person confirms.
 * @param {() => void} props.onCancel   Called when the person backs out.
 */
export default function UpdateConfirm( {
	row,
	isUpdating,
	onConfirm,
	onCancel,
} ) {
	const [ hasBackup, setHasBackup ] = useState( false );

	if ( isUpdating ) {
		return (
			<Modal
				title={ __( 'Updating… please wait', 'tested-up-to' ) }
				onRequestClose={ () => {} }
				isDismissible={ false }
				shouldCloseOnClickOutside={ false }
				shouldCloseOnEsc={ false }
				className="wtut-modal"
			>
				<p className="wtut-modal__progress">
					<Spinner />{ ' ' }
					{ sprintf(
						/* translators: %s: plugin name. */
						__( 'Updating %s…', 'tested-up-to' ),
						row.plugin
					) }
				</p>
				<p className="wtut-callout wtut-callout--warning">
					{ __(
						'Do not refresh this page, close it, or change anything until the update is finished. Stopping halfway can leave the plugin broken.',
						'tested-up-to'
					) }
				</p>
			</Modal>
		);
	}

	return (
		<Modal
			title={ sprintf(
				/* translators: %s: plugin name. */
				__( 'Update %s?', 'tested-up-to' ),
				row.plugin
			) }
			onRequestClose={ onCancel }
			className="wtut-modal"
		>
			<p>
				{ sprintf(
					/* translators: 1: old version, 2: new version. */
					__( 'This will update from %1$s to %2$s.', 'tested-up-to' ),
					row.version,
					row.update
				) }
			</p>
			<p className="wtut-callout wtut-callout--warning">
				{ __(
					'Take a backup first. Updates can occasionally break a site, and a recent backup of your files and database lets you restore it.',
					'tested-up-to'
				) }
			</p>
			<CheckboxControl
				label={ __(
					'I have a recent backup of my site.',
					'tested-up-to'
				) }
				checked={ hasBackup }
				onChange={ setHasBackup }
			/>
			<div className="wtut-modal__actions">
				<Button variant="tertiary" onClick={ onCancel }>
					{ __( 'Cancel', 'tested-up-to' ) }
				</Button>
				<Button
					variant="primary"
					disabled={ ! hasBackup }
					onClick={ onConfirm }
				>
					{ __( 'Update now', 'tested-up-to' ) }
				</Button>
			</div>
		</Modal>
	);
}
