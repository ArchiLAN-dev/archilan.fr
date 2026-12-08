# Story 57.7 - Inscription en un clic et marges des pages admin d'un événement

**Status:** review
**Epic:** 57 - Events hors Archipelago (`_bmad-output/planning-artifacts/epics/epic-57-events-hors-archipelago.md`)
**Date:** 2026-12-09
**Issue:** #1270
**Livraison:** hotfix v1.3.1 (retours de Jean après la v1.3.0)

## Story

En tant que membre qui s'inscrit à une soirée sans partie Archipelago (ArchiGAME),
je veux m'inscrire en un clic et qu'on me propose tout de suite les jeux de la soirée,
afin de ne pas confirmer deux fois une inscription qui n'a rien à choisir.

En tant qu'admin d'un événement,
je veux que toutes les pages de l'événement aient les mêmes marges,
afin qu'une nouvelle page ne sorte plus collée aux bords.

## Constats (v1.3.0)

- Sans sélection Archipelago, il faut « Commencer l'inscription » (réservation), puis « Confirmer mon inscription »
  (écran « Place réservée »), puis « Confirmer l'inscription » sur le récapitulatif. La réservation en deux temps ne
  servait qu'à laisser choisir ses jeux avant de confirmer ; l'API n'a pas d'expiration de réservation.
- L'écran « Inscription confirmée » ne propose pas les jeux de la soirée : la section des propositions n'est que sous
  le récapitulatif.
- `/admin/evenements/{id}/vote` n'a aucune marge ; chaque sous-page d'un événement porte la sienne, avec des valeurs
  différentes (`px-4 py-10`, `p-6 md:p-8`, `px-4 pb-10 pt-6 md:px-6`, rien).

## Décisions (Jean, 2026-12-09)

1. **Un seul clic sans sélection Archipelago** : « S'inscrire » réserve puis confirme aussitôt (mail de confirmation
   compris). S'il y a des questions de l'orga à l'inscription, on y passe, et la confirmation part à la fin des
   réponses, sans repasser par le récapitulatif. Avec sélection Archipelago, rien ne change.
2. **L'écran de confirmation pousse aux jeux** : quand l'événement a un vote sur les jeux, la section des propositions
   s'affiche sur l'écran « Inscription confirmée », avant le Discord.
3. **Marges dans le layout** : le layout commun des pages d'un événement admin porte la marge ; les sous-pages et
   l'accueil du hub n'en portent plus.
4. Livré en hotfix v1.3.1.

## Critères d'acceptation

1. Sur un événement sans sélection et sans questions, un clic inscrit et confirme : écran « Inscription confirmée »,
   mail de confirmation, inscription au statut confirmé.
2. Avec des questions à l'inscription, le clic mène aux questions ; la dernière réponse confirme l'inscription et
   affiche l'écran de confirmation. Une question obligatoire non répondue bloque toujours la confirmation.
3. Quand l'événement a un vote sur les jeux, l'écran de confirmation affiche la section des propositions.
4. Sur un événement avec sélection Archipelago, le parcours est inchangé.
5. Toutes les pages `/admin/evenements/{id}/*` ont la même marge, fournie par le layout, sans marge doublée.

## Tests et gates

6. Front : tests du parcours (choix de l'étape, libellés, écran de confirmation avec propositions) et du layout.
7. `pnpm gates` et `composer gates` verts.

## Tasks / Subtasks

- [x] **Task 1** - Inscription en un clic (panneau d'éligibilité, étape des questions).
- [x] **Task 2** - Écran de confirmation partagé, avec la section des propositions.
- [x] **Task 3** - Marge dans le layout admin d'un événement, retirée des sous-pages.
- [x] **Task 4** - Tests, gates, hotfix v1.3.1.

## Dev Agent Record

### Réalisé

- **Un clic** : `EligiblePanel` (`registration-eligibility-gate.tsx`), sans sélection Archipelago, affiche « S'inscrire »,
  réserve puis appelle `submitRegistration` (`events-api.ts`, nouveau, lecture par type guards). Questions de l'orga à
  l'inscription : on y va d'abord ; une question obligatoire non répondue (`registration_survey_incomplete`) y renvoie
  aussi. Une autre erreur garde la place et affiche l'écran « Place réservée » avec le motif.
- **Questions** : `RegistrationQuestionsGate` confirme l'inscription à la dernière réponse quand l'événement n'a pas de
  sélection et que l'inscription n'est pas encore confirmée, puis affiche l'écran de confirmation.
- **Écran de confirmation** : `RegistrationConfirmedScreen` (`registration-confirmed.tsx`) sorti du récapitulatif,
  partagé ; `withProposals` affiche la section des propositions (rien sans vote). Sur le récapitulatif il reste sans,
  la section étant déjà sous le récapitulatif.
- **Marges** : le layout `/admin/evenements/[eventId]` porte `px-4 pb-10 pt-6 md:px-6` ; retirée de l'accueil du hub
  et de 10 composants de sous-pages (inscriptions, jeux, modifier, partenaires, pelles, présences, QR, sessions,
  sondages). La barre d'enregistrement collante de la sélection de jeux s'étend au bord de la nouvelle marge.

### Écarts

- Côté API, rien ne change : la confirmation reste `POST /registrations/{id}/submit`, appelée juste après la
  réservation.

### Tests

- `frontend/src/features/events/registration-one-click.test.tsx` (jsdom : un clic, questions d'abord, question
  obligatoire, échec, parcours Archipelago inchangé, `submitRegistration`).
- `frontend/src/features/admin/event-hub/admin-event-layout.test.tsx`.
