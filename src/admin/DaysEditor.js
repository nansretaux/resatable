import { Button, TextControl } from '@wordpress/components';
import { endsNextDay, nextDate } from './format';

export default function DaysEditor( { days, onChange } ) {
	const update = ( i, patch ) =>
		onChange( days.map( ( d, j ) => ( j === i ? { ...d, ...patch } : d ) ) );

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
					<TextControl
						label="Ouverture"
						type="time"
						value={ day.start }
						onChange={ ( start ) => update( i, { start } ) }
						__nextHasNoMarginBottom
					/>
					<TextControl
						label="Fermeture"
						type="time"
						value={ day.end }
						onChange={ ( end ) => update( i, { end } ) }
						__nextHasNoMarginBottom
					/>
					{ endsNextDay( day.start, day.end ) && (
						<span className="rt-hint">finit le lendemain</span>
					) }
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
