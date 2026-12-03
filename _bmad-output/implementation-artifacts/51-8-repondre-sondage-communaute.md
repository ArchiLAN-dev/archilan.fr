# Story 51.8 - Le membre voit et répond aux sondages communauté (compte, accueil, mail)

**Status:** ready-for-dev
**Epic:** 51 - Sondages (`_bmad-output/planning-artifacts/epics/epic-51-sondages.md`)
**Date:** 2026-12-02
**Branche:** `feature/epic-51-story-8-repondre-sondage-communaute` (depuis la branche de 51.7)
**Dépend de:** 51.7.

## Story

En tant que membre concerné par un sondage communauté,
je veux être prévenu, le retrouver dans mon compte et sur l'accueil, et y répondre,
afin que l'orga ait mon avis sans que j'aie à passer par un événement.

## Contexte

- Aujourd'hui un membre ne trouve un sondage que par l'encart de la page de l'événement
  (`features/surveys/event-survey-banner.tsx`, `GET /api/v1/events/{eventId}/my-surveys`) ou par le lien du mail
  51.3, qui mène à `/evenements/{slug}/sondages/{surveyId}`.
- Un sondage communauté n'a pas de page d'événement : il faut une page de réponse et des points d'entrée propres.
- Choix de Jean le 2026-12-02 : mail + notification, page `/compte/sondages`, bandeau sur l'accueil.
- Pages compte existantes sous `frontend/src/app/(public)/compte`.

## Décisions

1. **`GET /api/v1/me/surveys`** : les sondages publiés et ouverts dont je fais partie du public, tous types
   confondus (communauté et événement), avec `answered`, `closesAt`, `eventTitle` nul pour un sondage communauté.
   Les sondages fermés auxquels j'ai répondu restent listés 30 jours (section « Déjà répondu »).
2. **Page de réponse `/sondages/{surveyId}`** pour un sondage communauté, avec `survey-response-form.tsx` réutilisé.
   Les sondages d'événement gardent leur URL actuelle ; `/sondages/{id}` d'un sondage d'événement redirige vers elle.
3. **`/compte/sondages`** : « À répondre » puis « Déjà répondu », lien vers la page de réponse. Entrée dans le menu
   compte avec une pastille du nombre à répondre.
4. **Bandeau d'accueil** (accueil connecté seulement) : « Un sondage t'attend : <titre> », jusqu'à réponse ou
   fermeture ; le plus proche de la fermeture s'il y en a plusieurs, avec « et N autres » vers `/compte/sondages`.
   Masquable pour la session (pas de stockage serveur).
5. **Mail, notification, push** : le circuit 51.3 (`NotifySurveysHandler`, `SurveyAnnouncer`, ouverture + relance
   automatique + relance manuelle) s'applique tel quel. Le lien pointe vers `/sondages/{id}` ; le gabarit de mail
   sans événement n'affiche pas de ligne « Événement ».
6. Le SSR est anonyme (cookie host-bound, mémoire `frontend_ssr_auth_cookie`) : bandeau et page compte se chargent
   côté client via `apiFetch`.

## Critères d'acceptation

1. `GET /api/v1/me/surveys` renvoie exactement les sondages dont le membre fait partie du public (tests : sondage
   `members`, `adherents` adhérent et non adhérent, sondage d'événement inscrit et non inscrit, brouillon absent).
2. `/sondages/{surveyId}` permet de répondre à un sondage communauté (nominatif modifiable jusqu'à la fermeture,
   anonyme définitif), avec les erreurs 51.2 (`survey_not_eligible`, `survey_closed`).
3. `/compte/sondages` liste « À répondre » et « Déjà répondu » ; le menu compte affiche la pastille.
4. Le bandeau d'accueil apparaît pour un membre concerné qui n'a pas répondu, disparaît après réponse, ne s'affiche
   jamais pour un visiteur anonyme.
5. À l'ouverture d'un sondage communauté avec `sendEmail`, chaque membre du public reçoit mail + notification
   (+ push s'il est abonné) une seule fois ; relances 51.3 identiques.
6. `pnpm gates` et `composer gates` verts ; tests jest du bandeau, de la page compte et de la page de réponse.

## Tâches

- [ ] API `GET /api/v1/me/surveys` + requête DBAL (AC 1)
- [ ] Page `/sondages/[surveyId]` et redirection des sondages d'événement (AC 2)
- [ ] Page `/compte/sondages` + pastille du menu compte (AC 3)
- [ ] Bandeau d'accueil (AC 4)
- [ ] Mail / notification / push sans événement : gabarit et lien (AC 5). Lever le verrou de 51.7 :
      `SurveyAnnouncer::canAnnounce()` (passe */10 et relance 409 `survey_not_announced_yet`) et son test dans
      `SurveyNoticesTest`
- [ ] Tests et gates (AC 6)
