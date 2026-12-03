# Story 51.9 - Groupes d'utilisateurs gérés par l'admin, public d'un sondage

**Status:** review
**Epic:** 51 - Sondages (`_bmad-output/planning-artifacts/epics/epic-51-sondages.md`)
**Date:** 2026-12-02
**Branche:** `feature/epic-51-story-9-groupes-utilisateurs` (depuis la branche de 51.7 ; indépendante de 51.8)
**Dépend de:** 51.7.

## Story

En tant qu'admin,
je veux créer des groupes nommés de membres (ex. « Staff ArchiLAN 4 », « Bêta-testeurs ») et adresser un sondage à
l'un d'eux,
afin de questionner un public précis que rien ne permet de calculer.

## Contexte

- Aucune notion de groupe administré n'existe. `Community\Domain\Entity\FriendGroup` (epic 43) est un groupe d'amis
  **personnel** à un membre : ne pas le réutiliser ni l'étendre.
- Choix de Jean le 2026-12-02 : publics calculés (51.7) **et** groupes manuels (cette story).
- Les groupes servent aux sondages d'abord ; ils sont pensés pour servir plus tard à d'autres envois (annonces,
  accès), donc ils vivent hors de `Surveys`.

## Décisions

1. **Contexte `Community`** (là où vivent membres et profils) : entité `MemberGroup` (id, nom unique 60 car.,
   description optionnelle, créé le / par) et table de liaison `member_group_member` (groupId, userId, ajouté le).
   Pas de hiérarchie, pas de rôle dans le groupe.
2. **Admin seulement** : un membre ne voit pas les groupes dont il fait partie (pas d'exposition côté membre dans
   cette story).
3. **Public `group`** dans `SurveyAudience`, sondage communauté seulement, `audience_group_id` sur le sondage, figé à
   la publication. Appartenance **dynamique** : ajouter un membre au groupe après la publication l'ajoute au public
   (et lui envoie le mail d'ouverture au prochain passage du planificateur 51.3 seulement si l'ouverture n'a pas
   encore été notifiée ; sinon il voit le sondage dans son compte et sur l'accueil).
4. **Suppression** d'un groupe refusée s'il est le public d'un sondage publié (`member_group_in_use`) ; autorisée
   sinon. Renommage libre.
5. `Surveys` lit l'appartenance par un port (`SurveyGroupMembershipInterface`) implémenté en Infrastructure ; il ne
   dépend pas de l'entité `MemberGroup`.

## Critères d'acceptation

1. CRUD admin des groupes : `GET/POST /api/v1/admin/member-groups`, `GET/PATCH/DELETE /api/v1/admin/member-groups/{id}`,
   `PUT/DELETE /api/v1/admin/member-groups/{id}/members/{userId}` (idempotents). Nom unique (409
   `member_group_name_taken`).
2. Un sondage communauté peut avoir le public `group` avec un groupe existant ; refus sur un sondage d'événement
   (`survey_audience_invalid`) ; groupe figé à la publication.
3. `includes`, `members`, `unanswered` justes pour `group` (membre ajouté après publication inclus, membre retiré
   exclu, compte banni exclu).
4. Suppression d'un groupe utilisé par un sondage publié refusée (409 `member_group_in_use`).
5. Front admin `/admin/groupes` : liste (nom, nombre de membres), fiche avec recherche et ajout de membres par pseudo,
   retrait ; le choix du groupe apparaît dans la création de sondage communauté (51.7) avec sa taille.
6. `composer gates` et `pnpm gates` verts, `app:architecture:ddd` sans nouvelle dépendance `Surveys` vers `Community`.

## Tâches

- [x] Domaine `Community` : `MemberGroup`, règles de nom, repository (AC 1)
- [x] Application + Présentation : commandes et requêtes admin, routes (AC 1, 4)
- [x] Migration : `member_group`, `member_group_member`, `survey.audience_group_id` (AC 1, 2)
- [x] `Surveys` : public `group`, port d'appartenance, adapter DBAL (AC 2, 3)
- [x] Front admin `/admin/groupes` + choix du groupe dans la création de sondage (AC 5)
- [x] Tests et gates (AC 6)

## Notes de développement (2026-12-03)

- **Community** : `MemberGroup` (nom 1 à 60 caractères, description 500 au plus, vide = aucune) et `MemberGroupMember`
  (clé `(group_id, user_id)`, ajout et retrait idempotents). Unicité du nom sans tenir compte de la casse, vérifiée par
  l'application (`member_group_name_taken`), pas par un index fonctionnel (évite un faux positif de `migrations:diff`).
  `ManageMemberGroups` (commande), `AdminMemberGroupQuery` (lecture), `AdminMemberGroupController`. Ajouter un compte
  supprimé ou inconnu : 404 `user_not_found`. Suppression refusée si un sondage **publié** vise le groupe
  (`member_group_in_use`, port `MemberGroupUsageInterface` lu en DBAL sur `survey`) ; un brouillon ne retient pas son
  groupe (il échouera alors à la révision avec `survey_audience_group_invalid`).
- **Surveys** : public `group` (`needsEvent() = false`, donc refusé sur un sondage d'événement avec
  `survey_audience_invalid`). `survey.audience_group_id` figé à la publication comme le public (`survey_locked_field`).
  Groupe absent ou inconnu : 422 `survey_audience_group_invalid`. Appartenance lue par le port
  `SurveyGroupMembershipInterface` (adapter `DbalSurveyGroupMembership` sur les tables, aucune classe de Community
  importée) ; `DbalSurveyAudienceQuery` l'applique comme les adhérents, sur la base des comptes non bannis et non
  supprimés : appartenance dynamique, banni exclu.
- Annonce : le circuit 51.3 / 51.8 s'applique tel quel au public `group` (aucun code spécifique).
- **Migration** `Version20261203120000` : `member_group`, `member_group_member` (+ index `user_id`),
  `survey.audience_group_id`. `down()` supprime les sondages `group` et leurs lignes avant de retirer la colonne.
- **Front** : `/admin/groupes` et `/admin/groupes/[groupId]` (ajout par pseudo ou mail via `UserCombobox`, retrait,
  renommage, suppression). L'entrée Utilisateurs du menu devient un onglet Comptes + Groupes (groupe de routes
  `(membres)`, adresses inchangées). Choix du groupe avec sa taille dans la création et l'édition d'un sondage
  communauté.
- Tests : `tests/Functional/MemberGroupTest.php` (6), `tests/Unit/Community/MemberGroupTest.php`,
  `SurveyTest` (2 cas `group`), `member-groups.test.tsx`, menu admin (27 adresses).
