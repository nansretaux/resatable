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

	const fullDay = ( day ) => ( { open: true, ranges: day.ranges || [ { start: day.start, end: day.end } ] } );
	const dayHours = ( space, day ) => space.hours?.[ day.date ] || fullDay( day );

	const toggleCustomHours = ( i, on ) =>
		update( i, { hours: on ? Object.fromEntries( days.map( ( d ) => [ d.date, fullDay( d ) ] ) ) : null } );

	const setRange = ( i, day, index, patch ) => {
		const h = dayHours( spaces[ i ], day );
		setDayHours( i, day, { ranges: h.ranges.map( ( r, k ) => ( k === index ? { ...r, ...patch } : r ) ) } );
	};
	const addRange = ( i, day ) => {
		const h = dayHours( spaces[ i ], day );
		const last = h.ranges[ h.ranges.length - 1 ];
		setDayHours( i, day, { ranges: [ ...h.ranges, { start: last?.end || day.start, end: day.end } ] } );
	};
	const removeRange = ( i, day, index ) => {
		const h = dayHours( spaces[ i ], day );
		setDayHours( i, day, { ranges: h.ranges.filter( ( _, k ) => k !== index ) } );
	};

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
						<strong>Espace { i + 1 }</strong>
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
										<div className="rt-ranges">
											{ h.ranges.map( ( r, k ) => (
												<div className="rt-row rt-row--compact" key={ k }>
													<TextControl
														label="Ouverture"
														hideLabelFromVision
														type="time"
														value={ r.start }
														onChange={ ( start ) => setRange( i, day, k, { start } ) }
														__nextHasNoMarginBottom
													/>
													<span>→</span>
													<TextControl
														label="Fermeture"
														hideLabelFromVision
														type="time"
														value={ r.end }
														onChange={ ( end ) => setRange( i, day, k, { end } ) }
														__nextHasNoMarginBottom
													/>
													{ endsNextDay( r.start, r.end ) && <span className="rt-hint">finit le lendemain</span> }
													{ h.ranges.length > 1 && (
														<Button size="small" variant="tertiary" isDestructive onClick={ () => removeRange( i, day, k ) }>
															Retirer
														</Button>
													) }
												</div>
											) ) }
											<Button size="small" variant="link" onClick={ () => addRange( i, day ) }>
												+ Ajouter une plage (ex. fermé à midi)
											</Button>
										</div>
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
