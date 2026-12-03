// Les dates arrivent en heure locale de l'événement, au format « AAAA-MM-JJ HH:MM ».

export function parseLocal( value ) {
	const [ d, t = '00:00' ] = value.split( ' ' );
	const [ y, m, day ] = d.split( '-' ).map( Number );
	const [ h, min ] = t.split( ':' ).map( Number );
	return new Date( y, m - 1, day, h, min );
}

const longDay = new Intl.DateTimeFormat( 'fr-FR', { weekday: 'long', day: 'numeric', month: 'long' } );
const shortDay = new Intl.DateTimeFormat( 'fr-FR', { weekday: 'short', day: 'numeric', month: 'short' } );

const capitalize = ( s ) => s.charAt( 0 ).toUpperCase() + s.slice( 1 );

export const dayLong = ( date ) => capitalize( longDay.format( parseLocal( date ) ) );
const yearDay = new Intl.DateTimeFormat( 'fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' } );
const dayYear = ( date ) => capitalize( yearDay.format( parseLocal( date ) ) );
export const dayShort = ( date ) => capitalize( shortDay.format( parseLocal( date ) ) );

/** « 14:30 » → « 14h30 », « 14:00 » → « 14h ». */
export function hour( datetime ) {
	const [ h, m ] = datetime.slice( 11, 16 ).split( ':' );
	return `${ Number( h ) }h${ m === '00' ? '' : m }`;
}

export function duration( minutes ) {
	const h = Math.floor( minutes / 60 );
	const m = minutes % 60;
	if ( ! h ) {
		return `${ m } min`;
	}
	return m ? `${ h }h${ String( m ).padStart( 2, '0' ) }` : `${ h }h`;
}

function nextDate( date ) {
	const d = parseLocal( date );
	d.setDate( d.getDate() + 1 );
	const pad = ( n ) => String( n ).padStart( 2, '0' );
	return `${ d.getFullYear() }-${ pad( d.getMonth() + 1 ) }-${ pad( d.getDate() ) }`;
}

/** Journée de l'événement d'une table : une table à 1h du matin appartient à la veille. */
export function eventDayOf( startsAt, days ) {
	for ( const day of days ) {
		const start = `${ day.date } ${ day.start }`;
		const end = `${ day.end <= day.start ? nextDate( day.date ) : day.date } ${ day.end }`;
		if ( startsAt >= start && startsAt < end ) {
			return day.date;
		}
	}
	return startsAt.slice( 0, 10 );
}

export function eventDates( days ) {
	if ( ! days.length ) {
		return '';
	}
	if ( days.length === 1 ) {
		return dayYear( days[ 0 ].date );
	}
	const first = days[ 0 ].date;
	const last = days[ days.length - 1 ].date;
	const from = first.slice( 0, 4 ) === last.slice( 0, 4 ) ? dayLong( first ) : dayYear( first );
	return `Du ${ from.toLowerCase() } au ${ dayYear( last ).toLowerCase() }`;
}

export const STATUS_LABELS = {
	draft: 'Brouillon (visible des orgas uniquement)',
	gm_open: 'Ouvert aux MJ (création de tables)',
	open: 'Ouvert aux MJ et aux joueureuses',
	closed: 'Fermé (consultation seulement)',
};

/**
 * Plages d'ouverture d'un jour en dates complètes (« AAAA-MM-JJ HH:MM »), pauses comprises.
 * Une heure plus tôt que le début du jour tombe le lendemain, comme côté serveur.
 */
export function dayRanges( day ) {
	const list = day.ranges || [ { start: day.start, end: day.end } ];
	return list.map( ( r ) => {
		const startDate = r.start < day.start ? nextDate( day.date ) : day.date;
		const endDate = r.end <= r.start ? nextDate( startDate ) : startDate;
		return { start: `${ startDate } ${ r.start }`, end: `${ endDate } ${ r.end }` };
	} );
}

export const FILL = {
	open: { label: 'Places disponibles', tone: 'green' },
	almost: { label: 'Presque complète', tone: 'orange' },
	full_online: { label: 'Complète en ligne, places restantes sur place', tone: 'red' },
	full: { label: 'Complète', tone: 'red' },
};

/** Fautes de frappe courantes dans les mails. */
const DOMAIN_TYPOS = {
	'gmial.com': 'gmail.com',
	'gmal.com': 'gmail.com',
	'gamil.com': 'gmail.com',
	'gmail.co': 'gmail.com',
	'gmail.cm': 'gmail.com',
	'gnail.com': 'gmail.com',
	'hotmial.com': 'hotmail.com',
	'hotmal.com': 'hotmail.com',
	'hotmail.fe': 'hotmail.fr',
	'hotmai.fr': 'hotmail.fr',
	'yahooo.fr': 'yahoo.fr',
	'yaho.fr': 'yahoo.fr',
	'outlok.com': 'outlook.com',
	'outloo.com': 'outlook.com',
	'orage.fr': 'orange.fr',
	'ornage.fr': 'orange.fr',
	'wanado.fr': 'wanadoo.fr',
	'laposte.fe': 'laposte.fr',
	'free.fe': 'free.fr',
	'sfr.fe': 'sfr.fr',
};

export function emailSuggestion( email ) {
	const at = email.lastIndexOf( '@' );
	if ( at < 1 ) {
		return null;
	}
	const domain = email.slice( at + 1 ).trim().toLowerCase();
	return DOMAIN_TYPOS[ domain ] ? email.slice( 0, at + 1 ) + DOMAIN_TYPOS[ domain ] : null;
}
