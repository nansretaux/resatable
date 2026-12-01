import { useEffect, useRef, useState } from '@wordpress/element';
import { dayShort, duration, eventDayOf, hour, parseLocal } from './format';

const pad = ( n ) => String( n ).padStart( 2, '0' );

export const addMinutes = ( datetime, minutes ) => {
	const d = new Date( parseLocal( datetime ).getTime() + minutes * 60000 );
	return `${ d.getFullYear() }-${ pad( d.getMonth() + 1 ) }-${ pad( d.getDate() ) } ${ pad( d.getHours() ) }:${ pad( d.getMinutes() ) }`;
};

const NONE = { conflicts: [], alternatives: [] };

/**
 * Cherche les conflits dès que la date, l'horaire, la durée, l'emplacement ou le ou la MJ change.
 *
 * @param {Function} check   Appel au serveur ( payload ) => { conflicts, alternatives }
 * @param {Object}   payload Ce qui détermine les conflits.
 */
export function useConflicts( check, payload ) {
	const [ result, setResult ] = useState( NONE );
	const key = JSON.stringify( payload );
	const checkRef = useRef( check );
	checkRef.current = check;

	useEffect( () => {
		let stale = false;
		setResult( NONE ); // Un conflit affiché vaut toujours pour la saisie en cours.
		const timer = setTimeout( async () => {
			try {
				const data = await checkRef.current( JSON.parse( key ) );
				if ( ! stale ) {
					setResult( data );
				}
			} catch {
				// Pas de réseau : le conflit éventuel sera signalé à l'enregistrement.
			}
		}, 350 );
		return () => {
			stale = true;
			clearTimeout( timer );
		};
	}, [ key ] );

	return result;
}

const ALT_LABELS = {
	shorter: 'Même heure, durée réduite',
	other_time: 'Autre horaire',
	other_day: 'Autre jour',
	other_place: 'Même horaire, autre emplacement',
};

/** Encart rouge clair : les conflits et, si possible, des solutions à choisir. */
export function ConflictBox( { conflicts, alternatives, days, onPick } ) {
	if ( ! conflicts.length ) {
		return null;
	}
	return (
		<div className="rt-conflict" role="alert">
			<strong>Conflit</strong>
			<ul>
				{ conflicts.map( ( c ) => (
					<li key={ c }>{ c }</li>
				) ) }
			</ul>
			{ alternatives.length > 0 && (
				<div className="rt-conflict__alts">
					{ alternatives.map( ( a ) => (
						<button type="button" key={ `${ a.kind }-${ a.starts_at }-${ a.duration }` } onClick={ () => onPick( a ) }>
							{ ALT_LABELS[ a.kind ] } : { dayShort( eventDayOf( a.starts_at, days ) ) } { hour( a.starts_at ) }–
							{ hour( addMinutes( a.starts_at, a.duration ) ) } ({ duration( a.duration ) })
						</button>
					) ) }
				</div>
			) }
		</div>
	);
}
