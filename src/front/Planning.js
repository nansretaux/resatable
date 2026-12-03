import { dayShort, duration, eventDayOf, hour, parseLocal } from './format';

const minutes = ( a, b ) => Math.round( ( parseLocal( b ) - parseLocal( a ) ) / 60000 );

/** Minutes depuis minuit le jour de l'événement (une heure de la nuit suivante dépasse 1440). */
const sinceMidnight = ( day, datetime ) => minutes( `${ day.date } 00:00`, datetime );

/** Horaires d'une journée sur l'axe commun (une fin plus tôt que le début finit le lendemain). */
function dayWindow( day ) {
	const from = sinceMidnight( day, `${ day.date } ${ day.start }` );
	let to = sinceMidnight( day, `${ day.date } ${ day.end }` );
	if ( day.end <= day.start ) {
		to += 24 * 60;
	}
	return { from, to };
}

const place = ( g ) => `${ g.space.name }, table ${ g.spot }`;

function Slot( { item, onOpen, style } ) {
	const { game, gm } = item;
	return (
		<button
			type="button"
			className={ `rt-slot${ gm ? ' rt-slot--gm' : '' }${ game.ended ? ' is-ended' : '' }` }
			style={ style }
			title={ `${ game.title }${ gm ? ' 📖MJ' : '' } · ${ hour( game.starts_at ) }–${ hour( game.ends_at ) } · ${ place( game ) }` }
			onClick={ () => onOpen( game.id ) }
		>
			<span className="rt-slot__title">
				<span>{ game.title }</span>
				{ gm && <span className="rt-slot__gm">📖MJ</span> }
			</span>
			<span>
				{ hour( game.starts_at ) } à { hour( game.ends_at ) } ({ duration( game.duration ) })
			</span>
			<span>{ place( game ) }</span>
		</button>
	);
}

/**
 * « Mes tables » : tables jouées (couleur principale) et menées (couleur secondaire, suffixe MJ) sur le même planning.
 * Frise sur grand écran, liste par jour avec les créneaux libres sur téléphone.
 */
export default function Planning( { played, led, days, onOpen } ) {
	const items = [ ...played.map( ( game ) => ( { game, gm: false } ) ), ...led.map( ( game ) => ( { game, gm: true } ) ) ].sort( ( a, b ) =>
		a.game.starts_at.localeCompare( b.game.starts_at )
	);
	const rows = days
		.map( ( day ) => ( { day, win: dayWindow( day ), items: items.filter( ( i ) => eventDayOf( i.game.starts_at, days ) === day.date ) } ) )
		.filter( ( r ) => r.items.length );

	// Toutes les journées sur le même axe horaire : 18h tombe au même endroit sur chaque ligne.
	const axisFrom = Math.floor( Math.min( ...rows.map( ( r ) => r.win.from ) ) / 60 ) * 60;
	const axisTo = Math.ceil( Math.max( ...rows.map( ( r ) => r.win.to ) ) / 60 ) * 60;
	const span = Math.max( 60, axisTo - axisFrom );
	const pct = ( m ) => `${ ( ( m - axisFrom ) / span ) * 100 }%`;
	const ticks = [];
	for ( let m = axisFrom; m < axisTo; m += 180 ) {
		ticks.push( m );
	}

	return (
		<div className="rt-planning">
			<div className="rt-timeline">
				<div className="rt-timeline__day rt-timeline__day--axis" aria-hidden="true">
					<div className="rt-timeline__label" />
					<div className="rt-timeline__ticks">
						{ ticks.map( ( m ) => (
							<span key={ m } style={ { left: pct( m ) } }>
								{ Math.floor( m / 60 ) % 24 }h
							</span>
						) ) }
					</div>
				</div>
				{ rows.map( ( { day, win, items: list } ) => (
					<div className="rt-timeline__day" key={ day.date }>
						<div className="rt-timeline__label">{ dayShort( day.date ) }</div>
						<div className="rt-timeline__track">
							<span className="rt-timeline__open" style={ { left: pct( win.from ), width: `${ ( ( win.to - win.from ) / span ) * 100 }%` } } />
							{ list.map( ( item ) => {
								const start = sinceMidnight( day, item.game.starts_at );
								return (
									<Slot
										key={ item.game.id }
										item={ item }
										onOpen={ onOpen }
										style={ { left: pct( start ), width: `${ ( Math.min( item.game.duration, axisTo - start ) / span ) * 100 }%` } }
									/>
								);
							} ) }
						</div>
					</div>
				) ) }
			</div>

			<div className="rt-agenda">
				{ rows.map( ( { day, items: list } ) => (
					<div key={ day.date } className="rt-agenda__day">
						<div className="rt-agenda__label">{ dayShort( day.date ) }</div>
						{ list.map( ( item, i ) => {
							const before = list[ i - 1 ];
							const free = before ? minutes( before.game.ends_at, item.game.starts_at ) : 0;
							return (
								<div key={ item.game.id } className="rt-agenda__group">
									{ free >= 30 && (
										<div className="rt-agenda__free">
											Libre de { hour( before.game.ends_at ) } à { hour( item.game.starts_at ) } ({ duration( free ) })
										</div>
									) }
									<Slot item={ item } onOpen={ onOpen } />
								</div>
							);
						} ) }
					</div>
				) ) }
			</div>
		</div>
	);
}
