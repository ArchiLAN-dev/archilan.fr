# Story 57.1 - Event sans Archipelago : un parcours d'inscription propre

**Status:** review
**Epic:** 57 - Events hors Archipelago (`_bmad-output/planning-artifacts/epics/epic-57-events-hors-archipelago.md`)
**Date:** 2026-12-08
**Issue:** #1254
**Dépend de:** rien.

## Story

En tant qu'inscrit à une soirée sans partie Archipelago,
je veux m'inscrire sans passer par une étape de choix de jeux qui ne me concerne pas,
afin de confirmer ma place en deux clics sans croire qu'il manque quelque chose.

## Décisions

1. **Rien ne change côté règle métier** : l'API n'exige déjà un jeu que si `game_selection_enabled` est actif
   (`RegistrationSubmission::submit`, `AdminRegistrationConfirmation`). La story porte sur le parcours et l'affichage.
2. **Quand la sélection est coupée**, l'étape `/jeux` est sautée : après la réservation, l'inscrit arrive sur le
   récapitulatif (`/recap`). Une URL `/jeux` ouverte à la main redirige vers `/recap`.
3. **Les textes ne promettent plus des jeux à venir.** « La sélection de jeux n'est pas encore disponible » ne s'affiche
   plus pour un event sans sélection.
4. **Le hub admin** n'affiche plus « Sélection non configurée » comme un manque : la ligne Jeux dit « Pas de partie
   Archipelago », et les sections propres à Archipelago (slots, YAML, génération, équilibre, sessions) sont masquées ou
   repliées quand la sélection est coupée.
5. Le basculement de la sélection après ouverture des inscriptions n'est pas traité ici (déjà possible côté admin) ;
   on vérifie seulement qu'un inscrit déjà confirmé n'est pas bloqué.

## Critères d'acceptation

1. Sur un event sans sélection Archipelago, un membre réserve puis confirme son inscription sans voir l'étape `/jeux`.
2. Le récapitulatif n'affiche ni bloc « Mes jeux » ni lien vers `/jeux` ; Mon compte > Inscriptions n'affiche pas le
   bouton « Mes jeux ».
3. Mon event (épic 53) n'affiche ni slot, ni YAML, ni connexion à la session ; la checklist ne contient pas d'étape liée
   aux jeux.
4. Le hub admin affiche « Pas de partie Archipelago » et masque les sections propres à Archipelago.
5. Sur un event avec sélection, le parcours actuel est inchangé.

## Tests et gates

6. Front : redirection après réservation selon le drapeau (`registration-eligibility-gate.tsx`), redirection de
   `/jeux` vers `/recap`, récapitulatif et compte sans « Mes jeux », hub admin. API : test fonctionnel de confirmation
   sans jeu sur un event sans sélection (s'il n'existe pas déjà), et checklist de Mon event.
7. `composer gates` et `pnpm gates` verts.

## Tasks / Subtasks

- [x] **Task 1** - Parcours : `registration-eligibility-gate.tsx` (lien `jeux` / `recap`), `game-selection-gate.tsx`
  (redirection quand le drapeau est coupé), `registration-recap-gate.tsx` (blocs jeux conditionnels).
- [x] **Task 2** - Mon compte : `account-registrations.tsx`, bouton « Mes jeux » conditionnel (exposer le drapeau dans
  la réponse si absent).
- [x] **Task 3** - Mon event : checklist et sections sans étape de jeux.
- [x] **Task 4** - Hub admin : libellé de la ligne Jeux, sections Archipelago masquées.
- [x] **Task 5** - Tests et gates.

## Dev Notes

- Repères : `frontend/src/features/events/game-selection-gate.tsx` (`canContinueToRecap`, message ligne ~544),
  `registration-recap-gate.tsx`, `registration-eligibility-gate.tsx:261`, `features/auth/account-registrations.tsx:179`,
  `features/admin/event-hub/admin-event-hub.tsx:140`.
- Mode mixte (cadrage, point 4) : le vote de 57.3 s'ajoute indépendamment ; ne pas lier son affichage à ce drapeau.

## Dev Agent Record

### Implémentation

- **Parcours** : la réponse d'éligibilité porte `event.gameSelectionEnabled`. Sans sélection, l'écran « Place réservée »
  mène à l'étape des questions (`stepAfterReservation`), qui passe d'elle-même au récapitulatif quand l'orga ne pose
  rien. Une URL `/jeux` ouverte à la main redirige vers les questions ou le récapitulatif (`afterGamesHref`), un
  squelette couvre la transition. Les branches « sans sélection » mortes de l'étape `/jeux` sont retirées, dont le
  message « pas encore disponible ».
- **Annulation** : elle n'existait que sur l'étape `/jeux`. Elle passe dans `registration-cancel.tsx`
  (`CancelRegistration`, `RegistrationCancelledScreen`), utilisé par `/jeux` et par le récapitulatif d'un event sans
  sélection. La lecture du message d'erreur passe par un type guard (`cancelFailureMessage`) au lieu d'un `as`.
- **Fil d'étapes** : `registrationSteps(currentStep, withQuestions, withGames)` garde la numérotation complète et
  retire l'étape des jeux. Le récapitulatif et l'étape des questions la masquent ; l'étape des questions lit le
  drapeau via la requête du récapitulatif, partagée (`registrationRecapQuery` dans `events-api.ts`).
- **Récapitulatif** : textes sans « vérifie tes jeux », bouton « Modifier ma sélection » masqué.
- **Mon compte** : `GET /account/registrations` porte `gameSelectionEnabled` ; « Mes jeux » devient « Mon inscription »
  (lien vers le récapitulatif) sans sélection.
- **Mon event** : la checklist n'avait déjà pas d'étape de jeux sans sélection (`RegistrantChecklist`) ; la carte de
  session (`HubGame`) est masquée sans sélection.
- **Hub admin** : la ligne Jeux dit « Pas de partie Archipelago » ; Équilibre et Run et sessions disparaissent du hub
  et de la barre d'onglets (`eventNavGroups(eventId, withGames)`).

### Tests

- API : `RegistrationEligibilityTest::testEligibilitySaysWhetherTheEventHasAGamesStep`,
  `AccountRegistrationsTest` (drapeau faux et vrai). La confirmation sans jeu était déjà couverte
  (`RegistrationSubmitTest::testGameSelectionDisabledConfirmsWithoutGames`).
- Front : `registration-fixes.test.ts` (étape après réservation, fil d'étapes, message d'annulation),
  `event-hub.test.tsx` (sections Archipelago masquées dans le hub et les onglets).
- `./scripts/gates.sh` vert (api ParaTest + front).
