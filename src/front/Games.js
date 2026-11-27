import { useState } from '@wordpress/element';
import { Confirm, Modal, Star } from './ui';
import { FILL, dayLong, dayShort, duration, eventDayOf, hour } from './format';

export function FillBadge( { game } ) {
	const fill = FILL[ game.fill ];
	return (
		<span className={ `rt-fill rt-fill--${ fill.tone }` }>
			<span className="rt-fill__dot" aria-hidden="true" />
			<span className="rt-fill__count">
				{ game.booked }/{ game.players_max }
			</span>
			<span className="rt-fill__label">{ fill.label }</span>
		</span>
	);
}

function when( game, days ) {
	return `${ dayShort( eventDayOf( game.starts_at, days ) ) } · ${ hour( game.starts_at ) }–${ hour( game.ends_at ) }`;
}

/**
 * Version courte des sections « Mes tables » : titre, univers, date, horaire, durée.
 * Pour ses propres tables, le ou la MJ a deux icônes : modifier et annuler.
 */
export function GameMini( { game, days, onOpen, onEdit, onCancel } ) {
	return (
		<div className="rt-mini">
			<button type="button" className="rt-mini__main" onClick={ () => onOpen( game.id ) }>
				<span className="rt-mini__title">{ game.title }</span>
				{ game.universe && <span className="rt-mini__universe">{ game.universe }</span> }
				<span className="rt-mini__when">
					{ when( game, days ) } ({ duration( game.duration ) })
				</span>
			</button>
			{ onEdit && (
				<div className="rt-mini__actions">
					<button type="button" className="rt-icon-btn" aria-label={ `Modifier « ${ game.title } »` } title="Modifier" onClick={ () => onEdit( game ) }>
						✎
					</button>
					<button type="button" className="rt-icon-btn rt-icon-btn--danger" aria-label={ `Annuler « ${ game.title } »` } title="Annuler la table" onClick={ () => onCancel( game ) }>
						🗑
					</button>
				</div>
			) }
		</div>
	);
}

/**
 * Carte d'une table. Sans onOpen (shortcode « liste »), la carte n'est pas cliquable
 * et montre le début de la description à la place.
 */
export function GameCard( { game, days, catalog, favorite, booked, onOpen, onFavorite } ) {
	const readOnly = ! onOpen;
	const themes = game.themes
		.map( ( id ) => catalog.themes.find( ( t ) => t.id === id )?.label || id )
		.slice( 0, 3 );

	return (
		// eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions
		<article
			className={ `rt-card${ game.ended ? ' is-ended' : '' }${ readOnly ? ' rt-card--static' : '' }` }
			onClick={ readOnly ? undefined : () => onOpen( game.id ) }
		>
			<div className="rt-card__top">
				<h3 className="rt-card__title">
					{ readOnly ? (
						game.title
					) : (
						<button type="button" className="rt-card__link" onClick={ () => onOpen( game.id ) }>
							{ game.title }
						</button>
					) }
				</h3>
				{ ! readOnly && <Star on={ favorite } title={ game.title } onClick={ () => onFavorite( game ) } /> }
			</div>
			<p className="rt-card__sub">
				{ game.universe && <span>{ game.universe }</span> }
				<span>MJ : { game.gm.pseudo }</span>
			</p>
			<p className="rt-card__when">
				{ when( game, days ) } · { duration( game.duration ) }
			</p>
			{ readOnly && game.description && <p className="rt-card__desc">{ game.description }</p> }
			{ themes.length > 0 && (
				<ul className="rt-tags">
					{ themes.map( ( t ) => (
						<li key={ t } className="rt-tag">
							{ t }
						</li>
					) ) }
				</ul>
			) }
			<div className="rt-card__bottom">
				{ game.ended ? <span className="rt-muted">Partie terminée</span> : <FillBadge game={ game } /> }
				{ booked && <span className="rt-badge-ok">Inscrit·e ✓</span> }
			</div>
		</article>
	);
}

/** Tags avec une explication qui se déplie au toucher (pratique sur téléphone). */
function InfoTags( { ids, items } ) {
	const [ open, setOpen ] = useState( null );
	const list = ids.map( ( id ) => items.find( ( i ) => i.id === id ) || { id, label: id } );
	const current = list.find( ( i ) => i.id === open );

	return (
		<>
			<ul className="rt-tags">
				{ list.map( ( item ) => (
					<li key={ item.id }>
						<button
							type="button"
							className={ `rt-tag rt-tag--info${ open === item.id ? ' is-open' : '' }` }
							aria-expanded={ open === item.id }
							onClick={ () => setOpen( open === item.id ? null : item.id ) }
						>
							{ item.label } <span aria-hidden="true">ⓘ</span>
						</button>
					</li>
				) ) }
			</ul>
			{ current?.description && (
				<p className="rt-tag-desc">
					<strong>{ current.label } :</strong> { current.description }
				</p>
			) }
		</>
	);
}

