import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	Card,
	CardBody,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

const PATH = '/jcore-banaani/v1/settings';

export default function App() {
	const [ settings, setSettings ] = useState( null );
	const [ apiKey, setApiKey ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );

	useEffect( () => {
		apiFetch( { path: PATH } )
			.then( setSettings )
			.catch( ( e ) =>
				setNotice( { status: 'error', text: e.message } )
			);
	}, [] );

	const change = ( changes ) => setSettings( { ...settings, ...changes } );

	const save = async ( data ) => {
		setBusy( true );
		setNotice( null );
		try {
			setSettings(
				await apiFetch( { path: PATH, method: 'POST', data } )
			);
			setApiKey( '' );
			setNotice( {
				status: 'success',
				text: __( 'Settings saved.', 'jcore-banaani' ),
			} );
		} catch ( e ) {
			setNotice( { status: 'error', text: e.message } );
		}
		setBusy( false );
	};

	const submit = ( event ) => {
		event.preventDefault();
		const data = {
			daily_limit: parseInt( settings.daily_limit, 10 ) || 0,
			default_size: settings.default_size,
		};
		if ( apiKey ) {
			data.api_key = apiKey;
		}
		save( data );
	};

	const external =
		settings &&
		[ 'constant', 'environment' ].includes( settings.key_source );
	const stored = settings?.key_source === 'database';

	return (
		<div className="wrap jcore-banaani-admin">
			<h1>{ __( 'JCORE Banaani', 'jcore-banaani' ) }</h1>
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.text }
				</Notice>
			) }
			<Card>
				<CardBody>
					{ ! settings && <Spinner /> }
					{ settings && (
						<form onSubmit={ submit }>
							{ external ? (
								<p>
									{ __(
										'The Gemini API key is set on the server with JCORE_BANAANI_API_KEY.',
										'jcore-banaani'
									) }
								</p>
							) : (
								<TextControl
									__nextHasNoMarginBottom
									__next40pxDefaultSize
									type="password"
									autoComplete="new-password"
									label={ __(
										'Gemini API key',
										'jcore-banaani'
									) }
									placeholder={
										stored ? '••••••••••••••••' : ''
									}
									help={
										stored
											? __(
													'A key is saved. Enter a new one to replace it.',
													'jcore-banaani'
											  )
											: __(
													'Create a key in Google AI Studio. Image generation needs a paid plan.',
													'jcore-banaani'
											  )
									}
									value={ apiKey }
									onChange={ setApiKey }
								/>
							) }
							<TextControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								type="number"
								min={ 0 }
								label={ __(
									'Images per day',
									'jcore-banaani'
								) }
								help={ sprintf(
									/* translators: %d: number of images. */
									__(
										'The limit is shared by everyone on this site. Made today: %d.',
										'jcore-banaani'
									),
									settings.used_today
								) }
								value={ settings.daily_limit }
								onChange={ ( value ) =>
									change( { daily_limit: value } )
								}
							/>
							<SelectControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								label={ __( 'Default size', 'jcore-banaani' ) }
								help={ __(
									'Larger images cost more and take longer.',
									'jcore-banaani'
								) }
								options={ [ '1K', '2K', '4K' ].map(
									( size ) => ( { label: size, value: size } )
								) }
								value={ settings.default_size }
								onChange={ ( value ) =>
									change( { default_size: value } )
								}
							/>
							<div className="jcore-banaani-admin__actions">
								<Button
									variant="primary"
									type="submit"
									isBusy={ busy }
									disabled={ busy }
								>
									{ __( 'Save settings', 'jcore-banaani' ) }
								</Button>
								{ stored && (
									<Button
										variant="tertiary"
										isDestructive
										disabled={ busy }
										onClick={ () =>
											save( { api_key: '' } )
										}
									>
										{ __(
											'Remove API key',
											'jcore-banaani'
										) }
									</Button>
								) }
							</div>
						</form>
					) }
				</CardBody>
			</Card>
		</div>
	);
}
