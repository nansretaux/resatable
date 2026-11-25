// Calculs d'horaires partagés par la grille d'occupation et le formulaire de table des orgas.
export { dayLong, dayShort, duration, eventDayOf, hour, parseLocal } from '../../front/format';
import { parseLocal } from '../../front/format';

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

/** Horaires d'un espace pour un jour de l'événement, ou null s'il est fermé. */
export function spaceWindow( space, day ) {
	const h = space.hours?.[ day.date ];
	if ( ! space.hours || ! h ) {
		return windowOf( day.date, day.start, day.end );
	}
	return h.open ? windowOf( day.date, h.start, h.end ) : null;
}

/** Heures de début possibles pour un jour, par quart d'heure. */
export function startTimes( day ) {
	const w = windowOf( day.date, day.start, day.end );
	const out = [];
	for ( let t = w.start; t < w.end; t = addMinutes( t, 15 ) ) {
		out.push( t );
	}
	return out;
}
