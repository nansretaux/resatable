import { eventDates } from './format';

/** Nom, dates et lieu (cliquable si les orgas ont donné un lien, par exemple Google Maps). */
export default function Hero( { event } ) {
	return (
		<header className="rt-hero">
			<h1 className="rt-h1">{ event.name }</h1>
			<p className="rt-muted">
				{ eventDates( event.days ) }
				{ event.location && ' · ' }
				{ event.location && event.location_url && (
					<a className="rt-link rt-link--place" href={ event.location_url } target="_blank" rel="noopener noreferrer">
						{ event.location }
					</a>
				) }
				{ event.location && ! event.location_url && event.location }
				{ ! event.location && event.location_url && (
					<>
						{ ' · ' }
						<a className="rt-link rt-link--place" href={ event.location_url } target="_blank" rel="noopener noreferrer">
							Voir le lieu
						</a>
					</>
				) }
			</p>
		</header>
	);
}
