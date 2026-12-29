import { Button, Modal, Notice, TextControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

export function SaveModal( { attachment, busy, onSave, onClose } ) {
	const [ title, setTitle ] = useState( attachment?.title ?? '' );
	const [ alt, setAlt ] = useState( attachment?.alt ?? '' );

	return (
		<Modal
			title={ __( 'Save as new image', 'jcore-banaani' ) }
			onRequestClose={ onClose }
			size="medium"
		>
			<form
				className="jcore-banaani-modal"
				onSubmit={ ( event ) => {
					event.preventDefault();
					onSave( { title, alt } );
				} }
			>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Title', 'jcore-banaani' ) }
					value={ title }
					onChange={ setTitle }
				/>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Alternative text', 'jcore-banaani' ) }
					help={ __(
						'Describes the image to people who cannot see it.',
						'jcore-banaani'
					) }
					value={ alt }
					onChange={ setAlt }
				/>
				<div className="jcore-banaani-modal__actions">
					<Button variant="tertiary" onClick={ onClose }>
						{ __( 'Cancel', 'jcore-banaani' ) }
					</Button>
					<Button
						variant="primary"
						type="submit"
						isBusy={ busy }
						disabled={ busy }
					>
						{ __( 'Save to media library', 'jcore-banaani' ) }
					</Button>
				</div>
			</form>
		</Modal>
	);
}

export function ReplaceModal( { step, busy, onReplace, onClose } ) {
	const {
		mime,
		url_changes: urlChanges,
		size_changes: sizeChanges,
		upscaled,
	} = step.replace;

	return (
		<Modal
			title={ __( 'Replace the original image?', 'jcore-banaani' ) }
			onRequestClose={ onClose }
			size="medium"
		>
			<div className="jcore-banaani-modal">
				<p>
					{ __(
						'The image changes everywhere it is used. The original is kept, so you can restore it later.',
						'jcore-banaani'
					) }
				</p>
				{ urlChanges && (
					<Notice status="warning" isDismissible={ false }>
						{ sprintf(
							/* translators: %s: file format, such as PNG. */
							__(
								'The file format changes to %s, so the image gets a new address. Pages that link directly to the old file keep showing the old picture until you update them.',
								'jcore-banaani'
							),
							mime.replace( 'image/', '' ).toUpperCase()
						) }
					</Notice>
				) }
				{ ! urlChanges && sizeChanges && (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'The proportions change, so some thumbnails get new addresses. Pages that use those sizes directly keep showing the old picture until you update them.',
							'jcore-banaani'
						) }
					</Notice>
				) }
				{ upscaled && (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'This version is smaller than the original and will be scaled up. Generate it at a larger size for a sharper result.',
							'jcore-banaani'
						) }
					</Notice>
				) }
				<div className="jcore-banaani-modal__actions">
					<Button variant="tertiary" onClick={ onClose }>
						{ __( 'Cancel', 'jcore-banaani' ) }
					</Button>
					<Button
						variant="primary"
						isBusy={ busy }
						disabled={ busy }
						onClick={ onReplace }
					>
						{ __( 'Replace original', 'jcore-banaani' ) }
					</Button>
				</div>
			</div>
		</Modal>
	);
}
