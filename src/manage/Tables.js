import { useState } from '@wordpress/element';
import { EMPTY_FILTERS, Filters, applyFilters } from '../front/Filters';
import { GameCard } from '../front/Games';
import { dayLong, eventDayOf } from '../front/format';

/** Cartes par jour avec les filtres : même présentation que sur la page des joueureuses. */
export function CardList( { data, games, title, notify, onOpen, actions } ) {
	const [ filters, setFilters ] = useState( EMPTY_FILTERS );
	const { event, catalog } = data;
	const shown = applyFilters( games, filters, event.days );
	return (
		<section className="rt-section">
			<div className="rt-section__head">
				<h2 className="rt-h2">
					{ title } ({ games.length })
				</h2>
			</div>
			<Filters filters={ filters } onChange={ setFilters } games={ games } days={ event.days } catalog={ catalog } shown={ shown.length } />
			{ shown.length === 0 && <p className="rt-empty">Aucune table.</p> }
			{ event.days.map( ( d ) => {
				const list = shown.filter( ( g ) => eventDayOf( g.starts_at, event.days ) === d.date );
				return (
					list.length > 0 && (
						<div key={ d.date } className="rt-day">
							{ event.days.length > 1 && <h3 className="rt-day__title">{ dayLong( d.date ) }</h3> }
							<div className="rt-cards">
								{ list.map( ( g ) => (
									<GameCard key={ g.id } game={ g } catalog={ catalog } pageUrl={ event.page_url } onNotify={ notify } onOpen={ onOpen } actions={ actions( g ) } />
								) ) }
							</div>
						</div>
					)
				);
			} ) }
		</section>
	);
}

export default function Tables( { data, notify, onEdit, onCancel } ) {
	return (
		<CardList
			data={ data }
			games={ data.games }
			title="Toutes les tables"
			notify={ notify }
			onOpen={ ( id ) => onEdit( data.games.find( ( g ) => g.id === id ) ) }
			actions={ ( g ) => (
				<div className="rt-owner">
					<button type="button" className="rt-btn rt-btn--ghost" onClick={ () => onCancel( g ) }>
						Annuler
					</button>
					<button type="button" className="rt-btn rt-btn--primary" onClick={ () => onEdit( g ) }>
						Modifier
					</button>
				</div>
			) }
		/>
	);
}
