# Deferred Work

## Deferred from: code review of story-7.7 (2026-06-24) - re-triaged by story 33.8 (2026-07-05)

All four items were re-triaged in story 33.8 (`33-8-tech-debt-cleanup-and-deferred-item-triage.md`,
triage table = audit of record). Outcomes:

- **Twitch outage cached as all-offline (60s)** - **RESOLVED (33.8 D1).** `fetchLiveLogins()` now
  returns `null` when Twitch is unavailable (token fetch failed / every chunk failed), distinct from
  the authoritative empty map; `ParticipantStreamsView::liveMap` caches an outage for only 15s
  (self-heal) vs 60s for authoritative results. Missing credentials still yields `[]` (permanent
  config state, not an outage). Covered by `tests/Unit/Streaming/ParticipantStreamsViewTest`.
- **Label-"twitch" + non-Twitch host yields an attacker-chosen login** - **FORMALLY ACCEPTED (33.8 D2).**
  Unfixable without per-user Twitch OAuth and pointless to fix: a user can put a real
  `twitch.tv/<anyone>` URL anyway; the login is grammar-validated; channel ownership is unverifiable
  by design. Displaying someone else's channel on your own card yields no privilege.
- **Shared embed hidden, not unmounted, below `sm`** - **RESOLVED (33.8 D3).** The embed render is
  now gated by a `useSyncExternalStore` subscription to `(min-width: 640px)` in
  `participant-streams.tsx`, unmounting the iframe below `sm` (the CSS `hidden sm:block` class stays
  as paint guard, and the click handler already used the same media query).
- **Same Twitch login across two distinct users** - **FORMALLY ACCEPTED (33.8 D4).** Pathological
  input (two users claiming one channel); the backend dedups by userId so the data is correct, and a
  single shared embed showing the (single) shared channel is the only sensible rendering.

Nothing remains deferred from story 7.7.

## Deferred from: code review of 33-16-domain-setters-business-methods (2026-07-11)

- **DDD validator text rules can false-positive on literals in comments/strings.** All the
  validator's content rules (clock calls, clock constructs, forbidden imports, and the new AC-D5
  setter rule) run regexes over raw `file_get_contents` - a Domain file whose doc-comment or string
  literal contains a matchable form (e.g. a public set-prefixed declaration example) would fail the
  gate. Latent only (tree is green; the 33.15 self-match lesson is documented). Proper fix is a
  tokenizer-based scan (`token_get_all`) across all rules - natural companion to story 33.17
  (validator extension), not a per-rule patch.
- **`Post`/`Event`: `attachCoverImage` always touches `updatedAt`, sibling `clearCoverImageKey`
  (`?\DateTimeImmutable $now = null`) touches conditionally.** Divergent timestamp contracts on the
  same field within one aggregate. `clearCoverImageKey` predates 33.16 and is out of AC-D5 scope
  (not set-prefixed); align its signature (require the clock) next time those entities are touched.

## Deferred from: epic 37, bascule wss (2026-08-13)

- **L'exposition publique du port du bridge reste ouverte.** L'epic 37 referme le port Archipelago
  de chaque run, pas celui du bridge. Constat du 2026-08-13 : `BRIDGE_HTTP_HOST=archilan.fr` en
  production, donc l'API appelle le bridge d'une session sur `http://archilan.fr:{bridgePort}` -
  elle sort du conteneur vers l'IP publique et revient par le port publié. Les ports
  `25000-25099` sont donc joignables depuis Internet, protégés par le seul token du bridge.

  **Conséquence immédiate à ne pas oublier : ne pas filtrer cette plage au pare-feu.** Ça couperait
  l'API de tous les bridges, donc la génération et le suivi des runs.

  La sortie propre existe déjà : le conteneur s'appelle `archilan-bridge-{sessionId}`
  (`orchestrateur/internal/docker/client.go`) et vit sur le même réseau que `api-web`. L'API
  pourrait le joindre en interne sur `archilan-bridge-{sessionId}:5000`, exactement comme Traefik
  joint `ap-server-{sessionId}:38281`. Ce n'est pas un changement de variable : l'API compose
  aujourd'hui `{host}:{bridgePort}`, il faudrait qu'elle compose un nom par session sur un port
  fixe.

  **À faire après la bascule, pas avant** : c'est elle qui prouvera empiriquement que le routage par
  nom de conteneur fonctionne sur cette machine - l'hypothèse centrale de ce travail. Story à
  rédiger alors, sous le nom « 37.7 - fermer l'exposition publique du bridge ».

## Deferred from: story 54.8, campagne de compatibilité des trackers (2026-11-17)

- **Sauvegarde des items Lua** : `SaveFunc`/`LoadFunc` ne sont pas lus. L'état d'un item créé par
  `ScriptHost:CreateLuaItem` repart de zéro au rechargement de la page (l'autotracking le reconstruit).
- **Progression des scripts asynchrones** : `AsyncProgress` est accepté sans effet ; un script asynchrone tourne
  d'un bloc avant l'affichage, pas en arrière-plan.
- **Packs cassés en amont** : A Link Between Worlds (`floors.json`), Luigi's Mansion (`scripts/utils.lua`,
  `ghost_rando_table.lua`), Majora's Mask (`scripts/inverse_rules.lua`). À signaler aux auteurs ou attendre une
  release corrigée ; rien à faire côté site.


