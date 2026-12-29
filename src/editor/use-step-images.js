import { useEffect, useRef, useState } from '@wordpress/element';
import { fetchImage } from './api';

/**
 * Loads the images of a session as object URLs.
 *
 * Drafts sit behind REST authentication, which an <img> tag can't send.
 *
 * @param {Object|null} session The current session.
 * @return {Object} Object URLs keyed by step ID.
 */
export default function useStepImages( session ) {
	const [ urls, setUrls ] = useState( {} );
	const requested = useRef( new Set() );
	const created = useRef( [] );

	useEffect( () => {
		if ( ! session ) {
			return;
		}
		session.steps.forEach( ( step ) => {
			const key = `${ session.id }/${ step.id }`;
			if ( requested.current.has( key ) ) {
				return;
			}
			requested.current.add( key );
			fetchImage( session.id, step.id )
				.then( ( blob ) => {
					const url = URL.createObjectURL( blob );
					created.current.push( url );
					setUrls( ( known ) => ( { ...known, [ key ]: url } ) );
				} )
				.catch( () => requested.current.delete( key ) );
		} );
	}, [ session ] );

	useEffect(
		() => () =>
			created.current.forEach( ( u ) => URL.revokeObjectURL( u ) ),
		[]
	);

	return session
		? Object.fromEntries(
				session.steps.map( ( step ) => [
					step.id,
					urls[ `${ session.id }/${ step.id }` ],
				] )
		  )
		: {};
}
