import { useEffect, useState } from '@wordpress/element';
import { Button, Card, CardBody, Notice, Spinner } from '@wordpress/components';
import { deleteEvent, duplicateEvent, errorMessages, listEvents } from './api';
import { STATUS_LABELS, formatDays } from './format';

export default function EventList( { onEdit } ) {
	const [ events, setEvents ] = useState( null );
	const [ error, setError ] = useState( null );

	const load = () =>
		listEvents()
			.then( setEvents )
			.catch( ( e ) => setError( errorMessages( e ).join( ' ' ) ) );

	useEffect( () => {
		load();
	}, [] );

	const remove = async ( event ) => {
		// eslint-disable-next-line no-alert
		const ok = window.confirm(
			`Supprimer « ${ event.name } » avec toutes ses tables et inscriptions ? C’est définitif.`
		);
		if ( ! ok ) {
			return;
		}
		try {
			await deleteEvent( event.id );
			load();
		} catch ( e ) {
			setError( errorMessages( e ).join( ' ' ) );
		}
	};

	const duplicate = async ( event ) => {
		try {
			const copy = await duplicateEvent( event.id );
			onEdit( copy.id );
		} catch ( e ) {
			setError( errorMessages( e ).join( ' ' ) );
		}
	};

	return (
		<div className="rt-admin">
			<div className="rt-header">
				<h1>RésaTable</h1>
				<Button variant="primary" onClick={ () => onEdit( 'new' ) }>
					Nouvel événement
				</Button>
			</div>

			{ error && (
				<Notice status="error" onRemove={ () => setError( null ) }>
					{ error }
				</Notice>
			) }

			{ ! events && ! error && <Spinner /> }

			{ events && events.length === 0 && (
				<Card>
					<CardBody>
						Aucun événement pour l’instant. Clique sur « Nouvel
						événement » pour commencer.
					</CardBody>
				</Card>
			) }

			{ events && events.length > 0 && (
				<table className="wp-list-table widefat striped rt-events">
					<thead>
						<tr>
							<th>Événement</th>
							<th>Dates</th>
							<th>Lieu</th>
							<th>Espaces</th>
							<th>Statut</th>
							<th>
								<span className="screen-reader-text">Actions</span>
							</th>
						</tr>
					</thead>
					<tbody>
						{ events.map( ( event ) => (
							<tr key={ event.id }>
								<td>
									<strong>
										<Button variant="link" onClick={ () => onEdit( event.id ) }>
											{ event.name }
										</Button>
									</strong>
								</td>
								<td>{ formatDays( event.days ) }</td>
								<td>{ event.location }</td>
								<td>{ event.space_count }</td>
								<td>{ STATUS_LABELS[ event.status ] }</td>
								<td className="rt-actions">
									<Button variant="secondary" size="small" onClick={ () => onEdit( event.id ) }>
										Modifier
									</Button>
									<Button
										variant="tertiary"
										size="small"
										label="Copie les jours, espaces, préréglages et options (sans les tables ni les personnes)."
										showTooltip
										onClick={ () => duplicate( event ) }
									>
										Dupliquer
									</Button>
									<Button variant="tertiary" size="small" isDestructive onClick={ () => remove( event ) }>
										Supprimer
									</Button>
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			) }
		</div>
	);
}
