import { useState } from '@wordpress/element';
import { addMinutes, dayShort, duration, eventDayOf, hour, minutesBetween, spaceWindows, windowOf } from './time';

/**
 * Grille d'occupation : une ligne par table de chaque espace, l'axe horizontal est le temps de la journée.
 * Gris : espace fermé. Vert : libre (cliquer pour créer une table). Gris très foncé : table prévue (cliquer pour la modifier).
 */
export default function Occupancy( { data, onCreateAt, onEdit } ) {
	const { event, games } = data;
	const [ date, setDate ] = useState( event.days[ 0 ]?.date );
	// Repère d'heure sous le curseur : { row, at }.
	const [ cursor, setCursor ] = useState( null );
	const day = event.days.find( ( d ) => d.date === date ) || event.days[ 0 ];
	if ( ! day ) {
		return <p className="rt-empty">L’événement n’a pas encore de jours.</p>;
	}

	// L'axe couvre la journée de l'événement et les horaires spécifiques des espaces.
	const windows = event.spaces.flatMap( ( s ) => spaceWindows( s, day ) );
	const dayWindow = windowOf( day.date, day.start, day.end );
	const axisStart = [ dayWindow.start, ...windows.map( ( w ) => w.start ) ].sort()[ 0 ];
	const axisEnd = [ dayWindow.end, ...windows.map( ( w ) => w.end ) ].sort().pop();
	const total = minutesBetween( axisStart, axisEnd );
	const pct = ( datetime ) => ( Math.max( 0, Math.min( total, minutesBetween( axisStart, datetime ) ) ) / total ) * 100;

	const ticks = [];
	for ( let t = axisStart.slice( 0, 14 ) + '00'; t < axisEnd; t = addMinutes( t, 60 ) ) {
		if ( t >= axisStart ) {
			ticks.push( t );
		}
	}

	const dayGames = games.filter( ( g ) => eventDayOf( g.starts_at, event.days ) === day.date );

	// Heure sous le curseur, par pas de 15 min (sur l'horloge), dans la plage libre survolée.
	const quarter = Number( axisStart.slice( 14, 16 ) ) % 15;
	const timeAt = ( e, open ) => {
		const track = e.currentTarget.parentElement.getBoundingClientRect();
		const ratio = e.clientX && track.width ? ( e.clientX - track.left ) / track.width : 0;
		let at = addMinutes( axisStart, Math.round( ( ratio * total + quarter ) / 15 ) * 15 - quarter );
		const last = addMinutes( open.end, -15 );
		if ( at > last ) {
			at = last;
		}
		if ( at < open.start ) {
			at = open.start;
		}
		return at;
	};

	const clickFree = ( e, space, spot, open ) => {
		onCreateAt( { starts_at: timeAt( e, open ), space_id: space.id, spot } );
	};

	return (
		<section className="rt-section rt-occ">
			<div className="rt-occ__toolbar">
				<div className="rt-chips">
					{ event.days.length > 1 &&
						event.days.map( ( d ) => (
							<button type="button" key={ d.date } className={ `rt-chip${ d.date === day.date ? ' is-on' : '' }` } aria-pressed={ d.date === day.date } onClick={ () => setDate( d.date ) }>
								{ dayShort( d.date ) }
							</button>
						) ) }
				</div>
				<p className="rt-occ__legend">
					<i className="is-closed" /> non disponible <i className="is-free" /> disponible <i className="is-busy" /> réservé
				</p>
			</div>

			<div className="rt-occ__grid">
				<div className="rt-occ__row rt-occ__row--axis" aria-hidden="true">
					<div className="rt-occ__label" />
					<div className="rt-occ__track">
						{ ticks.map( ( t ) => (
							<span key={ t } className="rt-occ__tick" style={ { left: `${ pct( t ) }%` } }>
								{ hour( t ) }
							</span>
						) ) }
					</div>
				</div>

				{ event.spaces.map( ( space ) => {
					const opens = spaceWindows( space, day );
					const open = opens.length > 0;
					const spaceGames = dayGames.filter( ( g ) => g.space.id === space.id );
					const busyMinutes = spaceGames.reduce( ( n, g ) => n + g.duration, 0 );
					const openMinutes = opens.reduce( ( n, o ) => n + minutesBetween( o.start, o.end ), 0 ) * space.spot_count;
					const rate = openMinutes ? Math.round( ( busyMinutes / openMinutes ) * 100 ) : 0;
					return (
						<div key={ space.id } className="rt-occ__space">
							<div className="rt-occ__space-title">
								<strong>{ space.name }</strong>
								{ open ? ` · occupé à ${ rate } %` : ' · fermé ce jour-là' }
							</div>
							{ Array.from( { length: space.spot_count }, ( _, i ) => i + 1 ).map( ( spot ) => (
								<div key={ spot } className="rt-occ__row" onMouseLeave={ () => setCursor( null ) }>
									<div className="rt-occ__label">Table { spot }</div>
									<div className="rt-occ__track">
										{ opens.map( ( o ) => (
											<button
												type="button"
												key={ o.start }
												className="rt-occ__free"
												style={ { left: `${ pct( o.start ) }%`, width: `${ pct( o.end ) - pct( o.start ) }%` } }
												aria-label={ `${ space.name }, table ${ spot } : créer une table ici` }
												title="Libre : cliquer pour créer une table ici"
												onClick={ ( e ) => clickFree( e, space, spot, o ) }
												onMouseMove={ ( e ) => {
													const next = { row: `${ space.id }-${ spot }`, at: timeAt( e, o ) };
													// Pas de nouveau rendu tant que le curseur reste dans le même quart d'heure.
													setCursor( ( c ) => ( c?.row === next.row && c.at === next.at ? c : next ) );
												} }
												onMouseLeave={ () => setCursor( null ) }
											/>
										) ) }
										{ cursor?.row === `${ space.id }-${ spot }` && (
											<span
												className={ `rt-occ__cursor${ pct( cursor.at ) > 85 ? ' is-flipped' : '' }` }
												style={ { left: `${ pct( cursor.at ) }%` } }
												aria-hidden="true"
											>
												<span>{ hour( cursor.at ) }</span>
											</span>
										) }
										{ spaceGames
											.filter( ( g ) => g.spot === spot )
											.map( ( g ) => (
												<button
													type="button"
													key={ g.id }
													className="rt-occ__game"
													// 2 px de vert de chaque côté, comme en haut et en bas.
													style={ { left: `calc(${ pct( g.starts_at ) }% + 2px)`, width: `calc(${ pct( g.ends_at ) - pct( g.starts_at ) }% - 4px)` } }
													title={ `${ g.title } · MJ ${ g.gm.pseudo } · ${ hour( g.starts_at ) }–${ hour( g.ends_at ) } · ${ g.booked }/${ g.players_max }` }
													onClick={ () => onEdit( g ) }
												>
													<strong>{ g.title }</strong>
													<span>
														{ hour( g.starts_at ) } à { hour( g.ends_at ) } ({ duration( g.duration ) }) · { g.booked }/{ g.players_max }
													</span>
												</button>
											) ) }
									</div>
								</div>
							) ) }
						</div>
					);
				} ) }
			</div>
		</section>
	);
}