## Deferred from: story 54.11, parité PopTracker (2026-11-18)

Reportés après l'inventaire (`54-11-parite-poptracker-ecarts.md`). Raison commune : rares dans les packs Archipelago
de la campagne, ou purement cosmétiques ; aucun n'empêche un pack de se charger ni ne fausse la logique.

- **Formes de pin 0.36** (`trapezoid`, `triangle`, `concave_kite`, `location_orientation`, `border_strength`) : dessinées
  en carré. C'est pourquoi `PopVersion` vaut 0.35.4 et pas 0.36.0 : un pack qui teste 0.36 garde ses formes anciennes.
- **`max_width` / `max_height`** des layouts, **`overlay_background`** et taille de police des badges,
  `SetOverlayBackground` / `SetOverlayFontSize` : ignorés.
- **`AddClasses` / `class`** (styles CSS du pack) et **`settings.json`** du pack : ignorés, l'habillage reste celui du site.
- **Clic du milieu des items Lua** (`OnMiddleClickFunc`) : pas de clic du milieu sur l'écran (téléphone).
- **`UiHint` `Zoom` / `Pan`** : ignorés (journal info) ; seul `ActivateTab` est suivi.
- **`recentpins`** : widget non dessiné.
- **`SaveFunc` / `LoadFunc`, `AsyncProgress`** : déjà reportés par la 54.8, inchangés.
- **Twilight Princess** : récursion sans fin dans le pack (`scripts/control.lua`, lignes 5-6, `has` → `hasAll` →
  `has`), arrêtée par le garde-fou ; à signaler à l'auteur du pack.

## Deferred from: code review of 9-63-exclusions-mises-de-cote.md (2027-01-01)

- **Session régénérée sous le même id** : `STOPPED -> GENERATING` garde les lignes de `session_set_aside_check` (joueur
  comme exclus) et celle de `session_set_aside_seed`. Les exclusions de la nouvelle génération ne sont pas posées, les
  anciennes restent. Même comportement qu'en 9.62 pour les mises de côté du joueur ; à traiter ensemble (purge à la
  transition vers la génération, ou clé par seed Archipelago).
- **Sessions hebdo** : l'amorçage écrit pour tout slot poussé, comme l'élagage de la 9.62 ; lignes sans usage.
- **Tests de l'image sans vrai YAML** : la fonction et le câblage sont testés, pas une génération réelle (Archipelago
  absent hors image). À voir sur une vraie partie après le tag.

## Deferred from: code review of 33-38-forcer-la-resolution-pendant-le-demarrage.md (2027-01-01)

- **`NullRunnerGateway::$nextSessionInfo` statique** : le double de test de l'orchestrateur garde sa réponse dans une
  propriété statique modifiable, contraire à la règle « no static mutable ». Antérieur à la 33.38.

## Deferred from: code review of 33-36-filleerror-d-un-seul-slot.md (2027-01-01)

- **`Player N` non recoupé avec le slot** : un `FillError` dont tous les objets sont au joueur 2 et tous les
  emplacements vides chez Alice accuse Alice, même si Alice n'est pas le joueur 2 (règles d'objets croisées entre
  mondes). Cas rare ; recouper demanderait de fiabiliser le numéro Archipelago de chaque slot (ordre des YAML dans
  Generate.py). À reprendre si un cas réel se présente.

## Deferred from: code review of 9-62-checks-mis-de-cote.md (2027-01-02)

- **Lignes sans limite** : un joueur du slot peut mettre de côté n'importe quel `locationId`, avec n'importe quel nom,
  sans plafond par slot ; le nettoyage relit toutes les lignes du slot à chaque envoi du suivi.
- **Compteur de la grille** : il compte toutes les lignes ; un check fait reste compté jusqu'au prochain envoi du
  suivi qui le nettoie (la page du slot, elle, croise avec les listes en direct).
- **500 au lieu de 422** : un octet NUL au milieu du nom (refusé par Postgres), ou un numéro de slot au-delà de
  2^31-1 envoyé par un admin.

## Deferred from: code review of 33-35-robustesse-des-appels-sortants.md (2027-01-02)

- **Plafond de téléchargement de 80 Mo** : l'OOM constaté venait d'un apworld d'environ 40 Mo ; entre ~45 et 80 Mo, le
  contenu, le corps multipart et les tampons curl peuvent encore dépasser un worker de 128 Mo. `on_progress` compte
  les octets reçus, pas la taille décompressée d'une réponse gzip. À revoir si un OOM réapparaît.
- **Sentinelle « monde » sans slot** : l'AC 5 voulait passer en warning un échec attribué à un monde ; seul un slot
  connu de la session (33.36) fait baisser le niveau.

## Deferred from: code review of 9-61-yaml-joueur-envoye-tel-quel.md (2027-01-02)

- **`game:` pondéré refusé** : `game: {A Link to the Past: 1, Factorio: 1}` est valide pour Archipelago, mais
  `RunnerGateway::resolveGame` n'accepte qu'une chaîne et la configuration échoue (« no resolvable game »). Antérieur
  à la 9.61.
- **Accolades dans un nom de slot** : Archipelago remplace `{player}`, `{number}`... même entre guillemets ; un nom de
  slot qui en contient ne correspondrait plus au slot du site. Vérifier si la saisie des noms les interdit.
