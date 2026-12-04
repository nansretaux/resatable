import apiFetch from '@wordpress/api-fetch';

const base = '/resatable/v1/admin/events';

export const listEvents = () => apiFetch( { path: base } );

export const getEvent = ( id ) => apiFetch( { path: `${ base }/${ id }` } );

export const saveEvent = ( event ) =>
	apiFetch( {
		path: event.id ? `${ base }/${ event.id }` : base,
		method: event.id ? 'PUT' : 'POST',
		data: event,
	} );

export const deleteEvent = ( id ) =>
	apiFetch( { path: `${ base }/${ id }`, method: 'DELETE' } );

export const duplicateEvent = ( id ) =>
	apiFetch( { path: `${ base }/${ id }/duplicate`, method: 'POST' } );

export const createPage = ( id ) =>
	apiFetch( { path: `${ base }/${ id }/page`, method: 'POST' } );

/** which : 'gm' (lien MJ) ou 'desk' (lien de gestion). */
export const regenerateToken = ( id, which = 'gm' ) =>
	apiFetch( { path: `${ base }/${ id }/token`, method: 'POST', data: { which } } );

/** Supprime toutes les joueureuses et MJs, leurs tables et inscriptions. */
export const clearPeople = ( id ) => apiFetch( { path: `${ base }/${ id }/people`, method: 'DELETE' } );

export const setCapReleased = ( id, released ) =>
	apiFetch( {
		path: `${ base }/${ id }/cap`,
		method: 'POST',
		data: { released },
	} );

// Événement, journal et chiffres de l'en-tête.
export const getBoard = ( id ) => apiFetch( { path: `${ base }/${ id }/board` } );

export const sendTestMail = ( eventId ) =>
	apiFetch( { path: `${ base }/${ eventId }/test-mail`, method: 'POST' } );

/**
 * Transforme une erreur de l'API en liste de messages affichables.
 */
export function errorMessages( error ) {
	if ( Array.isArray( error?.data?.messages ) ) {
		return error.data.messages;
	}
	return [ error?.message || 'Une erreur inconnue est survenue.' ];
}
