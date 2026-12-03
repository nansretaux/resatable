import { useEffect, useRef, useState } from '@wordpress/element';
import { Confirm, Modal, Share, Star } from './ui';
import { FILL, dayLong, duration, eventDayOf, hour } from './format';

/** « 3 places restantes » ; places réservables en ligne, comme le bouton d'inscription. */
function seatsLabel( game ) {
	if ( game.fill === 'full' || game.fill === 'full_online' ) {
		return FILL[ game.fill ].label;
	}
	const left = Math.max( 0, game.capacity - game.booked );
	return left === 1 ? '1 place restante' : `${ left } places restantes`;
}

/** Une barre par place (une barre continue au-delà de 12 places). */
export function Seats( { game } ) {
	const tone = FILL[ game.fill ].tone;
	if ( game.players_max > 12 ) {
		return (
			<div className={ `rt-seats rt-seats--${ tone }` } aria-hidden="true">
				<span className="is-on" style={ { flex: game.booked } } />
				<span style={ { flex: Math.max( 0, game.players_max - game.booked ) } } />
			</div>
		);
	}
	return (
		<div className={ `rt-seats rt-seats--${ tone }` } aria-hidden="true">
			{ Array.from( { length: game.players_max }, ( _, i ) => (
				<span key={ i } className={ i < game.booked ? 'is-on' : '' } />
			) ) }
		</div>
	);
}

/** Y a-t-il une action possible depuis la carte ? (sinon la carte ne montre pas de bouton désactivé) */
function canAct( game, { me, eventOpen } ) {
	if ( me && game.gm.id === me.id ) {
		return true;
	}
	if ( game.ended ) {
		return false;
	}
	return !! me?.bookings.includes( game.id ) || ( eventOpen && game.fill !== 'full' && game.fill !== 'full_online' );
}

/**
 * Carte d'une table. Sans onOpen (shortcode « liste »), la carte n'est pas cliquable
 * et montre le début de la description à la place.
 */
