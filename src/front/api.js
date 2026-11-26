const config = window.resatableFront || {};

function url( path, query = {} ) {
	const params = new URLSearchParams( query ).toString();
	if ( ! params ) {
		return config.restUrl + path;
	}
	// Permaliens simples : restUrl contient déjà « ?rest_route= ».
	return config.restUrl + path + ( config.restUrl.includes( '?' ) ? '&' : '?' ) + params;
}

export function createApi( slug, getToken ) {
	async function request( method, path, body, query ) {
		const headers = { Accept: 'application/json' };
		if ( body ) {
			headers[ 'Content-Type' ] = 'application/json';
		}
		const token = getToken();
		if ( token ) {
			headers[ 'X-Resatable-Token' ] = token;
		}
		if ( config.nonce ) {
			headers[ 'X-WP-Nonce' ] = config.nonce;
		}

		let response;
		try {
			response = await window.fetch( url( path, query ), {
				method,
				headers,
				body: body ? JSON.stringify( body ) : undefined,
				credentials: 'same-origin',
			} );
		} catch {
			throw Object.assign( new Error( 'Connexion impossible. Vérifie ta connexion et réessaie.' ), { status: 0 } );
		}

		let data = null;
		try {
			data = await response.json();
		} catch {
			// Réponse vide ou non JSON.
		}
		if ( ! response.ok ) {
			throw Object.assign( new Error( data?.message || 'Une erreur est survenue, réessaie.' ), {
				status: response.status,
				code: data?.code,
				data: data?.data,
			} );
		}
		return data;
	}

	const base = `events/${ encodeURIComponent( slug ) }`;
	return {
		load: ( mj ) => request( 'GET', base, null, mj ? { mj } : {} ),
		identify: ( body ) => request( 'POST', `${ base }/identify`, body ),
		becomeGm: ( mj ) => request( 'POST', `${ base }/me/gm`, { mj } ),
		contact: ( data ) => request( 'POST', `${ base }/contact`, data ),
		createGame: ( data ) => request( 'POST', `${ base }/games`, data ),
		updateGame: ( id, data ) => request( 'PUT', `${ base }/games/${ id }`, data ),
		cancelGame: ( id ) => request( 'DELETE', `${ base }/games/${ id }` ),
		book: ( id ) => request( 'POST', `${ base }/games/${ id }/booking` ),
		unbook: ( id ) => request( 'DELETE', `${ base }/games/${ id }/booking` ),
		favorite: ( id, on ) => request( on ? 'POST' : 'DELETE', `${ base }/games/${ id }/favorite` ),
	};
}

/** Jeton d'identification gardé dans le navigateur (peut être indisponible en navigation privée). */
export const tokenStore = {
	get( slug ) {
		try {
			return window.localStorage.getItem( `resatable:${ slug }` );
		} catch {
			return null;
		}
	},
	set( slug, token ) {
		try {
			if ( token ) {
				window.localStorage.setItem( `resatable:${ slug }`, token );
			} else {
				window.localStorage.removeItem( `resatable:${ slug }` );
			}
		} catch {
			// Stockage bloqué : l'identification ne durera que le temps de la visite.
		}
	},
};
