# Changelog

Toutes les versions notables d'archilan.fr sont documentées dans ce fichier.

Le format suit [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/) et le
projet adopte le [versionnage sémantique](https://semver.org/lang/fr/).

## [1.3.5] - 2026-12-31

### Sécurité

- Images de l'API : FrankenPHP 1.14.3 (binaire avec golang.org/x/net 0.65 et une stdlib Go corrigée, CVE-2026-97044)
  et PHP 8.5.14 pour le web comme pour le worker ; paquets Alpine à jour (busybox, sqlite-libs). Trivy bloquait la
  publication des images de la 1.3.4.

### Déploiement

- Images `api` (web et worker), aucune migration. Les images de la 1.3.4 n'ont pas été publiées : déployer la 1.3.5.

## [1.3.4] - 2026-12-31

### Sécurité

- Symfony 8.1.15 : vague d'alertes du 16/12 (http-foundation, http-client, framework-bundle, validator, cache,
  security, messenger...). Une partie seulement touche l'API (en-têtes de proxy de confiance, sessions, client HTTP),
  les contraintes `Xml` et `Image` du validator ne sont pas utilisées.
- `guzzlehttp/guzzle` 7.19.1 (en-tête de proxy pris pour le proxy HTTP en ligne de commande), `monolog` 3.14.0.
- `egulias/email-validator` 4.0.7 (deux alertes hautes) et `spomky-labs/pki-framework` 1.7.0 (alerte moyenne).
- Front : `parse5` 8.1.1 (GHSA-wp8c-jm64-5g84), `ws` 8.23.2 et 7.5.15 (GHSA-rx28-c24h-x234), `js-yaml` 4.3.3 et
  3.15.3 (GHSA-2xrw-5p2q-h55j) forcés par overrides. Tous tirés par l'outillage (jsdom, eslint, jest, bundle-analyzer).

### Déploiement

- Images `api` et `frontend`, aucune migration.

## [1.3.3] - 2026-12-12

### Corrigé

- **Génération de groupe en échec sur un YAML valide seul** (story 9.61) : le générateur reçoit désormais le YAML du
  joueur tel quel, seul le nom du slot est imposé. L'API le relisait puis le réécrivait, et PHP transformait les clés
  numériques entre guillemets en entiers : les slots NSMBW échouaient sur `expected str instance, int found`. Ce
  changement met fin à toute une famille de bugs du même type (listes vides, `352e9`, pondérations clé `0`).
- Les blocs `requires` et `triggers` d'un YAML arrivent maintenant au générateur, comme en validation seule.

### Déploiement

- Image `api` seulement. Client `archilan/orchestrateur-client` v1.21.0, aucune migration.

### Sécurité

- `guzzlehttp/guzzle` 7.18.0 (deux alertes de sévérité faible, GHSA-q8xj-qg45-4pvq et GHSA-fhrc-5gm6-wm85).

## [1.3.2] - 2026-12-09

### Corrigé

- **Images de l'accueil pixelisées sur grand écran** (story 34.11, #1273) : l'image de l'événement mis en avant et les
  jaquettes du concept demandent une image à la largeur de leur colonne, au lieu d'une taille fixe trop petite.

### Déploiement

- Image `frontend` seulement.

## [1.3.1] - 2026-12-09

Correctif du frontend après les premiers essais de la v1.3.0. Aucune migration, aucune variable d'environnement.

### Corrigé

