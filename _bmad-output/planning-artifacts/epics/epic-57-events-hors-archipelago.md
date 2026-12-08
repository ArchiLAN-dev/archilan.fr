# Epic 57: Events hors Archipelago, proposer et voter les jeux de la soirée

**Statut :** cadré le 2026-12-08, en attente de validation
**Date :** 2026-12-08
**Issue :** [#1253](https://github.com/ArchiLAN-dev/archilan.fr/issues/1253)
**Origine :** demande de Jean le 2026-12-08 : les events peuvent être autre chose que des parties Archipelago (exemple :
la soirée Lockdown Protocol). On doit pouvoir s'inscrire à un event sans jeu Archipelago, et créer des events où les
inscrits proposent des jeux (n'importe quel jeu, via IGDB) et votent sans limite pour les jeux proposés.

## Constat (analyse du code du 2026-12-08)

- **Le drapeau existe déjà.** `event.game_selection_enabled` (`Event::isGameSelectionEnabled()`) est respecté côté API :
  `RegistrationSubmission` et `AdminRegistrationConfirmation` n'exigent un jeu que s'il est actif. Côté front,
  `canContinueToRecap` (`game-selection-gate.tsx`) laisse passer sans jeu quand il est coupé.
- **Le parcours reste pensé pour Archipelago.** L'inscrit passe quand même par l'étape `/jeux`, qui annonce « La
  sélection de jeux n'est pas encore disponible pour cet événement » : on croit que les jeux viendront plus tard.
  Le récapitulatif, Mon event (épic 53) et le hub admin (3.17) supposent des slots, des YAML et des sessions.
- **IGDB est déjà branché, côté admin seulement.** `IgdbHttpClientInterface` (recherche, appid Steam, plateformes) sert
  la bibliothèque de jeux admin (`/api/v1/admin/igdb/search`). Aucune route membre, et le nombre de joueurs n'est pas
  lu.
- **Les sondages (épic 51) ne conviennent pas tels quels.** Les options d'un sondage sont fixées par l'admin ; ici ce
  sont les inscrits qui ajoutent les options.

## Cadrage (réponses de Jean le 2026-12-08)

1. **Proposer un jeu est facultatif**, à l'inscription comme après. On peut s'inscrire sans rien proposer ni voter.
2. **Seuls les inscrits** (inscription non annulée à l'event) proposent et votent.
3. **Le vote est indicatif** : l'orga retient le ou les jeux, notamment en cas d'égalité.
4. **Le mode mixte est permis** : un event Archipelago peut aussi ouvrir un vote (par exemple un jeu « à côté »).
   Le vote est donc un réglage indépendant de la sélection Archipelago, pas un mode exclusif.

## Principes

- **Deux réglages indépendants sur l'event** : sélection de jeux Archipelago (existant) et vote sur les jeux (nouveau).
  Un event peut n'avoir ni l'un ni l'autre (soirée simple), l'un, ou les deux.
- **Vote par approbation** : un inscrit vote pour autant de jeux qu'il veut, une voix par jeu. Pas de classement à
  points, pas de vote stratégique.
- **Une proposition par jeu et par event.** Reproposer un jeu déjà présent revient à voter pour lui.
- **La faisabilité compte autant que la popularité.** À côté du vote, « je l'ai déjà » ; sur chaque jeu, le nombre de
  joueurs et les plateformes venus d'IGDB, et une alerte quand le maximum de joueurs est sous l'effectif inscrit.
- **Copie des infos IGDB dans la proposition.** On ne crée pas de ligne dans la table `game` du catalogue Archipelago :
  un jeu de soirée n'a ni apworld ni YAML.
- **IGDB protégé** : cache des recherches et limite par utilisateur, le quota Twitch étant d'environ 4 requêtes par
  seconde pour tout le site.

## Stories

### 57.1 - Event sans Archipelago : un parcours d'inscription propre

Issue : #1254. Détail : `implementation-artifacts/57-1-event-sans-archipelago.md`.
Quand la sélection Archipelago est coupée, l'inscrit ne passe plus par `/jeux`, le récapitulatif et Mon event n'affichent
ni slot ni YAML, et les textes ne promettent plus des jeux à venir. Le hub admin masque les sections propres à
Archipelago.

### 57.2 - Recherche IGDB pour les inscrits

Issue : #1255. Détail : `implementation-artifacts/57-2-recherche-igdb-inscrits.md`.
Route de recherche ouverte aux membres connectés, avec cache et limite de débit. La recherche renvoie aussi le nombre
de joueurs (`multiplayer_modes`) et les plateformes.

### 57.3 - Proposer un jeu pour un event

Issue : #1256. Détail : `implementation-artifacts/57-3-proposer-un-jeu.md`.
Réglage « vote sur les jeux » sur l'event, avec date de fin du vote. Un inscrit propose un jeu depuis une étape
facultative de l'inscription ou depuis la page de l'event ; sans doublon ; il peut retirer sa proposition tant que
personne d'autre n'a voté pour elle.

### 57.4 - Voter et dire « je l'ai déjà »

Issue : #1257. Détail : `implementation-artifacts/57-4-voter-et-possession.md`.
Vote par approbation et case « je l'ai déjà » sur chaque proposition, jusqu'à la fin du vote. Classement en direct sur
la page de l'event, avec l'alerte de nombre de joueurs.

### 57.5 - Clôture du vote et jeux retenus

Issue : #1258. Détail : `implementation-artifacts/57-5-cloture-et-jeux-retenus.md`.
À la fin du vote, les propositions sont figées. L'orga retient un ou plusieurs jeux ; ils sont mis en avant sur la
page de l'event et annoncés aux inscrits.

### 57.6 - Administration du vote

Issue : #1259. Détail : `implementation-artifacts/57-6-administration-du-vote.md`.
Section « Vote sur les jeux » du hub de l'event : réglages, liste détaillée (votes, possession, auteurs), retrait d'une
proposition hors sujet, fermeture anticipée des propositions.

## Ordre et dépendances

```
57.1 (indépendante)
57.2 → 57.3 → 57.4 → 57.5
57.3 → 57.6 (s'enrichit avec 57.4 et 57.5)
```

57.1 débloque à elle seule les soirées sans jeu. 57.2 à 57.5 forment le format « soirée votée ».

## Hors périmètre (suites possibles)

- Programme de soirée : plusieurs jeux retenus sur des créneaux horaires.
- Pelles pour l'auteur du jeu retenu (épic 41).
- Vote ouvert aux non-inscrits pour donner envie de s'inscrire.
- Lien entre une proposition et la bibliothèque de jeux (fiche, guides, lien Steam).
- Réutiliser le vote pour choisir les jeux d'un template hebdo.
