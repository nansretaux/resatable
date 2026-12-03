import { Button, TextControl } from '@wordpress/components';
import { endsNextDay, nextDate } from './format';

/** Plages d'un jour : une seule (ouverture → fermeture) ou plusieurs, avec des pauses. */
const rangesOf = ( day ) => day.ranges || [ { start: day.start, end: day.end } ];

export default function DaysEditor( { days, onChange } ) {
	const update = ( i, patch ) =>
		onChange( days.map( ( d, j ) => ( j === i ? { ...d, ...patch } : d ) ) );

	// Début et fin du jour suivent la première et la dernière plage (le serveur fait de même).
	const setRanges = ( i, ranges ) =>
		update( i, ranges.length > 1 ? { ranges, start: ranges[ 0 ].start, end: ranges[ ranges.length - 1 ].end } : { ranges: undefined, ...ranges[ 0 ] } );
	const setRange = ( i, k, patch ) => setRanges( i, rangesOf( days[ i ] ).map( ( r, n ) => ( n === k ? { ...r, ...patch } : r ) ) );

	const add = () => {
		const last = days[ days.length - 1 ];
		onChange( [
			...days,
			{
				date: last ? nextDate( last.date ) : '',
				start: last?.start || '10:00',
				end: last?.end || '23:00',
			},
		] );
	};

	const remove = ( i ) => onChange( days.filter( ( _, j ) => j !== i ) );

	return (
		<div className="rt-days">
			{ days.map( ( day, i ) => (
				<div className="rt-row" key={ i }>
					<TextControl
						label="Date"
						type="date"
						value={ day.date }
						onChange={ ( date ) => update( i, { date } ) }
						__nextHasNoMarginBottom
					/>
					<div className="rt-ranges">
						{ rangesOf( day ).map( ( r, k ) => (
							<div className="rt-row rt-row--compact" key={ k }>
								<TextControl
									label={ k === 0 ? 'Ouverture' : 'Réouverture' }
									type="time"
									value={ r.start }
									onChange={ ( start ) => setRange( i, k, { start } ) }
									__nextHasNoMarginBottom
								/>
								<TextControl
									label="Fermeture"
									type="time"
									value={ r.end }
									onChange={ ( end ) => setRange( i, k, { end } ) }
									__nextHasNoMarginBottom
								/>
								{ endsNextDay( r.start, r.end ) && <span className="rt-hint">finit le lendemain</span> }
								{ rangesOf( day ).length > 1 && (
									<Button size="small" variant="tertiary" isDestructive onClick={ () => setRanges( i, rangesOf( day ).filter( ( _, n ) => n !== k ) ) }>
										Retirer la plage
									</Button>
								) }
							</div>
						) ) }
						<Button
							size="small"
							variant="link"
							onClick={ () => {
								const list = rangesOf( day );
								setRanges( i, [ ...list, { start: list[ list.length - 1 ].end, end: list[ list.length - 1 ].end } ] );
							} }
						>
							+ Ajouter une plage (ex. fermé à midi)
						</Button>
					</div>
					<Button
						variant="tertiary"
						isDestructive
						disabled={ days.length === 1 }
						onClick={ () => remove( i ) }
					>
						Retirer
					</Button>
				</div>
			) ) }
			<Button variant="secondary" onClick={ add }>
				+ Ajouter un jour
			</Button>
		</div>
	);
}
