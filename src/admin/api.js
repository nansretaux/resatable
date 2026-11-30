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

/** which : 'gm' (lien MJ) ou 'desk' (lien Inscription Rapide). */
export const regenerateToken = ( id, which = 'gm' ) =>
	apiFetch( { path: `${ base }/${ id }/token`, method: 'POST', data: { which } } );

export const setCapReleased = ( id, released ) =>
	apiFetch( {
		path: `${ base }/${ id }/cap`,
		method: 'POST',
		data: { released },
	} );

// Tableau de bord des orgas : chaque action renvoie le tableau de bord à jour.
export const getBoard = ( id ) => apiFetch( { path: `${ base }/${ id }/board` } );

export const saveGame = ( eventId, gameId, data ) =>
	apiFetch( {
		path: gameId ? `${ base }/${ eventId }/games/${ gameId }` : `${ base }/${ eventId }/games`,
		method: gameId ? 'PUT' : 'POST',
		data,
	} );

export const cancelGame = ( eventId, gameId ) =>
	apiFetch( { path: `${ base }/${ eventId }/games/${ gameId }`, method: 'DELETE' } );

export const addPlayer = ( eventId, gameId, who ) =>
	apiFetch( { path: `${ base }/${ eventId }/games/${ gameId }/players`, method: 'POST', data: who } );

export const removePlayer = ( eventId, gameId, personId ) =>
	apiFetch( { path: `${ base }/${ eventId }/games/${ gameId }/players/${ personId }`, method: 'DELETE' } );

export const addPerson = ( eventId, data ) =>
	apiFetch( { path: `${ base }/${ eventId }/people`, method: 'POST', data } );

export const updatePerson = ( eventId, personId, data ) =>
	apiFetch( { path: `${ base }/${ eventId }/people/${ personId }`, method: 'PUT', data } );

export const deletePerson = ( eventId, personId ) =>
	apiFetch( { path: `${ base }/${ eventId }/people/${ personId }`, method: 'DELETE' } );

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
