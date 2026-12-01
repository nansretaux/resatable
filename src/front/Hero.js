import { eventDates } from './format';

/** Nom, dates et lieu (cliquable si les orgas ont donné un lien, par exemple Google Maps). */
export default function Hero( { event } ) {
	const placeName = event.location || ( event.location_url ? 'Voir le lieu' : '' );
	return (
		<header className="rt-hero">
			<h1 className="rt-h1">{ event.name }</h1>
			<div className="rt-pills">
				<span className="rt-pill">{ eventDates( event.days ) }</span>
				{ placeName &&
					( event.location_url ? (
						<a className="rt-pill rt-pill--link" href={ event.location_url } target="_blank" rel="noopener noreferrer">
							{ placeName }
						</a>
					) : (
						<span className="rt-pill">{ placeName }</span>
					) ) }
				{ event.info_url && (
					<a className="rt-pill rt-pill--info" href={ event.info_url } target="_blank" rel="noopener noreferrer">
						🔗Plus d’infos
					</a>
				) }
				{ event.ticket_url && (
					<a className="rt-pill rt-pill--ticket" href={ event.ticket_url } target="_blank" rel="noopener noreferrer">
						🎟️Billetterie
					</a>
				) }
			</div>
		</header>
	);
}