- **Inscription en un clic** (story 57.7, #1270) : sur un événement sans partie Archipelago, « S'inscrire » réserve et
  confirme d'un coup, mail de confirmation compris, au lieu de faire confirmer deux fois. Les questions de l'orga, quand
  il y en a, passent d'abord et leur dernière réponse confirme. L'écran « Inscription confirmée » propose aussitôt les
  jeux de la soirée quand un vote est ouvert.
- **Marges des pages admin d'un événement** (story 57.7) : la marge vient du layout commun ; la page « Vote sur les
  jeux » n'est plus collée aux bords, et toutes les sous-pages ont la même.

### Déploiement

- Image `frontend` seulement.

## [1.3.0] - 2026-12-08

Soirées hors Archipelago et vote des inscrits sur les jeux (épic 57). Quatre migrations Doctrine (vote sur l'événement,
propositions de jeux, votes et possession, clôture et modération), aucune variable d'environnement, aucun service à
déployer avec le site.

### Ajouté

- **Event sans Archipelago** (story 57.1, #1260) : quand la sélection de jeux est coupée, l'inscription saute l'étape
  des jeux et mène au récapitulatif ; plus de « Mes jeux » ni de « sélection pas encore disponible ». Le hub admin dit
  « Pas de partie Archipelago » et masque Équilibre et Run et sessions.
- **Recherche IGDB pour les membres** (story 57.2, #1261) : `GET /api/v1/igdb/search`, avec plateformes et nombre de
  joueurs maximum (inconnu plutôt qu'inventé). Réponses en cache un jour, 20 recherches par minute et par membre.
- **Proposer un jeu** (story 57.3, #1262) : l'admin ouvre un vote sur les jeux d'un événement
  (`/admin/evenements/{id}/vote`, entrée « Vote sur les jeux » du hub), indépendant de la sélection Archipelago. Les
  inscrits proposent n'importe quel jeu IGDB (5 au plus chacun), sur la page de l'événement et leur récapitulatif.
- **Voter et « je l'ai déjà »** (story 57.4, #1263) : vote par approbation sans limite, proposer un jeu déjà listé
  compte comme un vote. Classement par votes puis possesseurs, alerte quand un jeu accepte moins de joueurs que
  d'inscrits.
- **Clôture et jeux retenus** (story 57.5, #1264) : le vote se ferme à sa date ou à la main ; l'admin retient les jeux
  de la soirée dans l'ordre voulu. Les inscrits sont prévenus (mail « Au programme » la première fois, notification
  et push ensuite). Jeux retenus en tête avec un lien vers leur page Steam ; section ajoutée à « Mon event ».
- **Administration du vote** (story 57.6, #1265) : liste détaillée pour les admins (noms des votants et des
  possesseurs, réservés aux admins), retrait d'une proposition hors sujet avec un motif visible de son auteur,
  fermeture des propositions sans fermer le vote.

### Corrigé

- Correctifs de la revue de l'épic 57 (#1265) : un auteur ne peut plus lever le retrait d'une proposition par l'orga,
  réenregistrer la même date ne rouvre plus un vote clos, un jeu au programme ne se retire pas sans passer par les
  jeux retenus.

### Sécurité

- `web-token/jwt-library` et `spomky-labs/pki-framework` montés en version corrigée (#1252).
- Images de l'API reconstruites pour `sqlite-libs` 3.54.1 (CVE-2026-119373, CVE-2026-119374, CVE-2026-119379, #1267).

### Déploiement

- Images `api-web`, `api-worker` et `frontend`, puis les quatre migrations (tables `game_proposal` et
  `game_proposal_reaction`, colonnes du vote sur `event`). Rien d'autre.
- À la première soirée votée : vérifier la réception du mail « Au programme ».

## [1.2.1] - 2026-12-03

Correctif de l'API. Aucune migration, aucune variable d'environnement.

### Corrigé

- **Patchs nommés avec des tirets** : le patch de Super Smash Bros. Melee (`AP-{seed}-P{n}-{slot}.zip`) n'était
  attribué à aucun slot et n'apparaissait pas sur la page de la partie. Tirets et underscores sont acceptés comme
  séparateurs ; les parties déjà générées retrouvent leur patch sans régénération.

## [1.2.0] - 2026-12-03

Sondages pour toute la communauté et groupes de membres. Deux migrations Doctrine (colonnes des sondages sans
événement, groupes de membres), aucune variable d'environnement, aucun service à déployer avec le site.

### Ajouté

- **Sondages communauté** (story 51.7, #1237) : un admin crée un sondage sans événement, depuis
  `/admin/sondages`, pour un public calculé : tous les comptes, les adhérents à jour, ou les participants d'événements
  choisis. L'annonce part par un message par destinataire sur le worker, le mail seulement aux adresses vérifiées.
- **Répondre aux sondages communauté** (story 51.8, #1244) : page `/sondages/{id}`, page `/compte/sondages` (« À
  répondre », « Déjà répondu ») avec pastille dans le menu du compte, bandeau sur l'accueil pour un membre connecté.
  Mail, notification et push à l'ouverture et aux relances, comme pour un sondage d'événement.
- **Groupes de membres** (story 51.9, #1245) : `/admin/groupes` pour créer des groupes nommés et y ajouter des
  membres ; un sondage communauté peut viser un groupe, dont l'appartenance est lue au moment de l'envoi.
- **Trackers** (story 54.14) : les emplacements en trapèze d'une carte PopTracker sont dessinés comme dans
  PopTracker (pack Minish Cap).

### Modifié

- Dépendances du frontend et de l'API montées en version mineure (Dependabot).

### Déploiement

- Tirer les images et jouer les migrations, rien d'autre. Un sondage communauté déjà publié avant la mise à jour
  est annoncé au premier passage du planificateur (toutes les 10 minutes).

## [1.1.4] - 2026-12-03

Images de l'API reconstruites. Aucune migration, aucune variable d'environnement. **Les images `api-web` et `api-worker`
changent** ; la 1.1.3 n'a pas d'images publiées (scan Trivy bloquant), déployer la 1.1.4 à sa place.

### Sécurité

- **Paquets Alpine des images de l'API** : busybox (CVE-2026-140044), OpenSSL (CVE-2026-107494, CVE-2026-124709) et
  libxml2 (CVE-2026-11979, CVE-2026-86138 à 86143) passent aux versions corrigées.

## [1.1.3] - 2026-12-03

Correctif d'une erreur remontée par Bugsink. Aucune migration, aucune variable d'environnement. **L'image `api-worker`
change** (limite mémoire de PHP).

### Corrigé

- **Mises à jour automatiques des apworlds** (#1238) : chaque nuit à 04h00, l'envoi d'un gros apworld (environ 33 Mo)
  à l'orchestrateur construisait tout le corps de la requête en mémoire et dépassait les 128 Mo de PHP ; le worker
  mourait et la mise à jour était abandonnée. L'envoi part en flux (`archilan/orchestrateur-client` 1.20.1) et le
  worker peut utiliser 512 Mo pour un message.

### Sécurité

- **Dépendances du frontend** : `ws` et `cross-spawn` montés au-delà des versions vulnérables (overrides pnpm, #1235).

## [1.1.2] - 2026-11-27

Correctifs des erreurs remontées par Bugsink. Aucune migration, aucune variable d'environnement. **L'image `api-worker`
change** (extensions PHP `zip` et `gd`). **Image Archipelago 0.22.3 recommandée** (suivi : objets verrouillés comptés
une seule fois), indépendante du site.

### Corrigé

- **Mesure des slots** (#1224) : l'image du worker n'avait pas l'extension `zip`, toutes les mesures de slots de
  l'équilibrage échouaient depuis la 1.1.0 (`Class "ZipArchive" not found`). `zip` et `gd` sont installées, et
  `composer.json` les exige : une image sans elles ne se construit plus.
- **YAML envoyé au générateur** (#1226) : une option pondérée dont les clés valent 0, 1, 2... (`vog_area_hints: {0:
  50}`, valeur 0 de poids 50) partait en liste (`- 50`) et le générateur tirait 50 (« 50 is higher than maximum 30 »).
  Elle reste un mapping.
- **Suivi des blocages** (#1227) : deux envois simultanés de l'état des joueurs ouvraient chacun un épisode pour le
  même slot (clé en double). Les épisodes d'une session se lisent et s'écrivent sous un verrou.
- **Mails** (#1229) : un refus SMTP passager (4xx, comme « 421 Service not available ») est retenté deux fois, à 2 puis
  5 secondes ; un refus définitif ne l'est pas.
- **En-têtes de sécurité** (#1228) : plus d'avertissement « headers already sent » quand la réponse est déjà partie.

### Sécurité

- **Symfony 8.1.12** : corrige les CVE publiées le 2026-11-26 (doctrine-bridge, expression-language, framework-bundle,
  http-client, http-kernel, mailer, routing, security-core, security-http, serializer) qui bloquaient l'audit Composer.

## [1.1.1] - 2026-11-25

Correctifs issus de la revue de la 1.1.0 (équilibrage, durée cible, publication et déploiement automatiques). Aucune
migration, aucune variable d'environnement, aucun service satellite à redéployer.

### Corrigé

- **Rythme de référence d'un jeu** : il se calcule sur le temps réellement joué (plages de jeu du slot) et non plus
  sur le temps écoulé depuis le lancement ; une partie jouée sur cinq soirées ne fait plus croire à un jeu cinq fois
  plus lent. Sans plage de jeu, le temps écoulé reste la mesure de repli.
- **Génération à blanc relancée** : le résultat tardif d'une génération précédente ne remplace plus le rapport en
  cours, et un rapport terminé ne change plus.
- **Réglage automatique de la taille** : quand aucun essai ne tombe dans la tolérance, la plus longue valeur sous la
  durée cible est proposée au lieu de « aucune valeur trouvée ». Une relance pendant un essai ne se fait plus écraser
  par l'étape en cours (verrou sur la recherche).
- **Durée cible** : 0 enlève la durée cible d'un event ou d'une partie, comme vide ; une partie terminée ou annulée
  garde la sienne (409).
- **Réglages d'une partie par un admin** : le co-organisateur n'est plus lu deux fois, la trace d'audit reste
  réservée à l'admin qui agit sans être organisateur.
- **Publication automatique** : un message d'erreur de `gh` ne casse plus les sorties de l'étape ni le résumé du run,
  et les images se publient même quand le retour sur develop échoue.
- **Déploiement continu** : le gel autour d'un event lit les dates quel que soit leur fuseau, pas seulement `+00:00`.

## [1.1.0] - 2026-11-24

Équilibrage des parties (epic 56), co-organisateurs d'une partie privée, couleur des objets reçus, publication et
déploiement automatiques du site, et deux correctifs vus dans Bugsink. **Neuf migrations Doctrine**
(`Version20261122100000` à `Version20261123100005`). Trois variables d'environnement facultatives pour le déploiement
continu (`DEPLOY_PAUSED`, `DEPLOY_CHANNEL_ID`, `DEPLOY_ALERT_ROLE_ID`). **Image Archipelago 0.22.2, orchestrateur
0.29.1 et bridge 0.19.0 à déployer avant le site.**

### Ajouté

- **Équilibrage des parties** (epic 56) : un monde géant finit par héberger les objets de progression des autres et
  bloque toute la partie. Les admins le voient avant le lancement, et peuvent le corriger :
  - à la génération, chaque slot reçoit sa taille, sa durée estimée et la part des objets de progression des
    autres qu'il héberge (56.1) ; la durée vient d'un rythme de référence par jeu et par joueur (56.2) ;
  - « Générer à blanc » produit un rapport d'équilibre d'un event ou d'une partie sans rien lancer (56.3), avec une
    simulation du déroulé qui désigne le slot critique (56.4) ;
  - durée cible par event (sa durée moins 20 % par défaut) ou par partie, avertissement au test du YAML quand un
    slot la dépasse, et jusqu'à trois préréglages par jeu (56.5) ;
  - réglage de génération « Plafond de progression », éteint par défaut : un monde géant n'héberge plus qu'une part
    bornée de la progression des autres (56.6) ;
  - réglage automatique : l'admin choisit jusqu'à cinq options de taille d'un jeu, et l'outil cherche par
    générations successives la valeur qui tient dans la durée cible (56.7) ;
  - pendant un event, page Équilibre : heure de fin prévue de chaque slot au rythme réel, slots à libérer avant la
    fin, et écart moyen entre estimé et réel par jeu sur la fiche admin (56.8).
- **Co-organisateurs d'une partie privée** (story 16.27) : le propriétaire nomme un ou plusieurs participants qui
  peuvent lancer, arrêter et configurer la partie en son absence. Le spoiler, la fin de partie et la liste des
  participants restent au propriétaire.
- **Publication automatique des releases** (story 33.33) : merger une PR `release/*` ou `hotfix/*` dans `main` pose
  le tag, crée la release GitHub, ramène `main` dans `develop` et publie les images.
- **Déploiement continu du site** (story 33.34) : un script lancé par un timer sur la machine de prod déploie la
  dernière release, avec sauvegarde de la base, vérification de santé, retour en arrière en cas d'échec et alerte
  par le bot Discord. Il refuse une release marquée « Déploiement manuel », une nouvelle majeure, et tout
  déploiement autour du début d'un event.

### Modifié

- **Objets reçus en couleur** (story 27.14) : les notifications « objet reçu » des pages de slot retrouvent la
  couleur de l'objet (progression, utile, piège), perdue quand la vue joueur a cessé de montrer le contenu des
  emplacements.
- CI backend en deux tâches parallèles et tests sur 8 processus : environ 3 minutes au lieu de 9 (story 33.29).

### Corrigé

- **Fil d'une longue partie indisponible** : sur une partie asynchrone de plusieurs dizaines de milliers
  d'événements, le fil dépassait la mémoire de l'API. Il est désormais lu et envoyé entrée par entrée.
- **Génération Beat Saber en échec** sur une chanson dont la clé BeatSaver ressemble à un nombre (`352e9`) : la clé
  partait au générateur sous la forme `352000000000.0`. Elle reste la chaîne écrite par le joueur.
- **Apworlds en échec à cause de l'image** (image Archipelago 0.22.2) : Super Metroid ne trouvait pas ses presets
  (l'apworld était extrait hors de la disposition d'une installation Archipelago) ; Raccoin échouait sur son option
  de personnage aléatoire, retirée par le contournement du nom réservé `random`. Les deux génèrent à nouveau.
- **Liste des emplacements d'un apworld en erreur 500** (image Archipelago 0.22.2, orchestrateur 0.29.1) : un monde
  qui écrit sur la sortie standard à son chargement (Cookie Clicker, mondes Dolphin...) laissait du texte devant son
  introspection, illisible ensuite à chaque appel (8 apworlds en prod). L'image ne laisse plus passer ce texte, et
  l'orchestrateur ignore celui des introspections déjà stockées.

### Déploiement

- **Déploiement manuel** : dans l'ordre, l'image Archipelago 0.22.2 (`AP_IMAGE`), l'orchestrateur 0.29.1, le bridge
  0.19.0 (`BRIDGE_IMAGE`), puis le site 1.1.0 et ses neuf migrations. Sans l'image et l'orchestrateur, les mesures de
  slot restent vides. Une session générée avant cette version n'a pas de mesures : `php bin/console
  app:sessions:measure-slots <sessionId>` la mesure depuis son archive.
- Déploiement continu : installer le script et son timer (`docs/deploiement-continu.md`) et poser
  `DEPLOY_CHANNEL_ID` (salon privé du staff), et `DEPLOY_ALERT_ROLE_ID` si un rôle doit être prévenu des échecs.

## [1.0.3] - 2026-11-21

Quêtes : progression lue sans calcul, et pages sans défilement horizontal sur téléphone (hotfix). **Une migration
Doctrine** (`Version20261121150000` : tables `quest_progress_count` et `quest_progress_run`). Aucune variable
d'environnement.

### Corrigé

- **Progression des quêtes indisponible** : en prod, le calcul de la progression d'un membre dépassait encore la limite
  de 10 secondes, et la page affichait « Progression indisponible » avec des « ? » partout, y compris sur la jauge de la
  quête collective. La tâche qui paie les quêtes (toutes les 5 minutes) garde désormais les comptes de chaque membre,
  et la page les lit au lieu de recompter les checks de la semaine. Le total de la quête collective est celui de la
  jauge publique, affiché dès l'ouverture de la page.
- **Défilement horizontal sur téléphone** (Pelles, Quêtes, Compte, Amis, Profil, Communauté, Jeux) : une grille sans
  colonnes explicites prenait la largeur de son élément le plus large (une ligne d'historique, un nom de quête ou de
  partenaire) et élargissait toute la page. Toute grille de ce type a maintenant une colonne bornée à la largeur de
  l'écran ; rien ne change sur ordinateur. Les lignes de l'historique des quêtes passent à la ligne si besoin.

### Déploiement

- Site 1.0.3. Jouer la migration. La progression se remplit au premier passage de la tâche planifiée (5 minutes au
  plus) ; avant, la page calcule comme en 1.0.2.

## [1.0.2] - 2026-11-21

Quêtes de la semaine : page dédiée et chargement progressif (story 41.73, en hotfix). Aucune migration Doctrine,
aucune variable d'environnement. Services inchangés.

### Modifié

- **Page « Quêtes »** (`/compte/quetes`, dans le menu du compte) : les quêtes de la semaine, le coffre, la quête
  collective, la série, les premiers pas et l'historique. « Pelles » n'en garde qu'un résumé et le lien. La
  notification des nouvelles quêtes, l'accueil et l'annonce Discord mènent à la nouvelle page.
- **Chargement progressif** : les quêtes s'affichent tout de suite, la progression arrive ensuite avec un squelette
  animé à la place des chiffres. Si elle ne peut pas être calculée, les quêtes restent affichées avec « Progression
  indisponible pour le moment » et un bouton pour réessayer.

### Corrigé

- **Calcul de la progression borné** : la progression d'un membre est gardée une minute, le total de la quête
  collective (le même pour tous) cinq minutes, et un calcul de plus de 10 secondes est coupé au lieu d'occuper le
  serveur.

### Déploiement

- Site 1.0.2 seul. L'adresse `/compte/pelles` reste valable.

## [1.0.1] - 2026-11-21

Correctif des quêtes de la semaine. Une migration Doctrine (un index, construit sans bloquer les écritures), aucune
variable d'environnement. Services inchangés.

### Corrigé

- **Quêtes de la semaine qui ne chargeaient pas** : l'API recalculait à chaque affichage les checks de la semaine de
  tous les membres pour n'en garder qu'un, en parcourant tout le fil des sessions. Une semaine d'événement, la
  requête dépassait 30 secondes et était coupée (`/me/quests`, vu dans Bugsink). Elle ne lit plus que les lignes du
  membre, et le fil est indexé par type et par date.
- Le bloc des quêtes dit maintenant qu'il charge, et propose de réessayer si le chargement échoue, au lieu de
  rester vide.

### Déploiement

- Site 1.0.1 seul. La migration crée l'index `idx_feed_event_type_time` en `CONCURRENTLY` : elle peut prendre
  quelques minutes sur un gros fil, les sessions en cours continuent d'écrire pendant ce temps.

## [1.0.0] - 2026-11-20

Première version stable, et première sous licence libre. Aucune migration Doctrine, aucune variable d'environnement.
Services inchangés.

### Ajouté

- **Licence EUPL-1.2** (© Jean Marius) : le code du site, de l'orchestrateur, du bridge et de l'image Archipelago
  devient réutilisable, par exemple par une autre association. Les bibliothèques clientes passent sous MIT. Le nom
  et le logo ArchiLAN, les visuels et les contenus du site restent hors licence (voir le README).
- **Packs proposés par le catalogue** (story 54.12) : la fiche d'un jeu propose le pack PopTracker indiqué par le
  catalogue Archipelago, à importer en un clic ; la liste des jeux montre ceux qui ont un pack à installer.

### Sécurité

- **Durcissement des trackers** (story 54.13), suite à une revue de sécurité :
  - une mise à jour d'un pack déjà proposé aux joueurs est gardée sans être servie : l'admin l'essaie (« Essayer »)
    puis la sert (« Servir cette version ») ;
  - les adresses de mise à jour d'un pack doivent rester dans son dépôt GitHub ;
  - le zip d'un pack : réponse 304 quand le navigateur l'a déjà, limite de téléchargements par adresse ;
  - les scripts d'un pack ont un budget de temps, et le moteur est arrêté s'il ne répond plus ;
  - le moteur du tracker tourne sous une CSP appliquée : il ne joint ni l'API ni une room Archipelago, et la page
    ne transmet à la room que des lectures ;
  - plafonds du zip côté navigateur, messages des rapports de compatibilité tronqués.
- Les liens du catalogue communautaire ne sont affichés qu'en `https://`.

### Déploiement

- Site 1.0.0 seul. Après déploiement, sur un pack déjà activé, une mise à jour attend le clic « Servir cette
  version ».

## [0.73.1] - 2026-11-19

Correctifs de la remontée d'erreurs et de l'arrêt des sessions. Aucune migration Doctrine, aucune variable
d'environnement. Avec orchestrateur v0.28.1 et bridge v0.18.1.

### Corrigé

- **Contexte des erreurs dans Bugsink** : une erreur journalisée sans exception arrivait sans son contexte
  (identifiant de session, statut), qu'il fallait chercher dans les logs du serveur. Il l'accompagne désormais,
  masqué comme le reste.
- **Arrêt pris pour un plantage** (orchestrateur v0.28.1) : pendant l'arrêt d'une session, la surveillance pouvait
  voir le serveur Archipelago arrêté et signaler un plantage, refusé par l'API, en gardant un port réservé pour rien.
- **Arrêt lent des sessions** (bridge v0.18.1) : le bridge ignorait la demande d'arrêt et n'était tué qu'au bout
  de 10 secondes. Il s'arrête maintenant tout de suite et proprement.

### Déploiement

- Site 0.73.1 ; orchestrateur 0.28.1 (déjà en place) ; `BRIDGE_IMAGE` en `ghcr.io/archilan-dev/bridge:0.18.1`
  dans `envs/orchestrateur.env`, puis redémarrer l'orchestrateur. Seuls les bridges lancés ensuite en profitent.

## [0.73.0] - 2026-11-19

Volumes de session sous contrôle, sauvegardes sur MinIO. Aucune migration Doctrine. Avec orchestrateur v0.28.0.

### Corrigé

- **Volumes de session** (story 17.37) : chaque partie laissait un volume Docker sur le serveur, pour toujours
  (824 nettoyés à la main le 2026-11-19). L'orchestrateur copie désormais la sauvegarde dans MinIO à chaque arrêt,
  supprime un volume inutilisé depuis 7 jours, et le reconstruit à la relance, avancement compris.
- **Sauvegarde et spoiler d'une session** : le job d'archivage ne trouvait jamais rien et les téléchargements admin
  répondaient toujours vide. Ils lisent maintenant MinIO.

### Déploiement

- Orchestrateur **v0.28.0 d'abord**, puis le site. Nouveaux réglages facultatifs de l'orchestrateur :
  `SESSION_VOLUME_RETENTION` (secondes, 7 jours par défaut, 0 = jamais) et `VOLUME_COLLECT_INTERVAL` (1 heure).
- `ARCHIVE_DIR` et le volume `api-archives` sont retirés : la variable peut sortir de `envs/api.env`, et le volume
  (vide) se supprime avec `docker volume rm archilan-prod_api-archives`.
- Sauvegardes du nettoyage du 2026-11-19 : procédure de réimport dans `docs/volumes-de-session.md`, pour que ces
  parties reprennent avec leur avancement.

## [0.72.0] - 2026-11-19

Remontée des erreurs vers Bugsink, livrée éteinte. Aucune migration Doctrine. Avec bridge v0.18.0 et orchestrateur
v0.27.1.

### Ajouté

- **Remontée des erreurs** (story 33.32) : Bugsink auto-hébergé (un conteneur, base dans le Postgres d'ArchiLAN)
  reçoit les erreurs de l'API, du worker, du serveur Next.js, du navigateur et des bridges, regroupées par problème,
  avec un mail au premier événement d'un nouveau problème. Sans données personnelles (requête réduite à méthode et
  chemin, arguments des traces retirés, e-mails masqués) ; les erreurs 4xx sont écartées. Rien n'est envoyé tant que
  les DSN ne sont pas posés : mise en service dans `docs/remontee-erreurs.md`.

### Déploiement

- Nouvelles variables, toutes facultatives : `SENTRY_DSN` (`envs/api.env`, `envs/frontend.env`),
  `BRIDGE_SENTRY_DSN` (`envs/orchestrateur.env`), `BUGSINK_DOMAIN` et `envs/bugsink.env` pour le service `bugsink`,
  variable GitHub `NEXT_PUBLIC_SENTRY_DSN` pour le navigateur.
- Orchestrateur v0.27.1 : v0.27.0 n'a pas d'image (CVE-2026-78661 dans `golang.org/x/net`, corrigée en v0.27.1).

## [0.71.0] - 2026-11-18

Mise à jour technique, sans nouvelle fonctionnalité. Aucune migration, aucune variable d'environnement.

### Modifié

- **API en Symfony 8.1** (story 33.31), avec les mises à jour mineures des dépendances : Doctrine ORM 3.8,
  PHPUnit 13.4, PHPStan 2.3, Rector 2.8. Les clients ArchiLAN acceptent Symfony 8 (bridge-client 1.3.0,
  bridge-client-bundle 1.2.0, orchestrateur-client 1.19.0).
- **Front** : mises à jour mineures (Tailwind, TanStack Query, Tiptap, Lucide, Recharts).

## [0.70.2] - 2026-11-18

Correctif du fil des sessions. Une migration (`Version20261118180000`), aucune variable d'environnement.

### Corrigé

- **Fil d'une session** : certains jeux numérotent leurs objets et emplacements au-delà de l'entier 32 bits
  (922026936107125). L'événement n'était pas enregistré (timeline, récap, compteurs de succès), et l'échec
  emportait la suite du traitement : le crédit de pelles en bronze d'un check et le règlement des primes échouaient
  avec lui. Les identifiants d'objet et d'emplacement du fil passent en `BIGINT`.

## [0.70.1] - 2026-11-18

Correctif de la priorité des indices. Aucune migration, aucune variable d'environnement. À déployer avec le bridge
v0.17.1 (l'ordre est libre).

### Corrigé

- **Priorité d'un indice** (Prioritaire, Pas prioritaire, Éviter) : un numéro d'emplacement n'est unique que dans
  un jeu, et Archipelago retrouve un indice par le monde de l'emplacement et son numéro. Le site n'envoyait que le
  numéro, et le bridge le joueur qui reçoit l'objet : pour un objet dans le monde d'un autre joueur, le changement
  s'affichait sur le site mais n'arrivait jamais à Archipelago ; avec deux mondes du même jeu, un autre indice
  pouvait changer. Le monde de l'emplacement suit désormais toute la chaîne (fiche de slot, admin, runs hebdo ;
  `archilan/bridge-client` 1.2.0, bridge v0.17.1).
- Le menu de priorité n'apparaît plus que sur les indices dont le slot reçoit l'objet : Archipelago refuse les
  autres (un objet d'un autre joueur trouvé dans son monde se classe par ce joueur).

## [0.70.0] - 2026-11-18

Toute la partie consultable par les inscrits d'un événement (story 53.9). Aucune migration, aucune variable
d'environnement.

### Ajouté

- **Tous les slots de la partie** : sur la page session d'un inscrit, chaque carte de « Progression des joueurs »
  ouvre la fiche du slot, même celui d'un autre joueur : checks, items, sphères (selon le réglage de l'événement),
  indices et suivi « faisable ». Le sélecteur de la fiche propose tous les slots, les siens en tête.

### Modifié

- La fiche du slot d'un autre joueur est en lecture seule (bandeau « Slot de {joueur} - lecture seule ») : pas
  d'achat d'indice, de priorité, de primes, de Passeur ni de départ, qui restent au titulaire du slot (et à ses
  co-joueurs). L'API ouvre la lecture des indices et des emplacements d'items aux inscrits de l'événement ; les runs
  perso et hebdo gardent leur règle.

## [0.69.0] - 2026-11-18

Tracker : parité avec PopTracker (story 54.11) et correctifs de la carte (story 54.9) ; « Mon event » en tableau de
bord (story 53.10). Frontend seul : aucune migration, aucune variable d'environnement.

### Ajouté

- **Tracker, parité avec PopTracker 0.35.4** : passe systématique sur la documentation et le code source de
  PopTracker (inventaire de 263 éléments dans la story 54.11).
  - Objets : compteurs sans maximum déclaré, objets à étapes aux bornes, objets à deux parties, objets créés par le
    script du pack qui relancent la logique quand ils changent (autotracking compris).
  - Affichage : tous les effets d'image des packs, tailles d'objets en code, règles de visibilité propres aux pins.
  - Règles : niveaux d'accès combinés comme PopTracker (« séquence cassée », « inspectable »).
  - Pack : écran de réglages (`settings_popup`) en page « Réglages du pack », changement d'onglet demandé par le
    pack, minuteurs des packs, version annoncée 0.35.4.
  - Les rapports de compatibilité antérieurs sont marqués « à refaire » (`ENGINE_VERSION` 3).
- **« Mon event » en tableau de bord** : en-tête compact avec le moment de l'event en grand, bandeau « À faire
  maintenant » seulement quand quelque chose attend, deux colonnes sur grand écran, une seule épaisseur de cartes.

### Corrigé

- **Pack Twilight Princess** : il n'affichait aucune carte (contenu d'onglet écrit en liste), puis son calcul de
  logique ne se terminait pas (récursion sans fin dans le pack, désormais arrêtée par un garde-fou, et comptes
  d'objets gardés côté Lua). Il se charge, avec ses 74 cartes.
- **Checks d'une zone** : la fenêtre qui les liste s'ouvre par-dessus le cadre de la carte au lieu d'être coupée près
  d'un bord.

## [0.68.2] - 2026-11-17

Correctifs du tracker (story 54.9), des informations de connexion d'un event et du temps réel des sessions : aucune
migration, aucune variable d'environnement.

### Corrigé

- **Réglages d'un pack** : l'onglet « Settings » d'un pack placé à côté de ses cartes (pack Minish Cap de deoxis9001)
  était serré dans le panneau des objets, illisible. Il s'ouvre désormais dans la zone centrale, par un bouton à côté
  de la liste des cartes, avec ses onglets qui passent à la ligne.
- Les cases d'objets qui ne sont pas carrées (`item_width` / `item_height`, comme les étiquettes de réglages en
  320x64) gardent leurs proportions au lieu d'être écrasées.
- Un nom de pack ou de variante très long ne fait plus déborder la page sur téléphone.
- **Onglet Tracker d'un slot d'event** : il annonçait « La partie n'est pas lancée » alors qu'elle tournait. Les
  informations de connexion d'une inscription (`GET /registrations/{id}/session-connection`) ne donnaient pas
  l'adresse client (`connectionUri`), seulement l'hôte et le port ; elles la donnent désormais, comme les autres vues
  de connexion. La carte de connexion de l'event retrouve aussi sa ligne « Adresse (client Archipelago) ».

### Sécurité

- Ces mêmes informations de connexion renvoyaient au joueur toute la session, mots de passe admin et serveur
  d'Archipelago, journaux et chemins d'archives compris. Elles se limitent maintenant à ce qu'il faut pour se
  connecter : statut, adresse (seulement pendant la partie), adresse client et mot de passe du slot.
- **Temps réel d'une session** : chaque changement d'une session publiait toute la session (mot de passe admin
  d'Archipelago compris) sur le canal Mercure public `/sessions/{id}`, lisible par quiconque connaissait l'id de la
  session. Le canal ne dit plus que « la session a changé » (id et statut) ; la page admin et la page session d'un
  inscrit relisent alors la session sur leur propre route authentifiée. Après la mise en prod, changer les mots de
  passe admin des parties en cours n'est pas nécessaire pour les nouvelles parties, mais reste prudent pour celles
  lancées avant.
- **Audit des dépendances du front** : l'avis `picomatch` GHSA-fc5q-39xc-vjpf (ReDoS), publié sans version
  corrigée (toutes jusqu'à 4.0.7), faisait échouer `pnpm audit` et la CI frontend de toutes les PR. picomatch
  n'arrive que par des outils de développement (jest, eslint, shadcn) et n'est pas servi aux visiteurs : l'avis est
  ignoré (`pnpm.auditConfig.ignoreGhsas`), à retirer dès qu'une version corrigée sort.

## [0.68.1] - 2026-11-17

Stories 54.9 et 54.10 : le tracker dans la progression et habillé aux couleurs du site. Frontend seul : aucune
migration, aucune variable d'environnement, aucune tâche planifiée.

### Ajouté

- **Onglet Tracker de la progression** (54.10) : la page de progression d'un slot (partie privée, slot d'event, run
  hebdo) gagne un onglet « Tracker » qui ouvre le tracker du jeu déjà relié au slot, sans clic de plus. Il reste
  ouvert d'un onglet à l'autre.
- **Plein écran** (54.9) : le tracker s'affiche seul en plein écran, pour un second écran à côté du jeu.

### Modifié

- **Habillage ArchiLAN du tracker** (54.9) : les cartes au centre, les objets dans un panneau qui se replie (deux
  onglets Cartes / Objets sur téléphone), couleurs du site, plus aucun défilement horizontal. Les réglages et la remise
  à zéro passent dans un menu « Options » ; les erreurs répétées d'un pack sont regroupées.
- **Cases de la carte comme PopTracker** (54.9) : chaque lieu affiche l'état de chacun de ses checks, et une case aux
  états mêlés se partage en triangles (vert et rouge par exemple) aux couleurs de PopTracker, au lieu d'une couleur
  « en partie accessible ». Le dézoom s'arrête à la carte entière.
- **Légende en compteurs** (54.9) : au-dessus de la carte, en mots simples (« 18 faisables », « 11 en partie »,
  « 73 pas encore ») ; un clic sur un compteur ne garde que ces lieux sur la carte, le « ? » explique chaque couleur.
- Sur téléphone, la carte prend la taille de son image, sans bande vide autour.

## [0.68.0] - 2026-11-17

Epic 55 : liens suivis. Deux migrations (`Version20261117130000`, `Version20261117140000`, la seconde crée un lien pour
chaque partenaire existant), aucune variable d'environnement, aucune tâche planifiée.

### Ajouté

- **Liens suivis** (55.1) : un lien court `/l/{code}` compte chaque passage puis redirige (302), vers une page du site
  (lien entrant : Discord, réseaux, affiches) ou vers un autre site en `https://` (lien sortant). Compteur maison par
  jour et par domaine d'origine, sans cookie, sans IP ni donnée personnelle. Les robots et aperçus (Discordbot...) et
  les requêtes HEAD sont redirigés sans être comptés ; un code inconnu ou désactivé mène à l'accueil. Gestion dans
  l'admin, onglet « Liens suivis » du Dashboard (`/admin/liens`).
- **Statistiques des liens** (55.2) : passages sur 7 jours, 30 jours et au total (jour de Paris), filtre par sens,
  tri sur 30 jours ; détail d'un lien avec les passages par jour sur 90 jours et les origines principales.
- **Liens des partenaires** (55.3) : chaque partenaire a son lien `/l/partenaire-{nom}`, tenu à jour avec lui et
  désactivé à sa suppression (les compteurs restent). Les cartes partenaires (accueil, `/partenaires`, fiche d'event,
  récap) passent par ce lien ; la fiche admin d'un partenaire affiche les passages envoyés.

### Modifié

- Les cartes partenaires ne portent plus `noreferrer` (`rel="sponsored noopener"`) : le partenaire voit la visite venir
  d'archilan.fr. La politique `strict-origin-when-cross-origin` du site n'envoie que l'origine, jamais la page.

## [0.67.0] - 2026-11-17

Epic 54 : trackers PopTracker intégrés au site. Quatre migrations (`Version20261116100000`, `Version20261117100000`,
`Version20261117110000`, `Version20261117120000`), aucune variable d'environnement, aucune tâche planifiée.

### Ajouté

- **Packs de tracker par jeu** (54.1, 54.2) : un admin rattache un pack PopTracker à un jeu en collant le lien de son
  dépôt GitHub. L'archive est vérifiée puis stockée sur MinIO. Les packs proposés sont visibles des joueurs, avec un
  pack par défaut.
- **Mises à jour des packs** (54.3) : détection des nouvelles versions (`versions.json` et releases GitHub), mise à
  jour par un admin, 3 versions conservées.
- **Tracker dans le navigateur** (54.4, 54.5) : `/jeux/[slug]/tracker`. Moteur de pack réécrit (Lua via wasmoon dans
  un Web Worker), écran avec items, cartes, emplacements et réglages, état gardé dans le navigateur.
- **Autotracking Archipelago** (54.6) : le navigateur se connecte à la room avec le tag `Tracker` et suit les objets
  reçus et les emplacements vérifiés.
- **Le tracker depuis mes parties** (54.7) : bouton « Ouvrir le tracker » sur les écrans de connexion (events,
  parties privées, hebdos), qui préremplit la connexion du slot.
- **Banc d'essai et compatibilité** (54.8) : un admin essaie un pack non proposé (`?essai=1`). Le rapport de
  compatibilité de chaque variante s'affiche sur la fiche du jeu, et proposer un pack en échec demande une
  confirmation. Campagne sur 10 jeux : 7 packs se chargent, les 3 autres ont des fichiers manquants dans leur release.

### Sécurité

- CSP : `script-src` autorise `'wasm-unsafe-eval'` (WebAssembly seulement, pas `eval` JavaScript) et
  `worker-src 'self' blob:`, nécessaires au moteur Lua du tracker.

## [0.66.4] - 2026-11-17

Image `api-worker` reconstruite. Aucune migration, aucune variable, aucun changement de code.

### Sécurité

- `api-worker` : `git` 2.54.0-r0 -> 2.54.1-r0 (CVE-2026-105437, HIGH). Trivy bloquait la publication de l'image
  depuis le 2026-11-13 ; le marqueur `# rebuild` de `api/Dockerfile` force la nouvelle couche `apk upgrade`.

## [0.66.3] - 2026-11-17

Mise à jour de sécurité de Next.js. Aucune migration, aucune variable.

### Sécurité

- Next.js 16.4.3 -> 16.4.6 (avec `eslint-config-next` et `@next/bundle-analyzer`) : corrige GHSA-mfr8-8qww-v76h
  (divulgation d'informations entre root params quand une fonction `use cache` passe par `unstable_cache()`,
  versions 16.3.0 à 16.4.4). Le build ne s'arrête plus sur l'avertissement de sécurité de Next.js.

## [0.66.2] - 2026-11-13

Suivi des grandes parties et page de session (story 17.36). Aucune migration, aucune variable. Le correctif du suivi est
dans l'image `archipelago` (dépôt archipelago, publiée en `latest` au merge) : `docker pull
ghcr.io/archilan-dev/archipelago:latest`, puis relancer les parties en cours pour qu'elles la prennent.

### Corrigé

- Suivi « faisable » : un jeu que le serveur de la partie ne connaît pas (un monde présent à la génération mais pas
  dans le conteneur AP) ne casse plus le suivi de tous les slots. Seul son slot affiche « Le suivi de ce jeu n'est pas
  disponible », les autres sont suivis. Constaté sur une partie de 110 slots où un YAML « Pokemon Red » renvoyait une
  erreur 500 pour chaque slot.
- Suivi « faisable » : un slot dont le fichier YAML ne porte pas son nom est retrouvé par le nom du joueur dans le
  YAML ; il ne prend plus le YAML d'un autre joueur.

### Modifié

- Page de session d'un inscrit : ses slots viennent en tête de « Progression des joueurs », marqués « Toi ».

## [0.66.1] - 2026-11-12

Correctifs de la revue de la v0.66.0 (story 47.10). Une migration (Version20261112100000), aucune variable. À la LAN,
recopier `ops/lan-media/` (agent et `mediamtx.yml` changent) et reprendre les liens de l'écran régie dans l'admin : ils
portent maintenant le jeton régie.

### Corrigé

- Mail de la veille : il part la veille du jour de début (heure de Paris), à partir de 10 h. Un événement qui commence
  le samedi matin n'annonce plus « C'est demain ! » dès le jeudi soir.
- Diffusion locale : seule la régie peut lire les écrans des joueurs. MediaMTX demande au site l'autorisation de chaque
  lecture, accordée avec le jeton régie de l'événement ; la liste publique de l'écran régie ne donne les écrans de la
  LAN qu'avec ce jeton. Un joueur de la LAN ne peut plus regarder l'écran d'un autre.
- Diffusion locale : régénérer sa clé coupe aussi le flux déjà ouvert avec l'ancienne, au passage suivant de l'agent
  de régie (environ 10 s). Le flux d'un inscrit qui n'a plus le droit de diffuser (inscription annulée, diffusion
  refusée, compte banni, événement terminé) est coupé et n'apparaît plus « En direct ».
- Guides d'aide : réordonner une partie des guides ne donne plus deux guides à la même position.

### Modifié

- L'agent de régie envoie la session de chaque flux et coupe sur MediaMTX ceux que le site lui désigne.
- Moins d'appels : la carte « Diffuser pour la régie », le hub admin et la liste des inscriptions ne se rafraîchissent
  toutes les 15 s que pour un événement avec un serveur média ; le menu du compte ne lit l'entrée « Mon event » qu'à
  son ouverture.

## [0.66.0] - 2026-11-11

« Mon event », l'espace de l'inscrit (epic 53, stories 53.1 à 53.8), et la diffusion locale des écrans des
joueurs vers la régie d'une LAN (epic 47, stories 47.4 à 47.9). Cinq migrations (Version20261111100000 à
Version20261111100004), aucune variable, services inchangés. Le mail de la veille est envoyé par le scheduler
(passage horaire sur le worker async). La diffusion locale demande, le jour J, un serveur MediaMTX et l'agent de
régie sur la LAN (`ops/lan-media/`), avec un accès Internet vers le site.

### Ajouté

- Espace inscrit « Mon event » (`/evenements/<event>/mon-event`) : une page par événement qui rassemble tout ce
  qui concerne l'inscrit. En-tête avec dates, lieu, statut de l'inscription et moment (J-3, En cours, Terminé).
  Réservée aux inscrits : un visiteur est envoyé vers la connexion, un non-inscrit vers la page de l'événement.
- Ce qu'il me reste à faire : checklist cochée automatiquement (confirmation, jeux, réglages YAML, questions de
  l'orga, paiement HelloAsso, sondages, présence, Discord), chaque ligne à faire mène au bon écran.
- Infos pratiques réservées aux inscrits : nouveau bloc du formulaire admin d'un événement (markdown, avec un
  modèle Accès / À apporter / Sur place / Contacts / Questions fréquentes). Jamais publiées sur la page publique.
- Les outils de l'event dans l'espace : ma partie Archipelago (adresse de connexion copiable), blind test, code
  Minimapperz, sondages, pelles, Passeur, présence et diffusion, chacun avec un lien « C'est quoi ? ».
- Guides d'aide modifiables depuis l'admin (Publications, onglet « Guides d'aide ») : création, ordre,
  publication. Pages publiques `/aide` et `/aide/<guide>`, présentes dans le sitemap. Six guides de départ
  publiés : première partie, pelles, Passeur, blind test, Minimapperz, diffusion (avec l'envoi de son écran à la
  régie).
- L'espace suit le moment de l'événement : avant, la checklist en tête ; pendant, les outils et la partie en
  tête, checklist repliée ; après, une section « Revivre l'event » (résultats, récap de ma partie, VOD, photos).
- Trouver l'espace : bandeau « Ton espace » sur la page de l'événement pour un inscrit, entrée « Mon event » dans
  le menu du compte (événement en cours ou dans les 14 jours), lien dans le mail de confirmation, dans le
  récapitulatif d'inscription et la page de session, et page admin « QR code de l'espace » à imprimer pour la
  LAN (groupe Jour J).
- Mail de la veille : les inscrits confirmés reçoivent une fois, environ un jour avant le début, un mail avec
  l'heure, le lieu, ce qu'il leur reste à faire et le lien vers leur espace. Désactivable par événement (case
  dans le bloc infos pratiques du formulaire admin, cochée par défaut). Quand l'événement a un serveur média, le
  mail rappelle aux joueurs qui acceptent la diffusion qu'ils peuvent envoyer leur écran à la régie.
- Diffusion locale : un événement peut pointer un serveur média sur la LAN (bloc « Diffusion locale » du
  formulaire admin). Chaque inscrit confirmé qui accepte la diffusion reçoit une clé de publication personnelle,
  régénérable. Le serveur MediaMTX demande au site l'autorisation de chaque publication
  (`POST /api/v1/media-auth`) : rien n'est diffusé sans clé valide, et rien n'est jamais public.
- Carte « Diffuser pour la régie » dans l'espace inscrit : réglages OBS (WHIP) prêts à copier, clé à révéler ou
  régénérer, et indicateur « La régie te reçoit » quand le flux arrive.
- Agent de régie (`ops/lan-media/agent.py`, service du compose) : il signale au site, toutes les 10 secondes, les
  flux en ligne sur le serveur média. Sa configuration (3 lignes à coller) se trouve dans le formulaire admin de
  l'événement, avec le lien vers la procédure d'installation.
- Écran régie `/o/streams` : les écrans reçus sur la LAN passent en tête, lus en direct (WHEP), avant les
  chaînes Twitch des autres joueurs ; un joueur coupé disparaît de lui-même.
- Suivi admin le jour J : entrée « Serveur média » dans le hub de l'événement (Non configuré, Agent jamais vu,
  Agent vu il y a X s avec le nombre en direct, Agent muet depuis X min) et colonne « Diffusion locale » dans la
  liste des inscriptions (En direct, Coupé il y a X min, Jamais).

### Modifié

- Page publique d'un événement : le blind test, le code Minimapperz et le bandeau des sondages passent dans
  l'espace de l'inscrit.

## [0.65.1] - 2026-11-10

Correctif : une génération de plus de 20 minutes n'est plus déclarée en échec (story 17.35). API seule : aucune
migration, aucune variable, services inchangés.

### Corrigé

- Génération : au-delà de 20 minutes, le garde-fou des sessions bloquées déclarait l'échec (« Génération bloquée :
  aucun retour de l'orchestrateur ») même quand l'orchestrateur générait encore. Une grosse session (plus de 80
  mondes) réussissait donc côté serveur, mais restait en échec sur le site. Tant que l'orchestrateur répond
  qu'il génère, le site attend maintenant : c'est l'orchestrateur, qui surveille le conteneur, qui signale un
  plantage.

## [0.65.0] - 2026-11-10

Tester la config d'un slot depuis une session d'événement (story 11.11). Aucune migration, aucune variable,
services inchangés.

### Ajouté

- Détail d'une session d'événement : nouvelle colonne « Config » pour tester un slot seul, comme sur une partie
  privée. Le test prend le YAML enregistré de l'inscription (ou le YAML par défaut du jeu) contre l'apworld servi,
  donc ce que lira la génération. « Tester toutes les configs » lance tous les slots, trois à la fois, puis
  affiche le bilan et la liste des échecs avec leur erreur. Un jeu qui lit un fichier (ROM) à la génération est
  laissé de côté par le test groupé et se teste avec « Tester avec le fichier ». Rien n'est enregistré.

## [0.64.1] - 2026-11-10

Correctif de la grille des présences (story 52.10). Frontend seul : aucune migration, aucune variable.

### Corrigé

- Présences : une case de la grille allait du début du premier créneau à la fin du dernier, trous compris. Un
  inscrit parti de 02:00 à 10:00 apparaissait présent toute la matinée, et « Une partie » ne s'affichait jamais.
  Chaque créneau est maintenant dessiné séparément ; les créneaux qui se suivent à une demi-heure près fusionnent.

## [0.64.0] - 2026-11-10

Les sessions d'événement à la carte : l'admin choisit les slots qui partent dans une session (story 11.9), et un
inscrit confirmé peut jouer le slot d'un autre comme co-joueur (story 11.10). Aucune migration, aucune variable,
services inchangés.

### Ajouté

- Choix des slots d'une session d'événement (story 11.9) : une case par slot dans « Créer une session », toutes
  cochées par défaut, une case pour tout cocher et un compteur. Seuls les slots cochés sont validés et envoyés.
- Co-joueurs d'un slot d'événement (story 11.10) : l'admin (détail de session, colonne « Co-joueurs ») ou le
  titulaire du slot (sa page de connexion) ajoute des inscrits confirmés de l'événement. Un co-joueur retrouve la
  session par ce slot, même sans slot à lui dedans : nom de slot, connexion, patch, suivi, statistiques et succès.

### Modifié

- Le Passeur, sur une session d'événement, est réservé au titulaire du slot : un co-joueur voit l'offre mais ne
  peut pas l'appeler (refus sans débit). Les parties perso gardent leur règle.

## [0.63.0] - 2026-11-10

Une administration plus lisible : le hub d'un événement en barre d'onglets (story 3.18), les présences des longs
événements en grille planning semaine par semaine (story 52.10), les résultats de sondage par question avec la
liste détaillée en dessous (story 51.6), une barre latérale repliable (story 3.19) et un menu ramené de 23 à 12
entrées (story 3.20). Frontend seul : aucune migration, aucune variable, services inchangés.

### Ajouté

- Présences en grille planning (story 52.10) : une ligne par inscrit, une case par demi-journée, la ligne du nombre
  de présents en tête. Un événement de plus de 4 jours se lit semaine par semaine (semaine courante par défaut),
  ou en entier à un jour par case.
- Résultats de sondage par question (story 51.6) : total en tête, détail « qui a répondu quoi » repliable sous
  chaque question, clic sur une option pour filtrer ; vue par inscrit avec recherche et filtre par réponse, vue
  des inscrits qui n'ont pas encore répondu.
- Barre latérale de l'admin repliable (story 3.19) : réduite à une colonne d'icônes, choix retenu dans le
  navigateur.

### Modifié

- Hub admin d'un événement (story 3.18) : l'en-tête de l'événement et ses sections en barre d'onglets en haut de
  page, à la place de la colonne de gauche.
- Onglets communs au site (`components/ui/tabs.ts`) pour le hub, les résultats de sondage et le menu admin.
- Menu de l'admin regroupé (story 3.20) : Dashboard (avec Statistiques), Publications (Actualités, Annonces),
  Récompenses (Succès, Boutique, Quêtes hebdo, Cadres, Bannières, Titres), Modération, Apworlds (Catalogue, Santé,
  Aide) et Sessions (Runs hebdos, Config) deviennent des pages à onglets. Les adresses ne changent pas ; une
  entrée cumule les pastilles de ses onglets.

## [0.62.0] - 2026-11-10

Le Passeur sans condition d'absence, après un temps minimum en BK (story 52.9), le BK qui survit à un redémarrage
du serveur, le hub admin d'un événement (story 3.17), une frise des présences lisible (story 52.8) et les brouillons
et runs perso sortis des listes publiques (story 50.7). Une migration (`Version20261110100000`), aucune variable.
Bridge inchangé (v0.17.0).

### À faire après le déploiement

- Lancer les migrations (`php bin/console doctrine:migrations:migrate`) : trois colonnes nullables sur
  `session_slot_block`.
- Parties en cours avec le Passeur actif : elles passent au délai par défaut de 30 minutes en BK avant de pouvoir
  l'appeler, et le prix repart du prix de base à partir de ce moment. Réglable dans la configuration serveur
  (« En BK depuis au moins (minutes) », 0 pour tout de suite).

### Ajouté

- Hub admin d'un événement (story 3.17) : une page par événement avec ses sections (inscriptions, jeux, sessions,
  sondages, pelles, présences, partenaires), une navigation commune et l'action suivante selon le cycle de vie.
- Temps minimum en BK avant le Passeur (story 52.9) : nouveau réglage, 30 minutes par défaut (0 à 1440). Pendant
  l'attente, le coffre est visible et le bouton indique l'heure de disponibilité ; un appel trop tôt est refusé
  sans débit. Le prix ne baisse qu'à partir de la disponibilité.

### Modifié

- Le Passeur ouvre un emplacement de n'importe quel autre monde, que son joueur soit là ou non (story 52.9) : le
  réglage d'absence disparaît, un réglage déjà enregistré est ignoré. Le monde de l'acheteur reste exclu.
- Frise des présences admin plus lisible (story 52.8) : jours et demi-journées, heures dans les barres, filtre
  déclarés / non déclarés, cartes par demi-journée sur mobile.
- Le texte d'intro d'un sondage est mis en valeur au-dessus des questions (#1061).

### Corrigé

- Un redémarrage du serveur ne ferme plus le BK en cours : sans objet reçu entre-temps, le même BK reprend avec son
  début d'origine, et le prix du Passeur ne repart pas au plein tarif (#1057).
- Les brouillons et les runs perso sortent des listes publiques : streams et classement d'un brouillon réservés
  aux admins, plus de board Minimapperz pour un brouillon, streams d'une run perso réservés à ses joueurs
  (story 50.7, #1020).

## [0.61.0] - 2026-11-10

Le Passeur (epic 52) : à une LAN où chacun arrive et repart à son heure, un joueur bloqué par le monde d'un absent
peut faire ouvrir le coffre qui le débloque, le départ d'un joueur passe par un release assisté, et l'orga voit
avant le lancement qui risque d'attendre qui. Quatre migrations (`Version20261109120004` à
`Version20261109120007`), aucune variable. Nécessite le bridge v0.17.0.

### À faire après le déploiement

- Déployer d'abord le bridge v0.17.0 (nouvelles routes `/slots/{slot}/locations/{id}/send` et `/slots/{slot}/passeur/*`).
- Lancer les migrations (`php bin/console doctrine:migrations:migrate`) : tables `registration_presence_window`,
  `passeur_opening` et `departure_request`.
- Vérifier que le worker `async` et le scheduler tournent : les départs déclarés sont relevés toutes les 10 minutes.
- Le Passeur est désactivé par défaut : l'activer dans la configuration serveur de l'événement ou de la partie.

### Ajouté

- Créneaux de présence (story 52.2) : chaque inscrit déclare ses plages de présence pendant l'événement ; frise
  admin des présences sur `/admin/evenements/{id}/presences`.
- Le coffre qui débloque (story 52.3) : pour un slot en BK, la liste des emplacements d'autres mondes qui le
  débloqueraient, avec le calcul « et si » du suivi exact. Le suivi des blocages couvre aussi les sessions
  d'événement.
- Faire appel au Passeur (story 52.4) : ouvrir l'emplacement d'un joueur absent (hors créneau et sans client
  connecté) qui bloque un joueur présent. Prix en pelles d'argent en événement, de bronze en partie privée,
  dégressif depuis le début du blocage, part reversée à l'absent, limite d'ouvertures par monde et par jour,
  remboursement si l'ouverture échoue. Sept réglages dans la configuration serveur.
- Ce que le Passeur a ouvert (story 52.5) : encart pour l'absent à son retour, journal des ouvertures pour l'orga
  (événement, session) et pour le propriétaire d'une partie privée, badge « Passeur » dans la timeline.
- Départ assisté (story 52.6) : le joueur qui part demande son release, l'orga (ou le propriétaire en partie
  privée) le lance ou le refuse ; une demande part aussi d'elle-même à la fin du dernier créneau déclaré.
  Nouveau type de notification réglable.
- Carte des dépendances (story 52.7) : avant le lancement, pour chaque génération d'un événement, les objets des
  premières sphères d'un joueur qui sont dans le monde d'un autre absent en même temps, avec un score par
  génération et la meilleure marquée.

### Corrigé

- Les commandes admin envoyées au serveur citent les noms de joueurs qui contiennent des espaces (#1048).

## [0.60.0] - 2026-11-09

Sondages par événement (epic 51) : l'orga pose ses questions avant ou après l'événement, et à l'inscription.
Trois migrations (`Version20261109120001` à `Version20261109120003`), aucune variable.

### À faire après le déploiement

- Lancer les migrations (`php bin/console doctrine:migrations:migrate`) : tables `survey`, `survey_question`,
  `survey_option`, `survey_participation`, `survey_response`, `survey_answer` et colonnes de suivi des annonces.
- Vérifier que le worker `async` et le scheduler tournent : le passage des sondages (annonces et relances) part
  toutes les 10 minutes. Au premier passage, tout sondage déjà publié et ouvert est annoncé.

### Ajouté

- Sondages d'événement côté admin (stories 51.1 et 51.4) :
  - création depuis le tableau de bord de l'événement : titre, intro, période, public (inscrits, participants,
    à l'inscription), anonymat, envoi par mail ;
  - questions à choix unique ou multiple, texte libre, note sur 5, obligatoires ou non ;
  - résultats : répartition des réponses, textes libres (anonymes triés, affichés à partir de 3 réponses),
    répondants et non-répondants pour un sondage nominatif ;
  - bloc « Sondages » sur la fiche d'une inscription.
- Les joueurs répondent (story 51.2) : encart sur la page de l'événement, page de réponse, réponses modifiables
  jusqu'à la fermeture (sauf sondage anonyme).
- Annonces et relances (story 51.3) : notification (cloche, push) et mail à l'ouverture, relance automatique
  48 h avant la fermeture (au milieu de la période si elle dure moins de 4 jours), relance manuelle limitée à une
  par 24 h, réservées à ceux qui n'ont pas répondu. Deux nouveaux types de notification réglables.
- Questions à l'inscription (story 51.5) : étape « Questions » dans le parcours, entre les jeux et le
  récapitulatif, quand l'orga en pose ; la confirmation attend les réponses obligatoires. Les inscriptions déjà
  confirmées et celles faites par un admin ne sont pas bloquées.

## [0.59.0] - 2026-11-09

Inscription d'un joueur de bout en bout par un admin, et tests locaux qui n'engorgent plus Postgres. Une migration
(`Version20261109120000`), aucune variable.

### À faire après le déploiement

- Lancer les migrations (`php bin/console doctrine:migrations:migrate`) : deux colonnes nullables sur `registration`.

### Ajouté

- Un admin peut inscrire un joueur de bout en bout (story 5.10) :
  - « Inscrire un joueur » depuis la liste des inscriptions, avec recherche de membre ;
  - « Réactiver l'inscription » sur une inscription annulée, y compris libérée à la clôture, avec ses jeux et
    leur YAML ;
  - « Confirmer pour le joueur » sur une inscription non confirmée, avec le mail de confirmation en option.
- Les règles d'un joueur deviennent des avertissements pour l'admin, à valider avant de continuer :
  - fenêtre d'inscription, capacité, email non vérifié, événement privé, en brouillon ou en cours ;
  - nombre de jeux, jeu hors de l'événement, slot sans YAML.
- Restent bloquants : événement terminé, joueur inconnu ou banni, confirmation sans aucun jeu.
- Badges « Créée par un admin » et « Confirmée par un admin » dans le détail admin. Chaque action est tracée dans le
  journal d'audit.

### Modifié

- Tests fonctionnels de l'API : les tables sont vidées par `DELETE` au lieu de `TRUNCATE` (story 33.30).
  - Une passe locale crée environ 5 700 fichiers Postgres au lieu de 780 000.
  - Le checkpoint qui suit passe de plus de 8 minutes à moins de 20 secondes.
  - La suite va environ un tiers plus vite.

## [0.58.0] - 2026-11-09

Modification des inscriptions par les admins, compteurs de checks et d'items pour les succès et les quêtes, couleurs
des pelles. Une migration (`Version20261108120000`), aucune variable.

### À faire après le déploiement

- Lancer `php bin/console app:games:backfill-locations` : les compteurs proposent les noms de lieux et d'items connus
  de chaque jeu, absents des introspections anciennes (Ocarina of Time notamment).

### Ajouté

- Les admins modifient l'inscription d'un joueur depuis son détail : ajouter ou retirer des jeux, et modifier le YAML
  de chaque slot avec l'éditeur du joueur, même après la clôture des inscriptions (story 5.9).
- Compteurs de checks et d'items pour les succès : un compteur vise des lieux visités ou des items reçus ou envoyés
  sur un jeu, en total, en maximum par partie ou en noms distincts, et un succès peut s'appuyer dessus
  (story 30.57).
- Objectif de quête hebdomadaire sur un compteur, par exemple « Battez Morpha » ou « 20 Gold Skulltula Tokens »,
  quête collective comprise (story 41.72).
- Chaque type de pelle a sa couleur, et les soldes principaux une animation courte (story 41.71). Rien ne bouge
  avec la réduction des animations activée.

### Modifié

- La CI se relance quand une PR change de branche de base.
- Postgres local : récupération rapide après un arrêt brutal de Docker Desktop (`recovery_init_sync_method=syncfs`
  dans `docker-compose.yml`, développement seulement).

## [0.57.2] - 2026-11-09

Correctif de l'éditeur YAML et mise à jour de sécurité du serveur web de l'API. Aucune migration ni variable.

### Corrigé

- Une liste de nombres reste en nombres dans le YAML du joueur. L'éditeur la réécrivait entre guillemets
  (`link_tunic_color: ['30', '105', '27']`) et la génération de Majora's Mask Recompiled échouait. Un YAML déjà
  enregistré est réparé au prochain enregistrement du slot.
- Une option numérique accepte sa valeur minimale dans « Valeurs numériques spécifiques » : le bouton « Ajouter »
  restait grisé sur le minimum affiché (0 jeton de Skulltula d'or sur Majora's Mask), il fallait monter puis redescendre.

### Sécurité

- FrankenPHP 1.13.5 (image `api-web`) : release de sécurité FrankenPHP et `golang.org/x/net` 0.62.0
  (CVE-2026-78661), qui bloquait la publication de l'image.

## [0.57.1] - 2026-11-05

Mise à jour de sécurité des dépendances. Seule l'API change, aucune migration ni variable.

### Sécurité

- Composants Symfony en 7.4.23 : corrige les avis publiés le 2026-11-04.

## [0.57.0] - 2026-11-04

Durcissement de sécurité de toute la plateforme. À déployer en un seul lot avec les images `orchestrateur` v0.26.0,
`archipelago` v0.21.0 et `bridge` v0.16.0 : le suivi des slots ne fonctionne qu'avec ces trois versions ensemble.

### À faire sur l'hôte avant de déployer

- Créer les réseaux internes et y brancher Traefik : voir « Cloisonnement des sessions » dans
  `docs/deploiement-production.md`. Sans `archilan-callbacks`, `docker compose up` refuse de démarrer.
- Mettre à jour `envs/orchestrateur.env` (`BRIDGE_NETWORK`, `BRIDGE_CALLBACK_NETWORK`, `PROXY_NETWORK`).
- Vérifier que `MINIO_ACCESS_KEY` et `MINIO_SECRET_KEY` sont posées dans `envs/api.env` : plus de valeur
  par défaut.
- Passer l'administration de Postgres par le tunnel SSH du client SQL.
- Choisir `SESSION_MEMORY_LIMIT_MB` d'après `docker stats` sur une grosse run : 0 laisse la mémoire libre.

### Sécurité

- **Exposition** (50.2) : Postgres n'écoute plus qu'en boucle locale, l'orchestrateur et la console MinIO
  n'ont plus de route publique, le bucket `media-public` n'est plus listable.
- **Sessions cloisonnées** (50.2) : serveurs Archipelago et bridges sur des réseaux internes, conteneurs
  sans capacités inutiles et avec une limite de processus.
- **API** (50.3) : limites de débit sur l'authentification, `state` OAuth Discord lié au navigateur,
  suivi détaillé réservé aux joueurs de la partie, résultats alignés sur la visibilité de l'événement,
  comparaison des secrets en temps constant, en-têtes HTTP, emails masqués dans les logs.
- **Images de tutoriel** (50.3) : réservées aux emails confirmés, avec quota et plafond de pixels.
- **Scans en CI** (50.4) : gitleaks, `composer audit`, semgrep, et ZAP chaque semaine.
- **Webhooks de l'orchestrateur** (50.5) : un message trop ancien est refusé.
- **Événements privés** (50.5) : leurs résultats suivent la même règle que leurs récaps.
- **Dépendances du front** (50.5) : `pnpm audit` en CI, postcss à jour.
- **Conteneurs de session** (50.6) : le bridge n'a plus accès à Docker, le serveur Archipelago ne tourne plus
  en root, et `SESSION_MEMORY_LIMIT_MB` peut borner la mémoire des sessions et des générations.

### Modifié

- **Rôle Discord membre** (50.3) : il suit l'adhésion réelle. Un `ROLE_MEMBER` manuel sans adhésion perd
  le rôle à la prochaine synchro.

## [0.56.2] - 2026-11-03

Correctif de sécurité, à déployer avec les nouvelles images `orchestrateur`, `archipelago` et `bridge`.

### Sécurité

- **Import de seed** (50.1) : seuls les fichiers `.zip` et `.archipelago` sont acceptés.
- **Webhook HelloAsso** (50.1) : le payeur, le formulaire et la date viennent uniquement de la commande relue chez
  HelloAsso, et une commande sans article traité n'est plus déclarée payée.

## [0.56.1] - 2026-11-03

### Corrigé

- **Image `api-worker` de la v0.56.0 non publiée** : le scan Trivy bloquait sur deux CVE HIGH de `libexpat` 2.9.0
  (CVE-2026-117610, CVE-2026-118370), corrigées en 2.10.0-r0. La couche `apk upgrade` du worker est reconstruite.
  Aucun changement de code par rapport à la v0.56.0.

## [0.56.0] - 2026-11-03

Des mails enfin à nos couleurs, une sélection de jeux d'event qui ne noie plus le bouton Enregistrer, et un statut de
YAML qu'on ne prend plus pour une simple info.

### Ajouté

- **Tous les mails en HTML** (4.15) : confirmation d'inscription (date, lieu, jeux, bouton vers le récap), relance de
  confirmation, place libérée, message de l'admin à un inscrit, partie lancée, et les alertes admin (event complet,
  pause sans sauvegarde, redémarrage échoué) passent au gabarit ArchiLAN, version texte conservée.

### Modifié

- **Sélection des jeux d'un event, côté admin** (3.16) : barre d'enregistrement toujours visible avec l'état des
  modifications et une alerte avant de quitter, on reste sur la page après l'enregistrement, catalogue paginé par 50
  avec filtres collés en haut, panneau « Sélection » (onglet sur mobile) avec alerte sur les jeux sans apworld prêt,
  actions groupées dont « Ajouter tous les jeux à apworld prêt ».
- **Statut du YAML dans la sélection de jeux d'une partie perso** (16.26) : un badge d'état honnête (« Options par
  défaut », « Personnalisé », « À configurer ») et un vrai bouton « Configurer », comme dans le récap d'event. Le YAML
  par défaut d'un jeu n'est plus compté comme « configuré ».

### Déploiement

- Aucune migration, aucune variable d'env.

## [0.55.0] - 2026-11-03

Minimapperz, partenaire de l'ArchiLAN #4, branché sur le site : chaque inscrit reçoit son code, ses parties lui
rapportent des pelles d'event, et le classement passe à l'écran.

### Ajouté

- **Relier un event à Minimapperz** (49.1) : slug ou lien de la LAN, clé organisateur (gardée côté serveur, jamais
  renvoyée ni journalisée), barème des pelles et test de connexion, dans l'onglet Minimapperz de la page pelles de
  l'event. Migration `Version20261102120000`.
- **Codes Minimapperz** (49.2) : l'admin importe la liste fournie par Minimapperz, le site attribue un code par
  inscription et chaque inscrit retrouve le sien et le lien de la LAN sur la page de l'événement. Migration
  `Version20261102120001`.
- **Pelles gagnées sur Minimapperz** (49.3) : chaque minute, pendant l'event, les parties terminées sont lues et
  créditées en pelles d'event (par partie, bonus de victoire, plafond par joueur, une seule fois par partie). État
  de la dernière collecte et liste des joueurs Minimapperz côté admin. Migration `Version20261102120002`.
- **Écran Minimapperz** (49.4) : `/o/minimapperz`, en overlay OBS (top 5) ou en plein écran pour la salle
  (`&mode=ecran`, top 10 et dernières parties), relu toutes les 20 secondes ; les joueurs reliés apparaissent sous
  leur pseudo du site.

### Corrigé

- **Badge des amis inscrits** : erreur d'hydratation sur la page d'un événement quand un ami y est inscrit.

### Interne

- **Gates rapides** : `./scripts/gates.sh` lance api et front en parallèle (phpunit sous ParaTest), environ 2 minutes
  au lieu de 12 ; `TEST_DB_PREFIX` isole un run parallèle.

### Déploiement

- 3 migrations à jouer. Aucune variable d'env obligatoire (`MINIMAPPERZ_API_URL` a une valeur par défaut).
- La collecte tourne dans le worker (tâche planifiée chaque minute, routée `async`).

## [0.54.0] - 2026-11-02

Des quêtes hebdo bien plus variées : nouveaux types d'objectifs, semaines à thème, jeu tiré au sort, paliers et une
quête collective pour toute la communauté. Et un test d'apworld qu'on voit vraiment tourner.

### Ajouté

- **Nouveaux objectifs de quête** (41.64) : items envoyés à d'autres membres, items reçus, temps de jeu, jeux jamais
  joués.
- **Objectifs communautaires** (41.65) : duels hebdo gagnés, superlatifs de récap, amis avec qui jouer, partenaires
  retrouvés, primes remportées, sources trouvées au blind test.
- **Semaines à thème** (41.66) : un objectif peut viser des plateformes (« Semaine Nintendo ») ou les jeux mis en
  ligne ces derniers jours.
- **Quêtes figées à la semaine et jeu tiré au sort** (41.67) : une semaine garde les termes de ses quêtes même si
  l'admin les modifie ensuite ; « Fais 2 goals sur {un jeu} » tire un jeu différent chaque semaine. Migration
  `Version20261031120001`.
- **Quêtes à paliers** (41.68) : une quête à un objectif peut payer un premier palier puis davantage aux suivants.
  Migration `Version20261031120002`.
- **Quête collective** (41.69, 41.70) : un objectif commun à toute la communauté (« 500 checks à nous tous »),
  compté sans doublon, épinglé à une semaine par l'admin, hors tirage et hors coffre. Chaque membre dont la part
  atteint le seuil fixé est payé si l'objectif est atteint. Jauge membre dans les quêtes, jauge publique sur
  `/communaute`, présentée à part sur Discord. Migration `Version20261031120003`.
- **Test d'apworld en cours visible** (38.33) : la fiche d'une nouvelle version distingue l'attente d'une place et
  la génération en cours, et dit depuis quand elle tourne. Demande l'orchestrateur v0.25.0 (client v1.18.0).

### Modifié

- **Plus de slot observateur injecté** (9.56, partie site) : le nom « Bridge » est réservé aux joueurs, et les
  écrans cachent les slots spectateurs par leur type plutôt que par leur nom. Compatible avec les parties générées
  avant ; les parties orchestrateur et bridge de la story ne sont pas encore livrées.
- Dépendances frontend (19 mises à jour mineures, #988).

### Documentation

- Stories 38.32 (manifeste lu à la racine du zip, correctif dans archipelago v0.20.4) et 41.62 (défilement des
  réponses sur l'écran du blind test, dans l'app blind test).

## [0.53.1] - 2026-10-31

Une version d'apworld dont l'introspection est illisible, ou qui ne déclare aucun lieu, peut de nouveau être forcée.

### Corrigé

- **Introspection fiable** (38.31) : un apworld qui écrit sur la sortie standard à l'import (Chrono Trigger)
  corrompait son introspection, et le forçage répondait « runner indisponible ». Avec archipelago v0.20.3 et
  orchestrateur v0.24.1, l'introspection ne garde que son JSON. Un world sans lieu statique (Minecraft Modded) peut
  être forcé ; le message d'échec du forçage nomme les deux causes et propose de réimporter la version.

## [0.53.0] - 2026-10-31

La régie multistream des LAN, l'événement mis en avant sur l'accueil, et deux outils pour les mises à jour
d'apworlds : la ROM au test d'une nouvelle version, et le test des méta-jeux avec un partenaire.

### Ajouté

- **Événement mis en avant** (3.15) : depuis la liste admin, l'admin choisit l'événement montré sur l'accueil, un
  seul à la fois, sans dépendre de l'ordre des dates. Migration `Version20261031100000`.
- **Consentement à la régie** (47.1) : sur son inscription, le joueur peut refuser que la régie ArchiLAN rediffuse
  son stream ; diffusable par défaut. Migration `Version20261031110000`.
- **Écran régie** (47.2) : `/o/streams`, source navigateur OBS qui montre en mosaïque les joueurs en live sur
  l'événement, sans ceux qui ont refusé.
- **Mosaïque publique** (47.3) : sur `/streams/event/<id>`, un bouton « Mosaïque » affiche jusqu'à 4 lives côte à
  côte.
- **ROM au test d'une nouvelle version** (38.28) : « Relancer le test » d'une nouvelle version d'apworld accepte le
  fichier que lit le jeu (une ROM), transmis pour ce test seulement ; l'import prévient que le premier test d'un jeu
  à ROM échouera sans lui.
- **Tester un méta-jeu avec un partenaire** (38.30) : réglage « Tester avec un partenaire (A Short Hike) » dans
  l'onglet APWorld, pour les méta-jeux comme Tombola qui ne peuvent pas se générer seuls. Il s'applique à tous les
  tests du jeu (relances, nouvelles versions, mise à jour automatique, test tournant) et le verdict le dit.
  Migration `Version20261031120000`.

### Corrigé (image archipelago v0.20.2)

- **Un échec de sortie ne bloque plus la génération** (38.24).
- **`as_dict` de toutes les options**, comme le Launcher (38.25).
- **Une bibliothèque embarquée dans l'apworld** n'est plus remplacée par un bouchon (38.26).
- **`worlds.__file__` aussi à la génération** (38.27).
- **Un apworld passe devant le monde intégré du même nom** (38.29) : OoT 9.1, The Messenger 0.16 étaient rejetés
  (« required version ... is at least X, however world is of version Y »).

### Déploiement

- Ordre : image archipelago `v0.20.2` et orchestrateur `v0.24.0` avant le site. Un orchestrateur plus ancien ignore
  le réglage « partenaire » et le test reste solo.
- 3 migrations (`Version20261031100000` à `Version20261031120000`), aucune nouvelle variable d'environnement.
- Après le déploiement : relancer le test des candidats rejetés à tort (OoT release7, The Messenger, Chrono Trigger
  avec sa ROM) ; sur Tombola, cocher « Tester avec un partenaire » et relancer le test de la 0.4.

## [0.52.0] - 2026-10-31

Les partenaires de l'association sur le site, sur les événements et à l'écran pendant la LAN, et des notes internes
pour les admins sur les inscriptions.

### Ajouté

- **Partenaires gérés en admin** (45.1) : page admin pour créer, ordonner, activer ou retirer jusqu'à 5 partenaires
  (nom, description courte, lien, logo PNG, JPEG ou WebP de 2 Mo au plus, un SVG est converti en PNG avant l'envoi).
  Migration `Version20261025200004`.
- **Partenaires sur le site** (45.2) : section sur l'accueil, page `/partenaires` et lien texte dans le pied de page.
  Les liens portent `rel="sponsored"`.
- **Partenaires d'un événement** (45.3) : l'admin choisit les partenaires d'un événement, affichés sur sa page et sur
  son recap. Migration `Version20261025200005`.
- **Écran des partenaires** (45.4) : `/o/partenaires` pour OBS ou un écran de la LAN (`?mode=ecran`, `?event=<id>`),
  relu toutes les 5 minutes.
- **Logo clair et cartes plus larges** (45.5) : option « logo clair » qui pose le logo sur une pastille sombre, cartes
  au format 5:2, description courte portée à 250 caractères. Migrations `Version20261025200006` et
  `Version20261025200007`.
- **Notes internes sur les inscriptions** (46.1 à 46.3) : sur la fiche admin d'une inscription, un carnet de notes
  visible des admins seulement. Une note est ouverte ou réglée, peut être rouverte, suivie de commentaires, et garde
  l'historique de ses modifications ; pas de suppression. Sur la liste des inscriptions d'un événement, une ligne qui
  a une note ouverte porte une barre orange, le nombre de notes ouvertes et le texte de la dernière. Migration
  `Version20261025200008`.

### Corrigé

- **Cadre vidéo ajouté en admin** (30.56) : il reste sur son image fixe là où sa vidéo faisait un carré noir.

### Déploiement

- Site seul, services inchangés. 5 migrations (`Version20261025200004` à `Version20261025200008`), aucune nouvelle
  variable d'environnement. Les logos des partenaires vont dans le bucket public des médias.

## [0.51.1] - 2026-10-28

Correctif des éditeurs de YAML.

### Corrigé

- **`start_inventory` verrouillé dans les éditeurs de YAML** (9.60) : sur les jeux réintrospectés, l'option était
  rendue à clés figées (aucun ajout ni retrait d'item) et les items de départ enregistrés par un joueur étaient
  perdus à la réouverture de son YAML. Corrigé sur les éditeurs des événements, des parties privées et des hebdos.

### Déploiement

- Site seul, sans migration ni changement de bridge.

## [0.51.0] - 2026-10-28

DeathLink suivi en direct et compté, temps de jeu des joueurs, une page Stats par profil, et la section « Adhérer »
de nouveau visible avec un bloqueur de pub. Demande le bridge `v0.15.0`.

### Ajouté

- **DeathLink sur les slots** (9.59) : un badge sur chaque slot de l'onglet Progression (événements et parties
  privées) dit si le joueur a DeathLink, en direct d'après les tags de son client, sinon d'après le réglage de sa
  seed.
- **Morts DeathLink gardées** (32.25) : chaque mort partagée est enregistrée avec les joueurs emportés (estimation),
  affichée dans le journal de la timeline (badge « Mort », filtre « Morts »). Trois faits de succès : morts envoyées,
  joueurs emportés, record en une partie. Migration `Version20261025200001`.
- **Temps de jeu** (32.26) : temps où un client de jeu tient le slot (AFK compris, comme Steam), compté au heartbeat
  du bridge. Colonne « Connecté » dans le tableau des joueurs du recap, trois faits de succès (heures, plus longue
  session, record sur une partie). Migration `Version20261025200002`.
- **Page Stats du joueur** (30.55) : `/joueurs/[slug]/stats` rassemble tous les faits suivis par thème (parties,
  progression, temps de jeu, DeathLink, social, hebdo, recaps), les superlatifs gagnés et un tableau par jeu. Les faits
  viennent du recalcul horaire des succès (instantané `member_stats_snapshot`, migration `Version20261025200003`) :
  la page se remplit au recalcul suivant le déploiement (minute 45).

### Corrigé

- **Section « Adhérer » masquée par les bloqueurs de pub** (41.63) : EasyList (uBlock Origin, AdBlock Plus, Brave)
  cache tout élément `id="adhesion"`. L'ancre devient `#adherer` ; le panneau de la fiche membre admin devient
  `#cotisation` (l'ancienne ancre ouvre toujours son onglet).

### Sécurité

- Image `api-web` sur FrankenPHP 1.13.4 : `go-jose/v4` 4.1.6 dans le binaire (CVE-2026-116587, HIGH), qui bloquait
  la publication de l'image.

### Bridge `v0.15.0`

- Tags DeathLink suivis par slot (Join, Part, TagsChanged) et réglage lu dans le spoiler (9.59).
- Connexion avec le tag `DeathLink` pour recevoir les morts, enrichies du mort et des victimes probables (32.25).
- Présence fiable : type de client lu dans le texte du `Part`, remise à zéro à chaque connexion au serveur AP,
  resynchronisation par `_read_client_status` ; le heartbeat porte les slots connectés (32.26).

### App du blind test (`archilan-blind-test`, image `latest`)

- Stories 41.58 à 41.61 (plusieurs parties par événement, animation téléphone et écran, morceaux révélés un par un,
  design du jeu) : documents de story côté site, le code vit dans l'app.

### Déploiement

- Ordre : bridge `v0.15.0` (relever `BRIDGE_VERSION` / `BRIDGE_IMAGE`), puis le site et ses 3 migrations. Morts et
  temps de jeu ne se comptent que sur les parties lancées après le déploiement du bridge.

## [0.50.1] - 2026-10-26

### Sécurité

- Images `api-web` et `api-worker` reconstruites pour curl 8.23.0-r0 (CVE-2026-92392, HIGH) : Trivy bloquait la
  publication de v0.50.0 côté API. Aucun changement de code.

## [0.50.0] - 2026-10-26

La page des pelles d'un événement passe en onglets, et le blind test gagne une page joueur par morceau.

### Modifié

- **Pelles de l'événement en onglets** (41.57) : « Membres », « Distribuer » et « Blind test » sous l'en-tête et les
  chiffres, l'onglet ouvert dans l'adresse (`?onglet=`). Destinataires d'une distribution en choix segmenté, la
  sélection se coche dans l'onglet (tout cocher, tout décocher). Le bloc Blind test se range en « Accès » et « Gains »,
  avec des interrupteurs. Aucune migration.

### App du blind test (`archilan-blind-test`, image `latest`)

- **Musique sans sa version SiIvaGunner** (41.55) : « Green Hill Zone (Beta Mix) » attend « Green Hill Zone » ; le
  correcteur ignore la version face à une musique. Rafraîchir le catalogue depuis la console après le déploiement.
- **Page joueur par morceau** (41.56) : bandeau avec les essais, saisie en tête, puis une carte par morceau (trouvé,
  manqué, mes erreurs). Migration de l'app `Version20261026090000` (`player_track.misses`).

## [0.49.0] - 2026-10-25

Le blind test s'ouvre à tous les membres présents à l'événement, inscrits ou non.

### Modifié

- **Blind test sans inscription** (41.54) : tout compte connecté entre dans le blind test pendant l'événement et
  gagne les mêmes pelles d'événement, sous le même plafond. Elles suivent la conversion commune de fin d'événement
  (10 % en or). Le code d'erreur `not_registered` du blind test disparaît.
- **Interrupteur « Les non-inscrits gagnent des pelles »** dans le bloc Blind test de l'admin des pelles, actif par
  défaut : coupé, les non-inscrits jouent pour le classement seulement (crédits refusés,
  `unregistered_without_pelles`). Une migration (`Version20261025200000`,
  `blind_test_setting.pelles_for_unregistered`).
- **Admin des pelles de l'événement** : la section « Membres » liste aussi les non-inscrits qui détiennent des pelles
  (mention « non inscrit »), hors distribution.

## [0.48.0] - 2026-10-25

La partie site du blind test pour sa console d'animation : l'app y trouve les événements à préparer, et les admins
d'archilan.fr y entrent avec leur compte. Le reste (console en 4 étapes, catalogue des œuvres, musique d'origine,
vues minimales, design du site) est dans l'app `archilan-blind-test`, publiée à part.

### Ajouté

- **Console du blind test depuis l'admin** (41.46) : le bloc « Blind test » de l'admin des pelles affiche
  l'identifiant de l'événement (copiable) et « Ouvrir la console du blind test » quand l'app est configurée.
- **Liste des événements pour la console** (41.48) : `GET /api/v1/integrations/blind-test/evenements`, signé comme
  les autres appels de l'app ; l'animateur choisit l'événement au lieu de taper son identifiant.
- **Animation par compte admin** (41.53) : page `/blind-test/animation` et code à usage unique réservé aux admins
  (`POST /api/v1/blind-test/animation/codes`) ; l'échange revérifie le rôle et renvoie désormais `role` (`player` ou
  `animator`). Une migration (`Version20261025160000`, `blind_test_login_code.event_id` facultatif).

### Modifié

- `envs/blind-test.env.example` et la doc de déploiement : `REGIE_TOKEN` devient un secours facultatif pour les PC
  de la salle ; nouvelle variable facultative `YOUTUBE_API_KEY` (clé YouTube Data API v3, vues minimales).
- Stories 41.47 à 41.53 du blind test.

## [0.47.0] - 2026-10-24

Le blind test de mashups est prêt à être déployé : l'app à part (dépôt `archilan-blind-test`) tourne à côté du site,
joue la musique depuis YouTube et connaît ses joueurs par leur compte archilan.fr.

### Ajouté

- **Déploiement de l'app de blind test** (41.43, 41.44) : profil Compose `blind-test` (services `blind-test` et
  `blind-test-credits`, volume `blind-test-data`), `envs/blind-test.env.example`, variables `BLIND_TEST_VERSION` et
  `BLIND_TEST_DOMAIN`, procédure dans `docs/deploiement-production.md` (import de la playlist depuis le wiki
  SiIvaGunner, vérification des vidéos YouTube, régie et écran de salle).
- **« Se connecter avec archilan.fr » sur l'app de blind test** (41.45) : l'app renvoie le joueur sur le site, qui
  émet un code à usage unique (60 s) ; l'app l'échange de serveur à serveur contre l'identité du joueur inscrit.
  Le cookie de session du site ne quitte pas son domaine. Le bouton « Jouer au blind test » affiche aussi un QR
  code pour ouvrir l'app sur téléphone.

### Modifié

- **Lien du blind test** (41.45) : le lien signé de 41.40 laisse place à la connexion par code.
  `BLIND_TEST_APP_URL` est désormais l'adresse de base de l'app, sans chemin. Une migration
  (`Version20261024120000`, table `blind_test_login_code`).
- Le contrôle d'accès au blind test répond « pas d'accès » sans erreur quand le membre ne peut pas jouer, et n'est
  plus appelé pour un visiteur anonyme.

## [0.46.0] - 2026-10-24

Le suivi en direct ne dévoile plus le contenu des emplacements, le détail d'une inscription s'ouvre de nouveau, et
le site est prêt pour le blind test de mashups du prochain événement.

### Ajouté

- **Blind test de mashups, côté site** (41.40) : l'admin des pelles d'un événement gagne un bloc « Blind test »
  (interrupteur, pelles par source trouvée, plafond par membre). Un inscrit voit « Jouer au blind test » sur la page
  de l'événement pendant qu'il se joue ; le lien est signé par le site. L'app du blind test (service à part) crédite
  des pelles d'événement par un endpoint signé, idempotent et plafonné. Sans `BLIND_TEST_APP_URL` ni
  `BLIND_TEST_SHARED_SECRET`, le blind test reste indisponible.
- **Jeux que je suis** (38.23) : sur `/compte/notifications`, la liste des jeux suivis, avec « Ne plus suivre ».

### Corrigé

- **Fuite du suivi en direct** (27.13) : le push Mercure du suivi d'un slot publiait l'objet de chaque emplacement
  (et les sphères même désactivées) sur un topic ouvert à tous les participants de la session, et en anonyme via
  l'overlay de stream. Il publie maintenant une vue brute pour l'admin et la vue joueur, sans contenu, pour les
  autres. En attendant la story 27.14, les toasts « objet reçu » des joueurs s'affichent sans couleur.
- **Détail d'inscription admin** (5.8) : la page plantait dès qu'une inscription avait des jeux (elle lisait
  encore les anciennes options) ; elle affiche le YAML de chaque slot. Déjà sur `main` par le hotfix #902.
- **« Tout sélectionner » du catalogue d'événement** (3.14) : la limite de slots par inscription ne bride plus
  l'ajout en masse de jeux au catalogue.

### Sécurité

- **L'API ne monte plus le socket Docker** (17.34) : `api-worker` et `api-migrations` n'y ont plus accès ; seul
  l'orchestrateur pilote Docker.

### Mise en prod

1. API et frontend 0.46.0. Migration (jouée par `api-migrations`) : `Version20261024110000` (`blind_test_setting`).
2. Recréer `api-worker` (fin du montage du socket Docker) ; retirer `DOCKER_HOST` de `envs/api.env` (sans effet
   s'il reste).
3. Blind test : poser `BLIND_TEST_APP_URL` et `BLIND_TEST_SHARED_SECRET` dans `envs/api.env` le jour où l'app est
   déployée, puis redémarrer `api-web`.

## [0.45.0] - 2026-10-24

On peut suivre un jeu pour être prévenu de ses nouveaux apworlds, les sphères sont visibles sans spoil, et les
joueurs d'un événement récupèrent enfin leurs fichiers de génération.

### Ajouté

- **Suivre un jeu** (38.22) : un bouton « Suivre ce jeu » sur la page d'un jeu. Chaque fois que le site met en place
  un nouvel apworld pour ce jeu (fichier admin, import GitHub ou mise à jour automatique), ceux qui le suivent
  reçoivent une notification : « Nouvel apworld pour {jeu} », ou « {jeu} est jouable sur le site » pour un premier
  apworld. Réglable dans les préférences (« Jeux suivis ») : cloche par défaut, push possible.
- **Sphères visibles sans spoil** (27.12) : les joueurs voient l'onglet Sphères de leur slot, emplacements seulement,
  sans ce qu'ils contiennent. Réglable dans la config des parties (privée, hebdo, événement), activé par défaut ; le
  propriétaire d'une partie privée garde toujours ses sphères. Nouvel onglet Sphères sur la page de slot d'une hebdo.
- **Logs des conteneurs d'une session** (17.33, orchestrateur 0.23.0) : l'onglet « Container » de l'admin d'une
  session devient « Logs » et affiche les logs du serveur AP, du bridge ou de la génération, rafraîchis toutes les
  5 s quand la session tourne. Le bouton « Créer » devient « Forcer le lancement ».

### Modifié

- **Fanfare de goal coupée par défaut** (16.24) : sans choix enregistré, plus de musique à l'atteinte du goal ; le
  sélecteur de fanfare la réactive.
- **Fanfare moins forte** (16.25) : le volume passe de 0.30 à 0.12, et l'aperçu du sélecteur joue enfin le même
  niveau.

### Corrigé

- **Fichiers de génération des événements** (17.32) : la section « Fichiers de patch » d'une inscription restait
  vide (ancien dossier local, nom de fichier attendu égal au slot). Elle lit l'archive de génération comme en partie
  privée, avec les mêmes règles (ses slots seulement, jamais la multidata ni le spoiler), dès la génération.
- **Temps de partie jamais négatifs** (32.24) : la durée d'une partie, le temps d'un joueur et le classement de
  vitesse partent du premier lancement du serveur, pas de la dernière relance.
- **L'onglet Container ne marchait pas** (17.33) : il visait un conteneur qui n'existe plus par un socket Docker que
  `api-web` n'a pas. Le code est retiré (`ContainerController`, `FetchLogsJob`, callback runner `logs`).
- **Pokémon Noir et Blanc sans template** (38.21, image archipelago 0.20.1) : `worlds.world_sources` manquait dans les
  scripts de chargement d'apworld.

### Sécurité

- Couches Alpine reconstruites pour brotli-libs (CVE-2026-111497).
- Overrides pnpm : zod 4.6.6 (GHSA-mrhx-c7xc-m3w5), body-parser 2.4.0 (GHSA-27r3-jxmh-p828), undici 7.30.1
  (GHSA-xjj6-f33q-929c).

### Mise en prod

Dans l'ordre :

1. Image `orchestrateur` 0.23.0 (route des logs ; sans elle l'onglet Logs affiche « orchestrateur trop ancien »).
   Image `archipelago` 0.20.1 si elle n'est pas déjà en place.
2. API et frontend 0.45.0. Migrations (jouées par `api-migrations`) : `Version20261022100000` (premier lancement),
   `Version20261024100000` (`game_follow`).
3. Redémarrer les workers (nouveau handler async de `ApworldPromoted`).
4. Pokémon Noir et Blanc : « Régénérer » le template, puis `--reintrospect` et `app:games:backfill-locations`.

## [0.44.2] - 2026-10-23

### Sécurité

- **Next.js 16.3.8 → 16.4.2** : corrige les failles publiées pour Next.js 16.0 à 16.4.0, dont deux critiques
  (une exécution de code à distance sans authentification dans les fonctions `use cache`, GHSA-673q-mjm6-r5xr) et
  un déni de service des Server Actions (GHSA-p3m5-59mp-jv5r). `pnpm audit` bloquait la CI frontend de toutes les PR.

### Mise en prod

1. Déployer le frontend 0.44.2. Rien côté API.

## [0.44.1] - 2026-10-22

### Corrigé

- **Plus de manque de mémoire sur les listes de jeux** (38.20) : depuis l'ajout des noms d'items (0.44.0), charger
  le catalogue décodait l'introspection complète de chaque jeu (YAML par défaut, options, lieux, items) et dépassait
  128 Mo. `/admin/catalogue` renvoyait une erreur 500 ; la page « mes slots » d'une partie privée, la sélection des
  jeux d'un événement, la vérification des mises à jour et les backfills étaient exposés au même problème.
  L'introspection vit maintenant dans sa propre table, chargée seulement pour le jeu qui en a besoin. Mesuré sur un
  catalogue de 664 jeux : 16 Mo pour la liste, contre 115 Mo avant.
- `app:games:backfill-locations` et `app:games:backfill-option-types` traitent les jeux un par un et ne gardent rien
  en mémoire entre deux jeux.

### Mise en prod

1. Déployer l'API 0.44.1 : la migration `Version20261022200000` déplace l'introspection vers la table
   `game_introspection` (service `api-migrations`, automatique).
2. Redémarrer les workers.
3. Optionnel : retirer le montage `php-memory.ini` (`memory_limit = 1G`) ajouté en attendant ce correctif.

## [0.44.0] - 2026-10-22

Les parties privées ont leur propre monnaie, les pelles de bronze, et les éditeurs de YAML savent importer un
fichier, le tester et compléter les noms d'items.

### Ajouté

- **Pelles de bronze des parties privées** (41.36 à 41.39) : chaque joueur d'une partie privée a un solde de
  bronze propre à cette partie, jamais converti, brûlé à la fin de la partie. Il se gagne au lancement (20 par
  défaut), à chaque check joué (1) et au goal (25), montants réglables par le propriétaire (0 coupe la source).
  Les co-joueurs d'un slot sont crédités chacun. Release, collect et checks après le goal ne paient pas. En partie
  privée, hints et primes se paient uniquement en bronze ; l'or reste pour la boutique. Une prime posée en or avant
  la mise en prod est versée ou rendue en or.
- **Import d'un YAML dans les éditeurs** (9.57) : chaque éditeur de YAML (profils, slots, hebdos, events) accepte
  un fichier existant. La structure est vérifiée et normalisée (poids, `random`, valeurs nommées), les options
  inconnues sont signalées, et une génération de test confirme que le YAML passe avant de l'enregistrer.
- **Autocomplétion des noms d'items** (9.58, image archipelago 0.20.0, orchestrateur 0.22.0) : les options qui
  attendent des items (`start_inventory`, `start_hints`, `local_items`...) proposent les noms et groupes d'items
  du jeu, et un nom inconnu est signalé.
- **Pages publiques rafraîchies à la modification** (34.10) : modifier un événement ou un article rafraîchit tout
  de suite sa page publique, au lieu d'attendre jusqu'à 5 minutes.
- **Vérification des mises à jour d'apworlds en arrière-plan** (38.18) : la vérification tourne dans le worker et
  ne bloque plus l'admin ; une seule vérification à la fois.

### Sécurité

- Images API sur PHP 8.5.12 (PHP2Shell, CVE-2026-109618 / CVE-2026-109619, déjà livré en 0.43.1 et 0.43.2), avec
  le patch PHP épinglé dans le tag FrankenPHP. La mitigation provisoire `session.upload_progress` est retirée.
- Couches Alpine reconstruites pour libx11 (CVE-2026-88806) et libexpat (CVE-2026-77214).

### Mise en prod

Dans l'ordre :

1. Images `archipelago` 0.20.0 puis `orchestrateur` 0.22.0.
2. `envs/api.env` : `FRONTEND_INTERNAL_URL=http://archilan-frontend:3000` et `REVALIDATE_SECRET` ;
   `envs/frontend.env` : le même `REVALIDATE_SECRET` (`openssl rand -hex 32`). Vide = pages rafraîchies toutes les
   5 minutes comme avant.
3. API et frontend 0.44.0. Migrations (jouées par `api-migrations`) : `Version20261018100000`,
   `Version20261018110000`, `Version20261018120000`, `Version20261019100000`, `Version20261019110000`.
4. Redémarrer les workers (nouveaux messages async).
5. Remplir le catalogue d'items : `app:games:backfill-option-types --reintrospect` puis
   `app:games:backfill-locations`.
6. Vérifier : `app:frontend:revalidate events` ne doit répondre ni `Disabled` ni `Rejected`.

## [0.43.2] - 2026-10-21

### Sécurité

- `api-worker` épinglé sur `php:8.5.12-cli-alpine` (PHP2Shell, CVE-2026-109618 / CVE-2026-109619).

## [0.43.1] - 2026-10-21

### Sécurité

- `api-web` : `session.upload_progress.enabled = Off`, mitigation de PHP2Shell (CVE-2026-109618 /
  CVE-2026-109619) en attendant une image FrankenPHP en PHP 8.5.12.

## [0.43.0] - 2026-10-17

Les joueurs d'une partie privée peuvent se dire prêts, et le suivi « faisable » d'une partie à plusieurs reste juste
quand un des jeux ne se reproduit pas à l'identique.

### Ajouté

- **Statut « Prêt » dans une partie privée** (16.23) : tant que la partie n'est pas lancée, chaque joueur qui a un jeu
  (ou qui est co-joueur du slot d'un autre) peut se dire prêt. Un badge « Prêt » s'affiche à côté de chaque joueur
  prêt dans « Participants », un compteur « 3 / 4 prêts » près du bouton de lancement et dans l'onglet, et le
  créateur est prévenu quand tout le monde est prêt (notification `run_all_ready`, cloche + push, réglable).
  Changer ses jeux ou sa config annule le statut ; le lancement n'en dépend jamais. Une partie en brouillon à
  plusieurs se rafraîchit toutes les 15 s.

### Corrigé

- **Suivi « faisable » jugé slot par slot** (17.31, image archipelago v0.19.1) : un jeu qui ne se reproduit pas à
  l'identique (Pokémon Battle Revolution) ne fait plus basculer toute la partie dans le calcul de secours, et
  Pikmin 2 y reprend son onion de départ, ses grottes et ses sous-niveaux réels. Des emplacements qui demandaient
  des Pikmin bleus apparaissaient faisables sans le Blue Onion.

### Mise en prod

- Image `archipelago` 0.19.1 (le suivi d'une partie en cours se corrige à son prochain lancement).
- Migration `Version20261017100000` (`run_participant.ready_at`) ; redémarrer les workers (nouveau message async).

## [0.42.0] - 2026-10-16

Les jeux qui demandent la ROM du joueur à la génération deviennent jouables : le fichier est demandé au lancement,
contrôlé dans le navigateur, transmis au conteneur de génération puis supprimé. ArchiLAN ne stocke jamais de ROM.
S'y ajoutent des erreurs de génération lisibles partout, une fiche APWorld refondue, la liste de chansons de Beat Saber
embarquée dans l'image, et un catalogue admin en onglets.

### Ajouté

- **Fichier requis à la génération** (44.2, 44.3, 44.5) : chaque jeu sait quel fichier il demande (nom, MD5 attendu)
  avant toute génération ; au lancement d'une partie perso ou d'une session d'événement, le lanceur choisit le
  fichier, son MD5 est vérifié dans le navigateur, puis il voyage jusqu'au conteneur de génération sans être stocké.
- **Suivi exact sans la ROM** (44.4) : le suivi d'une partie à ROM est recalculé sans le fichier.
- **Tests admin avec la ROM** (44.6) : depuis la fiche admin d'un jeu à ROM, les tests de génération prennent le
  fichier fourni par l'admin.
- **« Tester ma config » avec la ROM** (44.7) : le test d'un slot d'un jeu à ROM demande le fichier dans une modale ;
  un tel slot n'est plus testé automatiquement.
- **Erreurs de génération lisibles** (38.16) : un échec est classé (fichier manquant, option invalide...) et expliqué
  sur chaque écran ; le catalogue signale les jeux bloqués par leur test, la sauvegarde des jeux nomme le jeu en cause.
- **Liste de chansons de Beat Saber dans l'image** (38.17) : l'apworld n'a plus besoin du réseau à la génération ; la
  liste est rafraîchie chaque mois par une PR sur l'image archipelago.

### Modifié

- **Onglet APWorld de la fiche jeu** (38.15) : cartes et modales à la place de la longue page.
- **Catalogue admin** (14.12) : onglets, filtres par colonne, liens « Release » et dépôt sur les mises à jour, une
  seule entrée pour un jeu présent dans les deux onglets de la feuille (« AP intégré »), et les jeux verrouillés
  restent dans « stabilité modifiée ». « Mes pelles » quitte le menu de l'en-tête.

### Corrigé

- **Revue de l'epic 44** (44.8) : un ancien message en file d'attente se relit, le fichier est libéré après chaque
  génération, un test resté « en cours » plus de 15 min s'affiche échoué, un jeu à ROM n'est plus retesté sans fichier
  (sauvegarde de template, promotion d'apworld, backfill), MD5 insensible à la casse, « Retirer le fichier ».
- **Sécurité** : composants Symfony 7.4 mis à jour (http-foundation, yaml, expression-language).

### Mise en prod

- Ordre : image `archipelago` puis `orchestrateur` (fichier requis, tests avec ROM), puis le site.
- Après déploiement, une fois : `php bin/console app:games:sync-declared-files --reintrospect` (lent).
- Migration `Version20261015200000` ; redémarrer les workers (nouveaux messages async).

## [0.41.0] - 2026-10-15

Tout pour les inscriptions de l'ArchiLAN 4 : un événement privé s'ouvre aux adhérents ou sur code d'accès, les
inscriptions reçoivent leurs correctifs, chaque événement dit où il en est, et une réservation non confirmée est
rappelée puis libérée. S'y ajoutent l'annonce en modale sur l'accueil, la page « Pelles », le tri des jeux récents,
la détection des jeux qui demandent une ROM, et un correctif de prod sur la sélection de jeux.

### Ajouté

- **Événement privé : adhérents ou code d'accès** (4.21) : un événement privé est ouvert aux membres à l'adhésion
  active, ou à ceux qui donnent son code ; la page dit pourquoi et renvoie vers l'adhésion.
- **Statuts d'un événement** (4.23) : à venir, inscriptions ouvertes, complet, inscriptions closes, en cours, terminé ;
  dates d'ouverture et de fermeture des inscriptions sur la carte et la page, à l'heure de Paris.
- **Rejoindre sa partie pendant l'événement** (4.23) : un inscrit confirmé a un bouton « Rejoindre ma partie ».
- **Réservations non confirmées** (4.23) : un rappel par e-mail 48 h avant la clôture, puis la place est libérée à la
  clôture, avec un e-mail au membre.
- **Limite d'essais du code d'accès** (4.24) : dix codes refusés par heure et par événement, puis « Trop d'essais.
  Réessaie dans une heure. »
- **Annonce en modale sur l'accueil** (10.14).
- **Jeux récemment ajoutés** (28.17) : tri « Ajouts récents » sur /jeux (`?tri=recents`) et badge « Nouveau » sur les
  jeux ajoutés depuis moins de 30 jours.
- **Série de coffres** (41.34) : le panneau des quêtes de la semaine montre la série de semaines avec le coffre ouvert
  et le record.
- **Jeux qui demandent un fichier à la génération** (44.1) : un apworld qui réclame la ROM du joueur est reconnu,
  avec un message qui nomme le fichier et un incident « Fichier requis à la génération » sur la santé des apworlds.

### Modifié

- **Page « Pelles »** (41.34) : « Portefeuille » devient « Pelles » (« Mes pelles » dans le menu), à l'adresse
  `/compte/pelles` (l'ancienne redirige) ; les quêtes de la semaine passent juste sous le solde, les historiques en bas.
- **Réglages de notifications en tableau** (40.7).
- **Recaps d'un événement privé** (4.23) : visibles des inscrits confirmés et des admins seulement.

### Corrigé

- **Sélection de jeux d'une partie perso en erreur** : la réponse portait le YAML, les options et les locations de
  tout le catalogue et épuisait la mémoire de PHP. Ces données ne sont plus envoyées que pour les jeux choisis ; même
  correctif sur la sélection de jeux d'une inscription à un événement.
- **Inscriptions** (4.22) : réinscription après une annulation, YAML conservés quand un admin modifie les jeux,
  bandeau confirmé ou à confirmer sur le récapitulatif, e-mail non vérifié signalé, inscription sans sélection de jeux,
  date de l'e-mail de confirmation à l'heure de Paris, lien HelloAsso accepté en entier.

### Déploiement

- Deux migrations : `Version20261012100000` (annonce) et `Version20261012110000` (date de rappel des inscriptions).
- Le worker async et le scheduler doivent tourner : rappel et libération des réservations non confirmées, toutes les
  heures à la 20e minute.
- Image archipelago à publier pour la détection des fichiers requis (44.1) ; sans elle, l'API garde l'ancien
  comportement.

## [0.40.0] - 2026-10-11

Les annonces de parties qui cherchent des joueurs sortent de l'ombre : mises en avant sur Communauté, visibles sans
compte, signalées par un badge dans le menu, avec une carte plus lisible, et postées sur Discord par le bot. Les
moments d'une partie perso sont notifiés à ses joueurs, aussi en message privé Discord si on le souhaite. Les succès
de superlatifs demandent désormais deux joueurs et comptent aussi les parties perso.

### Ajouté

- **Annonces mises en avant** (43.21) : la page Communauté montre les parties qui cherchent des joueurs, avec un
  lien vers toutes les annonces.
- **Sa propre partie dans les annonces** (43.23) : le créateur voit son annonce comme les autres membres, marquée
  « Ta partie », avec un lien pour la gérer.
- **Annonces visibles sans compte** (43.24) : un visiteur voit les annonces et peut se connecter pour en rejoindre
  une ; la page reste hors de l'index des moteurs.
- **Badge sur « Communauté »** (43.26) : une pastille verte donne le nombre de parties que l'on peut rejoindre.
- **Annonces sur Discord** (43.27) : le bot tient un message par annonce dans le salon dédié, mis à jour quand
  l'annonce change et supprimé quand elle n'est plus en ligne ; le rôle dédié est mentionné une fois par partie.
- **Les moments d'une partie notifiés** (43.28) : le créateur apprend chaque arrivée (lien, invitation ou annonce) et
  les jeux choisis par un joueur (dix minutes après son dernier changement) ; tous les joueurs apprennent que la
  partie est lancée, puis que son récap est prêt. Chaque type est réglable dans « Ce qui me prévient ».
- **Notifications en message privé Discord** (40.6) : pour un membre qui a relié Discord, chaque type de notification
  peut aussi partir en message privé du bot (case « Aussi en message privé sur Discord », cochée par défaut pour les
  moments des parties).
- **Superlatifs des parties perso** (32.23) : une partie perso terminée à plusieurs compte pour les succès de
  superlatifs, au propriétaire du slot gagnant comme à ses co-joueurs.

### Modifié

- **Carte « Faire venir des joueurs » plus claire** (43.22) : réglages repliables, aperçu de l'annonce, plus de
  débordement sur téléphone.
- **Carte d'annonce plus lisible** (43.25) : titre en tête, hôte avec son avatar, places restantes, jeux en
  étiquettes, amis déjà inscrits, actions dans un pied de carte.
- **Superlatifs à partir de deux joueurs** (32.23) : une session jouée par un seul membre n'a plus de superlatif
  (on gagnait seul « Speedy Gonzales » et « Le Seigneur des Anneaux » d'un coup).

### Déploiement

- Deux migrations : `Version20261011100000` et `Version20261011120000`. L'API et le front partent ensemble
  (`GET /run-listings` répond désormais sans session).
- Annonces sur Discord, coupées par défaut : renseigner `DISCORD_RUN_LISTINGS_CHANNEL_ID` et
  `DISCORD_RUN_LISTINGS_ROLE_ID`. Le bot doit pouvoir, dans ce salon, envoyer des messages, intégrer des liens et
  mentionner le rôle. Nouvelle tâche planifiée au worker, toutes les 5 minutes.
- Messages privés Discord, coupés par défaut : `DISCORD_NOTIFICATION_DMS=1` pour les allumer (jeton du bot existant).
- Les superlatifs déjà gagnés en partie perso à plusieurs deviennent des succès au prochain recalcul horaire, sans
  notification ; `php bin/console community:achievements:recompute` pour le faire tout de suite. Les succès déjà
  gagnés en solo restent acquis.

## [0.39.0] - 2026-10-10

L'epic 43 « Des amis qui servent à jouer » : les amis deviennent un moyen de trouver des parties, d'y inviter, de
suivre ce que font les autres et de se défier. S'y ajoutent quatre correctifs (quêtes hebdo, notification de
déblocage, historique public, nom du slot d'une hebdo) et FrankenPHP 1.13.1.

### Ajouté

- **Inviter des amis dans une run perso** (43.1) : invitation directe depuis la page de la run, acceptée en un clic.
- **Suggestions d'amis** (43.2) : les membres avec qui l'on a déjà joué (même run, ou deux événements en commun).
- **Lien d'ami personnel et QR code** (43.3) : pour s'ajouter en ami sans épeler son pseudo, par exemple en LAN.
- **Amis inscrits aux événements** (43.4) : la page d'un événement montre lesquels de tes amis y sont inscrits.
- **« Mes amis en ce moment »** (43.5) : qui joue, à quoi, et qui a joué récemment.
- **Visibilité de la présence** (43.6) : chacun choisit qui voit qu'il joue (tout le monde, adhérents, amis,
  personne).
- **Présence riche** (43.7) : progression, BK et objectif atteint de l'ami dans sa partie.
- **Classements entre amis** (43.8) : interrupteur « Mes amis » sur les classements.
- **Historique commun** (43.9) : sur le profil d'un ami, les parties jouées ensemble.
- **Les amis dans le récap** (43.10) : onglet « Entre nous », ce que les amis se sont envoyé pendant la partie.
- **Amis favoris** (43.11a) et **alertes d'activité des favoris** (43.11b) : un favori qui lance une partie ou
  s'inscrit à un événement est annoncé (au plus une alerte par favori et par heure), avec des préférences de
  notification par type.
- **Relancer un co-joueur inactif** (43.12) : au plus une relance par jour et par joueur, depuis la page de la run.
- **Groupes d'amis** (43.13) : groupes nommés, pour inviter tout le groupe en un clic.
- **Run ouverte aux amis** (43.14) : une run perso peut s'ouvrir à tous les amis du propriétaire, avec un nombre de
  places facultatif ; « Parties de tes amis » les liste.
- **Duel hebdo entre amis** (43.15) : défier des amis sur l'hebdo de la semaine (3 duels par semaine au plus) ; le
  meilleur temps à l'objectif gagne, une égalité ne désigne pas de gagnant.
- **Succès sociaux** (43.16) : « Les Goonies » (jouer avec 5 amis différents), « L'Arme fatale » (terminer 3 parties
  avec la même personne), « Il ne peut en rester qu'un » (gagner un duel hebdo).
- **Annonces « cherche joueurs »** (43.17) : une run perso peut s'ouvrir à tous les membres, avec un message ; page
  `/communaute/parties`, expiration après 14 jours sans arrivée, signalement à la modération (le texte signalé est
  conservé).
- **Une seule carte « Faire venir des joueurs »** (43.20) : sur la page d'une run, l'invitation d'amis, le réglage
  « Qui peut rejoindre ? » (tuiles, places réglables avec - et +) et le lien d'invitation sont regroupés dans une
  carte repliable qui résume l'ouverture en cours.

### Modifié

- **Une hebdo compte pour les quêtes une fois terminée** (41.33) : l'objectif « hebdos » demande de terminer l'hebdo,
  pas seulement de la lancer.
- **La notification de déblocage mène à la progression du slot** (40.5).
- **FrankenPHP 1.13.1** (#812) : corrige CVE-2026-78669 (`golang.org/x/net`) et trois CVE de la stdlib Go dans
  l'image `api-web`, toujours sans exclusion Trivy.

### Corrigé

- **L'historique d'un profil ne montre que les parties publiques** (32.22) : une partie dont le récap n'est pas
  public n'y apparaît plus, ni son titre, ni son jeu, ni ses checks.
- **Nom du slot sur la page d'un jeu hebdo** (17.30).
- **Revue de l'epic 43** (43.18, 43.19) : résolution des duels rattrapable avec délai de grâce, places respectées
  sous concurrence, succès sociaux notifiés, blocages respectés dans le fil, présence et suggestions plus justes,
  requêtes de co-participation bornées aux parties du membre.

### Déploiement

- 13 migrations, de `Version20261009100000` à `Version20261010180000`.
- Deux tâches planifiées au worker : expiration des annonces (toutes les heures, à la 10e minute) et résolution des
  duels (toutes les 15 minutes).
- Une fois les migrations passées, activer les succès sociaux (semés inactifs) et notifier leurs attributions :
  `php bin/console community:achievements:recompute --notify --activate=friends_played_5,same_partner_3,weekly_duel_won`

## [0.38.0] - 2026-10-08

Le nom du slot passe en tête des infos de connexion, « Mes parties » s'atteint depuis le menu du compte, et deux
pannes vues en prod sont corrigées : le lancement d'une hebdo qui restait bloqué, et le graphique en direct qui
disparaissait d'une partie async.

### Ajouté

- **Le nom du slot en tête des infos de connexion** (17.29) : sur une hebdo, une partie privée ou un événement, le
  nom à taper dans le client Archipelago vient en premier, en grand, en clair et copiable (un champ par slot, avec
  son jeu, quand on en joue plusieurs). Pour une hebdo, c'est le nom du template tel qu'Archipelago le résout
  (`Player{number}` devient `Player1`). Sur un événement, « Tout copier » commence par lui.
- **« Mes parties » dans le menu du compte** (16.22) : en première position du menu de l'avatar et du menu mobile.

### Modifié

- **Parties en cours en tête de « Mes parties »** (16.22) : les parties rejointes rejoignent les groupes de statut des
  parties créées au lieu d'une section à part en bas de page ; une partie rejointe en cours remonte donc en tête,
  avec un repère « Rejointe ». « Reprendre » reste réservé au propriétaire.
- **api-web sur FrankenPHP 1.13.0** (#780) : plus aucune exclusion dans `.trivyignore`.

### Corrigé

- **Lancement d'une hebdo bloqué sur « launch_failed »** (23.15) : un serveur plus lent qu'une minute à démarrer
  faisait abandonner le site alors que le serveur finissait de démarrer ; chaque clic suivant échouait aussitôt, et
  le serveur tournait sans personne. Le lancement attend désormais aussi longtemps que l'orchestrateur et reprend
  un serveur déjà lancé pour l'entrée : les entrées bloquées se débloquent au premier clic. La cause d'un échec
  est désormais journalisée.
- **Graphique en direct disparu d'une partie async** (32.21) : un jour où l'on n'avait reçu qu'un indice (ou un
  objectif) sans objet trouvé, l'onglet Progression n'affichait plus ni graphique, ni sélecteur de jour, ni
  journal. Seuls les jours avec des objets trouvés forment désormais la pagination.

## [0.37.0] - 2026-10-08

Les succès se rangent en collections et disent où l'on en est ; la boutique se range en rayons et s'essaie sur tout
son profil. Correctif de sécurité Next.js.

### Ajouté

- **Collections de succès** (30.52) : une collection (nom, description, image) regroupe des succès, et la compléter
  rapporte une récompense une seule fois (un cosmétique, des pelles, ou les deux), avec une notification
  « Collection complète ». Le catalogue d'un joueur se lit par collection avec sa progression, le profil montre les
  trois plus avancées. Une collection secrète reste cachée (elle, ses succès et leur compte) jusqu'au premier de ses
  succès débloqué.
- **Où j'en suis d'un succès** (30.53) : un clic sur un succès ouvre sa fiche. Sur son propre profil, le membre voit
  l'avancement de chaque condition (valeur, cible, barre), calculé seulement à l'ouverture. Les autres ne voient pas
  ces chiffres. Un succès donné par l'équipe le dit (« Attribué par l'équipe »).
- **Rayons de la boutique** (41.31) : cadres, bannières, titres et couleurs de pseudo chacun dans son rayon, avec des
  pastilles pour n'en garder qu'un (le rayon est dans l'adresse) ; « En promo » se combine au rayon.

### Modifié

- **Admin des succès** (30.51) : la liste se range par glisser-déposer (aussi d'une collection à l'autre), se filtre
  et se cherche ; chaque succès montre ses critères en pastilles et le nombre de membres qui l'ont ; la règle se
  modifie en arbre dans un panneau latéral.
- **Fiche d'un succès** (30.54) : barres lisibles, progression globale en tête, conditions écrites en phrases
  (« Jouer 10 parties », « Ne pas … ») ; l'« En clair » de l'admin parle de la même façon.
- **Essayer un cosmétique** (41.32) : l'aperçu montre tout l'en-tête du profil (bannière, cadre, pseudo, titre), avec
  « Avant / Avec l'objet ».
- **Explications techniques à la demande** (33.28) : les longues explications passent derrière un bouton « i » qui
  ouvre un panneau flottant.
- Accueil : contraste et libellés relevés par Lighthouse ; le pied de page tient de nouveau sur une ligne.

### Sécurité

- Next.js 16.3.8 (GHSA-cjq9-62q9-8jv4).

### Déploiement

- Pas de nouvelle variable.
- Après déploiement : créer la collection « Re:Zero » depuis l'admin des succès et y ranger « Je t'aime, je t'aime,
  je t'aime… ».

### Migrations

- `Version20261008090000` : collections de succès, leurs complétions, `collection_id` sur les succès.
- `Version20261008100000` : `community_achievement_grant.by_team`.

## [0.36.0] - 2026-10-07

Un nouvel accueil pensé pour qui découvre Archipelago, et le Discord mis en avant partout où il sert.

### Ajouté

- **Nouvel accueil** (34.9) : le hero est conservé, avec « Je commence » et les pastilles « en ce moment » (runs
  hebdos ouvertes, prochaine LAN). Suivent le concept du multiworld expliqué sur trois jeux, la première partie en
  trois étapes, les runs hebdos de la semaine et les quêtes, les LAN (la prochaine, ou la dernière et la progression
  des éditions), les récaps récents, la communauté en chiffres, l'association et les actualités. Chaque section se
  replie quand elle n'a rien de réel à montrer.
- **Le Discord mis en avant** (30.50) : un bouton dans l'en-tête avec les membres en ligne, un encart en bas du menu
  mobile, et des appels au bon moment (page d'un événement, après une inscription, sous le lien d'invitation d'une
  partie). Les chiffres viennent de Discord, relus toutes les cinq minutes.

### Modifié

- « Événements » quitte la barre de navigation sur ordinateur (le menu mobile le garde) et rejoint le pied de page.

### Déploiement

- Rien de particulier : pas de nouvelle variable, pas de migration.
- Image archipelago `0.17.1` (publiée le même jour) : les noms d'items du suivi des slots sont lus dans le jeu de
  leur destinataire (des items Minecraft s'affichaient sous des noms de Buckshot Roulette). Indépendante du site.

### Migrations

- Aucune.

## [0.35.0] - 2026-10-07

Des notifications qui se lisent d'un coup d'œil, et un critère de succès qui ne compte que ce que les autres joueurs
nous envoient.

### Ajouté

- **Notifications mises en forme** (30.48) : chaque notification de la cloche a un visuel (avatar avec son cadre,
  image du succès, miniature du cosmétique gagné, icône colorée), une étiquette de famille en couleur, les noms en
  gras, une ligne de détail et le montant de pelles en pastille. Une demande d'ami s'accepte ou se refuse depuis la
  cloche, un cosmétique gagné se porte en un clic. Les notifications sont rangées par période (Aujourd'hui, Hier,
  Cette semaine, Plus ancien) et les kudos d'une même journée regroupés.
- **Critère « Items reçus d'autres joueurs »** (30.49) : pour les succès, les items reçus dans un slot que l'on joue,
  envoyés par un slot que l'on ne joue pas (ni le même, ni un autre des siens). Les releases et les collects ne
  comptent pas : un slot garde désormais l'heure de sa release et de son collect. Le compteur part du 26 juillet
  2026, date depuis laquelle les items sont enregistrés un par un.

### Déploiement

- Rien de particulier : pas de nouvelle variable, services inchangés.

### Migrations

- `Version20261007180000` (heure de release et de collect des slots).

## [0.34.0] - 2026-10-07

Les cosmétiques prennent du relief : des titres à rareté, des cosmétiques gagnés par les succès et les quêtes, une
page pour voir toute la collection, et des cadres vidéo qui peuvent passer devant la photo.

### Ajouté

- **Un vrai design pour les titres** (41.27) : rareté (commun, rare, épique, légendaire) et icône choisies par
  l'admin ; légendaire en or avec halo et reflet en diagonale. Le titre s'affiche sur le profil (avec une infobulle :
  rareté et origine) et en version compacte sur les cartes, les commentaires et le classement.
- **Cosmétiques en récompense** (41.28) : nouvel accès « Récompense » pour les cadres, bannières et titres. Un succès
  ou une quête peut donner un cosmétique (cadre, bannière, titre ou couleur de pseudo), avec une notification ; les
  membres qui ont déjà le succès le reçoivent quand l'admin l'ajoute. Chaque cosmétique possédé garde son origine.
- **Ma collection** (41.29) : `/compte/collection` montre tous les cosmétiques du site, ceux obtenus et comment
  obtenir les autres (succès, quêtes, boutique, statut), avec progression et filtres.
- **Calque d'ombre des cadres vidéo** (41.30) : un cadre téléversé peut porter une ombre (vidéo noir sur blanc, WebM et
  MP4) posée sous sa lumière, pour que ses formes passent devant la photo. Ajout, remplacement et retrait depuis
  Admin > Cadres.

### Modifié

- L'avatar du menu déroulé du compte est animé comme celui de la barre de navigation.
- Le formulaire d'ajout d'un cadre ne mentionne plus l'interdiction des visuels générés par IA.
- Dépendances : msw 3 (tests), et mises à jour mineures npm.

### Déploiement

- Rien de particulier : pas de nouvelle variable, services inchangés.

### Migrations

- `Version20261007120000` (rareté et icône des titres), `Version20261007140000` (origine des cosmétiques possédés,
  cosmétiques des succès et des quêtes), `Version20261007160000` (ombre des cadres vidéo).

## [0.33.0] - 2026-10-07

Le suivi des slots tient sur les grosses parties : un seul démon de calcul par partie, jamais attendu, jamais
désynchronisé ; et les quêtes de la semaine s'annoncent sur Discord par le bot du site, aussi à la main.

### Ajouté

- **Annonce des quêtes par le bot, et à la main** (41.26) : l'annonce de la semaine est postée par le bot du site
  dans un salon, un message par semaine (une nouvelle annonce le met à jour, ou le reposte s'il a été supprimé).
  Bouton « Annoncer sur Discord » sur la semaine en cours (Quêtes hebdo > Semaines) et commande
  `php bin/console app:quests:announce-discord [semaine]`.

### Corrigé

- **Suivi des slots sur une grosse partie** (17.28) : plus de faux « Impossible de contacter l'API » ni de
  `{ready, cached, player}` renvoyé à chaque « Réessayer ». Un démarrage du démon de suivi abandonné laissait sa ligne
  « prêt » dans le flux, lue ensuite comme résultat et gardée en cache jusqu'au prochain check du slot.
- **Moins de CPU et de mémoire** (17.28) : un seul démon de suivi par partie au lieu d'un par slot, chacun
  régénérant tout le multiworld ; fermé après 30 minutes sans requête.
- **Calcul sans attente** (17.28) : pendant le démarrage du suivi, la page affiche « calcul en cours » (ou le
  dernier résultat) et reçoit le résultat en direct dès qu'il est prêt.

### Déploiement

- **Ordre** : image archipelago `0.17.0`, puis ce site, puis le bridge `0.14.0` (il exige les deux).
- Nouvelle variable `DISCORD_QUESTS_CHANNEL_ID` (identifiant du salon des quêtes ; vide : pas d'annonce Discord). Le
  bot (`DISCORD_BOT_TOKEN`) doit pouvoir y envoyer des messages et intégrer des liens.
- `DISCORD_QUESTS_WEBHOOK_URL` (0.32.0) est retirée.

### Migrations

- Aucune.

## [0.32.0] - 2026-10-06

Des quêtes de la semaine écrites par l'équipe, avec un coffre, une annonce le lundi (aussi sur Discord) et des
succès ; des premiers pas récompensés pour les nouveaux ; de nouvelles dépenses de pelles (titres et couleurs de
pseudo) ; et le site s'installe comme une application, ce qui ouvre les notifications sur iPhone.

### Ajouté

- **Quêtes de la semaine configurables** (41.15) : l'équipe écrit ses types de quêtes (1 à 5 objectifs chacun),
  tirés au hasard chaque semaine ou placés à la main sur une semaine précise. Page admin « Quêtes hebdo » en deux
  onglets, Semaines et Types de quêtes ; barres de progression dans le portefeuille.
- **Coffre de la semaine et statistiques** (41.16) : un bonus pour qui fait toutes les quêtes, et ce que les quêtes
  ont payé, semaine par semaine.
- **Annonce du lundi, historique et série** (41.17) : une notification aux joueurs récents quand les quêtes sortent,
  les 4 semaines précédentes dans le portefeuille.
- **Tirage plus malin et objectifs ciblés** (41.18) : poids par quête, pas les mêmes quêtes deux semaines de suite,
  objectifs visant un jeu ou un événement.
- **Paiement toutes les 5 minutes** (41.19) au lieu de chaque heure, et les checks des hebdos comptés au fil de la
  partie.
- **Six succès de quêtes** (41.20).
- **Quêtes en cours et historique séparés** dans le portefeuille (41.21).
- **Titres de profil achetables** (41.22) : l'équipe écrit les titres (page `/admin/titres`), la boutique en vend,
  le membre en porte un sur son profil.
- **Couleur de pseudo achetable** (41.23) : 8 couleurs en boutique ; la couleur de rareté d'un adhérent ou d'un
  admin passe avant, sauf « Pseudo à titre » décoché.
- **Quêtes annoncées sur Discord** (41.24) : l'annonce du lundi est aussi postée dans un salon, par webhook.
- **Quêtes d'accueil** (41.25) : cinq premiers pas payés une fois (lier Discord, premier check, première hebdo,
  jouer avec un autre membre, premier goal), pour les comptes créés à partir de cette version.
- **Site installable** (40.4) : manifeste et icônes ; une fois ajouté à l'écran d'accueil, un iPhone reçoit les
  notifications push.

### Corrigé

- Plus de faux « Tu n'es plus bloqué » au redémarrage d'un serveur de partie (40.3).
- Une semaine atteinte sans quête tirable n'est plus figée vide (41.15).
- Une tentative hebdo ne recevait son total de checks qu'à son goal (41.19).
- Dépendances : `source-map-js` >= 1.2.2, `sharp` >= 0.35.5, `@modelcontextprotocol/sdk` >= 1.31.0
  (GHSA-6qxp-vccf-f47h, via `shadcn`).

### Déploiement

- Nouvelle variable `DISCORD_QUESTS_WEBHOOK_URL` (vide par défaut : rien n'est posté sur Discord).
- La tâche des quêtes du worker passe d'une fois par heure à toutes les 5 minutes (aucune action).

### Migrations

- `Version20261005200000` : tables `quest_definition`, `quest_week_entry`, `quest_week_draw`, `wallet_setting` ;
  reprend les trois quêtes de 41.6.
- `Version20261006100000` : colonne `quest_definition.draw_weight`.
- `Version20261006120000` : les six succès de quêtes.
- `Version20261006140000` : table `profile_title`, colonne `community_profile.title_key`.
- `Version20261006160000` : colonne `community_profile.name_color`.
- `Version20261006180000` : réglage `welcome_quests_since` (date du déploiement : pas d'arriéré pour les anciens
  comptes).

## [0.31.0] - 2026-10-05

Une boutique qui donne envie, avec ses promotions, un onglet « Soutenir ArchiLAN », des modales de confirmation
partout, et une admin plus lisible : fiche utilisateur en onglets, contributions en liste et page de détail.

### Ajouté

- **Une boutique qui donne envie** (41.12) : la boutique se trouve depuis le menu, on essaie un cosmétique sur son
  propre profil avant de payer, et on voit ce qu'on peut se permettre. Côté admin, les articles se gèrent en voyant
  ce qui se vend : modifier, mettre en pause ou supprimer.
- **Promotions temporaires** (41.14) : un prix promo par article avec une date de début et de fin, affiché en prix
  barré avec badge et compte à rebours, un filtre « En promo », et un bandeau d'annonce de la boutique.
- **Onglet « Soutenir ArchiLAN »** (41.13) : adhésion, don et articles au même endroit ; `/adhesion` redirige vers
  lui.
- **Archiver une partie** (16.21) : chacun range ses parties terminées dans sa propre liste, et peut les en
  ressortir. L'ancien bouton « Archiver » devient « Annuler la partie ».
- **Fiche utilisateur admin en onglets** (36.8), l'onglet actif est gardé dans l'adresse ; **onglet Jeu et pelles
  lisible** (36.9) : runs et parties dans une seule liste filtrée et paginée, avec leurs jeux.
- **Modales de confirmation partout** (39.14, 39.15) : plus aucun popup du navigateur, des modales avec icône et
  récapitulatif chiffré.
- **Contributions tutoriels en liste et page de détail** (39.16) : une ligne par contribution, et une page par
  contribution avec la comparaison étape par étape et les décisions.
- **Éditeur de jeu** (11.7) : les onglets Notes, APWorld et Tutoriel sont mis en avant quand quelque chose y attend
  l'admin.

### Corrigé

- Les statistiques admin se chargent aussi derrière un bloqueur de pub (42.4).
- Corrections front transverses (33.27) : une requête en échec est refaite, navigations par le routeur, modales de
  la run.

### Déploiement

- Nouvelle variable `HELLOASSO_DONATION_FORM_SLUG` (vide par défaut : pas de bouton de don).

### Migrations

- `Version20261005120000` : table `personal_run_archive` (création, sans données).
- `Version20261005140000` : colonnes de promotion sur `shop_item`, table `shop_announcement` (sans données).

## [0.30.0] - 2026-10-03

Les bannières de profil se gèrent depuis l'admin, fixes ou animées, comme les cadres vidéo.

### Ajouté

- **Bannières gérées par l'admin** (41.11) : page « Bannières » de l'admin pour ajouter une bannière fixe (image WebP
  ou JPEG, 3 à 6 fois plus large que haute) ou animée (la même image plus une vidéo bouclée en WebM et en MP4),
  choisir à qui elle est ouverte (tout le monde, adhérents, admins, boutique), la retirer ou la rétablir. Les
  bannières existantes se règlent de la même façon ; la bannière par défaut reste ouverte à tous. Une bannière
  « boutique » se met ensuite en vente dans la page Boutique. Une bannière animée montre son image seule à qui
  limite les animations.

### Corrigé

- Un cadre ou une bannière déjà porté n'est plus revérifié quand on enregistre son profil sans le changer : un membre
  dont l'adhésion a expiré n'était plus bloqué par un cadre réservé aux adhérents.

### Migrations

- `Version20261003210000` : table `profile_banner` (création, sans données).

## [0.29.0] - 2026-10-03

Les pelles arrivent dans les hebdos et sur la fiche de slot des événements, et les cadres vidéo d'avatar se gèrent
depuis l'admin.

### Ajouté

- **Indices contre pelles dans les hebdos** (41.8) : la fiche de slot d'une hebdo propose l'achat d'un indice en
  pelles en or quand l'hebdo le permet (réglage du profil hebdo, surchargeable par modèle), pendant une tentative en
  cours.
- **Fiche de slot des joueurs d'événement** (41.9) : la fiche des runs privées sert aussi aux joueurs d'un
  événement (checks, objets, indices en points et en pelles, celles de l'événement d'abord, primes). Leurs cartes de
  progression sur la page de session ouvrent leur fiche.
- **Cadres vidéo gérés par l'admin** (41.10) : page « Cadres » de l'admin pour ajouter un cadre vidéo à partir de
  ses quatre fichiers préparés (WebM, MP4, aperçu et image fixe WebP 512 x 512), choisir à qui il est ouvert (tout
  le monde, adhérents, admins, boutique), le renommer, l'ordonner, le retirer ou le rétablir. Les Légendaires
  existants s'ouvrent de la même façon. Un cadre « boutique » se met ensuite en vente dans la page Boutique.

### Migrations

- `Version20261003200000` : table `avatar_frame` (création, sans données).

## [0.28.0] - 2026-10-03

Les Pelles, monnaie du site : un portefeuille, des pelles d'événement, des indices et des primes payés en pelles,
des quêtes de la semaine et une boutique. Une vraie page de statistiques pour l'admin, et les jeux désactivés qui
disparaissent des listes.

### Ajouté

- **Les Pelles, monnaie virtuelle d'ArchiLAN** (epic 41). Pas d'argent réel : elles se gagnent en jouant et en
  aidant l'association, et se dépensent sur le site. Deux sortes : les pelles en or, permanentes, et les pelles
  d'événement, valables pendant un événement. Tout le monde part de zéro.
  - **Portefeuille** (41.1) : « Mon portefeuille » dans l'espace membre (soldes, historique paginé), solde en or
    dans le menu du compte ; l'admin crédite ou débite un membre depuis sa fiche (motif obligatoire, tracé dans le
    journal de la fiche, jamais sur son propre compte).
  - **Pelles d'événement** (41.2) : page « Pelles » d'un événement pour en distribuer à tous les inscrits ou à une
    sélection ; à la fin de l'événement, 10 % des pelles restantes passent en or, le reste disparaît.
  - **Indices contre pelles** (41.3) : sur la fiche de slot d'une run privée, un indice d'objet ou de lieu
    s'achète en pelles (celles de l'événement d'abord), remboursé s'il n'a pas pu être donné.
  - **Primes sur les objets** (41.4) : un joueur offre des pelles à qui lui enverra un objet ; le propriétaire du
    slot qui l'envoie reçoit 90 % de la prime. Rien n'est versé pour un objet envoyé à soi-même ou après un
    release, un collect ou un goal ; la prime est alors rendue, comme à la fin de la partie.
  - **Contributions validées** (41.5) : l'admin choisit les pelles de l'auteur en validant un tutoriel.
  - **Quêtes de la semaine** (41.6) : atteindre un goal (40), jouer avec quelqu'un de nouveau (30), faire une hebdo
    (30), 100 pelles par semaine au plus, comptées sur des parties réellement jouées.
  - **Boutique** (41.7) : achat de cadres et de bannières en pelles en or, mise en vente par l'admin (prix, période
    pour un objet saisonnier). Elle ouvre vide : ses articles seront dessinés par des membres.
- **Page de statistiques admin** (epic 42) : `/admin/statistiques`, sur 4 semaines, 12 semaines ou 12 mois, chaque
  chiffre comparé à la période précédente. Sections Communauté (comptes, membres actifs, adhésions, amitiés,
  succès), Parties (runs, sessions d'événement, hebdos, goals, jeux les plus joués), Événements (inscriptions,
  annulations, recettes HelloAsso, remplissage) et Pelles (circulation).
- **Version candidate d'apworld à valider** (story 38.14) : une mise à jour d'apworld peut attendre l'accord d'un
  admin avant de remplacer la version en ligne, et se tester avec un YAML avant.
- **Repère « note interne »** dans la liste admin des jeux (story 11.6), avec le début de la note au survol.

### Modifié

- **Les jeux désactivés disparaissent des listes** (story 11.5) : catalogue, couplage Steam, sélecteurs
  d'inscription et de partie privée, favoris. Ils restent dans l'historique des parties et sur leur page, accessible
  par lien avec un bandeau. Les hebdos d'un jeu désactivé ne sont plus générées ni lancées.
- **`/admin/pelles` redirige vers la section Pelles des statistiques.**

### Sécurité

- **Audit des dépendances du front** : l'avis `braces` GHSA-vfj7-8cjw-p6xm, publié sans correctif et présent
  seulement dans l'outillage de lint (jamais livré), est ignoré par `pnpm audit` jusqu'à ce qu'un correctif sorte.

### Notes de déploiement

- **Migrations** : `Version20261002140000` (validation d'une version candidate), `Version20261003100000`
  (registre des pelles), `Version20261003150000` (primes), `Version20261003170000` (boutique).
- **Tâches planifiées** ajoutées au worker : fin des pelles d'événement (:50), remboursement des primes des parties
  terminées (:55), paiement des quêtes (:40), toutes horaires.
- **Réglages de partie** : indices contre pelles et primes sont désactivés par défaut sur les trois profils ; à
  activer dans `/admin/sessions/config` (hebdos, événements, privées) ou par partie.
- Services inchangés : `archipelago` `v0.16.5`, `orchestrateur` `v0.20.0`, `bridge` `v0.13.0`.

## [0.27.1] - 2026-10-02

Correctif : les parties redeviennent joignables.

### Corrigé

- **Plus aucune partie joignable depuis la v0.26.0.** La configuration des parties envoyée à Traefik contenait
  `"http/1.1"` (option ALPN de la story 37.9, correctif Firefox), que l'API écrivait `"http\/1.1"`. Traefik lit
  cette configuration en YAML, qui refuse cet échappement : il gardait sa dernière configuration valide et ne
  routait plus aucune partie lancée ensuite. L'API n'échappe plus les `/` (#689).

### Notes de déploiement

- **Image `api-web`** à mettre à jour. Aucune migration. Traefik reprend la configuration en 5 secondes, sans
  redémarrage.

## [0.27.0] - 2026-10-02

La photo de profil et son cadre, partout sur le site.

### Modifié

- **La photo de profil et son cadre, partout** (story 30.47). La photo d'un membre a désormais la même forme
  partout, le carré arrondi de la page de profil, et porte son cadre d'avatar : annuaire, communauté, classements,
  amis, commentaires, succès, parties privées, espace membre et menu du compte. Sans photo, les mêmes initiales sur
  le même dégradé partout. Le cadre s'anime en permanence sur le profil et dans la barre de navigation, au survol
  ailleurs ; jamais sous « réduire les animations ». La fenêtre de recadrage de la photo découpe aussi en carré
  arrondi.

### Notes de déploiement

- Aucune migration. Services inchangés : `archipelago` `v0.16.5`, `orchestrateur` `v0.20.0`, `bridge` `v0.13.0`.

## [0.26.1] - 2026-10-02

Correctif de sécurité : l'image `api-worker` de la v0.26.0 n'avait pas pu être publiée.

### Sécurité

- **`pcre2` mis à jour dans les images de l'API** (CVE-2026-103111, faille HIGH d'écriture hors limites via une
  expression régulière forgée, corrigée en 10.49-r0 dans Alpine). Le scan Trivy bloquait la publication de
  l'image `api-worker` : ses couches système sont reconstruites (et celles d'`api-web` par précaution).

### Notes de déploiement

- Déployer `api-worker` `0.26.1` avec le reste de la v0.26.x (l'image `0.26.0` du worker n'existe pas).
- Aucune migration en plus de la v0.26.0. Services inchangés.

## [0.26.0] - 2026-10-02

Des cadres d'avatar légendaires en vidéo, un sélecteur de cadres repensé, un statut « En jeu » qui suit le jeu
auquel on joue vraiment, et les parties privées qui gardent leur port.

### Ajouté

- **Cadres d'avatar légendaires** (story 30.46). Sept cadres animés en vidéo : Feu, Électrique, Flammes
  spectrales, Magma, Runes arcaniques, Portail cosmique et Glitch. L'effet se pose sur la photo et déborde autour
  (sur la bannière pour la page de profil) ; sous « réduire les animations », seule une image fixe s'affiche.
  Réservés aux admins pour commencer : un compte qui n'est plus admin ne montre plus son cadre légendaire, qui
  revient avec le statut.
- **Port réservé par partie** (story 17.27, orchestrateur `v0.20.0`). Une partie mise en pause ou relancée après
  un plantage garde son port (donc son adresse) jusqu'à 14 jours après la pause, au lieu d'en changer à chaque
  reprise. Si le pool manque de ports, c'est la plus ancienne partie en pause qui rend le sien ; une partie en
  cours ne perd jamais le sien. Réglable via `PORT_RESERVATION_TTL` (orchestrateur).

### Modifié

- **Choix du cadre d'avatar dans une fenêtre dédiée** (story 30.46). La carte « Photo de profil et cadre » montre
  la photo sur sa propre bannière, comme sur le profil ; « Changer le cadre » ouvre une fenêtre avec toutes les
  cartes alignées sur sa photo, regroupées par catégorie (Couleurs, Néon, Effets, Légendaires) et un grand aperçu.
  « Appliquer » essaie le cadre, « Enregistrer » le valide.
- **Statut « En jeu » basé sur le dernier check** (story 30.45) : quand on joue à plusieurs jeux en même temps,
  le profil affiche celui qui vient de recevoir un check (d'abord ses propres slots, puis ceux où l'on est
  co-joueur), et plus du tout un jeu sans activité depuis 30 minutes.

### Corrigé

- **Firefox se connecte aux parties** (story 37.9) : les ports de run n'annoncent plus HTTP/2, que le serveur
  Archipelago ne comprend pas ; le reste du site garde HTTP/2.
- **Aperçu de la bannière à la hauteur du profil** dans la personnalisation (story 30.43).

### Notes de déploiement

- **Migration** : `Version20261002100000` (date du dernier check de chaque slot).
- **Configuration Traefik des runs** régénérée par l'API (option TLS `ap-runs`, story 37.9) : rien à faire
  à la main, la nouvelle version de l'API la produit.
- **Orchestrateur `v0.20.0`** requis pour le port réservé (story 17.27), déjà publié.
- Services : `archipelago` `v0.16.5`, `orchestrateur` `v0.20.0`, `bridge` `v0.13.0`.

## [0.25.0] - 2026-10-01

Des profils qui se personnalisent vraiment : image de bannière et photo à soi (GIF pour les admins), cadrées au
choix, bannière prédéfinie posée par-dessus, et un pseudo à titre pour les admins et les adhérents.

### Ajouté

- **Image de bannière et photo personnalisées** (story 30.40). Les adhérents et les admins importent leur propre
  image de bannière ; tout membre peut importer sa photo. Le GIF est réservé aux admins (animation uniquement en
  GIF). Tout se décide à l'affichage selon le statut du moment, sans rien effacer : un GIF se fige sur sa première
  image quand le compte n'est plus admin, l'image de bannière disparaît pour qui n'est plus ni adhérent ni admin,
  et tout revient avec le statut.
- **Bannière prédéfinie superposée à l'image** (story 30.41) : la bannière choisie (dégradé, taches, texture) se
  pose en transparence sur l'image de bannière, avec un curseur d'intensité de 0 à 100 %.
- **Cadrage des images** (story 30.43). Une fenêtre de cadrage s'ouvre après l'import (et via « Recadrer ») :
  on déplace l'image à la souris, au doigt ou au clavier et on zoome, dans la forme finale (rond ou bandeau).
  Rien n'est découpé, un GIF reste animé ; le cadrage s'applique partout où l'image s'affiche.
- **Pseudo à titre** (story 30.44). Sur la page de profil, le titre en grand au-dessus du pseudo avec son
  emblème : « Administrateur » en orange-or légendaire, « Adhérent ArchiLAN » en platine, pseudo aux mêmes
  couleurs avec des braises. Sur les cartes de la communauté, l'emblème devant le pseudo et une lueur au survol.
  Lu à l'affichage selon le statut, désactivable dans la personnalisation (« Pseudo à titre »).

### Modifié

- **Photo animée seulement sur le profil** (story 30.42) : ailleurs (annuaire, commentaires, classements,
  parties privées, menu du compte...), la photo GIF d'un admin montre sa première image et ne s'anime qu'au
  survol, jamais sous « réduire les animations ».
- **Bannière de la page de profil plus haute** (160 px sur téléphone, 224 px au-delà).

### Notes de déploiement

- **Migrations** : `Version20260930100000` (images personnalisées), `Version20260930140000` (intensité de la
  bannière), `Version20260930180000` (cadrage), `Version20260930200000` et `Version20260930210000` (pseudo à
  titre).
- **Image `api-web`** reconstruite avec l'extension `gd` (première image des GIF, extraite à l'import).
- Services inchangés : `archipelago` `v0.16.5`, `orchestrateur` `v0.19.0`, `bridge` `v0.13.0`.

## [0.24.0] - 2026-09-30

Notification quand on sort d'un BK en partie privée, jusque dans le navigateur même site fermé, et une
administration plus lisible : modération sur deux pages avec des filtres clairs, fiche utilisateur aérée.

### Ajouté

- **Sortie d'un BK notifiée** (story 40.1). Dans une partie privée, un joueur resté bloqué au moins 2 minutes
  (aucun check atteignable) est prévenu dès qu'un check redevient faisable : « Tu n'es plus bloqué dans « Titre »
  (Slot) : N checks accessibles », avec ses co-joueurs, une seule fois par blocage. Tout part de l'état que le
  bridge envoie déjà ; un redémarrage de partie ne produit pas de fausse alerte.
- **Notifications push du navigateur** (story 40.2). Nouvelle section « Notifications » dans l'espace membre :
  on les active appareil par appareil, et la notification arrive en popup système même site fermé (pour
  l'instant la sortie de BK). Sur iPhone et iPad, iOS les réserve aux sites installés comme une application : pas
  encore disponible.

### Modifié

- **Modération sur deux pages** (stories 39.12 et 39.13). Signalements et contributions tutoriels ont chacun leur
  page et leur entrée dans une section « Modération » du menu admin, avec le nombre en attente ; l'ancienne
  adresse redirige vers la bonne page. Recherche, statut, filtres et tri en une barre, avec des listes
  déroulantes aux couleurs du site ; les filtres actifs sont mis en évidence et gardés dans l'adresse de la page
  (recharger ou partager le lien redonne la même vue).
- **Fiche utilisateur admin aérée** (story 36.7) : marges et largeur bornée, en-tête avec sommaire des volets,
  volets nettement séparés, moins de cartes imbriquées.
- **Confirmations en fenêtre sur la santé des apworlds** (story 38.13) : « Ignorer » un incident et « Forcer »
  une version candidate ouvrent une fenêtre au lieu d'un bloc déplié dans la carte.

### Corrigé

- **Espace membre et profil public sur téléphone** (#652) : texte aligné dans les cartes de `/compte`, flèche du
  menu décollée de la bordure ; sur le profil, le pseudo et les tuiles de stats ne sortent plus de la carte.

### Notes de déploiement

- **Migrations** : `Version20260929100000` (épisodes de BK), `Version20260929140000` (abonnements push).
- **Notifications push** : générer la paire de clés VAPID **une seule fois**, dans le conteneur `api-web` :
  `php bin/console app:web-push:generate-keys`, puis renseigner dans `envs/api.env`
  `WEB_PUSH_VAPID_PUBLIC_KEY`, `WEB_PUSH_VAPID_PRIVATE_KEY` et `WEB_PUSH_SUBJECT` (voir
  `envs/api.env.example`). Sans elles, le push est simplement coupé ; une nouvelle paire désinscrit tous les
  appareils.
- **Image worker** reconstruite (extension `bcmath` pour la cryptographie du push).
- Services inchangés : `archipelago` `v0.16.5`, `orchestrateur` `v0.19.0`, `bridge` `v0.13.0`.

## [0.23.0] - 2026-09-29

Écrans de modération repensés autour de fenêtres dédiées, note interne sur un membre, et espace membre enfin
utilisable sur téléphone.

### Ajouté

- **Note de modération interne** (story 39.10). Nouvelle action « Note interne » sur la fiche admin : consignée
  dans l'historique et dans le post du membre sur le forum staff, sans le prévenir (ni notification, ni message
  privé) et sans effet sur son accès. Une note seule n'ouvre pas au membre la section « Contacter la
  modération ».

### Modifié

- **Refonte des écrans de modération** (story 39.11). Une seule fenêtre de sanction (avertir, suspendre,
  bannir, lever, note interne), ouverte depuis l'onglet Signalements comme depuis la fiche admin, qui affiche le
  refus du serveur au lieu de l'ignorer. Comptes à examiner et signalements en listes à plat, historique d'un
  compte dans un panneau latéral. Masquer un commentaire et approuver une contribution demandent confirmation ;
  le refus d'une contribution se fait dans une fenêtre.
- Mise à jour des dépendances du frontend (#618).

### Corrigé

- **L'espace membre ne défile plus horizontalement sur téléphone** (#648). La carte d'identité en haut de
  `/compte/*` imposait sa largeur à toute la page.

### Notes de déploiement

- Frontend et API seulement : aucune migration, aucune nouvelle variable d'environnement, services inchangés
  (depuis la v0.22.0, seule l'image `archipelago` est passée en `v0.16.5`, correctif GTFO).
- Facultatif : créer l'étiquette « Note » dans le forum staff Discord ; sans elle, le post du membre garde son
  étiquette.

## [0.22.0] - 2026-09-28

Modération synchronisée avec Discord (épic 39), passe de mise à jour des apworlds à la demande, tests de
génération alignés sur le Launcher officiel, et stats plus justes quand un joueur abandonne en cours de partie.

### Ajouté

- **Dossier de modération et forum staff Discord** (stories 39.1 à 39.3). Chaque sanction ouvre ou alimente le
  dossier du membre, reflété par un post dans un forum staff Discord tenu par le bot du projet. Le membre écrit
  à la modération depuis son compte, ou, s'il est banni ou suspendu, depuis la page de connexion (laissez-passer
  de contact : cookie signé d'une heure, limité à cette route). Le staff lui répond depuis la fiche admin : la
  réponse arrive sur le site (notification, fil) et en message privé du bot si son compte Discord est lié.
- **Sanctions appliquées sur Discord** (stories 39.4 à 39.7). Pour un compte Discord lié : message privé du bot
  à chaque sanction, réponses du membre relevées chaque minute, ban du site = ban Discord, suspension =
  exclusion temporaire (prolongée chaque nuit au-delà des 28 jours de Discord), levée = débannissement et fin de
  l'exclusion. Un ban posé directement sur Discord bannit le compte lié sur le site ; un débannissement sur
  Discord lève un ban venu de Discord, jamais un ban du site. Un membre sans compte lié n'est jamais concerné.
- **Passe de mise à jour des apworlds à la demande** (story 38.11) :
  `php bin/console app:check-apworld-updates --submit [--limit=N]` soumet les nouvelles versions au test sans
  attendre la nuit ; `php bin/console app:apworlds:incidents-reconcile` décide aussitôt les candidats testés.
- **Avertissement sur un test de génération réussi** (story 38.12). Un apworld dont certains emplacements sont
  inatteignables avec ses options, mais dont la partie reste gagnable, passe désormais son test, comme dans le
  Launcher officiel d'Archipelago. La page admin du jeu affiche les emplacements concernés, à signaler à
  l'auteur de l'apworld.

### Corrigé

- **Un release ou un collect fait par le joueur l'exclut des stats** (story 32.14). Seule la commande admin
  envoyée depuis le site était détectée ; un `!release` ou `!collect` tapé dans le client laissait le slot
  compté. Seul ce slot sort des stats, le reste de la partie reste compté ; un slot qui a atteint son objectif
  avant reste compté.
- **Une tâche planifiée en échec ne fait plus tomber le worker** (#631, #632). Le transport du scheduler tentait
  de relancer la tâche et arrêtait tout le worker, traitement des messages async compris. Une tâche en échec
  part désormais dans `async_failed` et repasse à son prochain créneau.
- **La connexion Discord d'un compte banni ou suspendu ne pose plus de session** ; elle mène au formulaire de
  contact de la modération.

### Notes de déploiement

- **Migrations** : `Version20260927120000`, `Version20260927180000`, `Version20260927220000`,
  `Version20260928090000`, `Version20260928120000`, `Version20260928150000`, `Version20260928180000`.
- **Services** : image `archipelago` `v0.16.4` (test de génération en avertissement), `orchestrateur` `v0.19.0`
  (avertissement sur le verdict), `bridge` `v0.13.0` (joueur des événements release / collect ; facultatif, le
  site lit aussi le texte de l'annonce). Ordre conseillé : archipelago, orchestrateur, puis le site.
- **Modération Discord désactivée par défaut.** Rien n'agit sur Discord tant que `DISCORD_MODERATION_SYNC` vaut
  `0`, même si le jeton du bot et le serveur sont renseignés (ils servent déjà aux rôles). Pour l'activer (voir
  `envs/api.env.example`) :
  1. créer un salon forum staff avec les étiquettes « Avertissement », « Suspension », « Ban », « Levée » et
     renseigner `DISCORD_MODERATION_FORUM_ID` ;
  2. donner au bot : Bannir des membres, Exclure temporairement des membres, Voir les logs du serveur, et, sur le
     forum, voir le salon, créer des posts, envoyer des messages dans les fils, gérer les fils ; son rôle doit
     être au-dessus de ceux des membres ;
  3. passer `DISCORD_MODERATION_SYNC=1`. Au premier relevé, les bans déjà présents sur le serveur sont montrés
     une fois dans le forum, à décider, et jamais appliqués au site.
- Le worker du scheduler doit tourner (relevé des MP chaque minute, bans toutes les 5 minutes, prolongation des
  exclusions chaque nuit). Un job en échec après ses relances : `php bin/console messenger:failed:show` / `:retry`.
- Le client `archilan/orchestrateur-client` passe en `1.11.0` (dans le lock).

## [0.21.2] - 2026-09-27

Correctif d'infrastructure : les images MinIO ont disparu de Docker Hub.

### Corrigé

- **MinIO se déploie de nouveau.** MinIO ne publie plus d'image communautaire : `minio/minio` et
  `minio/mc` n'existent plus sur Docker Hub, si bien que tout téléchargement échouait, et avec lui
  un `docker compose pull` de déploiement. Les deux fichiers compose utilisent désormais les builds
  communautaires du même code, `pgsty/minio` (épinglé sur `RELEASE.2026-08-04T00-00-00Z`) et
  `pgsty/mc`. Même commande, mêmes identifiants, même volume : les données existantes sont reprises
  telles quelles.
- **L'image `api-web` reste publiable après le 1er octobre.** Quatre exclusions Trivy du binaire
  FrankenPHP expiraient ce jour-là ; FrankenPHP n'a toujours rien publié après la 1.12.7. Elles sont
  repoussées au 10 octobre, comme les trois autres, pour être revues ensemble (#518, #521, #585).

### Notes de déploiement

- **Sauvegarder les buckets MinIO avant la bascule** (par exemple `mc mirror`) : une version plus
  récente de MinIO peut mettre à jour ses métadonnées sur disque, et l'ancienne image n'est plus
  téléchargeable.
- Mettre à jour `docker-compose.prod.yml` sur le serveur, puis, depuis le même dossier (même nom de
  projet Compose, donc même volume) :
  `docker compose -f docker-compose.prod.yml pull minio createbuckets` puis
  `docker compose -f docker-compose.prod.yml up -d minio createbuckets`.
- Aucune migration. Les images `api-web`, `api-worker` et `frontend` ne changent pas de contenu.

## [0.21.1] - 2026-09-27

Correctif : une version d'apworld forcée pendant son test gardait sa dérogation après l'avoir réussi.

### Corrigé

- **Une dérogation se lève quand le test passe.** « Autoriser malgré l'échec » rend un jeu
  sélectionnable malgré un test de génération échoué. Posée sur une version encore en test, par
  exemple en forçant une mise à jour, elle restait après un test réussi : la page affichait
  « Dérogation active » sous « Test de génération réussi », le test tournant du catalogue ne
  retestait plus cette version, et un échec futur aurait été ignoré sans alerte. Le test tournant
  reteste désormais une version dérogée qui a réussi, et le message ne s'affiche plus que sur un test
  échoué.

### Notes de déploiement

- **Orchestrateur `v0.18.2`** : c'est lui qui lève la dérogation quand le test passe. Avec l'API
  seule, les versions dérogées sont retestées mais leur dérogation reste.
- Aucune migration.

## [0.21.0] - 2026-09-27

Les apworlds se surveillent et se mettent à jour tout seuls, sans jamais remplacer une version qui
marche par une version cassée. Les adhésions payées s'appliquent sans intervention, et plusieurs
défauts de lancement et de relance de partie sont corrigés.

### Ajouté

- **Incidents apworld.** Un apworld qui échoue à sa génération par défaut, à l'import ou lors d'une
  vraie génération de joueur avec son YAML par défaut, ouvre un incident qui reste ouvert jusqu'à ce
  que le problème soit réglé. Les admins sont prévenus dans le site et sur le salon Discord du staff,
  qui suit aussi qui s'en occupe et quand c'est réglé.
- **Page « Santé des apworlds ».** Elle liste les incidents en cours, qui s'en occupe et depuis quand,
  et permet de les prendre en charge, de les résoudre ou de les ignorer.
- **Veille quotidienne des versions.** La dernière version de chaque apworld est vérifiée chaque nuit
  (04:00), et une version n'est dite « plus récente » que si elle l'est vraiment.
- **Mise à jour en trois temps.** Une nouvelle version d'apworld, importée à la main ou trouvée par la
  veille, ne devient la version servie aux joueurs qu'après avoir passé le test de génération. Les
  slots des runs pas encore lancées passent à la nouvelle version en gardant leur configuration, et le
  joueur est prévenu si elle n'est plus valable.
- **Test tournant du catalogue.** Chaque nuit (05:00), un petit lot d'apworlds est retesté, en
  commençant par ceux qui n'ont pas encore été testés sur l'image Archipelago actuelle. Chaque
  verdict indique l'image sur laquelle il a été rendu.

### Corrigé

- **Une adhésion payée s'applique sans intervention.** Le webhook HelloAsso était le seul
  déclencheur automatique et abandonnait en silence quand il ne pouvait pas vérifier la commande :
  l'adhésion attendait alors qu'un admin clique sur « Synchroniser HelloAsso ». Une synchronisation
  de secours tourne désormais toutes les heures, et le webhook la déclenche dans tous les cas. Un
  même paiement ne prolonge plus l'adhésion deux fois, une commande remboursée, annulée ou contestée
  n'active plus rien, et l'espace compte affiche « Membre » d'après l'adhésion active.
- **L'adresse de connexion est toujours celle du serveur qui tourne.** Une run hebdo relancée
  affichait le port de son premier lancement, que l'orchestrateur avait pu redonner à une autre
  session. Une session arrêtée, en veille ou plantée ne donne plus d'adresse, et une relance ne
  retombe plus sur l'ancien port.
- **Une seed importée reste suivie après une pause** (avec l'orchestrateur 0.18.1), et une partie
  terminée sur une seed importée peut être supprimée par son propriétaire.
- **Le lien GitHub des jeux est repris du catalogue.** La feuille « Archipelago Games Sheet » est lue
  d'après le nom de ses colonnes, et non plus leur position : sa réorganisation faisait perdre le
  lien, le drapeau 18+ et les notes.

### Notes de déploiement

- **Orchestrateur `v0.18.1` avant l'API** : l'API s'appuie sur le runtime exposé par la `v0.18.0`
  (image des verdicts), et la `v0.18.1` corrige la reprise des ports au redémarrage et le suivi des
  seeds importées après relance.
- **Image Archipelago `v0.16.2`** (suivi exact des parties, dont Hollow Knight) ; la parité de
  préparation du suivi (story 9.55) attend son tag `v0.16.3`.
- **Migrations**, jouées automatiquement par `api-migrations` : `Version20260924120000`
  (`apworld_incident`), `Version20260925120000` (`apworld_candidate`), `Version20260926100000`
  (`game_catalog_sync.apworld_last_checked_at`) et `Version20260926120000` (`apworld_health`).
- **Réglages facultatifs** : `DISCORD_STAFF_WEBHOOK_URL` (alertes d'incident, vide = pas d'alerte
  Discord), `APWORLD_AUTO_UPDATE_BATCH_SIZE` (10 par nuit, 0 coupe la mise à jour automatique),
  `APWORLD_SWEEP_BATCH_SIZE` (25 par nuit).
- **Après déploiement** : rattacher une fois les adhésions payées restées en attente depuis
  `/admin/adhesions/paiements-non-rattaches`, la synchronisation horaire ne rattrapant que les
  nouveaux paiements. Les verdicts existants s'affichent « Image inconnue » jusqu'à leur prochain
  test.

## [0.20.6] - 2026-09-27

Version de republication : la 0.20.5 n'a pas pu publier son image `api-web`, son correctif de
sécurité n'était donc pas déployable.

### Corrigé

- **L'image `api-web` est de nouveau publiable.** Les exclusions Trivy des trois failles Go
  compilées dans le binaire FrankenPHP (x/crypto/ssh et gRPC) ont expiré le 26 septembre et
  bloquaient la publication. L'image ne démarre ni serveur SSH ni serveur gRPC, et FrankenPHP n'a
  rien publié après la 1.12.7 : l'échéance est repoussée au 10 octobre, suivi en #585.

## [0.20.5] - 2026-09-27

Correctif de sécurité : la liste des runs hebdo exposait le serveur de chaque participant.

### Sécurité

- **La liste publique des runs hebdo ne donne plus l'accès au serveur des autres joueurs.**
  `GET /api/v1/weekly-runs/current` est accessible sans connexion et renvoyait, pour chaque
  participant, l'hôte, le port et le mot de passe de son serveur Archipelago : n'importe qui pouvait
  rejoindre la partie hebdo d'un autre joueur et y valider des checks à sa place. La liste des
  participants ne porte plus ces informations ; un joueur ne reçoit que celles de sa propre
  participation. Les mots de passe déjà exposés restent valables tant que les parties en cours
  tournent.

## [0.20.4] - 2026-09-12

Version de republication : la 0.20.3 n'a pas pu publier son image `api-web`, le correctif Starcraft 2
n'était donc pas déployable.

### Corrigé

- **L'image `api-web` est de nouveau publiable.** Une troisième faille du module gRPC compilé dans
  le binaire FrankenPHP est apparue après la 0.20.3 et a bloqué la publication à son tour : un déni
  de service visant les serveurs xDS de gRPC-Go. L'image ne démarre ni serveur gRPC ni plan de
  contrôle xDS - FrankenPHP tourne en autonome derrière Traefik et c'est Symfony qui sert l'API en
  HTTP - et FrankenPHP 1.12.7 reste sa dernière version publiée, donc aucune image corrigée n'existe
  en amont. Une suppression datée, calée sur la même échéance du 26 septembre que les deux entrées
  voisines pour qu'elles soient revues ensemble, débloque la publication ; le suivi reste ouvert
  en #585.

## [0.20.3] - 2026-09-12

Correctif : plus aucune partie comportant un slot Starcraft 2 ne pouvait être générée.

### Corrigé

- **Les listes vides d'un fichier joueur ne sont plus réécrites en dictionnaires.** Le YAML d'un
  slot est relu puis réécrit par l'API avant d'atteindre le générateur, pour y inscrire le nom du
  slot. PHP ne faisant pas la différence entre une liste vide et un dictionnaire vide, cette
  réécriture transformait toute liste vide en `{}`. Starcraft 2 est le premier jeu à en mourir : son
  option « Custom Mission Order » reconnaît une disposition de missions au fait que la valeur soit
  un dictionnaire, si bien qu'un `entry_rules: []` devenu `entry_rules: {}` était pris pour une
  disposition, fusionné avec les réglages globaux de la campagne, puis rejeté par le jeu sur
  `should be instance of 'list'`. Le fichier téléchargé par le joueur était pourtant correct : la
  déformation n'existait que côté serveur, ce qui rendait le diagnostic trompeur. Tout jeu
  imbriquant une liste vide dans une option était exposé ; les listes vides de premier niveau,
  déjà supprimées à l'enregistrement, avaient masqué le problème jusqu'ici.
- **Un dictionnaire légitimement vide reste un dictionnaire.** Le sens inverse compte autant :
  Archipelago refuse un `start_inventory: []` aussi catégoriquement qu'un `entry_rules: {}`.
  Les deux formes sont désormais distinguées de bout en bout, du fichier du joueur jusqu'au
  générateur.

### Sécurité

- **Dépendances frontend signalées par l'audit remises à niveau.** Next.js passe en 16.3.3, qui
  clôt deux exécutions de code à distance sans authentification classées critiques, et sharp en
  0.35.4. Les chaînes transitives `js-yaml` (via eslint et jest) et `@tiptap/core` (via
  l'extension image) sont contraintes par override, selon le mécanisme déjà en place. L'audit ne
  remonte plus aucune faille haute ou critique. Ces avis étaient apparus depuis la 0.20.2 sans
  être vus : les contrôles frontend ne se déclenchent que lorsqu'un fichier frontend change, ce
  qu'aucun correctif de cette version n'avait fait avant le numéro de version lui-même.

## [0.20.2] - 2026-09-05

Version de republication : la 0.20.1 n'a pas pu publier son image `api-web`, le correctif de
synchronisation HelloAsso n'était donc pas déployable.

### Corrigé

- **L'image `api-web` est de nouveau publiable.** Le scan de vulnérabilités qui précède la
  publication refusait l'image sur deux failles des bibliothèques Go compilées dans le binaire
  FrankenPHP : l'une dans le client SSH, l'autre dans gRPC. Ni l'une ni l'autre n'est atteignable
  ici - l'image n'expose aucun serveur SSH et l'API parle HTTP via Symfony - et FrankenPHP 1.12.7
  reste sa dernière version publiée, donc aucune image corrigée n'existe en amont. Deux suppressions
  datées, qui expirent le 26 septembre, débloquent la publication ; le suivi est ouvert en #585.

## [0.20.1] - 2026-09-05

Correctif : la synchronisation des paiements HelloAsso ne repartait plus dès qu'une commande
contenait plusieurs lignes.

### Corrigé

- **Une commande à plusieurs lignes ne bloque plus la synchronisation HelloAsso.** HelloAsso renvoie
  une ligne par article commandé : une adhésion accompagnée d'un don, ou plusieurs billets pris
  ensemble, remontent sous un même numéro de commande. La synchronisation créait alors un
  enregistrement par ligne, se heurtait à l'unicité du numéro de commande et abandonnait tout le
  lot. L'erreur se reproduisant à l'identique à chaque tentative, plus aucune synchronisation du
  formulaire n'aboutissait tant que la commande fautive existait : les adhésions payées depuis le
  21 août n'étaient plus enregistrées. Les lignes d'une même commande sont désormais regroupées
  avant l'enregistrement.
- **Le montant enregistré est celui de la commande entière.** Sur une commande à plusieurs lignes,
  seul le montant de la dernière ligne lue était conservé, ce qui minorait les recettes affichées
  sur le tableau de bord. Les lignes sont maintenant additionnées ; le montant se corrige tout seul
  à la prochaine synchronisation.

## [0.20.0] - 2026-08-28

Les réglages groupés d'un jeu peuvent enfin se choisir dans une liste, même quand l'apworld ne dit
rien de ce qu'ils acceptent.

### Ajouté

- **Un administrateur déclare ce que les réglages groupés acceptent.** Certaines options Archipelago
  rassemblent plusieurs réglages dans un même bloc - vitesse du texte, style de combat, mode des
  boutons - et rien n'oblige un jeu à dire ce que chacun accepte. La plupart ne le disent pas : le
  joueur se retrouvait devant une colonne de champs libres, à devoir savoir de tête qu'un style de
  combat vaut `shift` ou `set`. La page d'administration d'un jeu permet désormais de saisir ces
  valeurs une fois pour toutes, réglage par réglage, et les joueurs obtiennent des listes
  déroulantes. Une case « Liste complète » indique que rien d'autre n'est accepté, ce qui retire
  l'entrée « Autre… » du menu ; sans elle, la saisie libre reste possible. Une valeur déjà
  enregistrée par un joueur est conservée dans tous les cas, y compris si elle sort de la liste :
  une déclaration faite après coup ne réécrit jamais une configuration existante.
- **La déclaration survit aux mises à jour du jeu.** Elle est rangée à part de ce que le fichier de
  jeu raconte de lui-même, si bien qu'un nouveau téléversement ou une ré-introspection actualise
  l'un sans effacer l'autre. Là où les deux se prononcent sur le même réglage, la déclaration
  humaine l'emporte, réglage par réglage : renseigner le style de combat ne masque pas ce que le
  jeu savait dire de la vitesse du texte dans le même bloc. Un bouton rend l'option au fichier de
  jeu.

### Notes de déploiement

- Migration `Version20260828120000` : une colonne `dict_option_values` sur `game`. Jouée
  automatiquement par le service `api-migrations` au démarrage.
- Aucune autre image que celles du monorepo n'est concernée : orchestrateur, archipelago et bridge
  restent où ils sont.

## [0.19.0] - 2026-08-28

Une commande pour rafraîchir l'introspection d'un apworld sans avoir à le re-téléverser.

### Ajouté

- **Ré-introspecter un jeu sans retrouver son fichier.** L'introspection d'un apworld - ce qui donne
  à l'éditeur les types d'options, les bornes des plages numériques et la liste des locations - ne
  tournait qu'une seule fois, au téléversement. Quand l'introspection elle-même évolue, comme en
  `v0.18.0`, les jeux déjà en base gardent donc l'ancienne réponse pour toujours, et le seul recours
  était de remettre la main sur le `.apworld` d'origine pour le téléverser à nouveau - alors que le
  serveur le détient déjà, à l'octet près. `app:games:backfill-option-types --reintrospect` demande
  désormais au serveur de régénérer l'introspection à partir de sa propre copie, puis de la relire.
  `--game=<slug>` limite l'opération à un seul jeu. L'option n'est pas active par défaut : chaque
  ré-introspection lance un conteneur qui charge tout Archipelago, donc un passage sur le catalogue
  entier est long. Un jeu qui échoue est signalé et le balayage continue avec les suivants - le
  serveur laisse alors son introspection précédente intacte, ce qui vaut mieux que de la perdre.

### Notes de déploiement

- Nécessite l'orchestrateur en `0.17.0` : la commande s'appuie sur un point d'entrée qui n'existe
  pas dans les versions antérieures.
- C'est cette commande qui remplace le re-téléversement manuel annoncé dans les notes de la
  `v0.18.0` pour faire apparaître les listes de valeurs de l'éditeur.

## [0.18.0] - 2026-08-28

Trois nouveautés - une pour les administrateurs, une pour la communauté, une pour l'éditeur de
configuration - et une correction d'épinglage sur le déploiement.

### Ajouté

- **Un administrateur peut régler la partie privée d'un autre membre.** Il pouvait déjà l'ouvrir,
  mais l'onglet Réglages n'existait que pour le propriétaire : face à un membre bloqué, il ne
  pouvait que lui demander de corriger lui-même, y compris quand ce membre est précisément celui
  qui n'y arrive pas. Les trois blocs s'ouvrent : surcharge de configuration, seed importée avec
  assignation des slots, et suppression. Les règles d'état ne changent pas - une partie lancée ne
  change pas de seed, une partie active ne se supprime pas, pour l'administrateur comme pour le
  propriétaire. Ce que l'accès en lecture avait fermé reste fermé : lien d'invitation, mot de passe
  de session, journal de génération. Chaque geste est consigné dans le journal d'actions
  administrateur, **rattaché au propriétaire de la partie** et non à l'administrateur : c'est dans
  la fiche du membre qu'on cherchera qui a touché à sa run. Un bandeau prévient l'administrateur
  qu'il intervient chez quelqu'un d'autre et que son action est tracée, parce qu'une interface
  identique à celle du propriétaire invite à oublier de qui est la partie qu'on modifie.
- **Un membre qui diffuse porte un badge Live sur sa carte.** L'annuaire savait dire qu'un membre
  joue, pas qu'il diffuse, alors que le site le fait déjà pour les streams d'une partie. Les membres
  en direct remontent en tête du tri courant - avant la pagination, donc sur l'ensemble des membres
  listables et pas seulement sur la page affichée - et leur carte porte un badge cliquable vers leur
  chaîne. Le badge coexiste avec l'indicateur « en jeu » : diffuser et jouer sont deux choses
  différentes.
- **Un réglage de jeu peut se choisir dans une liste plutôt que se taper de mémoire.** Certaines
  options Archipelago regroupent plusieurs réglages dans un même bloc - vitesse du texte, style de
  combat, mode des boutons - et l'éditeur n'avait que des champs libres à leur offrir : le joueur
  devait savoir de tête que le style de combat accepte `shift` ou `set`. Quand l'apworld déclare
  lui-même les valeurs acceptées, l'éditeur en fait une liste déroulante, et uniquement pour les
  réglages réellement déclarés. La liste garde toujours une entrée « Autre… » : une déclaration
  exacte n'est pas forcément exhaustive, et la fermer transformerait une information juste en
  contrainte fausse. Une valeur déjà enregistrée hors liste est conservée telle quelle, jamais
  ramenée à un défaut. Peu de jeux déclarent ces valeurs aujourd'hui ; ceux qui ne le font pas
  gardent exactement l'éditeur qu'ils avaient.

### Déploiement

- **L'épinglage des images tient maintenant sur celles qui tournent, pas seulement sur celles qui
  sont tirées.** Les exemples de configuration annonçaient « images épinglées, jamais suivies en
  latest » puis laissaient `AP_IMAGE`, `ARCHIPELAGO_GENERATE_IMAGE` et `BRIDGE_IMAGE` en `latest`.
  Or ce sont celles-là que l'orchestrateur instancie à chaque session : le service
  `archipelago-image` du compose ne fait que *tirer* la version épinglée, il ne dit pas laquelle
  sera exécutée. Épingler l'une sans l'autre faisait tourner en production une version
  potentiellement différente de celle qu'on croyait avoir déployée. Les exemples et la
  documentation de déploiement disent désormais la même chose. **Les fichiers `envs/*.env` du
  serveur ne sont pas versionnés : la même correction est à y appliquer à la main.**
- Le dossier `output-run/`, qui ne contient que des artefacts de génération locale, est désormais
  ignoré par git.

## [0.17.4] - 2026-08-28

Correctif : les options valant `on` ou `off` arrivaient à Archipelago en `True` et `False`.

### Corrigé

- **Un réglage `on` / `off` reste ce qu'il est jusqu'à la génération.** L'éditeur écrit le YAML avec
  une bibliothèque qui suit **YAML 1.2**, où `on`, `off`, `yes` et `no` sont des chaînes ordinaires,
  donc écrites sans guillemets. Archipelago le relit avec PyYAML, resté en **YAML 1.1**, où ces
  mêmes mots sont des booléens. Un `battle_scene: on` partait donc d'ici correct et arrivait là-bas
  en `True` - d'où le `ValueError: invalid battle scene: "False"` sur Pokemon Platinum. Le fichier
  était valide des deux côtés : ce sont les deux versions de la norme qui divergent, et c'est nous
  qui écrivons. Ces scalaires sont désormais cités à la sortie, valeurs, clés et éléments de liste,
  ce qui les fait lire comme du texte par les deux versions.

## [0.17.3] - 2026-08-28

Correctif de la v0.17.0 : une partie créée depuis une seed importée ne pouvait pas démarrer.

### Corrigé

- **Un administrateur voit enfin quelque chose sur la vue d'ensemble d'une partie privée.** Tous
  les blocs de cet onglet sont réservés au propriétaire ou aux participants, et la ligne d'état qui
  sert de repli excluait les parties en brouillon et en veille - parce que la carte « mes jeux »
  couvre ces deux cas, pour ceux qui l'ont. Un administrateur n'étant ni l'un ni l'autre, son écran
  était entièrement vide. Il voit désormais l'état de la partie, son nombre de participants, et le
  fait qu'il n'y participe pas.
- **Une partie hébergeant une seed importée démarre enfin.** Le lancement exigeait qu'au moins un
  participant ait déclaré un jeu - ce qui est le fonctionnement normal d'une partie générée ici.
  Mais sur une seed importée personne n'en déclare : les slots viennent de l'archive, c'est tout
  l'intérêt. Le bouton restait donc grisé, et l'API refusait avec `games_required`. Les deux gardes
  reconnaissent désormais une seed importée comme une source de slots légitime. Une partie
  ordinaire, elle, garde son garde-fou.

## [0.17.2] - 2026-08-28

Version de publication : la v0.17.1 n'a livré aucune de ses trois images.

### Sécurité

- **Une advisory OpenSSL bloquait la publication des trois images.** `CVE-2026-14456` (déni de
  service par consommation mémoire non bornée) touche `libcrypto3` et **est corrigée en amont** :
  Alpine publie `3.5.8-r0`, les images embarquaient `3.5.7-r0`. Aucune exemption ici, donc, mais un
  `apk upgrade` qui s'exécute réellement. Les deux images de l'API avaient déjà la ligne, servie
  depuis une couche mise en cache par le workflow ; elle a été modifiée pour forcer la
  reconstruction. L'image du frontend, elle, ne l'avait tout simplement pas : `node:26-alpine`
  servait la version vulnérable et rien ne la mettait à jour. **Sans cette version, aucune image
  `0.17.1` n'existe sur le registre et la prod ne peut pas quitter la 0.17.0.**

## [0.17.1] - 2026-08-28

Correctif de la v0.17.0 : les valeurs nommées d'une option de plage étaient devenues invisibles.

### Corrigé

- **Les valeurs nommées d'une option de plage sont de nouveau visibles et modifiables.** Archipelago
  écrit ce type d'option avec des valeurs nommées à côté de ses nombres - `the_end`, `use_percentage
  _option` - et la v0.17.0 a commencé à les reconnaître pour ce qu'elles sont, ce qui a rendu la
  saisie d'un nombre fixe enfin possible. Mais l'éditeur ne savait dessiner que les lignes numériques
  et les quatre valeurs aléatoires : la valeur nommée disparaissait de l'écran tout en gardant le
  poids du gabarit, et repartait telle quelle dans la configuration enregistrée. Le joueur modifiait
  les nombres, la valeur nommée continuait d'être tirée, et rien à l'écran ne l'expliquait. Elles
  ont désormais leur propre section, avec leur poids éditable. Au passage, les tirages aléatoires
  paramétrés (`random-range-0-360`) souffraient du même angle mort depuis toujours et s'affichent
  eux aussi.

## [0.17.0] - 2026-08-27

Quatre nouveautés autour des parties et des indices, et une correction de fond sur qui est
réellement connecté à un slot.

### Ajouté

- **Un slot peut être joué à plusieurs.** Certains jeux ne se jouent pas seuls : un Minecraft, c'est
  rarement une personne devant son écran, et Archipelago n'a qu'un slot par monde. Jusqu'ici un seul
  des joueurs existait pour la plateforme - les autres n'avaient ni patch, ni indices, ni locations
  d'objets, et ne marquaient aucun point. Le propriétaire d'une partie privée désigne désormais qui
  joue chaque slot, sans limite de nombre, et **tout le monde marque pleinement** : la partie, les
  objectifs et les checks comptent pour chacun, dans l'XP comme au classement et dans les succès. Un
  slot partagé est nommé par tous ses joueurs, et non plus par un seul.
- **Une partie privée peut héberger une seed générée ailleurs.** Une seed faite sur le site
  Archipelago, par un membre en local ou par un autre groupe est un fait accompli : la regénérer
  donnerait un autre multiworld. On peut maintenant l'importer, et l'archive devient la partie -
  aucun YAML n'est demandé, aucune génération n'est lancée. Le créateur assigne les slots de
  l'archive aux participants. Contrepartie dite explicitement par un bandeau : la progression
  détaillée (checks faisables, sphères, détail des objets) n'est pas disponible, car la calculer
  demande les configurations des joueurs, que l'archive ne contient pas. Tout le reste fonctionne :
  progression chiffrée, feed, timeline, indices, fichiers et récap.
- **Les indices se filtrent par priorité et par côté.** Un indice pouvait déjà être classé
  prioritaire, faible ou à éviter, et ce classement remontait au serveur Archipelago - mais tout
  retombait dans la même liste, si bien que sur une partie à quarante indices l'information qu'on
  venait d'y ranger était celle qu'on ne retrouvait plus. Deux filtres s'ajoutent au tri existant et
  se croisent avec lui : la priorité, et le côté - un objet qui vient vers moi, ou un objet caché
  chez moi qu'un autre joueur attend. Rien n'est filtré à l'ouverture.

### Corrigé

- **La présence d'un slot dit enfin qui y joue.** Le paquet d'entrée d'Archipelago liste tous les
  joueurs du multiworld, pas les clients connectés. Le bridge le lisait comme une présence : tous
  les slots passaient « connecté » dès qu'il s'attachait, et seul un départ en retirait un. La
  présence se calcule désormais sur les arrivées et départs réels, en excluant les clients qui
  regardent sans jouer - le bridge lui-même, ou un tracker ouvert à côté du jeu. Un slot joué à deux
  ne se libère qu'au départ du second.
- **Une option `NamedRange` accepte une valeur numérique fixe.** L'éditeur ne recevait pas le type
  des options et le devinait d'après la forme de la valeur ; une option offrant une valeur nommée à
  côté de ses nombres échouait au test « toutes les clés sont numériques » et se retrouvait traitée
  comme une liste de choix, sans champ numérique. Le type introspecté fait maintenant autorité, et
  la valeur nommée survit à l'aller-retour au lieu d'être perdue. Les dictionnaires de réglages
  littéraux, longtemps confondus avec des distributions pondérées, sont eux aussi reconnus pour ce
  qu'ils sont.

### Notes de déploiement

- Les images `archipelago`, `orchestrateur` et `bridge` doivent partir **avant** l'API : l'import de
  seed s'appuie sur une lecture de multidata que seul le conteneur Archipelago sait faire.
- `php bin/console app:games:backfill-option-types` repeuple la table des types du catalogue existant
  sans attendre le prochain téléversement de chaque apworld.

## [0.16.5] - 2026-08-24

Version de publication : la v0.16.4 n'a pu livrer que deux de ses trois images.

### Sécurité

- **Deux advisories de plus sur `kin-openapi` bloquaient la publication de `api-web`.** Elles portent
  toutes deux sur `openapi3filter`, le validateur de requêtes OpenAPI de FrankenPHP : un déni de
  service par corps `multipart/form-data` malformé, et une explosion mémoire par paramètre
  `deepObject`. Aucun des deux chemins n'est atteignable ici, l'image tournant sur le Caddyfile livré
  par FrankenPHP, qui n'active pas cette validation, et Symfony assurant routage et validation.
  FrankenPHP 1.12.7 reste sa dernière version, donc aucun correctif amont n'existe : les deux CVE
  rejoignent les exemptions datées de `.trivyignore`, à réexaminer avec les précédentes le
  2026-10-01. **Sans cette version, `api-web:0.16.4` n'existe pas sur le registre et la prod ne peut
  pas quitter la 0.16.3.**

## [0.16.4] - 2026-08-24

Deux correctifs et deux nouveautés autour des parties : le temps réel qui décrochait au bout d'une
heure, l'accès admin aux parties privées, l'état « en veille » repensé, et des liens de
téléchargement partageables pour les fichiers de sortie.

### Corrigé

- **La page de progression ne décroche plus au bout d'une heure.** Les jetons d'abonnement au temps
  réel vivent une heure, et le hub ne les vérifie qu'à l'abonnement : un flux déjà ouvert survivait
  donc à l'expiration du sien, et le problème n'apparaissait qu'à la première coupure passé ce
  délai. À ce moment-là la page rouvrait le flux avec le jeton de sa toute première connexion, que
  le hub rejetait ; le navigateur abandonne définitivement sur un refus, et la page relançait
  indéfiniment le même jeton périmé. Seul un rechargement en sortait. Un jeton neuf est désormais
  frappé avant chaque reconnexion, sur les onze flux concernés.
- **Un administrateur peut ouvrir les parties privées listées dans la fiche d'un membre.** Le
  backoffice listait ces parties, les liait, savait les arrêter et télécharger leur spoiler, mais la
  lecture refusait tout appelant qui n'était ni propriétaire ni participant : le lien de sa propre
  interface répondait « partie introuvable ». L'admin lit désormais la page sans en devenir
  propriétaire - le lien d'invitation, le mot de passe de session et le journal de génération
  restent fermés.

### Ajouté

- **Les fichiers de sortie ont un lien de téléchargement partageable.** Un clic droit sur un fichier
  copie son adresse, et le destinataire le télécharge sans compte ArchiLAN : de quoi envoyer son
  patch à qui doit jouer le slot. Le lien est signé et ne vaut que pour le fichier qu'il nomme ; la
  multidata et le spoiler restent hors de portée. Il n'expire pas, pour qu'une partie reprise trois
  semaines plus tard ne demande pas un nouveau lien.

### Modifié

- **L'état « en veille » d'une partie privée a été repensé.** Le bandeau de reprise remonte au-dessus
  des onglets, puisque c'est la seule action utile dans cet état, et la suppression descend dans les
  réglages où elle cesse de peser plus lourd à l'œil. Surtout, une partie sans sauvegarde exploitable
  ne se relance plus d'un simple clic : relancer efface la progression de tous les participants, ce
  que l'ancienne interface présentait exactement comme la reprise anodine. Elle demande désormais une
  confirmation qui nomme la conséquence. Les durées d'inactivité passent en jours au-delà de la
  journée, au lieu d'annoncer « inactif depuis 243h ».

## [0.16.3] - 2026-08-22

Trois correctifs de la zone slots : les indices étaient inaccessibles à tout non-admin, la carte de
fin de partie nommait le mauvais joueur, et la fiche utilisateur du backoffice s'affichait sans
marge.

### Corrigé

- **Les indices redeviennent accessibles aux joueurs.** Le contrôle de possession d'un slot
  comparait le numéro de slot Archipelago de l'URL au rang du jeu dans la liste d'un participant.
  Ce rang vaut 1 pour le premier jeu de *chaque* joueur, alors que le slot Archipelago n°1 est
  toujours le spectateur `_bridge_observer` injecté à la génération : la condition ne pouvait donc
  jamais être vraie. Six routes renvoyaient 403 à tout non-admin, sur les runs privées comme sur
  les sessions d'événement - liste des indices, flux temps réel, achat d'un indice, changement de
  priorité, indice sur un objet et locations d'un objet. Seul le contournement administrateur la
  faisait passer, ce qui explique que le défaut soit passé inaperçu. Le numéro est désormais
  résolu vers son nom de slot, la clé de correspondance que le reste du code utilise déjà.
- **La carte de fin de partie nomme le joueur à qui le slot appartient**, et non plus le pseudo du
  compte en train de regarder. Le nom de slot ne pouvait pas servir de repli : il vaut le `name:`
  du YAML du joueur quand celui-ci en a posé un, et ne dérive du pseudo qu'à défaut. Une route
  dédiée rend la correspondance nom de slot vers pseudo du propriétaire, avec le pseudo
  communautaire et repli sur le nom de compte.
- **La fiche utilisateur du backoffice retrouve ses marges.** Le shell d'administration n'en pose
  aucune, chaque page apportant les siennes ; c'était la seule des dix-neuf routes à n'en poser
  aucune, et elle s'affichait collée à la barre latérale et au haut de la fenêtre.

### Sécurité

- **L'image `api-web` récupère à son tour les correctifs de sa base Alpine.** Même garde que celle
  posée sur `api-worker` en 0.16.2, appliquée avant que le piège ne se referme : sa base est
  récente, donc l'effet est nul aujourd'hui, mais un rebuild déclenché pour une autre raison ne
  repartira plus sur des paquets périmés.

## [0.16.2] - 2026-08-20

Version de publication : la v0.16.1 n'a pu livrer que deux de ses trois images.

### Sécurité

- **L'image `api-worker` récupère les correctifs de sécurité de sa base Alpine.** Les paquets de
  `php:8.5-cli-alpine` vieillissent avec le tag auquel l'image est épinglée, et le cache de couches
  du workflow de publication gelait le résultat de `apk add` tant que le Dockerfile ne changeait
  pas. Le worker est ainsi resté sur `postgresql-libs 18.4-r0`, et le gate Trivy a bloqué la
  publication de la v0.16.1 sur la vague de CVE PostgreSQL 18.5 (36 HIGH, toutes corrigées en
  amont). Un `apk upgrade` est ajouté en tête de l'image. **Sans cette version, `api-worker:0.16.1`
  n'existe pas sur le registre et la prod ne peut pas quitter la 0.16.0.**

## [0.16.1] - 2026-08-20

Correctif de la page de progression : les checks annoncés accessibles et le nombre d'items reçus
étaient tous deux faux, pour deux raisons indépendantes.

### Corrigé

- **Le tracker annonçait des checks accessibles qui ne l'étaient pas.** Une sauvegarde Archipelago
  range les items reçus par un slot sous deux clés, `(team, slot, remote_items=True)` qui contient
  tout et `(team, slot, remote_items=False)` qui ne contient que ce qui vient des autres joueurs.
  La lecture concaténait les deux listes : chaque item reçu était compté deux fois, et toutes les
  règles de logique à compteur (`state.has(item, joueur, n)`) devenaient trop permissives, pour
  tous les jeux. Sur une run The Wind Waker, un unique `Progressive Bow` lu comme deux satisfaisait
  les flèches de feu et de glace, et six locations injouables étaient présentées comme faisables.
  **Nécessite les images `archipelago:0.12.3` et `bridge:0.11.1`.**
- **Le compteur « items reçus » comptait les lignes de la liste, pas les items.** Le bridge groupe
  les items par nom avec une quantité : cinq Pieces of Heart formaient une ligne. Un slot détenant
  44 items sur 36 noms affichait 36. Le pourcentage de progression cumulait le même défaut et un
  dénominateur qui comptait deux fois tout nom partiellement reçu, soit 22 % affichés pour 15 %
  réels.

## [0.16.0] - 2026-08-15

Cette version débloque les runs privées dont le propriétaire est absent, et ferme la publication
d'images Docker portant des vulnérabilités corrigeables.

### Ajouté

- **Tout participant peut relancer une run privée mise en veille.** Un propriétaire absent bloquait
  la partie de tout le monde : la reprise après le watchdog d'inactivité lui était réservée. Le
  périmètre est volontairement limité à la reprise depuis l'état en veille. Le premier lancement fige
  la configuration et les slots de tous les participants, et l'arrêt coupe la partie des autres :
  ces deux actions engagent autrui et restent au propriétaire.

### Sécurité

- **Les trois images publiées sont désormais bloquées en cas de CVE corrigeable.** Le scan Trivy
  passe de simple avertissement à gate sur `frontend`, `api-worker` et `api-web`, et il s'exécute
  avant la publication. Aucune image ne peut plus partir sur le registre avec une vulnérabilité
  HIGH ou CRITICAL pour laquelle un correctif existe.
- **npm est retiré de l'image `frontend`.** Les trois HIGH signalés au build de la 0.15.0 ne
  venaient pas de nos dépendances mais de l'arbre que npm embarque dans `node:26-alpine`, hors de
  portée du lockfile comme des overrides. Le runtime n'appelle jamais npm.
- **`api-web` bascule sur la variante Alpine de FrankenPHP** (1.12.7), ce qui élimine 19 HIGH hérités
  de la base Debian et 8 des 10 CVE du binaire Go. Les 2 findings restants n'ont pas de correctif
  amont et portent sur des chemins de code que l'application n'emprunte pas ; ils sont consignés en
  exemptions datées, à réexaminer avant le 2026-10-01.

### Modifié

- **La suite de tests fonctionnels ne reconstruit plus le schéma avant chaque test.** Il est
  construit une fois par process, les tests se contentant de vider les lignes. La suite passe de
  8 min 36 à 2 min 17 sans qu'aucun test soit modifié, et le temps de CI backend de 11,9 min à
  6,4 min.
- **La boucle de test locale peut tourner en parallèle** (24,6 s sur huit processus), chacun sur sa
  propre base. Le gate faisant autorité et la CI restent volontairement en série, à l'identique.
- Montée des dépendances frontend, dont Next.js 16.3.0.

Rien à faire au déploiement : cette version ne demande ni migration, ni changement de configuration.

## [0.15.0] - 2026-08-15

Cette version rouvre l'accès en clair aux serveurs Archipelago, refermé par erreur, et livre le
surfaçage des adresses de connexion mesurées sur des clients réels.

### Ajouté

- **Les runs acceptent `ws://` et `wss://` sur le même port.** Un second routeur TCP non chiffré par
  session, sur le même entrypoint et vers le même service que le routeur TLS. Traefik oriente chaque
  connexion vers l'un ou l'autre selon qu'il reconnaît un ClientHello, sans détection à configurer.
  L'adresse déjà affichée aux joueurs sert les deux schémas : ni le contrat de l'API ni l'interface
  ne changent.
- **Les pages de run affichent les formes d'adresse réellement testées** : hôte et port séparés,
  adresse jointe, et URI complète, chacune étiquetée selon le type de client qui l'attend. Il
  n'existe pas de chaîne unique qui fonctionne partout, et c'est un constat mesuré sur des clients
  tiers, pas une précaution.

### Corrigé

- **Les clients Archipelago sans TLS étaient exclus des runs depuis le 2026-08-14.** La fermeture du
  port en clair s'appuyait sur une décision d'architecture qui n'avait jamais été prise. Les clients
  incapables de parler TLS, dont des mods de jeu embarquant leur propre client Archipelago,
  recevaient un HTTP 404 sans explication : le proxy ne trouvait aucun routeur non chiffré et
  repassait la connexion à son handler HTTP par défaut.
- **L'éditeur YAML ne perd plus les blocs imbriqués** des options de type dictionnaire.
- **Le récapitulatif privé d'une run redevient accessible** à son propriétaire et à ses
  participants. Le rendu serveur restant anonyme, la reconnaissance se fait côté client.
- **Le script de contrôle d'avant-migration Traefik inspecte aussi les conteneurs arrêtés**, angle
  mort qui pouvait passer pour un feu vert.

### Modifié

- **Traefik v3.6.1 devient le minimum documenté**, et non plus « une v3 quelconque ». En deçà, le
  provider Docker ne négocie pas la version d'API du démon : le proxy démarre, sert le TLS, et
  répond 404 à tout - pour l'ensemble des services de l'hôte, pas seulement les nôtres.
- Configuration de la phase 2 de la fermeture du port du bridge, côté orchestrateur. **Cette version
  ne bascule rien** : le drapeau reste à tourner explicitement, et seulement après avoir vérifié
  qu'une run existante répond toujours.

## [0.14.2] - 2026-08-14

Version courte, mais elle corrige une perte de données silencieuse.

### Corrigé

- **L'archivage d'une run ne perd plus l'état des slots.** Le job d'archivage appelait le bridge sur
  `http://localhost:{port}` alors qu'il tourne dans le conteneur `api-worker`, où `localhost`
  désigne le conteneur lui-même. L'appel ne pouvait pas aboutir ; il était avalé par un `catch` qui
  journalisait un simple avertissement. **Chaque run terminée archivait donc une liste de slots
  vide**, et l'archive n'étant écrite qu'une fois, la perte était définitive.

### Modifié

- **L'API joint le bridge d'une session par le réseau interne** (`archilan-bridge-{sessionId}:5000`)
  au lieu de sortir vers l'adresse publique du serveur pour atteindre un conteneur voisin. Un seul
  composant construit désormais cette adresse ; il y en avait quinze, et le seizième - celui de
  l'archivage - avait divergé sans que personne le voie.
- `BRIDGE_HTTP_HOST` disparaît, devenue inutile.

Le port du bridge reste publié sur l'hôte : sa fermeture demande une modification de
l'orchestrateur, prévue après la bascule vers l'accès `wss://`. **La plage `25000-25099` ne doit
donc pas encore être filtrée au pare-feu.**

## [0.14.1] - 2026-08-13

Version d'infrastructure, requise avant la bascule vers l'accès `wss://`. Elle corrige surtout une
erreur de cible : le dépôt décrivait un reverse proxy qui n'a jamais été déployé.

### Corrigé

- **Le nom du certresolver n'est plus codé en dur.** L'API annonçait `letsencrypt` à Traefik, alors
  que le proxy de production déclare `https`. Un nom inconnu ne provoque aucune erreur visible :
  Traefik sert son certificat par défaut et le navigateur refuse la connexion **sans interstitiel**.
  Le nom vient désormais de `TRAEFIK_CERT_RESOLVER` (défaut `https`). **Sans cette version, la
  bascule échoue sur les certificats.**

### Modifié

- **`traefik/` supprimé du dépôt.** Ce répertoire décrivait une configuration jamais déployée - ce
  qui explique le `${ACME_EMAIL}` qu'il contenait, jamais interpolé et que personne n'avait
  remarqué. Le proxy réel sert plusieurs projets de l'hôte, vit hors du dépôt et se configure en
  arguments de ligne de commande. **La manipulation annoncée dans la 0.14.0 (générer `traefik.yml`
  avant de redémarrer) est donc caduque : il n'y a plus rien à générer sur le serveur.**
- **`scripts/gen-traefik-entrypoints.sh`** remplace l'ancien générateur : il n'écrit aucun fichier,
  il imprime le fragment à coller dans le compose du proxy.
- **`docker-compose.prod.yml` remis en accord avec la machine** : réseau `traefik`, certresolver
  `https`, images épinglées par version, `api-migrations`, routage MinIO, services d'images.

### Ajouté

- **Un test qui gate le contrat de nommage des entrypoints.** Le générateur et l'API doivent
  s'accorder sur `ap-{port}` ; une divergence rend les runs injoignables en paraissant saines.
  Vérifié en cassant volontairement la convention.
- **`scripts/traefik-v3-preflight.sh`** : inventorie les libellés Traefik de tous les conteneurs de
  l'hôte et signale les formes que Traefik v3 ne comprend plus. Le passage en v3 est un prérequis
  de la chaîne, l'option `headers` du provider HTTP n'existant pas en v2.
- **`docs/deploiement-production.md`** et **`docs/traefik-runs-archipelago.md`** : topologie réelle,
  ordre de bascule, retour arrière, signatures de diagnostic, et les écarts dépôt/machine restants.

## [0.14.0] - 2026-08-13

Version de l'administration : la fiche d'un membre, jusqu'ici éclatée entre plusieurs écrans,
devient un seul endroit d'où l'on voit et d'où l'on agit. Elle pose aussi, sans rien changer de
visible, l'infrastructure qui rendra les serveurs Archipelago joignables depuis un navigateur.

### Ajouté

- **La fiche d'un membre, en un seul écran (stories 36.1 à 36.6)** : identité et rôles, adhésion et
  inscriptions, modération, volet jeu, journal d'activité du compte, et les actions ciblées sur ses
  objets. Répondre à « que se passe-t-il avec ce membre ? » demandait jusque-là d'ouvrir quatre
  pages et de recouper soi-même.
- **`/communaute` devient un hub (story 30.38)** : la page listait ; elle oriente désormais vers les
  joueurs, les runs et les événements. La recherche, le tri et le filtre amis de `/joueurs` ont été
  rendus composables au passage - ils s'excluaient mutuellement sans raison.

### Infrastructure

- **Accès `wss://` aux serveurs Archipelago, chaîne technique (epic 37, stories 37.1 à 37.4)** :
  entrypoints Traefik générés depuis la plage de ports, provider HTTP branché sur l'API, un routeur
  TCP par run avec certificat réel, fin de la publication en clair du port de chaque run, et
  l'adresse chiffrée ajoutée au contrat de l'API. **Rien n'est visible pour un joueur tant que la
  bascule n'a pas été faite en production**, et l'affichage de l'adresse (story 37.5) attend la
  matrice de compatibilité des clients web tiers.

  **Cette version demande une intervention manuelle au déploiement.** `traefik/traefik.yml` est
  désormais **généré** depuis `traefik.yml.tpl` et n'est plus versionné : un `git pull` le supprime
  du serveur. Il faut lancer `./scripts/gen-traefik-config.sh` **avant** tout redémarrage de
  Traefik. La procédure complète, l'ordre imposé de bascule et les pièges constatés sont dans
  `traefik/README.md`.

### Corrigé

- `js-yaml` épinglé en `>=4.3.1` pour purger la CVE-2026-59870.
- Le sous-titre des événements décrit ce que la liste montre, au lieu de décrire l'interface.
- `/joueurs` utilise le composant `Switch` partagé.

## [0.13.0] - 2026-08-05

Version consacrée aux listes de jeux du joueur - ce qu'il possède, ce qu'il veut essayer - et à
leur présence partout où l'on choisit un jeu. Elle lève aussi une contrainte qui n'avait jamais été
un choix : une partie privée était obligée d'avoir un mot de passe.

### Ajouté

- **Déclarer qu'on possède un jeu, sans Steam (story 28.13)** : le filtre « mes jeux » ne reposait
  que sur le couplage Steam, qui ne peut reconnaître qu'un titre portant un `steamAppId`. Une
  grande partie du catalogue n'en a pas - un jeu GameCube, SNES ou N64 était donc **structurellement
  impossible** à marquer comme possédé. Une liste rattachée au compte comble ce trou ; les deux
  sources sont unies à la lecture, jamais fusionnées en base, si bien que recoupler Steam ne peut
  pas effacer un marquage manuel.
- **Une deuxième liste, « à essayer » (story 28.14)** : « mes jeux » répond à ce qu'on peut lancer,
  pas à ce qu'on veut découvrir. Les deux listes partagent un stockage, pas une sémantique - un jeu
  peut appartenir aux deux, et vouloir un jeu ne fait jamais croire au catalogue qu'on le possède.
- **Les deux listes au moment de choisir (stories 28.15, 28.16)** : dans la sélection de jeux d'une
  partie privée et dans celle d'une inscription à un événement. Une liste d'envies qu'on ne peut pas
  consulter en décidant est une liste qu'on remplit une fois et qu'on ne rouvre jamais.
- **Une partie privée peut se passer de mot de passe (story 16.13)** : elle est déjà privée par son
  lien d'invitation, et le mot de passe Archipelago était une seconde barrière imposée. Le laisser
  vide donne désormais un serveur ouvert, au lieu d'un mot de passe aléatoire que personne n'avait
  demandé.

### Modifié

- **Le filtre du catalogue devient un sélecteur de liste** : « mes jeux » et « à essayer » sont deux
  réponses à la même question, donc exclusives l'une de l'autre. L'URL porte `liste=mes-jeux` ou
  `liste=a-essayer` ; l'ancien `mes-jeux=1` reste lu pour que les liens partagés continuent de
  fonctionner.
- **La sélection de jeux d'une inscription rejoint les deux autres** : elle n'avait qu'une recherche,
  et qui ne regardait que le nom. Elle gagne les plateformes, les deux listes, et une recherche qui
  couvre aussi la description. La charge utile de l'API expose désormais `platforms` et
  `steamAppId`, sans quoi aucun de ces filtres n'était calculable.

### Corrigé

- **Une partie sans mot de passe restait bloquée en « lancement »** alors que son serveur tournait et
  acceptait les connexions (story 16.13) : le passage à l'état « en cours » exigeait un mot de passe
  non vide. La garde datait d'une époque où il y en avait toujours un, et aucun test ne pouvait
  l'atteindre. Trouvée en lançant une vraie partie.
- **Deux failles de sécurité dans `guzzlehttp/guzzle`** (CVE-2026-69246, CVE-2026-69245) : hôte non
  canonique contournant les contrôles d'hôte, et domaine de cookie non canonique conservant sa portée
  de sous-domaine.
- **Accords en français** : « Runs hebdos » plutôt que « Runs hebdo », et « run » au féminin partout -
  la moitié du site l'écrivait déjà ainsi, les pages hebdomadaires étaient restées en arrière.

## [0.12.0] - 2026-08-03

Version centrée sur deux chantiers : rendre visibles les échecs de génération multiworld, qui
plantaient jusqu'ici sans que personne ne sache pourquoi, et refondre le récap de fin de partie
pour qu'il raconte ce qui s'est réellement joué plutôt que ce que la seed contenait.

### Ajouté

- **Diagnostic des échecs de génération (epic 9, stories 9.38-9.44)** : les erreurs de génération
  sont analysées et attribuées au joueur fautif, qui est notifié avec le propriétaire de la partie ;
  un apworld est testé seul à l'upload comme à la sélection, avec le verdict affiché sur la
  configuration concernée ; l'enregistrement d'échec est structuré côté générateur ; les mondes
  Archipelago sont désormais chargés « honnêtement », sans stubs masquant les vraies dépendances
  manquantes (70 mondes chargés, 2 modules réellement absents contre l'intégralité auparavant).
- **Administration des apworlds (stories 9.45-9.47)** : le template YAML par défaut d'un jeu est
  éditable et réinitialisable depuis l'apworld, les plateformes d'un jeu sont surchargeables à la
  main, et l'onglet ApWorld a été réorganisé.
- **Refonte du récap (stories 32.15-32.19)** : bandeau de chiffres clés, tableau comparatif des
  joueurs qui remplace le podium et les cartes de superlatifs, filtre « progression uniquement » et
  balance des échanges, marqueurs d'indices et temps morts sur la timeline, objets les plus échangés
  et qualité des envois par joueur.
- **Créer une partie depuis la page d'un jeu (story 17.23)** avec ce jeu déjà sélectionné, et
  **renommer une partie** (story 17.24), ce qui n'était possible d'aucune façon jusqu'ici.
- **Filtre « mes jeux » automatique** au couplage explicite d'une bibliothèque Steam (story 28.11).
- **Repli de la page Progression** quand le bridge est indisponible (story 17.21) et **indices en
  clair sur l'overlay de log** (story 29.6).
- **Masquage par champ des informations de connexion** (stories 17.21, 17.22) sur les parties
  privées, les sessions d'événement et les runs hebdomadaires : copie possible sans révéler.

### Modifié

- **Le graphe des échanges devient un diagramme de flux** (story 9.49). Un layout à force dirigée
  sert à révéler la structure d'un réseau dense ; une partie ArchiLAN compte 2 à 6 slots, où il
  produisait deux ronds et deux flèches superposées. Chaque slot est dédoublé en expéditeur et
  destinataire, ce qui rend le graphe acyclique et fait apparaître les objets gardés en local.
- **La page de résultats d'une run est retirée** au profit du récap (story 32.20), qui la couvrait
  déjà entièrement. La route `GET /api/v1/runs/{id}/results` disparaît avec elle - **changement de
  contrat cassant**, les liens partagés hors du site renvoient un 404.
- **Vocabulaire unifié** : « checks complétés » partout, au lieu de « checks trouvés » sur le seul
  récap.

### Corrigé

- **Le graphe des échanges ne s'affichait plus du tout** (story 9.48) : le lecteur filtrait sur un
  type d'événement que le bridge n'envoie jamais, si bien que tous les objets étaient écartés. Les
  tests validaient le défaut, leurs fixtures inventant le même type.
- **Une génération plantait sur les jeux au nom numérique** (story 9.39, cas « 2048 ») : la clé de
  section YAML était coercée en entier par PHP.
- **Une partie terminée retombait en « inactive »** une vingtaine de secondes plus tard (story
  17.25) : l'arrêt du conteneur, conséquence normale de la fin de partie, écrasait son statut final -
  ce qui masquait son récap et la rendait relançable. Commande `app:runs:repair-finished` pour
  réparer les parties déjà dans cet état.
- **Fuite de confidentialité** (story 32.20) : la page de résultats servait les participants, jeux
  et temps de toute session terminée dont on connaissait l'identifiant, sans authentification -
  runs privées et événements non publics compris, malgré le réglage « récap privé ».
- **Lisibilité daltonienne** de la barre de qualité des envois : trois des cinq catégories étaient
  des gris quasi identiques et les deux autres la paire violet/rouge la plus confondue. Palette
  validée, écart de séparation entre segments, et tous les chiffres écrits en toutes lettres.
- Libellé de l'axe Y du graphe de déroulé, et poids de l'image front (`libvips` embarqué).

### Technique

- Deux migrations additives et réversibles : `session_players_snapshot`, et `platform_families` sur
  `game`.
- `js-yaml` 4 → 5 côté front, plus les lots de dépendances mineures.
- Nouvelles commandes d'exploitation : `app:sessions:rebuild-recap`, `app:runs:repair-finished`.

## [0.11.0] - 2026-07-29

Version de fonctionnalité centrée sur les récaps de partie (epic 32 au complet) : chaque
partie terminée d'un événement public a désormais sa page de récap publique et sa timeline
interactive, rejouable après coup comme en direct. S'y ajoutent une passe mobile sur les
surfaces de partie, l'enrichissement du sitemap (récaps et profils publics) et une grosse
correction de poids des images de la page d'accueil.

### Ajouté

- **Récaps publics de partie (stories 32.1-32.5)** : page `/parties/{id}` avec podium,
  chronologie des objectifs, graphe « qui a envoyé quoi à qui », superlatifs et VOD ;
  index des parties par événement ; carte de partage Open Graph ; récap des runs
  personnelles (publiable par leur propriétaire) ; succès communautaires dérivés des
  superlatifs.
- **Timeline de partie (stories 32.6-32.14)** : le feed de jeu est persisté (objets, puis
  indices et objectifs) et alimente des courbes de checks par joueur - consultables en
  direct comme après la partie. Marqueurs d'objectif et d'objets de progression, options de
  vue (par intervalle/cumulé, checks trouvés/objets reçus, joueurs séparés/confondus),
  recherche insensible aux accents et facettes du journal (reçus/envoyés/locaux/indices/
  objectifs), zoom tactile via une barre de sélection, rattrapage automatique après une
  coupure du direct.
- **Sitemap enrichi (stories 34.1 addendum, 34.8)** : les récaps publics et les profils des
  joueurs ayant choisi l'audience « public » sont désormais énumérés (nouvel endpoint
  anonyme dédié), avec des dates de modification réelles.
- **Désactivation d'un jeu du catalogue (story 11.4)** côté admin.
- **Garde-fou de poids des images statiques** : un test échoue si un fichier de
  `public/images` dépasse 500 Ko.

### Modifié

- **Passe mobile des surfaces de partie** : contrôles de vue de la timeline en sélecteurs
  natifs sous la largeur tablette, barres d'onglets défilables horizontalement (page de
  partie et backoffice session), graphe plus haut sur téléphone, facettes repliables.
- **Images de la page d'accueil recompressées** : la photo hero passe de 10,6 Mo à 128 Ko et
  le logo de 2,4 Mo à 51 Ko (~13,4 Mo de poids de page économisés ; le LCP mobile mesuré
  passait de 95 s avec les fichiers bruts).

### Corrigé

- **Timeline** : coordonnées NaN du sélecteur de plage à l'arrivée d'événements en direct ;
  deux bugs de synchronisation sélecteur/zoom (grille de temps changée sous un zoom actif,
  poignées jointes) détectés en revue avant merge.
- **Profil communautaire** : le formulaire ne perd plus les modifications en cours de saisie
  (#391).
- **Overlays** : statistiques de célébration d'objectif et tri des checks atteignables
  (#393) ; les échecs d'upload vers le stockage sont désormais journalisés (#389, #392).

## [0.10.0] - 2026-07-23

Version de fonctionnalité axée sur le contenu éditorial et l'affichage public :
rédaction en Markdown sur les surfaces admin et communautaires, refonte des
tutoriels d'installation (Markdown, vidéos, accordéon), et plusieurs améliorations
de l'interface publique (page jeu, profil, navigation). Inclut aussi les correctifs
livrés en hotfix depuis la 0.9.0 et une passe de sécurité sur les dépendances.

### Ajouté

- **Rédaction Markdown (story 10.10)** : un moteur de rendu Markdown partagé et un
  éditeur léger (barre d'outils + aperçu) sont désormais disponibles sur les champs de
  contenu rédigés par les admins comme par les membres. Le rendu émet des éléments React
  (jamais une chaîne HTML), donc le HTML brut saisi reste du texte inerte - aucune
  injection possible sur les surfaces communautaires.
- **Vidéos dans le Markdown (story 10.11)** : une URL de vidéo seule sur sa ligne se
  transforme en lecteur embarqué durci (`youtube-nocookie`, `sandbox`), sur toutes les
  surfaces Markdown.
- **Description orientée Archipelago sur un jeu (story 3.13)** : champ optionnel affiché
  en pleine largeur sur la page publique du jeu, en complément de la description générale.
- **Onglet Notes admin sur la fiche jeu (story 3.12, #303)** : notes internes visibles des
  seuls administrateurs.
- **Badges de statut des participants (story 30.37, #261)** sur la page de détail d'une run.
- **Menu compte dans la navigation (story 10.13)** : les actions de compte (profil, espace,
  admin, déconnexion) se regroupent sous un menu avatar déroulant affichant la photo de
  profil communauté, avec un lien direct vers le profil public.
- **Tutoriels en accordéon** : chaque étape se replie/déplie ; repliées par défaut, elles se
  referment aussi quand on coche leur progression.

### Modifié

- **Profil communautaire public par défaut (story 30.28)** : un nouveau compte est visible
  par défaut. Les profils existants ne sont pas modifiés (rien ne distingue en base un choix
  délibéré de l'ancien défaut). Un `PUT` partiel ne réécrit plus l'audience omise.
- **Bio déplacée dans la carte d'identité** du profil, titre « À propos » retiré.
- **Largeurs de page centralisées derrière des tokens (story 10.12)** : toutes les pages
  applicatives s'alignent sur la largeur de `/jeux` ; la prose longue reste plus étroite pour
  la lisibilité. Le rail en-tête/pied a son propre token.
- **Tutoriels d'installation (story 31.11)** : les liens et images d'étape sont désormais
  intégrés directement dans la description Markdown (un champ au lieu de trois). Migration de
  données non destructive ; les images uploadées sont servies sous une URL stable.
- **Page jeu - en-tête** : la description Archipelago passe en pleine largeur ; le titre et la
  description habillent la jaquette (mise en page flottante) et reprennent en pleine largeur
  sous elle.
- **Affichage des tutoriels** : taille de titre d'étape distincte du corps, couleur de corps
  de texte dédiée, alignement de la case de progression.

### Corrigé

- Erreur réelle du bridge remontée au lieu d'être masquée (#278).
- Débordement du pied de la carte de progression joueur (#245).
- Pulsation « En jeu » rognée par l'avatar (#299).
- Run terminée ou annulée passée en lecture seule (#338).
- Patches d'entrée hebdomadaire servis depuis l'archive durable, plus depuis un port de bridge
  réutilisé (#262).
- Propriété du slot vérifiée sur les endpoints d'indice et d'item-location (#252, #253).
- Paragraphes réels préservés dans la variante bloc du Markdown ; garde de type d'étape ne
  rejetant plus toutes les étapes.

### Sécurité

- Avis de sécurité des dépendances résolus : `guzzlehttp/guzzle`, `guzzlehttp/psr7`, `sharp`,
  `fast-uri`, `next`, `brace-expansion`.

## [0.9.0] - 2026-07-19

Version de fonctionnalité ciblée : autocomplétion des noms de locations dans
l'éditeur YAML de configuration de slot, livrée de bout en bout sur toute la
chaîne (introspection apworld, orchestrateur, SDK PHP, API, frontend). Le reste
est de l'hygiène documentaire BMAD, sans impact sur le code.

### Ajouté

- **Autocomplétion des champs de location (story 4.14)** : les options de type liste
  `priority_locations`, `exclude_locations` et `start_location_hints` de l'éditeur YAML
  proposent désormais des suggestions de noms de locations issues de la liste statique de
  l'apworld. Les suggestions sont un simple indice - le texte libre reste toujours accepté
  (jamais de validation stricte), et le champ redevient un input simple quand le jeu n'a
  pas de données de location (dégradation gracieuse). Chaîne complète : `introspect_options.py`
  (archipelago) expose les noms de locations, l'orchestrateur les publie via
  `GET /apworlds/{hash}/locations`, le SDK `orchestrator-client` v1.3.0 ajoute `getLocations`,
  l'API persiste `Game.locationNames` et l'expose dans les payloads de sélection de jeu.
- **Commande de backfill des locations** : `app:games:backfill-locations` remplit
  `location_names` pour les jeux déjà introspectés (miroir du backfill des types d'options).

### Modifié

- **Hygiène des statuts BMAD** : clôture des statuts de l'Epic 4 (story 4.14 débloquée et
  livrée ; stories 4.15-4.19 déjà implémentées repassées de `review` à `done`) et
  réconciliation des statuts périmés du backlog avec la réalité livrée.

## [0.8.0] - 2026-07-19

Version majeure de consolidation : référencement (SEO) complet des pages publiques,
page publique de récap de session, et un vaste durcissement de l'architecture backend
(chemin d'écriture strict CQRS, règles DDD gatées, migrations de runtime). Aucun
changement de comportement visible côté utilisateur sur les fonctionnalités existantes ;
l'essentiel est interne (typage, standards, outillage) ou orienté visibilité.

### Ajouté

- **Référencement (SEO) des pages publiques (epic 34)** : `sitemap.xml` et `robots.txt`,
  couverture des métadonnées et hygiène des URL canoniques, données structurées JSON-LD,
  régénération incrémentale (ISR) sur les pages publiques avec optimisation des images,
  passe de performance web et d'hygiène de crawl, passe éditoriale et mots-clés, plus
  l'outillage de mesure.
- **Bucket média public dédié (story 34.4)** : des URL d'images stables pour les visuels
  publics (événements, articles), indépendantes des URL présignées à durée de vie courte.
- **Page publique de récap de session (epic 32)** : projection de récap, graphe des
  échanges entre joueurs et superlatifs, exposés sur une page publique.

### Modifié

- **Chemin d'écriture strict CQRS (epic 35)** : les échecs de commande lèvent désormais
  des exceptions applicatives typées mappées centralement en réponses HTTP (Stage 1), et
  toute méthode de commande renvoie `void`, un enregistrement `final readonly` ou un enum,
  jamais un tableau brut (Stage 2), invariant vérifié par le validateur d'architecture.
  Corps HTTP inchangés.
- **Standards et architecture DDD (epic 33)** : validateur d'architecture étendu (finalité,
  pas de setters publics sur les agrégats, pas d'entité Doctrine renvoyée par l'Application,
  gating `ROLE_MEMBER`), taxonomie de sous-dossiers appliquée à tous les contextes, injection
  de `ClockInterface` (fin des lectures d'horloge en Application), adoption de Rector et de
  `phpstan-strict-rules`, extensions `phpstan-symfony`/`phpstan-doctrine`, et passes de
  bonnes pratiques Symfony 7 et React 19 / Next 15.
- **Migration de la couche données du frontend vers TanStack Query** et **couche SSE typée**
  (gardes partagées, hooks conscients des gardes).
- **Migrations de runtime** : PHP 8.5, Node 26, TypeScript 6.
- **Documentation-outillage rendue gatée** : les standards documentés ne peuvent plus dériver
  du code réellement appliqué (test de cohérence).

### Corrigé

- **CI** : le gate `pnpm audit` ne casse plus sur l'ancien point d'accès npm retiré ; checks
  obligatoires rendus compatibles avec le filtrage par chemin.
- **Streaming** : durée de vie (TTL) des pannes et démontage des embeds corrigés (dette
  story 7.7).

### Supprimé

- **Infection (mutation testing)** retiré : il ne mesure rien d'exploitable sur PHPUnit 13.
- Code mort et surface de dépréciation fermés lors des passes de bonnes pratiques.

## [0.7.1] - 2026-07-02

Correctif : le nom de slot personnalisé du joueur est désormais respecté de bout en
bout, avec un durcissement de l'accès aux fichiers de patch.

### Corrigé

- **Nom de slot personnalisé (story 9.37)** : le nom saisi dans « Nom en jeu » (le
  YAML `name:`) est désormais utilisé par le serveur Archipelago au lieu d'être
  remplacé par le nom dérivé `{pseudo}_{jeu}`. Repli sur le nom dérivé quand le nom est
  vide ou invalide ; unicité entre slots et longueur maximale de 16 préservées.
- **Attribution des fichiers de patch** : durcissement de l'attribution (plus long nom
  correspondant parmi tous les slots de la session) afin qu'un nom personnalisé préfixe
  d'un autre ne puisse pas donner accès au patch d'un autre joueur.

### Modifié

- **Liens Twitch et Discord externalisés en variables d'environnement**, pour ne plus
  les coder en dur.
- Refonte du README racine (présentation vitrine du projet) et fiabilisation de la CI
  (checks obligatoires rendus compatibles avec le filtrage par chemin).

## [0.7.0] - 2026-06-28

Itération profil et configuration de parties : identité de compte personnalisable,
espace « Mon compte » repensé, priorité des indices, et plusieurs corrections sur
l'éditeur YAML et le cycle de vie des parties.

### Ajouté

- **URL de profil personnalisable (story 2.10)** : choix de son identifiant public
  (`/joueurs/{slug}`) depuis l'espace compte, avec un changement tous les 30 jours,
  réservation de l'ancien identifiant pour son propriétaire et possibilité de revenir
  à son URL précédente (reclaim) sans attendre.
- **Espace « Mon compte » repensé (story 30.36)** : navigation par routes avec un
  tableau de bord vue d'ensemble, remplaçant l'ancien système d'onglets.
- **Priorité des indices (stories 9.34 / 9.35)** : les joueurs peuvent définir la
  priorité de leurs checks directement depuis la page des indices, propagée à
  Archipelago.
- **Verrouillage de l'édition après génération (story 17.20)** : une fois la partie
  générée, la sélection des jeux, l'édition des YAML et la configuration des jeux sont
  verrouillées.
- **Streams Twitch des participants (story 7.7)** : association d'un stream Twitch par
  participant et par session.
- **Modale de description d'option (story 4.18)** : la description complète d'une option
  s'ouvre dans une fenêtre défilante depuis l'éditeur YAML.

### Corrigé

- **Options dict littérales / `game_options` (stories 4.17, 9.33)** : correction du crash
  de génération causé par une mauvaise interprétation des dictionnaires d'options ;
  parsing en dictionnaires libres et verrouillage des clés des options à schéma fixe,
  appuyés sur une table de types d'options faisant autorité.
- **Rendu des options dict en lecture seule (story 4.19)** : affichage lisible des
  dictionnaires dans la vue YAML (plus de `[object Object]`).
- **Ordre alphabétique des jeux (story 28.10)** : tri insensible à la casse des listes de
  jeux, y compris dans la bibliothèque admin (`/admin/jeux`).
- **Validation des noms de slot/joueur (story 9.36)** : caractères alphanumériques,
  underscore et placeholders Archipelago autorisés, longueur maximale de 16.
- **`session.ready` au redémarrage** : l'état remonté par l'orchestrateur fait désormais
  autorité après un redémarrage de partie.

### Modifié

- Normalisation des em-dashes en tirets simples dans l'ensemble du dépôt.

## [0.6.0] - 2026-06-22

Itération communautaire : succès enrichis (epic 30), pages détaillées des parties
privées (epic 17) et unification du calcul de niveau/XP.

### Ajouté

- **Succès communautaires enrichis (epic 30)** :
  - succès récents mis en avant sur le profil joueur, plus une page catalogue
    dédiée affichant le taux de rareté de chaque succès (« X % des joueurs l'ont ») ;
  - règles de succès basées sur l'atteinte d'un objectif en événement, configurables
    de façon générique ou par événement précis ;
  - image personnalisée optionnelle à la place du trophée par défaut ;
  - attribution et révocation manuelles d'un succès à un joueur par un admin.
- **Page détail d'un participant** (partie privée) : page dédiée en lecture seule
  avec l'identité communautaire (pseudo + avatar), le niveau/XP et les statistiques,
  les jeux du participant, et la configuration YAML appliquée présentée en deux
  vues (visuelle et textuelle).
- **Navigation enrichie des parties privées** : liens vers les profils et les pages
  jeux, cartes participants plus détaillées.
- **Mode streamer** : les informations de connexion d'une partie sont masquées par
  défaut sur les pages de partie.

### Corrigé

- **Niveau/XP incohérent** : le niveau et l'XP sont désormais calculés de façon
  unique sur toutes les surfaces (profil, page participant, `/communaute`), en
  incluant aussi bien les parties hebdomadaires que les événements.
- **Parties hebdomadaires** : les weekly runs complétées sont comptées dans
  l'historique et la vitrine du profil joueur.
- **Arrêt auto des parties privées** : `autoShutdown` est verrouillé au profil de
  type et ne peut plus être neutralisé par un override de partie périmé - une partie
  privée inactive s'arrête de nouveau correctement.
- **Onglets communauté** : affichage d'un squelette animé pendant le chargement.

### Technique

- Recalcul de sécurité (backstop) des succès toutes les heures.
- Convention projet : plus aucun em-dash dans le code, la documentation ou les
  messages de commit (normalisation en tirets simples).

## [0.5.1] - 2026-06-21

Hotfix : lot de correctifs remontés après la v0.5.0.

### Corrigé

- **`/compte` accessible sans authentification** : la page est désormais protégée
  (redirection vers `/connexion` tant qu'aucun utilisateur n'est connecté).
- **Runs hebdomadaires absentes des statistiques** : les weekly runs complétées
  comptent maintenant dans les stats globales (communauté) et dans les stats du
  profil joueur.
- **Avatars** : le classement (`/classements`) et l'en-tête de `/compte` affichent
  la photo de profil au lieu de l'initiale du pseudo.
- **Dashboard admin** : la carte « Actualités » n'est plus marquée « Bientôt »
  (la fonctionnalité est en place).
- **Éditeur YAML** : les options pondérées à valeurs multiples s'affichent
  correctement au rechargement - une valeur par défaut supprimée ne réapparaît
  plus à 0 % et les valeurs personnalisées créées sont conservées.
- **Écran de victoire** : la fanfare est de nouveau jouée lorsque l'objectif est
  atteint via l'événement Archipelago (et pas seulement au déclenchement manuel).
- **Statistiques de fin de run** : en partie privée, le nombre d'items, de checks
  et la date d'atteinte de l'objectif sont enregistrés sur le slot au moment de
  l'objectif (et non plus uniquement à l'archivage).
- **Téléchargement des patchs** : un patch dont le nom est suffixé par l'apworld
  (ex. `…_SHA_SHAR_0.6.7.apshar`) est de nouveau téléchargeable.

## [0.5.0] - 2026-06-20

Itération majeure : profils communautaires enrichis (epic 30) et tutoriels
d'installation Archipelago (epic 31), pages jeux publiques, statistiques par jeu,
et durcissement de la sécurité des dépendances.

### Ajouté

- **Profils communautaires enrichis (epic 30)** : page profil publique
  `/joueurs/[slug]` (avatar + bannière animée, badges de reconnaissance,
  niveau/XP, liens sociaux typés, vitrine, succès, présence « en jeu »,
  commentaires, kudos), annuaire `/communaute` (classement / récents / amis),
  espace `/compte` (édition du profil, navigation groupée). Système d'amis +
  blocage, feed d'activité, notifications in-app (Mercure), succès configurables
  (catalogue en base + moteur de règles + administration) et recalcul
  automatique des succès à la fin d'une run.
- **Avatars** : upload d'une photo de profil + avatars par défaut déterministes,
  frames décoratives et bannières animées.
- **Signalement de profil enrichi** (type + contenu problématique + commentaire)
  et file de modération pondérée par la gravité.
- **Actions de modération de compte** : avertir / suspendre / bannir / lever,
  avec journal d'audit et application au niveau de l'authentification.
- **Tutoriels d'installation Archipelago (epic 31)** : étapes d'installation par
  jeu, rendu public sur `/jeux/[slug]`, guide générique `/aide/archipelago`,
  incitation à l'installation, checklist interactive + médias, contributions
  communautaires modérées, indications de version (apworld + client) et upload
  d'images sur les étapes.
- **Pages jeux publiques** `/jeux/[slug]` (epic 28) et jeux récemment joués.
- Statistiques d'objectifs par jeu (epic 18) et action « Terminer » d'une run par
  son propriétaire (epic 17).

### Modifié

- Le pseudo affiché **partout** est désormais le pseudo communautaire (override
  `community_profile.display_name`, sinon le nom de compte) : annuaire,
  classements, en-tête, commentaires, écrans d'administration et accueil
  `/admin`.
- Refonte de l'éditeur de personnalisation du profil et navigation `/compte` à
  deux niveaux ; regroupement de la navigation d'administration en sections.
- Retrait du bouton « j'aime » sur les succès.

### Sécurité

- Mise à jour des dépendances vulnérables (symfony 7.4.12/7.4.13, guzzle 7.12.1,
  guzzle/psr7, jmespath…) - `composer audit` ne remonte plus aucune alerte.

### Corrigé

- Statistiques : comptage des objectifs par jeu et non par session (story 18.8).
- Divers correctifs d'interface (barre de navigation publique, mise en page de la
  modération, en-tête de profil).

### CI / Outillage

- Exécution des quality gates sur les pull requests ; outillage de worktree pour
  les sessions de développement parallèles.

## [0.4.1] - 2026-06-15

Correctif de production sur la connectivité API → bridge des sessions.

### Corrigé

- **Runs hebdomadaires & parties en production** : l'API ne parvenait pas à joindre le
  bridge d'une session lancée (erreur 503 « bridge non disponible » sur la page « ma run »,
  et liste de patchs vide). En production l'API tourne dans un conteneur et ne pouvait pas
  atteindre le port publié du bridge via l'IP publique. Les appels API → bridge passent
  désormais par un host configurable (`BRIDGE_HTTP_HOST`).

### Déploiement

- Nouvelle variable d'environnement **`BRIDGE_HTTP_HOST`** (prod : `host.docker.internal`,
  dev : `localhost`) et ajout de `extra_hosts: ["host.docker.internal:host-gateway"]` sur
  `api-web` / `api-worker` dans `docker-compose.prod.yml`.

## [0.4.0] - 2026-06-15

Itération centrée sur le couplage de la bibliothèque Steam et la refonte de la page Jeux.

### Ajouté

- **Couplage bibliothèque Steam** : sur la page Jeux et sur la sélection de jeux d'une
  partie, l'utilisateur renseigne son compte Steam (URL de profil, pseudo ou SteamID64) pour
  voir, dans le catalogue, les jeux qu'il possède et qui sont jouables à ArchiLAN
  (étiquette « Tu possèdes ce jeu »). Profil privé géré avec un message clair.
- **Compte Steam enregistrable** : les membres connectés peuvent enregistrer leur compte
  Steam (dans l'espace compte et depuis la page Jeux) ; le couplage est alors automatique
  aux visites suivantes.
- **Refonte de la page Jeux** : catalogue chargé côté client avec **recherche instantanée**,
  filtres (disponibilité, « Mes jeux »), tri, et couplage Steam intégré à la grille.
- **Catégories de plateformes** : filtres par familles (Super Nintendo, GameCube, Nintendo 64,
  PC, PlayStation, Switch, Mobile…) déduites d'IGDB, plus une facette « Steam », sur la page
  Jeux et la sélection de jeux d'une partie.

### Technique

- Catalogue enrichi du `steamAppId` et des plateformes IGDB (commandes de backfill
  `app:games:backfill-steam-app-ids` et `app:games:backfill-platforms`).
- Client Steam Web API + endpoint public de couplage ; endpoint catalogue complet
  `GET /games?all=1`.
- Nouvelle variable d'environnement **`STEAM_WEB_API_KEY`** ; migrations
  `game_catalog_sync.steam_app_id`, `game_catalog_sync.platforms`, `user.steam_profile`.

## [0.3.0] - 2026-06-14

Itération centrée sur les indices Archipelago, le cycle de vie des sessions de runs
hebdomadaires et la fiabilité du suivi temps réel.

### Ajouté

- **Indices payants par le propriétaire** : un joueur peut acheter un indice (item ou
  location) avec ses propres points sur sa run hebdomadaire et sur sa partie personnelle ;
  les boutons d'indice « gratuit (admin) » restent réservés aux admins.
- **Indices live sur tous les slots** + commande admin d'indice par item, via la
  data-storage Archipelago.
- **Cycle de vie des sessions de runs hebdomadaires** : la partie hebdo suit désormais le
  même mécanisme que les parties privées - détection d'arrêt du conteneur (idle/stoppé) et
  bouton « Relancer ma partie » ; les pages se rafraîchissent automatiquement (poll adaptatif).
- **Bornes de range introspectées** dans l'éditeur YAML, et validation à la sauvegarde :
  blocage des poids tous à 0 et des valeurs hors `[min, max]` (modes simple, avancé et
  template admin).
- **Runs rejointes** visibles dans « Mes parties ».
- **Réglages de monde « host-gated »** appliqués à la génération.

### Modifié

- **Temps du leaderboard hebdo** compté depuis le **lancement de la partie** du joueur
  (et non depuis la génération du run).
- **Coût d'indice** affiché désormais **autoritaire** (lu depuis Archipelago), corrigeant
  les valeurs gonflées.
- Résilience renforcée de la session et du temps réel sur les pages passives.
- Révocation des refresh-tokens par famille avec fenêtre de grâce anti-rejeu.

### Corrigé

- Un crash de génération/lancement bascule la session en état **échec terminal visible** ;
  une session crashée/bloquée reste **relançable**.
- Chargement des mondes Archipelago lors du calcul de réatteignabilité (worlds Universal
  Tracker comme `pokepark`, et `pokemon_emerald` via `pkg_resources`).

## [0.2.1] - 2026-06-11

Correctif d'un blocage de génération sur les parties privées, plus deux améliorations
autour des fichiers générés (servis depuis le stockage durable MinIO).

### Corrigé

- **Génération des parties privées en template par défaut** : un BOM UTF-8 en tête des
  templates apworld faisait échouer la lecture du YAML (jeu vidé), donc la génération
  échouait et le serveur ne démarrait jamais. Le BOM est désormais retiré (au parse et à
  l'ingestion), les templates existants sont nettoyés, et un échec de configuration n'immobilise
  plus la partie sur « démarrage ».

### Ajouté

- **Téléchargement du spoiler** d'une partie privée par son propriétaire (ou un admin),
  servi depuis le stockage durable - disponible quel que soit l'état de la partie.
- **Patchs des joueurs** d'une partie privée servis depuis le stockage durable : chaque
  joueur récupère le patch de son slot même partie arrêtée/en veille.

## [0.2.0] - 2026-06-11

Deuxième release : refonte du cycle de vie des runs (restart/idle), configuration
de session et overrides, runs hebdomadaires publiques, et une large passe
responsive/UX sur tout le site et l'administration.

### Ajouté

- **Configuration de session (épic 27)** : modèle de configuration côté domaine,
  persistance, overrides par périmètre (hebdo / privé / événement), formulaire
  d'administration, infobulles d'aide, et verrouillage de l'auto-shutdown pour les
  runs privées.
- **Runs hebdomadaires publiques** : navigation publique des runs de la semaine
  et entrée de menu dédiée.
- **Téléchargement des patchs** d'une run perso côté membre.
- **Scheduler de nettoyage (épic 13)** : purge planifiée des données temporaires
  et des logs avec rétention configurable.
- **Bibliothèque de jeux (admin)** : comptage réel des utilisations d'un jeu et
  tri par nom ou par nombre d'utilisations.
- Tri et affichage responsive de la gestion des événements (admin).
- Vitrine des fonctionnalités et slogan sur la page d'accueil.

### Modifié

- **Refonte restart / idle (épic 17)** : suppression du wake-on-connect ; l'idle
  est désormais géré nativement par l'`auto_shutdown` d'Archipelago, et la relance
  se fait manuellement depuis une sauvegarde.
- Rafraîchissement temps réel plus réactif (`staleTime` 5 s → 2 s).
- Slot « Bridge » masqué de l'interface.
- Large passe responsive sur les tableaux et pages d'administration ainsi que sur
  les pages publiques (accueil, runs, navigation mobile/tablette).
- Dependabot cible désormais `develop` plutôt que `main` (respect du Gitflow).

### Corrigé

- Relance d'une session restée à l'état « stopped ».
- Message contradictoire du panneau « idle ».
- Débordements d'affichage : détails de connexion, infobulles, noms de patchs,
  descriptions d'événements, menu mobile, navigation tablette, progression des slots.
- Expiration des images d'événement.
- Formulations diverses (vocabulaire « seed »).

## [0.1.0] - 2026-06-09

Première version publiée d'archilan.fr - le site et l'ERP de l'association
ArchiLAN autour d'Archipelago (multiworld). Cette release inaugure le tag de
version et la publication d'images Docker versionnées sur GHCR.

### Plateforme

- **Site public** : page d'accueil, présentation d'Archipelago, événements,
  catalogue de jeux, actualités, intégration du live Twitch, pages légales
  (mentions, confidentialité, CGU, CGV).
- **Comptes & adhésions** : inscription, connexion, confirmation d'e-mail,
  réinitialisation de mot de passe, espace membre, adhésions et paiements.
- **Événements** : création/édition côté admin, cycle de vie
  (brouillon → publié → en cours → terminé), inscriptions, capacité,
  visibilité publique/privée (accès protégé par mot de passe), sélection de
  jeux par participant, récaps (VOD + article).
- **Runs Archipelago** : sessions de jeu pilotées via l'orchestrateur et le
  bridge, progression des joueurs en temps réel (Mercure/SSE), résultats.
- **Runs privées** : salons privés gérés par leur propriétaire, invitations.
- **Runs hebdomadaires** : templates par jeu, génération de la run de la
  semaine, page « ma run » côté membre, historique.
- **Administration** : tableau de bord, gestion des utilisateurs, du
  catalogue, des actualités, du bot Discord et de la configuration des
  sessions.

### Ajouté

- **Configuration des sessions configurable (epic 27)** : profils de
  configuration serveur & génération par type de session (hebdo / événement /
  privée), avec surcharge par périmètre :
  - hebdo = par template (admin uniquement),
  - événement = par session (admin),
  - privée = par run (propriétaire).
  - Résolution profil ⊕ override champ par champ, propagée jusqu'au serveur
    Archipelago (release/collect, remaining, countdown, anti-triche, coût des
    indices, points par check, compatibilité, arrêt auto, mot de passe,
    plando, mode course, niveau de spoiler).
  - Mot de passe de connexion défini uniquement en override, avec proposition
    aléatoire par défaut.
  - Test E2E hebdomadaire prouvant qu'une option configurée atteint bien le
    serveur lancé.
- **Runs hebdomadaires** : bouton « Générer la run de la semaine » par
  template ; tableau « Items non reçus » sur l'onglet objets côté membre.
- **Accueil dynamique** : la section « Nos événements » affiche désormais les
  vrais événements (à venir et passés) au lieu d'un contenu statique.

### Modifié

- Refonte de la page de configuration des sessions (sections, interrupteurs,
  alignement, mise en page deux colonnes) et du panneau « Configuration
  avancée (override) » : sections cohérentes, valeurs héritées du profil
  affichées, en-tête avec icône.
- Uniformisation des boutons d'action de la page admin des événements.
- Formulation française clarifiée sur les écrans de configuration.

### Corrigé

- **Authentification multi-onglets (story 13.4)** : coordination du
  rafraîchissement proactif des tokens entre onglets pour éviter les
  déconnexions lors de l'ouverture quasi simultanée de plusieurs onglets.
- Attente de la résolution de l'authentification avant redirection sur les
  pages de run hebdomadaire (plus de redirection prématurée au chargement à
  froid).

### CI / Infrastructure

- Publication d'images Docker sur GHCR pour `api-web`, `api-worker` et
  `frontend`, désormais **taguées par version** (`0.1.0`, `0.1`) lors d'un tag
  git `v*.*.*`, en plus de `latest` (sur `main`) et `sha-<court>`.
- Pipelines backend (PHPStan, PHP-CS-Fixer, PHPUnit, validation
  d'architecture DDD) et frontend (typecheck, lint, build) sur chaque PR.

[0.2.1]: https://github.com/ArchiLAN-dev/archilan.fr/releases/tag/v0.2.1
[0.2.0]: https://github.com/ArchiLAN-dev/archilan.fr/releases/tag/v0.2.0
[0.1.0]: https://github.com/ArchiLAN-dev/archilan.fr/releases/tag/v0.1.0
