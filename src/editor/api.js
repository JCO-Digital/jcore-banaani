import apiFetch from '@wordpress/api-fetch';

const ROOT = '/jcore-banaani/v1';

const post = ( path, data = {} ) =>
	apiFetch( { path: ROOT + path, method: 'POST', data } );

export const createSession = ( attachment ) =>
	post( '/sessions', { attachment } );

export const getSession = ( id ) =>
	apiFetch( { path: `${ ROOT }/sessions/${ id }` } );

export const deleteSession = ( id ) =>
	apiFetch( { path: `${ ROOT }/sessions/${ id }`, method: 'DELETE' } );

export const saveStep = ( id, data ) => post( `/sessions/${ id }/save`, data );

export const replaceWithStep = ( id, step ) =>
	post( `/sessions/${ id }/replace`, { step } );

export const restoreAttachment = ( id ) =>
	post( `/attachments/${ id }/restore` );

export const fetchImage = ( id, step ) =>
	apiFetch( {
		path: `${ ROOT }/sessions/${ id }/steps/${ step }/image`,
		parse: false,
	} ).then( ( response ) => response.blob() );

const wait = ( ms ) => new Promise( ( resolve ) => setTimeout( resolve, ms ) );

/**
 * Generates an image.
 *
 * The server finishes the job even when a proxy closes the connection first, so
 * on a broken answer this keeps looking for the result for a while.
 *
 * @param {Object} session The current session.
 * @param {Object} data    Request data.
 * @return {Promise<Object>} The updated session.
 */
export async function generate( session, data ) {
	try {
		return await post( `/sessions/${ session.id }/generate`, data );
	} catch ( error ) {
		const isBroken = [ 'fetch_error', 'invalid_json' ].includes(
			error.code
		);
		if ( ! isBroken ) {
			throw error;
		}
		for ( let attempt = 0; attempt < 20; attempt++ ) {
			await wait( 6000 );
			const latest = await getSession( session.id ).catch( () => null );
			if ( latest && latest.steps.length > session.steps.length ) {
				return latest;
			}
		}
		throw error;
	}
}
