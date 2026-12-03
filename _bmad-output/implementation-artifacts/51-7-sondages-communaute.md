# Story 51.7 - Sondages sans événement, pour la communauté (API + admin)

**Status:** review
**Epic:** 51 - Sondages (`_bmad-output/planning-artifacts/epics/epic-51-sondages.md`)
**Date:** 2026-12-02
**Branche:** `feature/epic-51-story-7-sondages-communaute` (depuis `develop`)
**Dépend de:** 51.1 à 51.6 (livrées). Avant 51.8 et 51.9.

## Story

En tant qu'admin,
je veux créer un sondage qui n'est rattaché à aucun événement et l'adresser à toute la communauté ou à un public
calculé (adhérents, anciens participants),
afin de poser une question à la communauté sans passer par Discord.

## Contexte

- Demande de Jean le 2026-12-02 : « les sondages devraient être créables sans qu'ils soient rattachés à un event,
  on peut l'envoyer à un groupe d'utilisateurs ou à tous les utilisateurs ». Choix : publics calculés **et**
  groupes gérés par l'admin (51.9). Affichage : mail + notification, page `/compte/sondages`, bandeau d'accueil
  (51.8).
- L'epic 51 l'avait rangé « hors périmètre (pour plus tard) : sondages sans événement, nouveau public membres ».
- Aujourd'hui tout suppose un événement :
  - `Survey::$eventId` non nul, index `idx_survey_event`, création par `POST /api/v1/admin/events/{eventId}/surveys` ;
  - `SurveyAudience` = `registration | registrants | participants`, toutes lues sur les inscriptions de l'événement
    (`DbalSurveyAudienceQuery`, qui renvoie un `registrationId` par membre) ;
  - `SurveyGate::assertAnswerable(..., string $eventId, ...)` et `SurveyAnnouncer` (titre de l'événement dans le
    mail, via `SurveyEventInterface`) ;
  - résultats 51.4 / 51.6 : vue « Par inscrit » adossée à l'inscription.
- Adhérents à jour : `Membership` (`ActiveMembershipQueryInterface`, `expires_at >= now`).

## Décisions

1. **`eventId` devient nullable.** Un sondage sans événement est un sondage « communauté ». Rien d'autre ne change
   dans le cycle de vie (brouillon, publication qui fige public et anonymat, période, relances).
