import { dayShort, duration, eventDayOf, hour, parseLocal } from './format';

const minutes = ( a, b ) => Math.round( ( parseLocal( b ) - parseLocal( a ) ) / 60000 );
const pad = ( n ) => String( n ).padStart( 2, '0' );

/** Horaires d'une journée (une fin plus tôt que le début finit le lendemain). */
function dayWindow( day ) {
	const start = `${ day.date } ${ day.start }`;
	let end = `${ day.date } ${ day.end }`;
	if ( day.end <= day.start ) {
		const d = parseLocal( end );
		d.setDate( d.getDate() + 1 );
		end = `${ d.getFullYear() }-${ pad( d.getMonth() + 1 ) }-${ pad( d.getDate() ) } ${ day.end }`;
	}
	return { start, total: minutes( start, end ) };
}

/** Repères toutes les 3 heures, sur des heures rondes. */
function ticks( { start, total } ) {
	const out = [];
	const first = parseLocal( start );
	const lead = first.getMinutes() ? 60 - first.getMinutes() : 0;
	for ( let m = lead; m < total; m += 180 ) {
		out.push( { left: ( m / total ) * 100, label: `${ new Date( first.getTime() + m * 60000 ).getHours() }h` } );
	}
	return out;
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

	// Même échelle pour tous les jours, calée sur la journée la plus longue.
	const longest = Math.max( ...rows.map( ( r ) => r.win.total ) );

	return (
		<div className="rt-planning">
			<div className="rt-timeline">
				{ rows.map( ( { day, win, items: list } ) => (
					<div className="rt-timeline__day" key={ day.date }>
						<div className="rt-timeline__label">{ dayShort( day.date ) }</div>
						<div className="rt-timeline__body" style={ { flex: `0 1 ${ ( win.total / longest ) * 100 }%` } }>
							<div className="rt-timeline__ticks" aria-hidden="true">
								{ ticks( win ).map( ( t ) => (
									<span key={ t.left } style={ { left: `${ t.left }%` } }>
										{ t.label }
									</span>
								) ) }
							</div>
							<div className="rt-timeline__track">
								{ list.map( ( item ) => {
									const left = Math.max( 0, minutes( win.start, item.game.starts_at ) );
									return (
										<Slot
											key={ item.game.id }
											item={ item }
											onOpen={ onOpen }
											style={ {
												left: `${ ( left / win.total ) * 100 }%`,
												width: `${ ( Math.min( item.game.duration, win.total - left ) / win.total ) * 100 }%`,
											} }
										/>
									);
								} ) }
							</div>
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
