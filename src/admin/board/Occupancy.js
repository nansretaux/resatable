import { useState } from '@wordpress/element';
import { Button, ButtonGroup } from '@wordpress/components';
import { addMinutes, dayShort, eventDayOf, hour, minutesBetween, spaceWindow, windowOf } from './time';

/**
 * Grille d'occupation : une ligne par table de chaque espace, l'axe horizontal est le temps de la journée.
 * Gris : espace fermé. Vert : libre (cliquer pour créer une table). Rouge : table prévue (cliquer pour la modifier).
 */
export default function Occupancy( { board, onCreateAt, onEdit } ) {
	const { event, games } = board;
	const [ date, setDate ] = useState( event.days[ 0 ]?.date );
	const day = event.days.find( ( d ) => d.date === date ) || event.days[ 0 ];
	if ( ! day ) {
		return <p>Ajoute des jours à l’événement dans l’onglet Réglages.</p>;
	}

	// L'axe couvre la journée de l'événement et les horaires spécifiques des espaces.
	const windows = event.spaces.map( ( s ) => spaceWindow( s, day ) ).filter( Boolean );
	const dayWindow = windowOf( day.date, day.start, day.end );
	const axisStart = [ dayWindow.start, ...windows.map( ( w ) => w.start ) ].sort()[ 0 ];
	const axisEnd = [ dayWindow.end, ...windows.map( ( w ) => w.end ) ].sort().pop();
	const total = minutesBetween( axisStart, axisEnd );
	const pct = ( datetime ) => ( Math.max( 0, Math.min( total, minutesBetween( axisStart, datetime ) ) ) / total ) * 100;

	const ticks = [];
	for ( let t = axisStart.slice( 0, 14 ) + '00'; t <= axisEnd; t = addMinutes( t, 60 ) ) {
		if ( t >= axisStart ) {
			ticks.push( t );
		}
	}

	const dayGames = games.filter( ( g ) => eventDayOf( g.starts_at, event.days ) === day.date );

	const clickFree = ( e, space, spot, open ) => {
		const rect = e.currentTarget.getBoundingClientRect();
		const minutes = Math.floor( ( ( e.clientX - rect.left ) / rect.width ) * total / 15 ) * 15;
		let start = addMinutes( axisStart, minutes );
		if ( start < open.start ) {
			start = open.start;
		}
		onCreateAt( { starts_at: start, space_id: space.id, spot } );
	};

	return (
		<div className="rt-occ">
			<div className="rt-occ__toolbar">
				{ event.days.length > 1 && (
					<ButtonGroup>
						{ event.days.map( ( d ) => (
							<Button key={ d.date } variant={ d.date === day.date ? 'primary' : 'secondary' } onClick={ () => setDate( d.date ) }>
								{ dayShort( d.date ) }
							</Button>
						) ) }
					</ButtonGroup>
				) }
				<span className="rt-occ__legend">
					<i className="is-closed" /> non disponible <i className="is-free" /> disponible <i className="is-busy" /> réservé
				</span>
			</div>

			<div className="rt-occ__grid">
				<div className="rt-occ__row rt-occ__row--axis">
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
					const open = spaceWindow( space, day );
					const spaceGames = dayGames.filter( ( g ) => g.space.id === space.id );
					const busyMinutes = spaceGames.reduce( ( n, g ) => n + g.duration, 0 );
					const openMinutes = open ? minutesBetween( open.start, open.end ) * space.spot_count : 0;
					const rate = openMinutes ? Math.round( ( busyMinutes / openMinutes ) * 100 ) : 0;

					return (
						<div key={ space.id } className="rt-occ__space">
							<div className="rt-occ__space-title">
								<strong>{ space.name }</strong>
								{ open ? ` · occupé à ${ rate } %` : ' · fermé ce jour-là' }
							</div>
							{ Array.from( { length: space.spot_count }, ( _, i ) => i + 1 ).map( ( spot ) => (
								<div key={ spot } className="rt-occ__row">
									<div className="rt-occ__label">Table { spot }</div>
									<div className="rt-occ__track">
										{ open && (
											<button
												type="button"
												className="rt-occ__free"
												style={ { left: `${ pct( open.start ) }%`, width: `${ pct( open.end ) - pct( open.start ) }%` } }
												title="Libre : cliquer pour créer une table ici"
												onClick={ ( e ) => clickFree( e, space, spot, open ) }
											/>
										) }
										{ spaceGames
											.filter( ( g ) => g.spot === spot )
											.map( ( g ) => (
												<button
													type="button"
													key={ g.id }
													className="rt-occ__game"
													style={ { left: `${ pct( g.starts_at ) }%`, width: `${ pct( g.ends_at ) - pct( g.starts_at ) }%` } }
													title={ `${ g.title } — ${ g.gm.pseudo } — ${ hour( g.starts_at ) }-${ hour( g.ends_at ) } — ${ g.booked }/${ g.players_max }` }
													onClick={ () => onEdit( g ) }
												>
													<span>{ g.title }</span>
													<small>
														{ hour( g.starts_at ) } · { g.booked }/{ g.players_max }
													</small>
												</button>
											) ) }
									</div>
								</div>
							) ) }
						</div>
					);
				} ) }
			</div>
		</div>
	);
}