function BookingArea( { game, me, eventOpen, booked, busy, onBook, onUnbook, onEdit, onCancel } ) {
	const [ menu, setMenu ] = useState( false );
	const [ confirm, setConfirm ] = useState( false );

	if ( me && game.gm.id === me.id ) {
		return (
			<div className="rt-owner">
				<button type="button" className="rt-btn rt-btn--ghost" onClick={ () => onCancel( game ) }>
					Annuler ma table
				</button>
				<button type="button" className="rt-btn rt-btn--primary" onClick={ () => onEdit( game ) }>
					Modifier
				</button>
			</div>
		);
	}
	if ( game.ended ) {
		return <p className="rt-muted">Cette partie est terminée.</p>;
	}
	if ( booked ) {
		return (
			<div className="rt-booked">
				<span className="rt-btn rt-btn--success">Inscrit·e ✓</span>
				<button
					type="button"
					className="rt-btn rt-btn--success rt-btn--arrow"
					aria-label="Options d’inscription"
					aria-expanded={ menu }
					onClick={ () => setMenu( ! menu ) }
				>
					▾
				</button>
				{ menu && (
					<div className="rt-menu">
						<button type="button" onClick={ () => setConfirm( true ) }>
							Annuler mon inscription
						</button>
					</div>
				) }
				{ confirm && (
					<Confirm
						title="Annuler ton inscription ?"
						message={ `Es-tu sûr·e de vouloir annuler ton inscription à « ${ game.title } » ?` }
						confirmLabel="Oui, annuler"
						busy={ busy }
						onCancel={ () => setConfirm( false ) }
						onConfirm={ async () => {
							await onUnbook( game );
							setConfirm( false );
							setMenu( false );
						} }
					/>
				) }
			</div>
		);
	}
	if ( ! eventOpen ) {
		return (
			<button type="button" className="rt-btn rt-btn--block" disabled>
				Inscriptions fermées
			</button>
		);
	}
	if ( game.fill === 'full' || game.fill === 'full_online' ) {
		return (
			<button type="button" className="rt-btn rt-btn--block" disabled>
				{ FILL[ game.fill ].label }
			</button>
		);
	}
	return (
		<button type="button" className="rt-btn rt-btn--primary rt-btn--block" disabled={ busy } onClick={ () => onBook( game ) }>
			S’inscrire
		</button>
	);
}

export function GameDetail( { game, days, catalog, me, eventOpen, favorite, booked, busy, onClose, onFavorite, onBook, onUnbook, onEdit, onCancel, onHelp } ) {
	const day = eventDayOf( game.starts_at, days );
	const themes = game.themes.map( ( id ) => catalog.themes.find( ( t ) => t.id === id )?.label || id );
	const isOwner = me && game.gm.id === me.id;
	const players = isOwner ? me.gm_players?.[ game.id ] || [] : [];

	return (
		<Modal
			title={ game.title }
			onClose={ onClose }
			footer={
				<BookingArea
					game={ game }
					me={ me }
					eventOpen={ eventOpen }
					booked={ booked }
					busy={ busy }
					onBook={ onBook }
					onUnbook={ onUnbook }
					onEdit={ onEdit }
					onCancel={ onCancel }
				/>
			}
		>
			<div className="rt-detail">
				<div className="rt-detail__head">
					<div>
						{ game.universe && <p className="rt-detail__universe">{ game.universe }</p> }
						<p>MJ : { game.gm.pseudo }</p>
					</div>
					<Star on={ favorite } title={ game.title } onClick={ () => onFavorite( game ) } />
				</div>

				<dl className="rt-facts">
					<div>
						<dt>Quand</dt>
						<dd>
							{ dayLong( day ) }, { hour( game.starts_at ) }–{ hour( game.ends_at ) } ({ duration( game.duration ) })
						</dd>
					</div>
					<div>
						<dt>Où</dt>
						<dd>
							{ game.space.name }, table n°{ game.spot }
							{ game.space.location && ` (${ game.space.location })` }
						</dd>
					</div>
					<div>
						<dt>Joueureuses</dt>
						<dd>
							de { game.players_min } à { game.players_max } · <FillBadge game={ game } />
						</dd>
					</div>
				</dl>

				{ isOwner && (
					<>
						<h3>Inscrit·es</h3>
						<p>{ players.length ? players.join( ', ' ) : 'Personne pour l’instant.' }</p>
					</>
				) }

				{ game.description && <p className="rt-detail__desc">{ game.description }</p> }

				{ themes.length > 0 && (
					<>
						<h3>Thèmes</h3>
						<ul className="rt-tags">
							{ themes.map( ( t ) => (
								<li key={ t } className="rt-tag">
									{ t }
								</li>
							) ) }
						</ul>
					</>
				) }

				{ game.triggers.length > 0 && (
					<>
						<h3>
							Triggers warnings{ ' ' }
							<button type="button" className="rt-what" onClick={ () => onHelp( 'triggers' ) }>
								c’est quoi ?
							</button>
						</h3>
						<InfoTags ids={ game.triggers } items={ catalog.triggers } />
					</>
				) }

				{ game.safety_tools.length > 0 && (
					<>
						<h3>
							Outils de sécurité émotionnelle{ ' ' }
							<button type="button" className="rt-what" onClick={ () => onHelp( 'safety' ) }>
								c’est quoi ?
							</button>
						</h3>
						<InfoTags ids={ game.safety_tools } items={ catalog.safety } />
					</>
				) }
			</div>
		</Modal>
	);
}
