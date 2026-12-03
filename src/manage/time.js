// Calculs d'horaires de la grille d'occupation et du formulaire de table des orgas.
export { dayLong, dayShort, duration, eventDayOf, hour, parseLocal } from '../front/format';
import { dayRanges, parseLocal } from '../front/format';

const pad = ( n ) => String( n ).padStart( 2, '0' );

export const toLocal = ( d ) =>
	`${ d.getFullYear() }-${ pad( d.getMonth() + 1 ) }-${ pad( d.getDate() ) } ${ pad( d.getHours() ) }:${ pad( d.getMinutes() ) }`;

export const addMinutes = ( datetime, minutes ) =>
	toLocal( new Date( parseLocal( datetime ).getTime() + minutes * 60000 ) );

export const minutesBetween = ( a, b ) => Math.round( ( parseLocal( b ) - parseLocal( a ) ) / 60000 );

/** Fenêtre d'une plage horaire : une fin plus tôt que le début finit le lendemain. */
export function windowOf( date, start, end ) {
	const from = `${ date } ${ start }`;
	let to = `${ date } ${ end }`;
	if ( end <= start ) {
		to = addMinutes( `${ date } ${ end }`, 24 * 60 );
	}
	return { start: from, end: to };
}

/**
 * Plages d'ouverture d'un espace pour un jour de l'événement ([] s'il est fermé).
 * Une heure plus tôt que le début de la journée tombe le lendemain, comme côté serveur.
 */
export function spaceWindows( space, day ) {
	const h = space.hours?.[ day.date ];
	if ( ! space.hours || ! h ) {
		return dayRanges( day ); // Horaires de l'événement, pauses comprises.
	}
	if ( ! h.open ) {
		return [];
	}
	return h.ranges.map( ( r ) => {
		const start = r.start < day.start ? addMinutes( `${ day.date } ${ r.start }`, 24 * 60 ) : `${ day.date } ${ r.start }`;
		const end = addMinutes( start, ( ( minutesBetween( `2000-01-01 ${ r.start }`, `2000-01-01 ${ r.end }` ) + 1440 - 1 ) % 1440 ) + 1 );
		return { start, end };
	} );
}

/** Heures de début possibles pour un jour, par quart d'heure, hors pauses. */
export function startTimes( day ) {
	const out = [];
	for ( const r of dayRanges( day ) ) {
		for ( let t = r.start; t < r.end; t = addMinutes( t, 15 ) ) {
			out.push( t );
		}
	}
	return out;
}
