import {
	Button,
	CheckboxControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { endsNextDay, formatDate } from './format';

export default function SpacesEditor( { spaces, days, onChange } ) {
	const update = ( i, patch ) =>
		onChange( spaces.map( ( s, j ) => ( j === i ? { ...s, ...patch } : s ) ) );

	const move = ( i, dir ) => {
		const j = i + dir;
		if ( j < 0 || j >= spaces.length ) {
			return;
		}
		const next = [ ...spaces ];
		[ next[ i ], next[ j ] ] = [ next[ j ], next[ i ] ];
		onChange( next );
	};

	const add = () =>
		onChange( [
			...spaces,
			{
				id: 0,
				name: `Espace ${ spaces.length + 1 }`,
				location: '',
				spot_count: 5,
				hours: null,
			},
		] );

	/** Copie juste en dessous : même nombre de tables, même lieu, mêmes horaires. */
	const duplicate = ( i ) => {
		const copy = { ...structuredClone( spaces[ i ] ), id: 0, name: `${ spaces[ i ].name } (copie)` };
		onChange( [ ...spaces.slice( 0, i + 1 ), copy, ...spaces.slice( i + 1 ) ] );
	};

	const remove = ( i ) => {
		// eslint-disable-next-line no-alert
		if ( window.confirm( `Supprimer l’espace « ${ spaces[ i ].name } » ?` ) ) {
			onChange( spaces.filter( ( _, j ) => j !== i ) );
		}
	};

	const dayHours = ( space, day ) =>
		space.hours?.[ day.date ] || { open: true, start: day.start, end: day.end };

	const toggleCustomHours = ( i, on ) =>
		update( i, {
			hours: on
				? Object.fromEntries(
						days.map( ( d ) => [ d.date, { open: true, start: d.start, end: d.end } ] )
				  )
				: null,
		} );

	const setDayHours = ( i, day, patch ) => {
		const space = spaces[ i ];
		update( i, {
			hours: {
				...( space.hours || {} ),
				[ day.date ]: { ...dayHours( space, day ), ...patch },
			},
		} );
	};

	const total = spaces.reduce( ( n, s ) => n + ( Number( s.spot_count ) || 0 ), 0 );

	return (
		<div className="rt-spaces">
			<p className="rt-hint">
				{ spaces.length } espace(s), { total } table(s) au total. L’ordre des
				espaces est l’ordre de remplissage automatique.
			</p>

			{ spaces.map( ( space, i ) => (
				<div className="rt-space" key={ space.id || `new-${ i }` }>
					<div className="rt-space__head">
						<strong>Espace n°{ i + 1 }</strong>
						<div>
							<Button
								size="small"
								icon="arrow-up-alt2"
								label="Monter"
								disabled={ i === 0 }
								onClick={ () => move( i, -1 ) }
							/>
							<Button
								size="small"
								icon="arrow-down-alt2"
								label="Descendre"
								disabled={ i === spaces.length - 1 }
								onClick={ () => move( i, 1 ) }
							/>
							<Button size="small" variant="tertiary" onClick={ () => duplicate( i ) }>
								Dupliquer
							</Button>
							<Button
								size="small"
								isDestructive
								variant="tertiary"
								disabled={ spaces.length === 1 }
								onClick={ () => remove( i ) }
							>
								Supprimer
							</Button>
						</div>
					</div>

					<div className="rt-grid">
						<TextControl
							label="Nom"
							value={ space.name }
							onChange={ ( name ) => update( i, { name } ) }
							__nextHasNoMarginBottom
						/>
						<TextControl
							label="Emplacement"
							help="Ex. : salle du haut, chapiteau…"
							value={ space.location }
							onChange={ ( location ) => update( i, { location } ) }
							__nextHasNoMarginBottom
						/>
						<TextControl
							label="Nombre de tables"
							type="number"
							min={ 1 }
							max={ 200 }
							value={ String( space.spot_count ) }
							onChange={ ( v ) => update( i, { spot_count: Number( v ) } ) }
							__nextHasNoMarginBottom
						/>
					</div>

					<ToggleControl
						label="Horaires différents de ceux de l’événement"
						checked={ !! space.hours }
						onChange={ ( on ) => toggleCustomHours( i, on ) }
						__nextHasNoMarginBottom
					/>

					{ space.hours &&
						days.map( ( day ) => {
							const h = dayHours( space, day );
							return (
								<div className="rt-row rt-row--compact" key={ day.date }>
									<span className="rt-row__label">{ formatDate( day.date ) }</span>
									<CheckboxControl
										label="Ouvert"
										checked={ h.open }
										onChange={ ( open ) => setDayHours( i, day, { open } ) }
										__nextHasNoMarginBottom
									/>
									{ h.open && (
										<>
											<TextControl
												label="Ouverture"
												hideLabelFromVision
												type="time"
												value={ h.start }
												onChange={ ( start ) => setDayHours( i, day, { start } ) }
												__nextHasNoMarginBottom
											/>
											<span>→</span>
											<TextControl
												label="Fermeture"
												hideLabelFromVision
												type="time"
												value={ h.end }
												onChange={ ( end ) => setDayHours( i, day, { end } ) }
												__nextHasNoMarginBottom
											/>
											{ endsNextDay( h.start, h.end ) && (
												<span className="rt-hint">finit le lendemain</span>
											) }
										</>
									) }
								</div>
							);
						} ) }
				</div>
			) ) }

			<Button variant="secondary" onClick={ add }>
				+ Ajouter un espace
			</Button>
		</div>
	);
}
