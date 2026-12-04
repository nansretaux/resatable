import { useEffect, useState } from '@wordpress/element';
import {
	BaseControl,
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { errorMessages, getEvent, saveEvent, sendTestMail, setCapReleased } from './api';
import DaysEditor from './DaysEditor';
import SpacesEditor from './SpacesEditor';
import { textOn } from '../front/colors';
import { REMINDER_LABELS, STATUS_LABELS, durationOptions } from './format';

const { defaults } = window.resatableAdmin;

const CAP_OPTIONS = [
	{ value: '0', label: 'Aucun : 100 % des places réservables en ligne' },
	...[ 25, 33, 50, 66, 75 ].map( ( p ) => ( {
		value: String( p ),
		label: `${ p } % des places réservables en ligne`,
	} ) ),
];

const RELEASE_OPTIONS = [
	{ value: 'event_start', label: 'À l’ouverture de l’événement' },
	{ value: 'day_start', label: 'Au début de chaque journée' },
	{ value: 'manual', label: 'Seulement à la main (bouton ci-dessous)' },
];

function Section( { title, children } ) {
	return (
		<Card className="rt-card">
			<CardHeader>
				<h2>{ title }</h2>
			</CardHeader>
			<CardBody>{ children }</CardBody>
		</Card>
	);
}

const HEX = /^#[0-9a-f]{6}$/i;

/** Normalise une saisie : « f5a623 » → « #f5a623 », « #fa3 » → « #ffaa33 ». */
function toHex( raw ) {
	let v = raw.trim();
	if ( v && ! v.startsWith( '#' ) ) {
		v = `#${ v }`;
	}
	if ( /^#[0-9a-f]{3}$/i.test( v ) ) {
		v = `#${ v[ 1 ] }${ v[ 1 ] }${ v[ 2 ] }${ v[ 2 ] }${ v[ 3 ] }${ v[ 3 ] }`;
	}
	return HEX.test( v ) ? v.toLowerCase() : null;
}

/** Couleur : pastille (sélecteur du navigateur) + code hexadécimal modifiable à la main. */
function ColorField( { label, value, onChange } ) {
	const [ text, setText ] = useState( value );
	useEffect( () => setText( value ), [ value ] );
	const id = `rt-color-${ label.replace( /[^a-z0-9]+/gi, '-' ) }`;

	return (
		<BaseControl id={ id } label={ label } __nextHasNoMarginBottom>
			<div className="rt-colorfield">
				<input
					className="rt-color"
					type="color"
					aria-label={ `${ label } : sélecteur` }
					value={ value }
					onChange={ ( e ) => onChange( e.target.value ) }
				/>
				<input
					id={ id }
					className="rt-hex"
					type="text"
					spellCheck={ false }
					maxLength={ 7 }
					value={ text }
					aria-invalid={ ! toHex( text ) }
					onChange={ ( e ) => {
						setText( e.target.value );
						const hex = toHex( e.target.value );
						if ( hex ) {
							onChange( hex );
						}
					} }
					onBlur={ () => setText( value ) }
				/>
			</div>
		</BaseControl>
	);
}

function RemindersField( { label, value, onChange } ) {
	const toggle = ( key, on ) =>
		onChange(
			Object.keys( REMINDER_LABELS ).filter( ( k ) =>
				k === key ? on : value.includes( k )
			)
		);
	return (
		<fieldset className="rt-fieldset">
			<legend>{ label }</legend>
			{ Object.entries( REMINDER_LABELS ).map( ( [ key, text ] ) => (
				<CheckboxControl
					key={ key }
					label={ text }
					checked={ value.includes( key ) }
					onChange={ ( on ) => toggle( key, on ) }
					__nextHasNoMarginBottom
				/>
			) ) }
		</fieldset>
	);
}

export default function EventEditor( { id, onBack, onCreated, onSaved, embedded = false } ) {
	const [ event, setEvent ] = useState( id ? null : structuredClone( defaults ) );
	const [ saving, setSaving ] = useState( false );
	const [ dirty, setDirty ] = useState( false );
	const [ notice, setNotice ] = useState( null );

	useEffect( () => {
		if ( id && event?.id !== id ) {
			getEvent( id )
				.then( setEvent )
				.catch( ( e ) => setNotice( { status: 'error', messages: errorMessages( e ) } ) );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ id ] );

	if ( ! event ) {
		return (
			<div className="rt-admin">
				<Button variant="link" onClick={ onBack }>
					← Tous les événements
				</Button>
				{ notice ? (
					<Notice status="error" isDismissible={ false }>
						{ notice.messages.join( ' ' ) }
					</Notice>
				) : (
					<Spinner />
				) }
			</div>
		);
	}

	const set = ( patch ) => {
		setDirty( true );
		setEvent( ( e ) => ( { ...e, ...patch } ) );
	};
	const setSettings = ( patch ) => {
		setDirty( true );
		setEvent( ( e ) => ( { ...e, settings: { ...e.settings, ...patch } } ) );
	};
	const s = event.settings;

	const save = async () => {
		setSaving( true );
		setNotice( null );
		try {
			const saved = await saveEvent( event );
			setEvent( saved );
			setDirty( false );
			setNotice( { status: 'success', messages: [ 'Événement enregistré.' ] } );
			if ( ! id ) {
				onCreated( saved.id );
			}
			onSaved?.( saved );
		} catch ( e ) {
			setNotice( { status: 'error', messages: errorMessages( e ) } );
		} finally {
			setSaving( false );
		}
	};

	// Actions immédiates : elles ne touchent qu'un champ, on garde les modifications en cours du formulaire.
	const runAction = async ( action, message ) => {
		try {
			const saved = await action();
			setEvent( ( e ) => ( {
				...e,
				links: saved.links,
				cap_released: saved.cap_released,
			} ) );
			setNotice( { status: 'success', messages: [ message ] } );
		} catch ( e ) {
			setNotice( { status: 'error', messages: errorMessages( e ) } );
		}
	};

	const back = () => {
		// eslint-disable-next-line no-alert
		if ( ! dirty || window.confirm( 'Quitter sans enregistrer les modifications ?' ) ) {
			onBack();
		}
	};

	return (
		<div className="rt-admin">
			{ ! embedded && (
				<div className="rt-header">
					<div>
						<Button variant="link" onClick={ back }>
							← Tous les événements
						</Button>
						<h1>{ event.id ? event.name || 'Événement' : 'Nouvel événement' }</h1>
					</div>
				</div>
			) }

			<Section title="Général">
				<div className="rt-grid rt-grid--2">
					<TextControl
						label="Nom de l’événement"
						value={ event.name }
						onChange={ ( name ) => set( { name } ) }
						__nextHasNoMarginBottom
					/>
					<SelectControl
						label="Statut"
						value={ event.status }
						options={ Object.entries( STATUS_LABELS ).map( ( [ value, label ] ) => ( {
							value,
							label,
						} ) ) }
						onChange={ ( status ) => set( { status } ) }
						__nextHasNoMarginBottom
					/>
				</div>
				<div className="rt-grid rt-grid--4">
					<TextControl
						label="Lieu"
						value={ event.location }
						onChange={ ( location ) => set( { location } ) }
						__nextHasNoMarginBottom
					/>
					<TextControl
						label="Lien du lieu (facultatif)"
						type="url"
						placeholder="https://maps.google.com/…"
						help="Le nom du lieu devient cliquable sur la page de réservation (Google Maps, OpenStreetMap…)."
						value={ s.location_url }
						onChange={ ( location_url ) => setSettings( { location_url } ) } // eslint-disable-line camelcase
						__nextHasNoMarginBottom
					/>
					<TextControl
						label="Lien « Plus d’infos » (facultatif)"
						type="url"
						placeholder="https://…"
						help="Ajoute un bouton « 🔗Plus d’infos » sous le nom de l’événement."
						value={ s.info_url }
						onChange={ ( info_url ) => setSettings( { info_url } ) } // eslint-disable-line camelcase
						__nextHasNoMarginBottom
					/>
					<TextControl
						label="Lien de la billetterie (facultatif)"
						type="url"
						placeholder="https://www.helloasso.com/…"
						help="Ajoute un bouton « 🎟️Billetterie » sous le nom de l’événement."
						value={ s.ticket_url }
						onChange={ ( ticket_url ) => setSettings( { ticket_url } ) } // eslint-disable-line camelcase
						__nextHasNoMarginBottom
					/>
				</div>

				<div className="rt-checks">
					<CheckboxControl
						label="Contrôle des billets pour les joueureuses"
						help="Leur affichera un message de rappel."
						checked={ s.ticket_players }
						onChange={ ( ticket_players ) => setSettings( { ticket_players } ) } // eslint-disable-line camelcase
						__nextHasNoMarginBottom
					/>
					<CheckboxControl
						label="Contrôle des billets pour les MJs"
						help="Leur affichera un message de rappel."
						checked={ s.ticket_gms }
						onChange={ ( ticket_gms ) => setSettings( { ticket_gms } ) } // eslint-disable-line camelcase
						__nextHasNoMarginBottom
					/>
				</div>

				<div className="rt-colors">
					<ColorField
						label="Couleur principale (titre, boutons, tables jouées)"
						value={ event.color_primary }
						onChange={ ( color_primary ) => set( { color_primary } ) }
					/>
					<ColorField
						label="Couleur secondaire (sous-titres, tables de MJ)"
						value={ event.color_secondary }
						onChange={ ( color_secondary ) => set( { color_secondary } ) }
					/>
					<ColorField
						label="Couleur du fond"
						value={ s.color_bg }
						onChange={ ( color_bg ) => setSettings( { color_bg } ) } // eslint-disable-line camelcase
					/>
					<ColorField
						label="Couleur du texte"
						value={ s.color_text }
						onChange={ ( color_text ) => setSettings( { color_text } ) } // eslint-disable-line camelcase
					/>
					<div className="rt-preview" aria-hidden="true" style={ { background: s.color_bg, color: s.color_text } }>
						<div style={ { color: event.color_primary } } className="rt-preview__h1">
							{ event.name || 'Mon événement' }
						</div>
						<div style={ { color: event.color_secondary } } className="rt-preview__h2">
							Mes tables
						</div>
						<div className="rt-preview__slot" style={ { background: event.color_primary, color: textOn( event.color_primary ) } }>
							<strong>Le manoir des brumes</strong>
							<span>10h30 à 14h30 (4h)</span>
							<span>Grande salle, table 1</span>
						</div>
						<div className="rt-preview__slot" style={ { background: event.color_secondary, color: textOn( event.color_secondary ) } }>
							<strong>Chasse au trésor 📖MJ</strong>
							<span>15h à 18h (3h)</span>
							<span>Chapiteau, table 1</span>
						</div>
						<div className="rt-preview__text">Le texte des tables, des filtres et des popups.</div>
					</div>
				</div>
			</Section>

			<Section title="Jours et horaires">
				<DaysEditor days={ event.days } onChange={ ( days ) => set( { days } ) } />
			</Section>

			<Section title="Espaces de jeu">
				<SpacesEditor
					spaces={ event.spaces }
					days={ event.days }
					onChange={ ( spaces ) => set( { spaces } ) }
				/>
			</Section>

			<Section title="Préréglages des tables">
				<div className="rt-grid rt-grid--3">
					<SelectControl
						label="Durée maximum"
						value={ String( s.max_duration ) }
						options={ durationOptions }
						onChange={ ( v ) => setSettings( { max_duration: Number( v ) } ) }
						__nextHasNoMarginBottom
					/>
					<TextControl
						label="Joueureuses minimum"
						type="number"
						min={ 1 }
						max={ 50 }
						value={ String( s.players_min ) }
						onChange={ ( v ) => setSettings( { players_min: Number( v ) } ) }
						__nextHasNoMarginBottom
					/>
					<TextControl
						label="Joueureuses maximum"
						type="number"
						min={ 1 }
						max={ 50 }
						value={ String( s.players_max ) }
						onChange={ ( v ) => setSettings( { players_max: Number( v ) } ) }
						__nextHasNoMarginBottom
					/>
					</div>
					<div className="rt-grid rt-grid--3">
						<SelectControl
							label="Durée par défaut"
							help="Valeur proposée à la création d’une table."
							value={ String( s.default_duration ) }
							options={ durationOptions.filter( ( o ) => Number( o.value ) <= s.max_duration ) }
							onChange={ ( v ) => setSettings( { default_duration: Number( v ) } ) }
							__nextHasNoMarginBottom
						/>
						<TextControl
							label="Joueureuses minimum par défaut"
							type="number"
							min={ s.players_min }
							max={ s.players_max }
							value={ String( s.default_min ) }
							onChange={ ( v ) => setSettings( { default_min: Number( v ) } ) }
							__nextHasNoMarginBottom
						/>
						<TextControl
							label="Joueureuses maximum par défaut"
							type="number"
							min={ s.players_min }
							max={ s.players_max }
							value={ String( s.default_max ) }
							onChange={ ( v ) => setSettings( { default_max: Number( v ) } ) }
							__nextHasNoMarginBottom
						/>
				</div>
			</Section>

			<Section title="Options">
				<h3>Placement automatique des tables</h3>
				<ToggleControl
					label="Répartir les tables dans tous les espaces avant d’en remplir un"
					help={
						s.spread_spaces
							? 'Les tables sont réparties : une dans chaque espace, puis une deuxième dans chaque espace, etc.'
							: 'Les tables remplissent le premier espace, puis le suivant, dans l’ordre de la liste.'
					}
					checked={ s.spread_spaces }
					onChange={ ( spread_spaces ) => setSettings( { spread_spaces } ) }
					__nextHasNoMarginBottom
				/>
				<SelectControl
					label="Délai entre deux tables au même emplacement"
					value={ String( s.gap_minutes ) }
					options={ [
						{ value: '0', label: 'Aucun' },
						{ value: '15', label: '15 min' },
						{ value: '30', label: '30 min' },
					] }
					onChange={ ( v ) => setSettings( { gap_minutes: Number( v ) } ) }
					__nextHasNoMarginBottom
				/>

				<h3>Rappels par mail</h3>
				<p className="rt-hint">
					Envoyés avant le début de chaque table, aux personnes qui ont donné leur
					mail.
				</p>
				<div className="rt-grid">
					<RemindersField
						label="Pour les MJ"
						value={ s.reminders_gm }
						onChange={ ( reminders_gm ) => setSettings( { reminders_gm } ) }
					/>
					<RemindersField
						label="Pour les joueureuses"
						value={ s.reminders_players }
						onChange={ ( reminders_players ) => setSettings( { reminders_players } ) }
					/>
				</div>

				<div className="rt-grid">
					<TextControl
						label="Mail de contact des orgas"
						type="email"
						help="Les réponses aux mails de RésaTable arrivent ici. Laisse vide pour ne pas permettre de répondre."
						value={ s.contact_email }
						onChange={ ( contact_email ) => setSettings( { contact_email } ) } // eslint-disable-line camelcase
						__nextHasNoMarginBottom
					/>
					<TextControl
						label="Suppression des mails après l’événement (jours)"
						type="number"
						min={ 1 }
						max={ 365 }
						help="Les mails des participant·es sont effacés automatiquement après ce délai (RGPD)."
						value={ String( s.retention_days ) }
						onChange={ ( v ) => setSettings( { retention_days: Number( v ) } ) }
						__nextHasNoMarginBottom
					/>
				</div>
				{ event.id && (
					<div className="rt-row">
						<Button
							variant="secondary"
							onClick={ () => runAction( () => sendTestMail( event.id ).then( ( r ) => ( { ...event, sentTo: r.sent } ) ), 'Mail de test envoyé à ton adresse WordPress.' ) }
						>
							Envoyer un mail de test
						</Button>
						<span className="rt-hint">Pour vérifier que les mails du site partent bien (et n’arrivent pas dans les indésirables).</span>
					</div>
				) }

				<h3>Places gardées pour le jour J</h3>
				<SelectControl
					label="Plafond de remplissage avant l’événement"
					help="Garde des places pour les personnes qui arrivent sur place. Le calcul est arrondi au supérieur (33 % de 5 places = 2 places en ligne)."
					value={ String( s.cap_percent ) }
					options={ CAP_OPTIONS }
					onChange={ ( v ) => setSettings( { cap_percent: Number( v ) } ) }
					__nextHasNoMarginBottom
				/>
				{ s.cap_percent > 0 && (
					<>
						<SelectControl
							label="Levée automatique du plafond"
							value={ s.cap_release }
							options={ RELEASE_OPTIONS }
							onChange={ ( cap_release ) => setSettings( { cap_release } ) }
							__nextHasNoMarginBottom
						/>
						{ event.id && (
							<div className="rt-row">
								<span>
									{ event.cap_released
										? 'Le plafond est levé : toutes les places sont réservables en ligne.'
										: 'Le plafond est actif.' }
								</span>
								<Button
									variant="secondary"
									onClick={ () =>
										runAction(
											() => setCapReleased( event.id, ! event.cap_released ),
											event.cap_released ? 'Plafond rétabli.' : 'Plafond levé.'
										)
									}
								>
									{ event.cap_released ? 'Rétablir le plafond' : 'Lever le plafond maintenant' }
								</Button>
							</div>
						) }
					</>
				) }
			</Section>

			<div className="rt-savebar">
				<Button variant="primary" isBusy={ saving } disabled={ saving } onClick={ save }>
					{ event.id ? 'Enregistrer' : 'Créer l’événement' }
				</Button>
				{ dirty && <span className="rt-hint">Modifications non enregistrées</span> }
				{ notice && (
					<Notice status={ notice.status } onRemove={ () => setNotice( null ) }>
						{ notice.messages.length > 1 ? (
							<ul>
								{ notice.messages.map( ( m, i ) => (
									<li key={ i }>{ m }</li>
								) ) }
							</ul>
						) : (
							notice.messages[ 0 ]
						) }
					</Notice>
				) }
			</div>
		</div>
	);
}
