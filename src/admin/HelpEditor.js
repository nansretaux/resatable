import { useEffect, useState } from '@wordpress/element';
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Notice,
	Spinner,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import { errorMessages } from './api';

const path = '/resatable/v1/admin/help';

/**
 * Liste modifiable : chaque élément a un libellé (et une description si withDescription).
 * Les éléments existants gardent leur identifiant, pour que les tables déjà créées les retrouvent.
 */
function ListEditor( { items, onChange, withDescription, addLabel, labelName = 'Libellé' } ) {
	const update = ( i, patch ) => onChange( items.map( ( it, j ) => ( j === i ? { ...it, ...patch } : it ) ) );
	const move = ( i, dir ) => {
		const j = i + dir;
		if ( j < 0 || j >= items.length ) {
			return;
		}
		const next = [ ...items ];
		[ next[ i ], next[ j ] ] = [ next[ j ], next[ i ] ];
		onChange( next );
	};
	return (
		<div className="rt-list-editor">
			{ items.map( ( item, i ) => (
				<div className="rt-list-editor__item" key={ item.id || `new-${ i }` }>
					<div className="rt-list-editor__fields">
						<TextControl label={ labelName } value={ item.label } onChange={ ( label ) => update( i, { label } ) } __nextHasNoMarginBottom />
						{ withDescription && (
							<TextareaControl label="Explication" rows={ 2 } value={ item.description || '' } onChange={ ( description ) => update( i, { description } ) } __nextHasNoMarginBottom />
						) }
					</div>
					<div className="rt-list-editor__actions">
						<Button size="small" icon="arrow-up-alt2" label="Monter" disabled={ i === 0 } onClick={ () => move( i, -1 ) } />
						<Button size="small" icon="arrow-down-alt2" label="Descendre" disabled={ i === items.length - 1 } onClick={ () => move( i, 1 ) } />
						<Button size="small" icon="trash" label="Supprimer" isDestructive onClick={ () => onChange( items.filter( ( _, j ) => j !== i ) ) } />
					</div>
				</div>
			) ) }
			<Button variant="secondary" onClick={ () => onChange( [ ...items, { label: '', description: '' } ] ) }>
				{ addLabel }
			</Button>
		</div>
	);
}

function FaqEditor( { items, onChange, qLabel = 'Question', aLabel = 'Réponse', addLabel = '+ Ajouter une question' } ) {
	const update = ( i, patch ) => onChange( items.map( ( it, j ) => ( j === i ? { ...it, ...patch } : it ) ) );
	return (
		<div className="rt-list-editor">
			{ items.map( ( item, i ) => (
				<div className="rt-list-editor__item" key={ i }>
					<div className="rt-list-editor__fields">
						<TextControl label={ qLabel } value={ item.q } onChange={ ( q ) => update( i, { q } ) } __nextHasNoMarginBottom />
						<TextareaControl label={ aLabel } rows={ 3 } value={ item.a } onChange={ ( a ) => update( i, { a } ) } help="Les liens (https://…) deviennent cliquables." __nextHasNoMarginBottom />
					</div>
					<div className="rt-list-editor__actions">
						<Button size="small" icon="arrow-up-alt2" label="Monter" disabled={ i === 0 } onClick={ () => onChange( items.map( ( it, j ) => ( j === i - 1 ? items[ i ] : j === i ? items[ i - 1 ] : it ) ) ) } />
						<Button size="small" icon="trash" label="Supprimer" isDestructive onClick={ () => onChange( items.filter( ( _, j ) => j !== i ) ) } />
					</div>
				</div>
			) ) }
			<Button variant="secondary" onClick={ () => onChange( [ ...items, { q: '', a: '' } ] ) }>
				{ addLabel }
			</Button>
		</div>
	);
}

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

