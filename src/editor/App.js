import {
	Button,
	CheckboxControl,
	Modal,
	Notice,
	SelectControl,
	TextareaControl,
} from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import * as api from './api';
import Preview from './Preview';
import { ReplaceModal, SaveModal } from './SaveModal';
import useStepImages from './use-step-images';

const config = window.jcoreBanaani ?? {};
const params = new URLSearchParams( window.location.search );

const rememberSession = ( session ) => {
	const url = new URL( window.location.href );
	url.searchParams.set( 'session', session.id );
	window.history.replaceState( null, '', url );
};

export default function App() {
	const [ session, setSession ] = useState( null );
	const [ currentId, setCurrentId ] = useState( 0 );
	const [ prompt, setPrompt ] = useState( '' );
	const [ ratio, setRatio ] = useState( '' );
	const [ size, setSize ] = useState( config.defaultSize );
	const [ transparent, setTransparent ] = useState( false );
	const [ compare, setCompare ] = useState( false );
	const [ busy, setBusy ] = useState( '' );
	const [ error, setError ] = useState( '' );
	const [ modal, setModal ] = useState( '' );
	const [ saved, setSaved ] = useState( null );
	const started = useRef( false );
	const images = useStepImages( session );

	const current = session?.steps.find( ( { id } ) => id === currentId );
	const attachment = session?.attachment;
	const hasResults = !! session?.steps.some( ( { base } ) => ! base );
	const before = current && images[ current.parent ];

	const open = ( next ) => {
		const last = next.steps[ next.steps.length - 1 ];
		setSession( next );
		setCurrentId( last?.id ?? 0 );
		setTransparent( last?.alpha ?? false );
		rememberSession( next );
	};

	const run = async ( message, task ) => {
		setBusy( message );
		setError( '' );
		try {
			await task();
		} catch ( e ) {
			setError(
				e.message || __( 'Something went wrong.', 'jcore-banaani' )
			);
		}
		setBusy( '' );
	};

	useEffect( () => {
		if ( started.current ) {
			return;
		}
		started.current = true;
		const start = async () => {
			// A reload picks up where the user was.
			const known = params.get( 'session' );
			const resumed =
				known && ( await api.getSession( known ).catch( () => null ) );
			open(
				resumed ||
					( await api.createSession(
						Number( params.get( 'attachment' ) ) || 0
					) )
			);
		};
		run( __( 'Opening…', 'jcore-banaani' ), start );
	}, [] );

	const select = ( step ) => {
		setCurrentId( step.id );
		setTransparent( step.alpha );
	};

	const generate = ( data ) =>
		run(
			__( 'Generating, this can take a minute…', 'jcore-banaani' ),
			async () => {
				open(
					await api.generate( session, {
						parent: currentId,
						aspect_ratio: ratio,
						size,
						...data,
					} )
				);
				setPrompt( '' );
			}
		);

	const submit = ( event ) => {
		event?.preventDefault();
		if ( prompt.trim() && ready ) {
			generate( { prompt, transparent } );
		}
	};

	const store = ( task ) =>
		run( __( 'Saving…', 'jcore-banaani' ), async () => {
			try {
				setSaved( await task() );
			} finally {
				setModal( '' );
			}
		} );

	const restore = ( id ) =>
		run( __( 'Restoring…', 'jcore-banaani' ), async () => {
			await api.restoreAttachment( id );
			if ( session ) {
				await api.deleteSession( session.id ).catch( () => {} );
			}
			window.location.assign(
				`${ config.editorUrl }&attachment=${ id }`
			);
		} );

	const leave = () =>
		run( __( 'Closing…', 'jcore-banaani' ), async () => {
			if ( session && ! saved ) {
				await api.deleteSession( session.id ).catch( () => {} );
			}
			window.location.assign( config.libraryUrl );
		} );

	const ready = !! session && ! busy && config.hasKey;

	if ( saved ) {
		return (
			<div className="jcore-banaani-editor jcore-banaani-editor--done">
				<h1>{ __( 'Saved to the media library', 'jcore-banaani' ) }</h1>
				{ error && (
					<Notice status="error" isDismissible={ false }>
						{ error }
					</Notice>
				) }
				<img
					src={ `${ saved.url }?banaani=${ Date.now() }` }
					alt={ saved.alt }
				/>
				{ saved.can_restore && (
					<p>
						{ __(
							'Browsers and caches may show an older version of a replaced image for a while.',
							'jcore-banaani'
						) }
					</p>
				) }
				<div className="jcore-banaani-modal__actions">
					<Button variant="primary" href={ saved.edit_url }>
						{ __( 'Open in media library', 'jcore-banaani' ) }
					</Button>
					<Button
						variant="secondary"
						href={ `${ config.editorUrl }&attachment=${ saved.id }` }
					>
						{ __( 'Keep editing', 'jcore-banaani' ) }
					</Button>
					<Button variant="secondary" href={ config.editorUrl }>
						{ __( 'Create a new image', 'jcore-banaani' ) }
					</Button>
					{ saved.can_restore && (
						<Button
							variant="tertiary"
							disabled={ !! busy }
							onClick={ () => restore( saved.id ) }
						>
							{ __( 'Restore original', 'jcore-banaani' ) }
						</Button>
					) }
				</div>
			</div>
		);
	}

	return (
		<div className="jcore-banaani-editor">
			<header className="jcore-banaani-editor__header">
				<h1>
					{ attachment
						? sprintf(
								/* translators: %s: image title. */
								__( 'Editing %s', 'jcore-banaani' ),
								attachment.title
						  )
						: __( 'New image', 'jcore-banaani' ) }
				</h1>
				{ attachment?.can_restore && (
					<Button
						variant="tertiary"
						disabled={ !! busy }
						onClick={ () => setModal( 'restore' ) }
					>
						{ __( 'Restore original', 'jcore-banaani' ) }
					</Button>
				) }
				<Button
					variant="tertiary"
					disabled={ !! busy }
					onClick={ () =>
						hasResults ? setModal( 'close' ) : leave()
					}
				>
					{ __( 'Close', 'jcore-banaani' ) }
				</Button>
				{ current?.replace && ! current.base && (
					<Button
						variant="secondary"
						disabled={ !! busy }
						onClick={ () => setModal( 'replace' ) }
					>
						{ __( 'Replace original', 'jcore-banaani' ) }
					</Button>
				) }
				<Button
					variant="primary"
					disabled={ !! busy || ! current || current.base }
					onClick={ () => setModal( 'save' ) }
				>
					{ __( 'Save as new', 'jcore-banaani' ) }
				</Button>
			</header>

			<main className="jcore-banaani-editor__main">
				{ error && (
					<Notice status="error" onRemove={ () => setError( '' ) }>
						{ error }
					</Notice>
				) }
				{ ! config.hasKey && (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'A Gemini API key is needed before images can be made.',
							'jcore-banaani'
						) }{ ' ' }
						{ config.settingsUrl ? (
							<a href={ config.settingsUrl }>
								{ __( 'Add a key', 'jcore-banaani' ) }
							</a>
						) : (
							__( 'Ask an administrator.', 'jcore-banaani' )
						) }
					</Notice>
				) }
				<Preview
					url={ images[ currentId ] }
					before={ compare ? before : undefined }
					busy={ busy }
				/>
				{ current && (
					<div className="jcore-banaani-editor__details">
						{ `${ current.width } × ${ current.height }` }
						{ before && (
							<Button
								size="small"
								variant="tertiary"
								isPressed={ compare }
								onClick={ () => setCompare( ! compare ) }
							>
								{ __( 'Compare', 'jcore-banaani' ) }
							</Button>
						) }
					</div>
				) }
				{ session?.steps.length > 0 && (
					<ol className="jcore-banaani-editor__history">
						{ session.steps.map( ( step ) => {
							const label = step.base
								? __( 'Original', 'jcore-banaani' )
								: step.label;
							return (
								<li key={ step.id }>
									<button
										type="button"
										aria-pressed={ step.id === currentId }
										disabled={ !! busy }
										title={ label }
										onClick={ () => select( step ) }
									>
										<span className="jcore-banaani-editor__thumb">
											{ images[ step.id ] && (
												<img
													src={ images[ step.id ] }
													alt=""
												/>
											) }
										</span>
										<span className="jcore-banaani-editor__label">
											{ label }
										</span>
									</button>
								</li>
							);
						} ) }
					</ol>
				) }
			</main>

			<form className="jcore-banaani-editor__sidebar" onSubmit={ submit }>
				<TextareaControl
					__nextHasNoMarginBottom
					rows={ 5 }
					maxLength={ 5000 }
					label={
						current
							? __( 'What should change?', 'jcore-banaani' )
							: __( 'Describe the image', 'jcore-banaani' )
					}
					value={ prompt }
					onChange={ setPrompt }
					onKeyDown={ ( event ) => {
						if (
							event.key === 'Enter' &&
							( event.ctrlKey || event.metaKey )
						) {
							submit( event );
						}
					} }
				/>
				<SelectControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Aspect ratio', 'jcore-banaani' ) }
					value={ ratio }
					options={ [
						{
							value: '',
							label: current
								? __( 'Same as the image', 'jcore-banaani' )
								: __( 'Automatic', 'jcore-banaani' ),
						},
						...config.ratios.map( ( value ) => ( {
							value,
							label: value,
						} ) ),
					] }
					onChange={ setRatio }
				/>
				<SelectControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Size', 'jcore-banaani' ) }
					value={ size }
					options={ config.sizes.map( ( value ) => ( {
						value,
						label: value,
					} ) ) }
					onChange={ setSize }
				/>
				<CheckboxControl
					__nextHasNoMarginBottom
					label={ __( 'Transparent background', 'jcore-banaani' ) }
					checked={ transparent }
					onChange={ setTransparent }
				/>
				<Button
					variant="primary"
					type="submit"
					className="jcore-banaani-editor__generate"
					disabled={ ! ready || ! prompt.trim() }
				>
					{ current
						? __( 'Apply change', 'jcore-banaani' )
						: __( 'Create image', 'jcore-banaani' ) }
				</Button>

				{ current && (
					<fieldset className="jcore-banaani-editor__filters">
						<legend>{ __( 'Filters', 'jcore-banaani' ) }</legend>
						{ config.filters.map( ( filter ) => (
							<Button
								key={ filter.id }
								variant="secondary"
								disabled={
									! ready || ( filter.needsRatio && ! ratio )
								}
								onClick={ () =>
									generate( { filter: filter.id } )
								}
							>
								{ filter.label }
							</Button>
						) ) }
						{ ! ratio &&
							config.filters.some(
								( { needsRatio } ) => needsRatio
							) && (
								<p>
									{ __(
										'Choose an aspect ratio above to extend the image.',
										'jcore-banaani'
									) }
								</p>
							) }
					</fieldset>
				) }
			</form>

			{ modal === 'save' && (
				<SaveModal
					attachment={ attachment }
					busy={ !! busy }
					onClose={ () => setModal( '' ) }
					onSave={ ( texts ) =>
						store( () =>
							api.saveStep( session.id, {
								step: currentId,
								...texts,
							} )
						)
					}
				/>
			) }
			{ modal === 'replace' && (
				<ReplaceModal
					step={ current }
					busy={ !! busy }
					onClose={ () => setModal( '' ) }
					onReplace={ () =>
						store( () =>
							api.replaceWithStep( session.id, currentId )
						)
					}
				/>
			) }
			{ ( modal === 'close' || modal === 'restore' ) && (
				<Modal
					title={
						modal === 'close'
							? __( 'Discard your edits?', 'jcore-banaani' )
							: __( 'Restore the original?', 'jcore-banaani' )
					}
					onRequestClose={ () => setModal( '' ) }
					size="small"
				>
					<p>
						{ modal === 'close'
							? __(
									'The versions you have not saved will be deleted.',
									'jcore-banaani'
							  )
							: __(
									'The image goes back to how it was before it was first replaced. Unsaved versions here are deleted.',
									'jcore-banaani'
							  ) }
					</p>
					<div className="jcore-banaani-modal__actions">
						<Button
							variant="tertiary"
							onClick={ () => setModal( '' ) }
						>
							{ __( 'Cancel', 'jcore-banaani' ) }
						</Button>
						<Button
							variant="primary"
							isDestructive={ modal === 'close' }
							disabled={ !! busy }
							onClick={ () => {
								setModal( '' );
								if ( modal === 'close' ) {
									leave();
								} else {
									restore( attachment.id );
								}
							} }
						>
							{ modal === 'close'
								? __( 'Discard and close', 'jcore-banaani' )
								: __( 'Restore original', 'jcore-banaani' ) }
						</Button>
					</div>
				</Modal>
			) }
		</div>
	);
}
