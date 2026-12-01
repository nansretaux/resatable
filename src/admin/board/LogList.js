const ACTIONS = {
	game_created: 'a créé la table',
	game_updated: 'a modifié la table',
	game_cancelled: 'a annulé la table',
	booking_created: 'a inscrit',
	booking_cancelled: 'a désinscrit',
	person_updated: 'a modifié une personne',
	person_deleted: 'a supprimé',
	email_viewed: 'a consulté le mail de',
	event_duplicated: 'a créé l’événement en copiant',
	data_purged: 'a supprimé les mails (délai écoulé)',
};

export default function LogList( { board } ) {
	const titles = Object.fromEntries( board.games.map( ( g ) => [ g.id, g.title ] ) );
	return (
		<table className="wp-list-table widefat striped">
			<thead>
				<tr>
					<th>Quand</th>
					<th>Qui</th>
					<th>Quoi</th>
				</tr>
			</thead>
			<tbody>
				{ board.log.length === 0 && (
					<tr>
						<td colSpan={ 3 }>Rien pour l’instant.</td>
					</tr>
				) }
				{ board.log.map( ( l ) => {
					const title = l.details?.title || titles[ l.object_id ] || '';
					let what = `${ ACTIONS[ l.action ] || l.action }`;
					if ( l.action.startsWith( 'booking' ) ) {
						what += ` ${ l.details?.person || '' } ${ l.action === 'booking_created' ? 'à' : 'de' } « ${ titles[ l.object_id ] || `table ${ l.object_id }` } »`;
					} else if ( l.action === 'person_deleted' || l.action === 'email_viewed' ) {
						what += ` « ${ l.details?.person || '' } »`;
					} else if ( l.action === 'event_duplicated' ) {
						what += ` « ${ l.details?.from || '' } »`;
					} else if ( title ) {
						what += ` « ${ title } »`;
					}
					return (
						<tr key={ l.id }>
							<td>{ l.at.replace( ' ', ' à ' ) }</td>
							<td>{ l.actor }</td>
							<td>{ what }</td>
						</tr>
					);
				} ) }
			</tbody>
		</table>
	);
}