export default function HelpEditor() {
	const [ data, setData ] = useState( null );
	const [ notice, setNotice ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ dirty, setDirty ] = useState( false );

	useEffect( () => {
		apiFetch( { path } )
			.then( setData )
			.catch( ( e ) => setNotice( { status: 'error', text: errorMessages( e ).join( ' ' ) } ) );
	}, [] );

	if ( ! data ) {
		return <div className="rt-admin">{ notice ? <Notice status="error">{ notice.text }</Notice> : <Spinner /> }</div>;
	}

	const setHelp = ( patch ) => {
		setDirty( true );
		setData( ( d ) => ( { ...d, help: { ...d.help, ...patch } } ) );
	};
	const setList = ( key, items ) => {
		setDirty( true );
		setData( ( d ) => ( { ...d, catalog: { ...d.catalog, [ key ]: items } } ) );
	};

	const save = async () => {
		setSaving( true );
		setNotice( null );
		try {
			setData( await apiFetch( { path, method: 'PUT', data: { help: data.help, catalog: data.catalog } } ) );
			setDirty( false );
			setNotice( { status: 'success', text: 'Aide enregistrée.' } );
		} catch ( e ) {
			setNotice( { status: 'error', text: errorMessages( e ).join( ' ' ) } );
		} finally {
			setSaving( false );
		}
	};

	const reset = async () => {
		// eslint-disable-next-line no-alert
		if ( ! window.confirm( 'Remettre tous les textes et toutes les listes par défaut ? Tes modifications seront perdues.' ) ) {
			return;
		}
		setData( await apiFetch( { path: `${ path }/reset`, method: 'POST' } ) );
		setDirty( false );
		setNotice( { status: 'success', text: 'Valeurs par défaut rétablies.' } );
	};

	const { help, catalog } = data;

	return (
		<div className="rt-admin">
			<div className="rt-header">
				<div>
					<h1>Aide / FAQ</h1>
					<p className="rt-hint">
						Affichée par le lien « Aide / FAQ » en bas de la page de réservation, pour tous les événements.
						Les listes servent aussi aux MJ quand iels créent leur table.
					</p>
				</div>
			</div>

			<Section title="Triggers warnings">
				<TextareaControl label="Texte d’introduction" rows={ 4 } value={ help.tw_intro } onChange={ ( tw_intro ) => setHelp( { tw_intro } ) } __nextHasNoMarginBottom />
				<h3>Liste proposée aux MJ</h3>
				<ListEditor items={ catalog.triggers } withDescription addLabel="+ Ajouter un trigger warning" onChange={ ( items ) => setList( 'triggers', items ) } />
			</Section>

			<Section title="Outils de sécurité émotionnelle">
				<TextareaControl label="Texte d’introduction" rows={ 4 } value={ help.safety_intro } onChange={ ( safety_intro ) => setHelp( { safety_intro } ) } __nextHasNoMarginBottom />
				<h3>Liste proposée aux MJ</h3>
				<ListEditor items={ catalog.safety } withDescription addLabel="+ Ajouter un outil" onChange={ ( items ) => setList( 'safety', items ) } />
			</Section>

			<Section title="Thèmes">
				<ListEditor items={ catalog.themes } addLabel="+ Ajouter un thème" labelName="Thème" onChange={ ( items ) => setList( 'themes', items ) } />
			</Section>

			<Section title="Questions fréquentes">
				<FaqEditor items={ help.faq } onChange={ ( faq ) => setHelp( { faq } ) } />
			</Section>

			<Section title="Formulaire de contact">
				<ToggleControl
					label="Proposer un formulaire pour écrire aux orgas"
					help="Les messages arrivent au « mail de contact des orgas » de l’événement (onglet Réglages), ou à défaut à l’adresse d’administration du site."
					checked={ help.contact_enabled }
					onChange={ ( contact_enabled ) => setHelp( { contact_enabled } ) } // eslint-disable-line camelcase
					__nextHasNoMarginBottom
				/>
			</Section>

			<Section title="Politique de confidentialité">
				<p className="rt-hint">
					Affichée par le lien « Politique de confidentialité » à côté de « Aide / FAQ ». Dans les textes, <code>{ '{jours}' }</code> devient le
					délai de suppression des mails de l’événement (« 30 jours ») et <code>{ '{contact}' }</code> son mail de contact des orgas.
				</p>
				<FaqEditor
					items={ help.privacy }
					onChange={ ( privacy ) => setHelp( { privacy } ) }
					qLabel="Titre"
					aLabel="Texte"
					addLabel="+ Ajouter une partie"
				/>
			</Section>

			<p className="rt-hint">Supprimer un tag le retire aussi des tables qui l’utilisaient. Renommer un tag garde le lien avec ces tables.</p>

			<div className="rt-savebar">
				<Button variant="primary" isBusy={ saving } disabled={ saving } onClick={ save }>
					Enregistrer
				</Button>
				<Button variant="tertiary" isDestructive onClick={ reset }>
					Rétablir les valeurs par défaut
				</Button>
				{ dirty && <span className="rt-hint">Modifications non enregistrées</span> }
				{ notice && (
					<Notice status={ notice.status } onRemove={ () => setNotice( null ) }>
						{ notice.text }
					</Notice>
				) }
			</div>
		</div>
	);
}
