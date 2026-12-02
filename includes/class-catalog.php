<?php
/**
 * Listes de référence : thèmes, triggers warnings, outils de sécurité émotionnelle.
 * Les autres assos peuvent les adapter avec le filtre « resatable_catalog ».
 *
 * @package Resatable
 */

namespace Resatable;

defined( 'ABSPATH' ) || exit;

class Catalog {

	const OPTION = 'resatable_catalog';

	/**
	 * Listes utilisées : celles enregistrées par les orgas (page « Aide / FAQ »), sinon les listes par défaut.
	 * Format interne : themes = [ id => libellé ], triggers / safety = [ id => [ libellé, description ] ].
	 */
	public static function get(): array {
		$catalog = self::defaults();
		$saved   = get_option( self::OPTION );
		if ( is_array( $saved ) ) {
			foreach ( [ 'themes', 'triggers', 'safety' ] as $key ) {
				if ( isset( $saved[ $key ] ) && is_array( $saved[ $key ] ) ) {
					$catalog[ $key ] = [];
					foreach ( $saved[ $key ] as $item ) {
						$catalog[ $key ][ $item['id'] ] = 'themes' === $key ? $item['label'] : [ $item['label'], $item['description'] ?? '' ];
					}
				}
			}
		}
		return apply_filters( 'resatable_catalog', $catalog );
	}

	/**
	 * Enregistre les listes modifiées par les orgas. Les identifiants existants sont gardés
	 * (les tables déjà créées y font référence) ; les nouveaux sont tirés du libellé.
	 *
	 * @param array $lists themes / triggers / safety : listes de { id?, label, description? }.
	 */
	public static function save( array $lists ): array {
		$out = [];
		foreach ( [ 'themes', 'triggers', 'safety' ] as $key ) {
			$items = [];
			$ids   = [];
			foreach ( array_slice( (array) ( $lists[ $key ] ?? [] ), 0, 80 ) as $item ) {
				$label = mb_substr( trim( sanitize_text_field( (string) ( $item['label'] ?? '' ) ) ), 0, 60 );
				if ( '' === $label ) {
					continue;
				}
				$id = sanitize_title( (string) ( $item['id'] ?? '' ) );
				if ( '' === $id ) {
					$id = sanitize_title( $label );
				}
				$base = $id;
				for ( $i = 2; in_array( $id, $ids, true ); $i++ ) {
					$id = $base . '-' . $i;
				}
				$ids[] = $id;
				$row   = [
					'id'    => $id,
					'label' => $label,
				];
				if ( 'themes' !== $key ) {
					$row['description'] = mb_substr( trim( sanitize_textarea_field( (string) ( $item['description'] ?? '' ) ) ), 0, 300 );
				}
				$items[] = $row;
			}
			$out[ $key ] = $items;
		}
		update_option( self::OPTION, $out, false );
		return self::public();
	}

	public static function reset(): void {
		delete_option( self::OPTION );
	}

	public static function defaults(): array {
		return [
			'themes'   => [
				'fantasy'         => 'Fantastique',
				'medieval'        => 'Médiéval',
				'sf'              => 'Science-fiction',
				'horreur'         => 'Horreur',
				'enquete'         => 'Enquête',
				'post-apo'        => 'Post-apocalyptique',
				'contemporain'    => 'Contemporain',
				'historique'      => 'Historique',
				'humour'          => 'Humour',
				'cyberpunk'       => 'Cyberpunk',
				'steampunk'       => 'Steampunk',
				'super-heros'     => 'Super-héros',
				'western'         => 'Western',
				'pirates'         => 'Pirates',
				'mythologie'      => 'Mythologie',
				'contes'          => 'Contes',
				'survie'          => 'Survie',
				'intrigue'        => 'Intrigue politique',
				'exploration'     => 'Exploration',
				'debutant'        => 'Débutant·es bienvenu·es',
			],
			'triggers' => [
				'violence'      => [ 'Violence', 'Combats, blessures ou violence physique décrite.' ],
				'gore'          => [ 'Sang, gore', 'Descriptions de sang, de blessures graves ou de corps mutilés.' ],
				'mort'          => [ 'Mort', 'Mort de personnages, deuil, cadavres.' ],
				'violence-sex'  => [ 'Violences sexuelles', 'Évocation ou mention d’agressions sexuelles.' ],
				'suicide'       => [ 'Suicide, automutilation', 'Évocation de suicide ou d’automutilation.' ],
				'enfants'       => [ 'Enfants en danger', 'Maltraitance ou mise en danger d’enfants.' ],
				'torture'       => [ 'Torture', 'Scènes ou évocation de torture.' ],
				'phobies'       => [ 'Phobies', 'Araignées, insectes, serpents, noyade, hauteur…' ],
				'enfermement'   => [ 'Enfermement', 'Espaces clos, emprisonnement, claustrophobie.' ],
				'drogues'       => [ 'Drogues, addictions', 'Consommation de drogues ou d’alcool, dépendance.' ],
				'discrim'       => [ 'Discriminations', 'Racisme, sexisme, LGBTphobies ou autres discriminations dans la fiction.' ],
				'sante-mentale' => [ 'Santé mentale', 'Folie, troubles psychiques, perte de contrôle.' ],
				'maladie'       => [ 'Maladie, handicap', 'Maladies graves, épidémies, handicap.' ],
				'harcelement'   => [ 'Harcèlement', 'Harcèlement, emprise, manipulation.' ],
				'body-horror'   => [ 'Body horror', 'Transformations ou déformations du corps.' ],
				'animaux'       => [ 'Animaux maltraités', 'Violence envers des animaux.' ],
				'guerre'        => [ 'Guerre', 'Conflits armés, massacres, crimes de guerre.' ],
			],
			'safety'   => [
				'session-zero'  => [ 'Session zéro', 'Avant de jouer, la table discute du ton de la partie, des thèmes attendus et des limites de chacun·e.' ],
				'lignes-voiles' => [ 'Lignes et voiles', 'Les lignes sont des sujets exclus de la partie. Les voiles sont des sujets présents mais traités hors champ, sans détails.' ],
				'carte-x'       => [ 'Carte X', 'Une carte posée sur la table : quiconque la touche fait retirer ou modifier le contenu en cours, sans avoir à se justifier.' ],
				'script-change' => [ 'Script Change', 'Comme une télécommande : pause, retour en arrière ou avance rapide pour ajuster une scène.' ],
				'porte-ouverte' => [ 'Porte ouverte', 'Chacun·e peut quitter la table ou faire une pause à tout moment, sans avoir à se justifier.' ],
				'check-in'      => [ 'Check-in', 'Le ou la MJ demande régulièrement à la table comment ça va.' ],
				'feu-tricolore' => [ 'Feu tricolore', 'Des cartes verte, orange et rouge pour signaler son niveau de confort.' ],
				'debrief'       => [ 'Débriefing', 'Un temps d’échange à la fin de la partie sur ce qui a été vécu.' ],
			],
		];
	}

