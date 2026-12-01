import { createRequest } from '../front/api';

/** Chaque action renvoie toutes les données à jour ; getActor : prénom de l'orga, pour le journal. */
export function createManageApi( slug, token, getActor ) {
	const request = createRequest( () => ( {
		'X-Resatable-Desk': token,
		'X-Resatable-Actor': encodeURIComponent( getActor() ),
	} ) );
	const base = `events/${ encodeURIComponent( slug ) }/desk`;
	return {
		load: () => request( 'GET', base ),
		check: ( data ) => request( 'POST', `${ base }/check`, data ),
		saveGame: ( id, data ) => request( id ? 'PUT' : 'POST', id ? `${ base }/games/${ id }` : `${ base }/games`, data ),
		cancelGame: ( id ) => request( 'DELETE', `${ base }/games/${ id }` ),
		book: ( game, person ) => request( 'POST', `${ base }/games/${ game }/players/${ person }` ),
		unbook: ( game, person ) => request( 'DELETE', `${ base }/games/${ game }/players/${ person }` ),
		addPerson: ( data ) => request( 'POST', `${ base }/people`, data ),
		updatePerson: ( id, data ) => request( 'PUT', `${ base }/people/${ id }`, data ),
		setEmail: ( id, email, replace ) => request( 'POST', `${ base }/people/${ id }/email`, { email, replace } ),
		revealEmail: ( id ) => request( 'POST', `${ base }/people/${ id }/reveal` ),
		deletePerson: ( id ) => request( 'DELETE', `${ base }/people/${ id }` ),
	};
}
