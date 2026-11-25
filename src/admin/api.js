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

export const regenerateToken = ( id ) =>
	apiFetch( { path: `${ base }/${ id }/token`, method: 'POST' } );

export const setCapReleased = ( id, released ) =>
	apiFetch( {
		path: `${ base }/${ id }/cap`,
		method: 'POST',
		data: { released },
	} );

export const listPages = () =>
	apiFetch( {
		path: '/wp/v2/pages?per_page=100&status=publish,private,draft&_fields=id,title,status&orderby=title&order=asc',
	} );

/**
 * Transforme une erreur de l'API en liste de messages affichables.
 */
export function errorMessages( error ) {
	if ( Array.isArray( error?.data?.messages ) ) {
		return error.data.messages;
	}
	return [ error?.message || 'Une erreur inconnue est survenue.' ];
}