2. **Nouveaux publics** (énumération fermée `SurveyAudience`), réservés aux sondages communauté :
   - `members` (« Tout le monde ») : tous les comptes non bannis et non supprimés, e-mail vérifié ou non (demande de
     Jean : « pouvoir envoyer à tout le monde ») ; le mail ne part qu'aux adresses vérifiées, les autres voient la
     notification et le sondage sur le site ;
   - `adherents` : comptes avec une adhésion à jour à l'instant de la lecture ;
   - `alumni` : comptes qui ont été « participants » (définition 51.2) d'au moins un des événements choisis par
     l'admin. La liste d'événements est stockée sur le sondage (`audience_event_ids`, JSON) et figée à la
     publication comme le public ;
   - `group` : réservé à 51.9 (ne pas l'ajouter ici).
   Un sondage d'événement garde les trois publics existants. Croisement refusé : `members` sur un sondage
   d'événement, `registrants` sans événement → `survey_audience_invalid`.
3. **Public dynamique**, comme aujourd'hui : l'appartenance est évaluée à la lecture. Un compte créé ou une adhésion
   payée après la publication entre dans le public.
4. **`SurveyAudienceQueryInterface`** prend un objet de portée (`SurveyScope` : eventId nullable, public, ids
   d'événements alumni, plus tard id de groupe) au lieu de `(audience, eventId)`. `members()` renvoie un
   `registrationId` nullable : nul pour un sondage communauté.
5. **Routes admin** : `GET/POST /api/v1/admin/surveys` (liste et création des sondages communauté, filtre
   `?scope=community`). Les routes `/admin/surveys/{id}/...` existantes servent les deux sortes. La création
   d'événement reste sur `/admin/events/{eventId}/surveys`.
6. **Résultats** : la vue « Par inscrit » devient « Par membre » pour un sondage communauté (nom affiché, lien profil),
   même règle nominatif seulement.
7. **Taille du public affichée avant publication** (`audienceSize` dans le détail admin), et confirmation explicite
   côté front au-delà de 100 destinataires si l'option mail est cochée : l'envoi part par OVH / dyosis.com
   (voir la note délivrabilité ci-dessous).

## Critères d'acceptation

1. Un admin crée, modifie, publie et supprime (brouillon) un sondage sans événement via `/api/v1/admin/surveys`, avec
   les mêmes règles de questions et d'options que 51.1.
2. Les publics `members`, `adherents` et `alumni` sont acceptés seulement sans événement ; les trois publics
   d'événement seulement avec ; tout autre croisement renvoie 422 `survey_audience_invalid`.
3. `alumni` exige au moins un événement existant ; la liste est figée à la publication (`survey_locked_field`).
4. `SurveyGate`, `includes()`, `members()` et `unanswered()` répondent juste pour les trois nouveaux publics
   (tests fonctionnels : compte banni exclu, adhésion expirée exclue, participant d'un événement choisi inclus,
   inscrit non participant exclu).
5. Le détail admin expose `audienceSize` ; la liste admin `/admin/sondages` affiche les sondages communauté avec leur
   public et leur état.
6. Les sondages d'événement existants ne changent pas de comportement (suite 51.x verte sans modification de test
   autre que les signatures).
7. Migration : `event_id` nullable, colonne `audience_event_ids` (JSONB, défaut `[]`), aucun DROP proposé par
   `migrations:diff` n'est accepté sans vérification (voir mémoire doctrine diff).
8. Front admin : entrée « Sondages » dans le menu admin (`/admin/sondages`), création avec choix du public (et des
   événements pour `alumni`), éditeur 51.1 réutilisé, résultats 51.4 / 51.6 réutilisés avec « Par membre ».

## Tâches

- [x] Domaine : `eventId` nullable, `audienceEventIds`, règles de croisement public / événement, verrou à la
      publication (AC 2, 3)
- [x] Application : `SurveyScope`, `SurveyGate`, `SurveyAnnouncer` sans événement (titre du sondage seul) (AC 4)
- [x] Infrastructure : `DbalSurveyAudienceQuery` pour `members`, `adherents`, `alumni` ; migration (AC 4, 7)
- [x] Présentation : routes `/api/v1/admin/surveys`, `audienceSize` (AC 1, 5)
- [x] Front admin : `/admin/sondages`, création, réutilisation éditeur et résultats (AC 8)
- [x] Tests fonctionnels et unitaires, `composer gates` et `pnpm gates` verts (AC 6)

## Notes

- **Écarts d'implémentation** :
  - `GET /api/v1/admin/surveys` renvoie directement les sondages communauté (pas de filtre `?scope=`) ;
  - `sendEmail` vaut `false` par défaut à la création d'un sondage communauté (`true` pour un sondage d'événement),
    période proposée : maintenant + 7 jours ;
  - `alumni` : 1 à 20 événements (`survey_audience_events_invalid`), participant = place dans une session lancée,
    ou inscription réservée et soumise si l'événement n'a lancé aucune session (définition 51.2) ;
  - vue « Par membre » : nom affiché sans lien (les réponses ne portent pas le slug du profil) ;
  - la notification et le push d'un sondage communauté mènent à `/sondages/{id}`, page livrée par 51.8. En attendant,
    `SurveyAnnouncer::canAnnounce()` retient l'annonce d'un sondage communauté : la passe */10 le saute sans marquer
    l'ouverture, la relance à la main renvoie 409 `survey_not_announced_yet`. 51.7 peut donc partir seule ; 51.8 lève
    ce verrou et l'ouverture part à la première passe ;
  - une annonce envoie un `NotifySurveyRecipientJob` (async) par destinataire : cloche, appareils et mail par membre,
    retentés un par un, la passe reste courte même pour tous les comptes ;
  - le public `adherents` lit `ActiveMembershipQueryInterface::allActiveMemberIds()` (la règle d'adhésion reste dans
    Membership), un participant est décidé par un seul prédicat partagé avec les sondages d'événement ;
  - `audience_event_ids` en JSONB (mapping `jsonb: true`), migration `Version20261123100006`.

- **Délivrabilité** : un envoi `members` part à tous les comptes par OVH en @dyosis.com (mémoire
  `email_deliverability`). Le mail reste une option du sondage (`sendEmail`) ; les envois passent par Messenger, un
  job par destinataire (`NotifySurveyRecipientJob`). Ne pas lancer de campagne `members` avec mail avant d'en parler à Jean.
- Participation : `SurveyParticipation` est déjà clé par membre et sondage, rien à changer pour l'anonymat.
- DDD : `Surveys` ne lit ni `Membership` ni `Registrations` en direct dans l'Application ; passer par l'adapter DBAL
  en Infrastructure comme `DbalSurveyAudienceQuery` aujourd'hui.
