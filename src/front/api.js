const config = window.resatableFront || {};

function url( path, query = {} ) {
	const params = new URLSearchParams( query ).toString();
	if ( ! params ) {
		return config.restUrl + path;
	}
	// Permaliens simples : restUrl contient déjà « ?rest_route= ».
	return config.restUrl + path + ( config.restUrl.includes( '?' ) ? '&' : '?' ) + params;
}

/** Requêtes JSON vers l'API publique ; getHeaders : en-têtes d'identification. */
export function createRequest( getHeaders ) {
	return async function request( method, path, body, query ) {
		const headers = { Accept: 'application/json', ...getHeaders() };
		if ( body ) {
			headers[ 'Content-Type' ] = 'application/json';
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
	};
}

export function createApi( slug, getToken ) {
	const request = createRequest( () => {
		const token = getToken();
		return token ? { 'X-Resatable-Token': token } : {};
	} );
	const base = `events/${ encodeURIComponent( slug ) }`;
	return {
		load: ( mj ) => request( 'GET', base, null, mj ? { mj } : {} ),
		login: ( body ) => request( 'POST', `${ base }/login`, body ),
		verify: ( body ) => request( 'POST', `${ base }/login/verify`, body ),
		becomeGm: ( mj ) => request( 'POST', `${ base }/me/gm`, { mj } ),
		contact: ( data ) => request( 'POST', `${ base }/contact`, data ),
		createGame: ( data ) => request( 'POST', `${ base }/games`, data ),
		updateGame: ( id, data ) => request( 'PUT', `${ base }/games/${ id }`, data ),
		cancelGame: ( id ) => request( 'DELETE', `${ base }/games/${ id }` ),
		book: ( id ) => request( 'POST', `${ base }/games/${ id }/booking` ),
		unbook: ( id ) => request( 'DELETE', `${ base }/games/${ id }/booking` ),
		check: ( data ) => request( 'POST', `${ base }/check`, data ),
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
