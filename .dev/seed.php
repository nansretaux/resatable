<?php
/**
 * Données de démonstration pour le développement local.
 * Usage : npx wp-env run cli wp eval-file wp-content/plugins/resatable/.dev/seed.php
 * Recrée l'événement « demo » (slug demo) et la page privée « Réservation (démo) ».
 */

use Resatable\Events;

global $wpdb;
$t = fn( $n ) => Events::table( $n );

// Repart de zéro pour l'événement de démo.
$old = Events::get_by_slug( 'demo' );
if ( $old ) {
	Events::delete( $old['id'] );
}

$page = get_page_by_path( 'reservation-demo' );
$page_id = $page ? $page->ID : wp_insert_post(
	[
		'post_type'    => 'page',
		'post_status'  => 'publish', // Local uniquement : visible sans connexion pour tester.
		'post_title'   => 'Réservation (démo)',
		'post_name'    => 'reservation-demo',
		'post_content' => '<!-- wp:shortcode -->[resatable event="demo"]<!-- /wp:shortcode -->',
	]
);

// Dates : l'événement commence dans 10 jours, sur deux jours.
$d1 = wp_date( 'Y-m-d', strtotime( '+10 days' ) );
$d2 = wp_date( 'Y-m-d', strtotime( '+11 days' ) );

$event = Events::save(
	[
		'name'            => 'Mimic Fest (démo)',
		'slug'            => 'demo',
		'location'        => 'Angoulême',
		'status'          => 'open',
		'page_id'         => $page_id,
		'color_primary'   => '#e94560',
		'color_secondary' => '#f5a623',
		'days'            => [
			[ 'date' => $d1, 'start' => '10:00', 'end' => '01:00' ],
			[ 'date' => $d2, 'start' => '10:00', 'end' => '19:00' ],
		],
		'settings'        => [ 'players_min' => 3, 'players_max' => 5, 'max_duration' => 300, 'cap_percent' => 0 ],
		'spaces'          => [
			[ 'name' => 'Grande salle', 'location' => 'Rez-de-chaussée', 'spot_count' => 8 ],
			[ 'name' => 'Salle du haut', 'location' => '1er étage', 'spot_count' => 4 ],
			[ 'name' => 'Chapiteau', 'location' => 'Jardin', 'spot_count' => 3 ],
		],
	]
);
if ( is_wp_error( $event ) ) {
	WP_CLI::error( $event->get_error_message() );
}
$eid    = $event['id'];
$spaces = wp_list_pluck( $event['spaces'], 'id' );

$person = function ( $pseudo, $gm = false ) use ( $wpdb, $t, $eid ) {
	$wpdb->insert(
		$t( 'people' ),
		[
			'event_id'   => $eid,
			'pseudo'     => $pseudo,
			'email'      => sanitize_title( $pseudo ) . '@example.test',
			'is_gm'      => $gm ? 1 : 0,
			'token'      => wp_generate_password( 40, false ),
			'created_at' => current_time( 'mysql' ),
		]
	);
	return (int) $wpdb->insert_id;
};

$gms     = array_map( fn( $p ) => $person( $p, true ), [ 'Morgane', 'Kalindra', 'Thibault.R', 'Sam', 'Élio', 'Nour' ] );
$players = array_map( fn( $p ) => $person( $p ), [ 'Pierre.L', 'Pierre.M', 'Lou', 'Camille', 'Yanis', 'Inès', 'Max', 'Jade', 'Hugo', 'Léa', 'Noa', 'Rémi' ] );