export function GameCard( { game, catalog, favorite, booked, onOpen, onFavorite, pageUrl, onNotify, booking, actions, share = true } ) {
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
				<div>
					<h3 className="rt-card__title">
						{ readOnly ? (
							game.title
						) : (
							<button type="button" className="rt-card__link" onClick={ () => onOpen( game.id ) }>
								{ game.title }
							</button>
						) }
					</h3>
					<p className="rt-card__sub">
						{ game.universe && `${ game.universe }, ` }MJ { game.gm.pseudo }
					</p>
				</div>
				<div className="rt-card__tools">
					{ share && <Share game={ game } url={ pageUrl } onCopied={ onNotify } /> }
					{ onFavorite && <Star on={ favorite } title={ game.title } onClick={ () => onFavorite( game ) } /> }
				</div>
			</div>
			<p className="rt-card__hour">
				{ hour( game.starts_at ) } - { hour( game.ends_at ) } ({ duration( game.duration ) })
			</p>
			{ themes.length > 0 && <p className="rt-card__themes">{ themes.join( ', ' ) }</p> }
			{ readOnly && game.description && <p className="rt-card__desc">{ game.description }</p> }
			<div className="rt-card__bottom">
				{ game.ended ? (
					<span className="rt-muted">Partie terminée</span>
				) : (
					<>
						<Seats game={ game } />
						<div className="rt-card__fill">
							<span className={ `rt-tone--${ FILL[ game.fill ].tone }` }>{ seatsLabel( game ) }</span>
							{ booked && <span className={ `rt-badge-ok${ booking ? ' rt-badge-ok--mobile' : '' }` }>Inscrit·e ✓</span> }
						</div>
					</>
				) }
				{ actions && (
					// eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions
					<div className="rt-card__actions" onClick={ ( e ) => e.stopPropagation() }>
						{ actions }
					</div>
				) }
				{ booking && canAct( game, booking ) && (
					// Sur ordinateur seulement ; sur téléphone, les boutons sont dans la fiche.
					// eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions
					<div className="rt-card__actions" onClick={ ( e ) => e.stopPropagation() }>
						<BookingArea game={ game } booked={ booked } { ...booking } />
					</div>
				) }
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
	const menuRef = useRef();

	// Le menu se ferme aussi en cliquant ailleurs, ou avec Échap (sans fermer la fiche).
	useEffect( () => {
		if ( ! menu ) {
			return undefined;
		}
		const onDown = ( e ) => {
			if ( ! menuRef.current?.contains( e.target ) ) {
				setMenu( false );
			}
		};
		const onKey = ( e ) => {
			if ( e.key === 'Escape' ) {
				e.stopPropagation();
				setMenu( false );
			}
		};
		document.addEventListener( 'mousedown', onDown );
		document.addEventListener( 'keydown', onKey, true );
		return () => {
			document.removeEventListener( 'mousedown', onDown );
			document.removeEventListener( 'keydown', onKey, true );
		};
	}, [ menu ] );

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
			<div className="rt-booked" ref={ menuRef }>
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
						<button
							type="button"
							onClick={ () => {
								setMenu( false );
								setConfirm( true );
							} }
						>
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

export function GameDetail( { game, days, catalog, me, eventOpen, favorite, booked, busy, onClose, onFavorite, onBook, onUnbook, onEdit, onCancel, onHelp, pageUrl, onNotify, footer, players: orgaPlayers, readOnly = false } ) {
	const day = eventDayOf( game.starts_at, days );
	const themes = game.themes.map( ( id ) => catalog.themes.find( ( t ) => t.id === id )?.label || id );
	const isOwner = me && game.gm.id === me.id;
	const ownPlayers = isOwner ? me.gm_players?.[ game.id ] || [] : [];
	const players = orgaPlayers || ownPlayers; // orgaPlayers : page de gestion.

	return (
		<Modal
			title={ game.title }
			onClose={ onClose }
			className="rt-modal--full"
			footer={
				! readOnly &&
				( footer || (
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
				) )
			}
		>
			<div className="rt-detail">
				<div className="rt-detail__head">
					<div>
						{ game.universe && <p className="rt-detail__universe">{ game.universe }</p> }
						<p>MJ : { game.gm.pseudo }</p>
					</div>
					<div className="rt-card__tools">
						{ ! readOnly && <Share game={ game } url={ pageUrl } onCopied={ onNotify } /> }
						{ onFavorite && <Star on={ favorite } title={ game.title } onClick={ () => onFavorite( game ) } /> }
					</div>
				</div>

				<dl className="rt-facts">
					<div>
						<dt>{ dayLong( day ) }</dt>
						<dd>
							{ hour( game.starts_at ) } à { hour( game.ends_at ) } ({ duration( game.duration ) })
						</dd>
					</div>
					<div>
						<dt>
							{ game.space.name }
							{ game.space.location && ` (${ game.space.location })` }
						</dt>
						<dd>Table { game.spot }</dd>
					</div>
				</dl>

				{ ! game.ended && (
					<div className="rt-detail__seats">
						<Seats game={ game } />
						<p>
							<strong className={ `rt-tone--${ FILL[ game.fill ].tone }` }>{ seatsLabel( game ) }</strong>{ ' ' }
							<span className="rt-muted">
								({ game.booked }/{ game.players_max } inscrit·es, minimum { game.players_min })
							</span>
						</p>
					</div>
				) }

				{ ( isOwner || orgaPlayers ) && (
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
							{ onHelp && (
								<button type="button" className="rt-what" onClick={ () => onHelp( 'triggers' ) }>
									c’est quoi ?
								</button>
							) }
						</h3>
						<InfoTags ids={ game.triggers } items={ catalog.triggers } />
					</>
				) }

				{ game.safety_tools.length > 0 && (
					<>
						<h3>
							Outils de sécurité émotionnelle{ ' ' }
							{ onHelp && (
								<button type="button" className="rt-what" onClick={ () => onHelp( 'safety' ) }>
									c’est quoi ?
								</button>
							) }
						</h3>
						<InfoTags ids={ game.safety_tools } items={ catalog.safety } />
					</>
				) }
			</div>
		</Modal>
	);
}