	/**
	 * Univers proposés pendant la saisie : une liste de jeux connus + ceux déjà saisis sur l'événement.
	 * Le ou la MJ peut toujours écrire le sien.
	 */
	public static function universes( int $event_id ): array {
		global $wpdb;
		$known = [
			'Alien RPG', 'Apocalypse World', 'Blades in the Dark', 'Brigandyne', 'Cairn', 'Capharnaüm',
			'Chroniques Oubliées Contemporain', 'Chroniques Oubliées Fantasy', 'Coriolis', 'Cthulhu Dark',
			'Cyberpunk RED', 'Delta Green', 'Donjons & Dragons 5e', 'Dragonbane', 'Dune : Aventures dans l’Imperium',
			'Dungeon World', 'Fate', 'Fiasco', 'Forbidden Lands', 'Kids on Bikes', 'Kult', 'L’Anneau Unique',
			'L’Appel de Cthulhu', 'La Légende des Cinq Anneaux', 'Lancer', 'Les Lames du Cardinal', 'Masks',
			'Monster of the Week', 'Mörk Borg', 'Mothership', 'Mutant Year Zero', 'Nightprowl', 'Old School Essentials',
			'Paranoïa', 'Pathfinder 2', 'Pirate Borg', 'Rêve de Dragon', 'Root', 'Ryuutama', 'Savage Worlds',
			'Shadowrun', 'Star Trek Adventures', 'Star Wars', 'Starfinder', 'Symbaroum', 'Tales from the Loop',
			'Things from the Flood', 'Thirsty Sword Lesbians', 'Vaesen', 'Vampire : la Mascarade', 'Wanderhome',
			'Warhammer 40 000 : Wrath & Glory', 'Warhammer Fantasy', 'Würm', 'Création personnelle',
			// Jeux français et européens.
			'Achtung! Cthulhu', 'Agone', 'Aquelarre', 'Barbarians of Lemuria', 'Blade Runner', 'Bloodlust',
			'Broken Compass', 'Chroniques Oubliées Galactiques', 'COPS', 'Dark Earth', 'Défis Fantastiques', 'Degenesis',
			'Donjons & Chatons', 'Dragons', 'Héros & Dragons', 'Hurlements', 'In Nomine Satanis / Magna Veritas',
			'Inflorenza', 'Kuro', 'L’Empire des Cerisiers', 'L’Œil Noir', 'Les Héritiers', 'Lex Arcana', 'Maléfices',
			'Mega', 'Metal Adventures', 'Midgard', 'Monastyr', 'Nephilim', 'Neuroshima', 'Oltréé !', 'Patient 13',
			'Pavillon Noir', 'Polaris', 'Prophecy', 'Retrofutur', 'Shaan', 'Sombre', 'Splittermond',
			'Te Deum pour un massacre', 'Tenga', 'The Walking Dead Universe', 'The Witcher', 'Trudvang Chronicles',
			'Troika!', 'Twilight: 2000', 'Wastburg',
			// Autres jeux courants en convention.
			'Brindlewood Bay', 'Avatar Legends', 'Mouse Guard', 'Eclipse Phase',
		];
		$used = $wpdb->get_col(
			$wpdb->prepare( 'SELECT DISTINCT universe FROM ' . Events::table( 'games' ) . " WHERE event_id = %d AND universe <> ''", $event_id )
		);
		$all = array_values( array_unique( array_merge( apply_filters( 'resatable_universes', $known ), $used ? $used : [] ) ) );
		sort( $all, SORT_NATURAL | SORT_FLAG_CASE );
		return $all;
	}

	/**
	 * Format envoyé au navigateur : listes de { id, label, description? }.
	 */
	public static function public(): array {
		$c   = self::get();
		$map = fn( $items ) => array_map(
			fn( $id, $v ) => is_array( $v )
				? [
					'id'          => (string) $id,
					'label'       => $v[0],
					'description' => $v[1] ?? '',
				]
				: [
					'id'    => (string) $id,
					'label' => $v,
				],
			array_keys( $items ),
			array_values( $items )
		);
		return [
			'themes'   => $map( $c['themes'] ),
			'triggers' => $map( $c['triggers'] ),
			'safety'   => $map( $c['safety'] ),
		];
	}
}
