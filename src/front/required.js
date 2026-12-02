import { useState } from '@wordpress/element';

/**
 * Champs obligatoires : rien n'est signalé avant le premier essai d'enregistrement ;
 * ensuite, chaque message disparaît dès que son champ est rempli.
 *
 * @param {Array} rules [ { key, ok, message } ]
 */
export function useRequired( rules ) {
	const [ tried, setTried ] = useState( false );
	const missing = tried ? rules.filter( ( r ) => ! r.ok ) : [];
	const errorFor = ( key ) => missing.find( ( r ) => r.key === key )?.message || '';

	/** Vrai si tout est rempli ; sinon défile jusqu'au premier champ manquant. */
	const check = ( form ) => {
		setTried( true );
		const first = rules.find( ( r ) => ! r.ok );
		if ( ! first ) {
			return true;
		}
		const el = form?.querySelector( `[data-field="${ first.key }"]` );
		if ( el ) {
			el.scrollIntoView( { behavior: 'smooth', block: 'center' } );
			el.querySelector( 'input, textarea, select, button' )?.focus( { preventScroll: true } );
		}
		return false;
	};

	return { errorFor, check };
}

/** Classe et message d'un champ obligatoire. */
export const invalid = ( message ) => ( message ? ' is-invalid' : '' );

export function FieldError( { message } ) {
	return message ? <small className="rt-field__error">{ message }</small> : null;
}
