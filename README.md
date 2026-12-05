# RésaTable

Plugin WordPress de réservation de tables de jeu de rôle pour les festivals et conventions. Il a été créé pour le [Mimic Fest](https://mimicfest.com) et il est libre : toute association peut l'utiliser et l'adapter.

- **Les orgas** créent un événement, ses espaces de jeu et ses tables, puis suivent l'occupation en direct.
- **Les MJ** proposent leurs tables. Le placement est automatique.
- **Les joueureuses** filtrent les tables, les mettent en favori et s'y inscrivent, avant l'événement comme sur place.

Le plugin est en français, en écriture inclusive. Les couleurs (fond, texte, titres) se choisissent pour chaque événement, sombre par défaut. Toute la partie publique tient sur une seule page.

## Fonctionnalités

**Pour les orgas (administration WordPress, menu « RésaTable »)**

- Événement sur un ou plusieurs jours, avec ses horaires, en une ou plusieurs plages par jour. Un jour peut finir après minuit.
- Lieu, avec un lien facultatif (Google Maps par exemple), boutons « Plus d'infos » et « Billetterie », rappel du contrôle des billets pour les joueureuses ou les MJ, et couleurs de la page : fond, texte, titres principaux et secondaires.
- Espaces de jeu avec leur nombre de tables. Chaque espace peut avoir ses propres horaires, en une ou plusieurs plages par jour (fermé à midi par exemple), et se duplique en un clic.
- Un événement se duplique aussi, pour préparer l'édition suivante : jours, espaces et options sont repris, sans les tables ni les personnes. On peut aussi garder l'événement et supprimer toutes les joueureuses et MJs (mails, pseudos, tables, inscriptions) depuis ses réglages.
- Préréglages des tables : limites (durée, nombre de joueureuses) et valeurs proposées par défaut.
- Options :
  - placement automatique, réparti ou non entre les espaces ;
  - délai entre deux tables ;
  - rappels par mail ;
  - plafond de remplissage en ligne (25 à 75 % des places), pour garder des places pour le jour J. Ce plafond se lève à la main, à l'ouverture de l'événement ou au début de chaque journée.
- Journal des actions, et page « Gestion des réservations » pour les tables, les MJ et les joueureuses (voir plus bas).
- Page « Aide / FAQ » modifiable : explications des triggers warnings (TW) et des outils de sécurité émotionnelle, questions fréquentes, formulaire de contact. Les listes de TW, d'outils de sécurité et de thèmes y sont aussi modifiables.
- Politique de confidentialité modifiable (page **RésaTable → Politique de confidentialité**), affichée à côté du lien « Aide / FAQ ». `{jours}` et `{contact}` y deviennent le délai de suppression des mails et le mail de contact de l'événement.

**Pour les MJ (lien MJ secret)**

- Créer une table : titre, univers, description et au moins un thème (obligatoires, sauf l'univers), TW, outils de sécurité, horaire, durée, nombre de places. La table est placée automatiquement.
- L'heure de fin s'affiche en direct, en rouge si elle dépasse la fermeture.
- Si le créneau est plein, RésaTable explique pourquoi (espace fermé, tables prises et par qui, délai entre deux tables) et propose des solutions de rechange : d'autres horaires, ou une durée plus courte, réduite de 20 % au maximum.
- Modifier ou annuler sa table, et voir la liste de ses inscrit·es.

**Pour les joueureuses (lien public)**

- Rechercher et filtrer les tables : jour, moment de la journée, durée, nombre de joueureuses, thèmes, univers, places restantes.
- Mettre des tables en favori, s'inscrire, se désinscrire. « Mes tables » affiche son planning en haut de la page, tables jouées et tables menées ensemble. Les favoris se retrouvent avec le filtre « ⭐Favoris ».
- On ne peut pas s'inscrire à deux tables qui se chevauchent, et un·e MJ ne peut pas s'inscrire pendant sa propre table.
- Un bandeau prévient quand une table où l'on était inscrit·e a été annulée.

## Prérequis

- WordPress 6.4 ou plus récent
- PHP 8.1 ou plus récent
- Le plugin fonctionne avec n'importe quel thème : il s'affiche dans le contenu de la page.

## Installation

1. Récupérer le fichier `resatable.zip` dans les [versions publiées](../../releases), ou le fabriquer soi-même (voir [Développement](#développement)).
2. Dans l'administration WordPress : **Extensions → Ajouter → Téléverser une extension**, choisir le zip, puis **Activer**.

**Mise à jour** : téléverser le nouveau zip de la même façon. WordPress propose alors « Remplacer la version actuelle par la version téléversée ». Les données sont conservées.

**Désinstallation** : supprimer le plugin n'efface pas les données, qui restent dans les tables `wp_rt_*` de la base. C'est voulu : on ne perd pas les inscriptions en réinstallant le plugin par erreur.

## Mise en route

1. **RésaTable → Événements → Nouvel événement**. Renseigner :
   - le nom, les jours et les horaires ;
   - les espaces de jeu ;
   - les préréglages des tables ;
   - les options, dont le **mail de contact des orgas**, qui reçoit les messages du formulaire d'aide.
2. Ouvrir l'onglet **Liens & Shortcodes** de l'événement, puis :
   - soit cliquer sur **Créer la page de réservation** : la page est créée en brouillon, avec le shortcode, et il n'y a plus qu'à la publier ;
   - soit coller le shortcode (par exemple `[resatable event="mimic-fest-2027"]`) dans la page de son choix. RésaTable la retrouve tout seul.
3. Une fois la page trouvée, les liens apparaissent dans **Liens & Shortcodes** :
   - **Lien MJ** : à ne donner qu'aux MJ. Il permet de créer des tables.
   - **Lien joueureuses** : c'est simplement l'adresse de la page.
   - **Texte pour la billetterie** : prêt à coller dans HelloAsso (voir plus bas).

   Un second shortcode, `[resatable event="mimic-fest-2027" affichage="liste"]`, affiche seulement les tables et les filtres, sans inscription ni clic. Il sert à donner un aperçu du programme ailleurs sur le site.
4. Faire avancer le **statut** de l'événement :

   | Statut | Qui voit quoi |
   |---|---|
   | Brouillon | Seul·es les orgas connecté·es voient les tables. Les autres voient « Les inscriptions ne sont pas encore ouvertes ». |
   | Ouvert aux MJ | Les MJ créent leurs tables. Les joueureuses voient les tables mais ne peuvent pas encore s'inscrire. |
   | Ouvert | Tout le monde s'inscrit. |
   | Fermé | Consultation seulement. |

5. Personnaliser l'aide dans **RésaTable → Aide / FAQ** si besoin, et compléter la politique de confidentialité dans **RésaTable → Politique de confidentialité** (nom et adresse de l'association).

### Identification

Il n'y a pas de mot de passe. Chaque personne donne son **mail**.

- **La première fois**, elle choisit aussi un **pseudo** et reçoit un mail de vérification. Le compte est créé quand elle clique sur le lien (utilisable une fois, pendant 24 h).
- **Ensuite**, son navigateur la retient. Sur un autre appareil, il lui suffit de taper le même mail.

Un mail correspond à une seule personne par événement. Le lien MJ donne en plus le droit de créer des tables.

C'est simple, mais peu sécurisé : quelqu'un qui connaît le mail d'une personne déjà inscrite peut agir à sa place. Ce compromis convient à une réservation de tables, où les billets sont contrôlés à l'entrée.

**L'envoi des mails est donc indispensable** : voir [Faire partir les mails correctement](#faire-partir-les-mails-correctement-smtp).

### Gestion des réservations (lien orga)

Le lien **Gestion des réservations**, dans « Liens & Shortcodes », ouvre une page où les orgas gèrent tout sans compte WordPress :

- occupation des espaces, tables, joueureuses et MJ ;
- création, modification et annulation de tables, avec les conflits signalés dès la saisie ;
- inscription d'une personne sur place, mail facultatif, y compris sur les places gardées par le plafond, dans la limite du maximum de la table ;
- suppression d'une personne.

Une personne sans mail est signalée par ⚡ : elle ne reçoit rien, doit noter ses réservations et passe par l'accueil pour annuler. On peut ajouter ou remplacer le mail d'une personne, sans voir l'ancien : elle reçoit alors un lien vers son espace.

La page demande un prénom (facultatif), une fois par appareil, pour le journal. Les listes n'affichent pas les mails : on consulte celui d'une personne avec « Voir le mail ». Chaque consultation est notée dans le journal, et leur nombre est limité.

**Ce lien donne tous ces pouvoirs, et l'accès aux mails, à toute personne qui l'a** : ne le donnez qu'aux orgas et bénévoles de confiance. On peut en générer un nouveau à tout moment.

## Billetterie (HelloAsso ou autre)

RésaTable ne se connecte pas à la billetterie et ne compte pas les billets. Le principe :

1. Copier le **texte pour la billetterie** proposé dans « Liens & Shortcodes ». Il contient le lien joueureuses.
2. Le coller dans le message que reçoivent les acheteur·ses après leur commande. Selon les options de votre formulaire HelloAsso, ce peut être le message de confirmation ou un champ d'informations complémentaires.
3. Les acheteur·ses transmettent le lien aux personnes pour qui ils ou elles ont pris des billets. Chaque personne s'inscrit avec son propre mail.
4. Les billets sont contrôlés à l'entrée, le jour J.

## Mails et rappels

### Qui reçoit des mails

Les mails partent :

- à toutes les personnes qui ont un mail : vérification, confirmations, changements d'horaire, annulations, rappels. Les personnes ⚡ ajoutées sans mail ne reçoivent rien ;
- aux orgas : messages du formulaire de contact, et mail de test (bouton dans « Options »).

Les rappels se règlent dans « Options » : 1 semaine, 24 h et/ou 2 h avant, séparément pour les MJ et pour les joueureuses.

### Faire partir les mails correctement (SMTP)

Par défaut, WordPress envoie les mails avec la fonction `mail()` du serveur, et ils finissent souvent en spam. Il vaut mieux installer une extension SMTP, par exemple [WP Mail SMTP](https://wordpress.org/plugins/wp-mail-smtp/) ou [FluentSMTP](https://wordpress.org/plugins/fluent-smtp/), reliée à une vraie boîte mail du domaine (par exemple `contact@votre-site.fr`). Le bouton « Envoyer un mail de test » permet ensuite de vérifier que tout fonctionne.

### Tâches planifiées (cron)

Les rappels et la suppression des données passent par WP-Cron. WP-Cron se déclenche seulement quand quelqu'un visite le site : si le site est peu visité, un rappel peut ne jamais partir.

Pour être tranquille, ajoutez une tâche planifiée qui lance `wp-cron.php` régulièrement :

- **OVH (hébergement mutualisé)** : **Hébergement → Tâches planifiées - Cron → Ajouter**. Indiquer le fichier `www/wp-cron.php` (à adapter si WordPress est dans un sous-dossier), choisir la version de PHP du site et une fréquence **toutes les heures**. C'est le minimum sur le mutualisé OVH, et il suffit : les rappels « 2 h avant » partent entre 2 h et 1 h avant la table.
- **Autres hébergeurs ou serveur** : appeler `https://votre-site.fr/wp-cron.php` toutes les 15 minutes, avec la crontab du serveur ou un service gratuit comme [cron-job.org](https://cron-job.org).

Gardez WP-Cron actif : n'ajoutez pas `DISABLE_WP_CRON` dans `wp-config.php` sans avoir vérifié que la tâche planifiée fonctionne.

## Données personnelles

RésaTable enregistre :

- les pseudos ;
- les inscriptions et les favoris ;
- les tables créées ;
- un journal des actions ;
- les mails donnés par les participant·es ou saisis par les orgas ;
- les demandes de connexion (mail et pseudo), effacées au bout de 2 jours.

Les messages du formulaire de contact ne sont pas enregistrés : ils sont seulement envoyés par mail aux orgas.

Après l'événement, au bout du délai choisi dans « Options » (30 jours par défaut), les **mails sont effacés** et les identifiants de connexion supprimés. Les pseudos et les tables restent, pour les statistiques. Supprimer l'événement efface tout.

## Tester sans rendre public (prototype)

Pour tester RésaTable sur le vrai site sans que le public le voie :

1. **Sauvegarder le site** avant d'installer, par exemple avec UpdraftPlus.
2. Installer et activer le plugin, puis créer l'événement en statut **Brouillon**.
3. Créer la page avec le shortcode (bouton « Créer la page de réservation »), puis la publier avec **Visibilité : Protégée par mot de passe**. Ne pas l'ajouter au menu.
4. Passer le statut de l'événement à « Ouvert aux MJ » ou « Ouvert » pour les testeur·ses.
5. Donner aux testeur·ses le lien (joueureuses ou MJ) et le mot de passe de la page.

Pour l'ouverture au public : enlever le mot de passe de la page, ajouter la page au menu.

## Adapter à son association

La plupart des réglages se font dans l'administration : listes de thèmes, de TW et d'outils de sécurité, textes d'aide, options de l'événement. Pour aller plus loin, les développeur·ses disposent de filtres et d'actions WordPress.

| Filtre | Rôle |
|---|---|
| `resatable_catalog` | Modifier les listes de thèmes, de TW et d'outils de sécurité. |
| `resatable_universes` | Modifier la liste d'univers de jeu proposés aux MJ. |
| `resatable_mail` | Modifier un mail avant l'envoi : `to`, `subject`, `html`, `headers`. Reçoit aussi l'événement. |
| `resatable_capture_mails` | `true` pour enregistrer les mails dans `uploads/resatable-mails/` au lieu de les envoyer. Activé par défaut en environnement local. |

| Action | Déclenchée quand… |
|---|---|
| `resatable_game_created` | une table est créée |
| `resatable_game_updated`, `resatable_game_moved` | une table est modifiée, ou change d'horaire ou de place |
| `resatable_game_cancelled` | une table est annulée |
| `resatable_booking_created`, `resatable_booking_cancelled` | une personne s'inscrit ou se désinscrit |

Le plugin n'est pas traduit : les textes sont en français dans le code.

## Développement

Il faut [Node.js](https://nodejs.org) 20 ou plus récent et [Docker](https://www.docker.com). PHP n'est pas nécessaire sur la machine : WordPress tourne dans Docker grâce à [wp-env](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/).

```sh
npm install
npm run env:start   # WordPress local sur http://localhost:8888 (admin / password)
npm run start       # compile le JavaScript et le CSS à chaque modification
npm run seed        # crée un événement de démonstration (page /reservation-demo/)
npm run zip         # fabrique resatable.zip, prêt à installer
```

Les scripts de test sont dans [.dev/](.dev/). On les lance dans WordPress, après `npm run seed` :

```sh
npx wp-env run cli wp eval-file wp-content/plugins/resatable/.dev/test-public.php
```

En local, aucun mail ne part : ils sont enregistrés en fichiers HTML dans `wp-content/uploads/resatable-mails/`. C'est là qu'on trouve le lien de vérification.

Pour reproduire un vrai site en local (autres extensions, thème, médias), ajoutez des `mappings` dans un fichier `.wp-env.override.json`. Ce fichier n'est pas versionné.

**Organisation du code**

- [resatable.php](resatable.php) : point d'entrée du plugin.
- [includes/](includes/) : PHP. Tables SQL, placement, inscriptions, mails, API REST (`/wp-json/resatable/v1/`).
- [src/admin/](src/admin/) : administration, en React avec `@wordpress/components`.
- [src/front/](src/front/) : page publique, en React.
- [src/manage/](src/manage/) : page « Gestion des réservations », en React.

## Licence

[GPL-2.0-or-later](LICENSE), comme WordPress.

La police [Roboto](https://github.com/googlefonts/roboto-classic), incluse dans le plugin, est distribuée sous [SIL Open Font License 1.1](licenses/roboto-OFL.txt).
