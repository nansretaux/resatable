import { useState } from '@wordpress/element';
import { Button, Card, CardBody, CardHeader, Modal, Notice } from '@wordpress/components';
import { clearPeople, errorMessages } from '../api';

const plural = ( n, one, many ) => `${ n } ${ n > 1 ? many : one }`;

/**
 * « Supprimer toutes les joueureuses et MJs » : vide l'événement de ses profils pour pouvoir le réutiliser.
 * Jours, espaces, réglages, liens et journal sont gardés.
 */
export default function ClearPeople( { eventId, counts, onDone } ) {
	const [ asking, setAsking ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );

	const run = async () => {
		setBusy( true );
		try {
			const done = await clearPeople( eventId );
			setAsking( false );
			setNotice( {
				status: 'success',
				text: `Supprimé : ${ plural( done.people, 'personne', 'personnes' ) }, ${ plural( done.games, 'table', 'tables' ) }, ${ plural( done.bookings, 'inscription', 'inscriptions' ) }.`,
			} );
			onDone?.();
		} catch ( e ) {
			setNotice( { status: 'error', text: errorMessages( e ).join( ' ' ) } );
		} finally {
			setBusy( false );
		}
	};

	return (
		<Card className="rt-card rt-danger">
			<CardHeader>
				<h2>Supprimer les infos Joueureuses et MJs / Réutiliser l’événement</h2>
			</CardHeader>
			<CardBody>
				<p>
					Supprime les mails et pseudos de toutes les joueureuses et MJs, leurs tables et leurs inscriptions.
					Les jours, espaces, réglages et liens sont gardés.
				</p>
				<Button variant="primary" isDestructive onClick={ () => setAsking( true ) }>
					Supprimer toutes les joueureuses et MJs
				</Button>
				{ notice && (
					<Notice status={ notice.status } onRemove={ () => setNotice( null ) }>
						{ notice.text }
					</Notice>
				) }
			</CardBody>
			{ asking && (
				<Modal title="Supprimer toutes les joueureuses et MJs ?" onRequestClose={ () => ! busy && setAsking( false ) }>
					<p>
						<strong>
							{ plural( counts.people, 'personne', 'personnes' ) }, { plural( counts.games, 'table', 'tables' ) } et{ ' ' }
							{ plural( counts.bookings, 'inscription', 'inscriptions' ) }
						</strong>{ ' ' }
						seront supprimées définitivement, avec les mails et les pseudos. Personne ne sera prévenu.
					</p>
					<p>Les jours, espaces, réglages et liens de l’événement sont gardés.</p>
					<div className="rt-row">
						<Button variant="primary" isDestructive isBusy={ busy } disabled={ busy } onClick={ run }>
							Oui, tout supprimer
						</Button>
						<Button variant="secondary" disabled={ busy } onClick={ () => setAsking( false ) }>
							Annuler
						</Button>
					</div>
				</Modal>
			) }
		</Card>
	);
}
