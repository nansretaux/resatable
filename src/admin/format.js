export const STATUS_LABELS = {
	draft: 'Brouillon (visible des orgas uniquement)',
	gm_open: 'Ouvert aux MJ (création de tables)',
	open: 'Ouvert aux MJ et aux joueureuses',
	closed: 'Fermé (consultation seulement)',
};

export const REMINDER_LABELS = {
	'7d': '1 semaine avant',
	'24h': '24 h avant',
	'2h': '2 h avant',
};

const dateFormat = new Intl.DateTimeFormat( 'fr-FR', {
	weekday: 'short',
	day: 'numeric',
	month: 'short',
	year: 'numeric',
} );

export function formatDate( date ) {
	const d = new Date( `${ date }T12:00:00` );
	return Number.isNaN( d.getTime() ) ? date : dateFormat.format( d );
}

export function formatDays( days = [] ) {
	return days.map( ( d ) => formatDate( d.date ) ).join( ', ' );
}

export function formatDuration( minutes ) {
	const h = Math.floor( minutes / 60 );
	const m = minutes % 60;
	if ( ! h ) {
		return `${ m } min`;
	}
	return m ? `${ h } h ${ String( m ).padStart( 2, '0' ) }` : `${ h } h`;
}

export const durationOptions = Array.from( { length: 23 }, ( _, i ) => {
	const minutes = 60 + i * 30; // 1 h → 12 h
	return { value: String( minutes ), label: formatDuration( minutes ) };
} );

export function nextDate( date ) {
	const d = new Date( `${ date }T12:00:00` );
	if ( Number.isNaN( d.getTime() ) ) {
		return '';
	}
	d.setDate( d.getDate() + 1 );
	const pad = ( n ) => String( n ).padStart( 2, '0' );
	return `${ d.getFullYear() }-${ pad( d.getMonth() + 1 ) }-${ pad( d.getDate() ) }`;
}

/** Une fin plus tôt que le début : la journée se termine le lendemain. */
export const endsNextDay = ( start, end ) => !! start && !! end && end < start;
