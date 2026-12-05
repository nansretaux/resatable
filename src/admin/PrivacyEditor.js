import { useEffect, useState } from '@wordpress/element';
import { Button, Notice, Spinner } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import { errorMessages } from './api';
import { FaqEditor, Section } from './HelpEditor';

const path = '/resatable/v1/admin/privacy';

/**
 * Page « Politique de confidentialité » : parties (titre, texte) affichées par le lien à côté de « Aide / FAQ ».
 */
export default function PrivacyEditor() {
	const [ parts, setParts ] = useState( null );
	const [ notice, setNotice ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ dirty, setDirty ] = useState( false );

	useEffect( () => {
		apiFetch( { path } )
			.then( setParts )
			.catch( ( e ) => setNotice( { status: 'error', text: errorMessages( e ).join( ' ' ) } ) );
	}, [] );

	if ( ! parts ) {
		return <div className="rt-admin">{ notice ? <Notice status="error">{ notice.text }</Notice> : <Spinner /> }</div>;
	}

	const save = async () => {
		setSaving( true );
		setNotice( null );
		try {
			setParts( await apiFetch( { path, method: 'PUT', data: { parts } } ) );
			setDirty( false );
			setNotice( { status: 'success', text: 'Politique de confidentialité enregistrée.' } );
		} catch ( e ) {
			setNotice( { status: 'error', text: errorMessages( e ).join( ' ' ) } );
		} finally {
			setSaving( false );
		}
	};

	const reset = async () => {
		// eslint-disable-next-line no-alert
		if ( ! window.confirm( 'Remettre le texte par défaut de la politique de confidentialité ? Tes modifications seront perdues.' ) ) {
			return;
		}
		setParts( await apiFetch( { path: `${ path }/reset`, method: 'POST' } ) );
		setDirty( false );
		setNotice( { status: 'success', text: 'Texte par défaut rétabli.' } );
	};

	return (
		<div className="rt-admin">
			<div className="rt-header">
				<div>
					<h1>Politique de confidentialité</h1>
					<p className="rt-hint">
						Affichée par le lien « Politique de confidentialité » à côté de « Aide / FAQ », en bas de la page de réservation, pour tous les
						événements. Sans aucune partie, le lien n’apparaît pas.
					</p>
				</div>
			</div>

			<Section title="Contenu">
				<p className="rt-hint">
					Dans les textes, <code>{ '{jours}' }</code> devient le délai de suppression des mails de l’événement (« 30 jours ») et{ ' ' }
					<code>{ '{contact}' }</code> son mail de contact des orgas (onglet Réglages de l’événement).
				</p>
				<FaqEditor
					items={ parts }
					onChange={ ( items ) => {
						setDirty( true );
						setParts( items );
					} }
					qLabel="Titre"
					aLabel="Texte"
					addLabel="+ Ajouter une partie"
				/>
			</Section>

			<div className="rt-savebar">
				<Button variant="primary" isBusy={ saving } disabled={ saving } onClick={ save }>
					Enregistrer
				</Button>
				<Button variant="tertiary" isDestructive onClick={ reset }>
					Rétablir le texte par défaut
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