$games = [
	// [titre, univers, MJ, jour, heure, durée (min), min, max, espace, emplacement, thèmes, TW, outils, inscrit·es]
	[ 'Le manoir des brumes', 'L’Appel de Cthulhu', 0, $d1, '10:30', 240, 3, 5, 0, 1, [ 'horreur', 'enquete' ], [ 'mort', 'sante-mentale', 'enfermement' ], [ 'lignes-voiles', 'carte-x' ], 4 ],
	[ 'La couronne brisée', 'Donjons & Dragons 5e', 1, $d1, '10:30', 300, 3, 6, 1, 1, [ 'fantasy', 'medieval', 'debutant' ], [ 'violence' ], [ 'session-zero', 'porte-ouverte' ], 2 ],
	[ 'Néon & Chrome', 'Cyberpunk RED', 2, $d1, '14:00', 240, 3, 4, 2, 1, [ 'cyberpunk', 'sf' ], [ 'violence', 'drogues' ], [ 'lignes-voiles', 'script-change' ], 4 ],
	[ 'Les pirates du lagon', 'Pavillon Noir', 3, $d1, '14:00', 180, 2, 5, 0, 2, [ 'pirates', 'humour', 'exploration' ], [], [ 'check-in' ], 1 ],
	[ 'Fin du monde, saison 2', 'Apocalypse World', 4, $d1, '20:30', 240, 3, 5, 0, 1, [ 'post-apo', 'survie' ], [ 'gore', 'mort', 'violence' ], [ 'session-zero', 'lignes-voiles', 'carte-x' ], 0 ],
	[ 'Thé chez les fées', 'Contes ensorcelés', 5, $d1, '15:00', 120, 2, 4, 1, 1, [ 'contes', 'debutant' ], [], [ 'feu-tricolore', 'debrief' ], 3 ],
	[ 'Le dernier train', 'Alien RPG', 0, $d2, '10:30', 240, 3, 5, 0, 1, [ 'horreur', 'sf', 'survie' ], [ 'body-horror', 'gore', 'enfermement' ], [ 'lignes-voiles', 'carte-x', 'debrief' ], 2 ],
	[ 'Intrigues à la cour', 'Vampire : la Mascarade', 1, $d2, '14:00', 240, 3, 5, 1, 1, [ 'intrigue', 'contemporain' ], [ 'violence', 'harcelement' ], [ 'session-zero', 'lignes-voiles' ], 5 ],
	[ 'Chasse au trésor', 'Tales from the Loop', 3, $d2, '11:00', 180, 2, 5, 2, 1, [ 'contemporain', 'exploration', 'debutant' ], [], [ 'porte-ouverte' ], 0 ],
	[ 'Ombres sur Rome', 'Création personnelle', 2, $d2, '14:30', 210, 3, 5, 0, 2, [ 'historique', 'mythologie' ], [ 'guerre', 'mort' ], [ 'lignes-voiles', 'check-in' ], 3 ],
];

$now = current_time( 'mysql' );
$p   = 0;
foreach ( $games as $g ) {
	[ $title, $universe, $gm, $day, $hour, $duration, $min, $max, $space, $spot, $themes, $tw, $safety, $booked ] = $g;
	$wpdb->insert(
		$t( 'games' ),
		[
			'event_id'     => $eid,
			'space_id'     => $spaces[ $space ],
			'spot'         => $spot,
			'gm_id'        => $gms[ $gm ],
			'title'        => $title,
			'universe'     => $universe,
			'description'  => "Une partie de démonstration pour tester RésaTable.\n\nPersonnages fournis, aucune connaissance des règles nécessaire.",
			'themes'       => wp_json_encode( $themes ),
			'triggers'     => wp_json_encode( $tw ),
			'safety_tools' => wp_json_encode( $safety ),
			'starts_at'    => "$day $hour:00",
			'duration_min' => $duration,
			'players_min'  => $min,
			'players_max'  => $max,
			'created_at'   => $now,
			'updated_at'   => $now,
		]
	);
	$gid = (int) $wpdb->insert_id;
	for ( $i = 0; $i < $booked; $i++ ) {
		$wpdb->insert( $t( 'bookings' ), [ 'game_id' => $gid, 'person_id' => $players[ $p++ % count( $players ) ], 'created_at' => $now ] );
	}
}

$event = Events::get( $eid );
WP_CLI::success( 'Événement de démo créé (' . count( $games ) . ' tables).' );
WP_CLI::line( 'Lien joueureuses : ' . $event['links']['players'] );
WP_CLI::line( 'Lien MJ          : ' . $event['links']['gm'] );
