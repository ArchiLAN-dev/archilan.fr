<div align="center">

# 🎲 archilan.fr

### Le hub communautaire et l'ERP événementiel de **ArchiLAN**

*La branche francophone de la communauté mondiale [Archipelago Multi World Randomizer](https://archipelago.gg/) - association loi 1901 basée à Clermont-Ferrand.*

[![Backend Quality](https://github.com/ArchiLAN-dev/archilan.fr/actions/workflows/backend.yml/badge.svg?branch=develop)](https://github.com/ArchiLAN-dev/archilan.fr/actions/workflows/backend.yml)
[![Frontend Quality](https://github.com/ArchiLAN-dev/archilan.fr/actions/workflows/frontend.yml/badge.svg?branch=develop)](https://github.com/ArchiLAN-dev/archilan.fr/actions/workflows/frontend.yml)
[![Security](https://github.com/ArchiLAN-dev/archilan.fr/actions/workflows/security.yml/badge.svg?branch=develop)](https://github.com/ArchiLAN-dev/archilan.fr/actions/workflows/security.yml)
[![Docker Publish](https://github.com/ArchiLAN-dev/archilan.fr/actions/workflows/docker-publish.yml/badge.svg?branch=main)](https://github.com/ArchiLAN-dev/archilan.fr/actions/workflows/docker-publish.yml)

![Next.js](https://img.shields.io/badge/Next.js_16-000?logo=nextdotjs&logoColor=white)
![TypeScript](https://img.shields.io/badge/TypeScript_6-3178C6?logo=typescript&logoColor=white)
![Symfony](https://img.shields.io/badge/Symfony_8.1-000?logo=symfony&logoColor=white)
![PHP](https://img.shields.io/badge/PHP_8.4+-777BB4?logo=php&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL_17-4169E1?logo=postgresql&logoColor=white)
![Docker](https://img.shields.io/badge/Docker-2496ED?logo=docker&logoColor=white)
![Licence](https://img.shields.io/badge/licence-EUPL--1.2-blue)

</div>

---

## ✨ La vision

Archipelago, c'est un randomizer **multi-mondes** : des centaines de jeux (près de 500) reliés dans une même partie, où chaque joueur débloque les objets des autres. C'est génial, c'est technique... et il n'existait **aucune communauté francophone organisée** ni outil pour faire tourner des événements.

**archilan.fr** comble ce vide avec deux casquettes :

- 🌐 **Un hub public** qui rend Archipelago découvrable et accessible au public francophone.
- 🛠️ **Un ERP interne** qui remplace la coordination manuelle (Discord, tableurs) par des outils structurés pour l'équipe bénévole.

> Trois LANs successifs : **14 → 30 → 50 participants** (plafond imposé par la salle, pas par la demande). Affilié Twitch. Ce dépôt, c'est l'infrastructure qui fait tourner tout ça.

---

## 🚀 Ce que la plateforme offre

### Côté joueurs - le hub public

| | Fonctionnalité |
|---|---|
| 🎉 **Événements** | Catalogue public des LANs, pages détaillées, inscription en ligne avec sélection de jeux |
| 🧩 **Configuration de slot** | Éditeur de YAML Archipelago assisté (options par jeu, validation, templates réutilisables) |
| 🕹️ **Parties en un clic** | Lancement d'un serveur Archipelago dédié par session, suivi temps réel de la progression |
| 📅 **Weekly Runs** | Runs hebdomadaires thématiques, classements, leaderboards par catégorie |
| 🎮 **Personal Runs** | Parties privées créées par les membres, à la demande |
| 💡 **Indices & reachability** | Système de hints, sphères d'accessibilité, priorités d'indices |
| 🏆 **Communauté** | Profils joueurs, succès, badges (adhérent, présence live), amis, classements |
| 📰 **Actualités** | News et recaps d'événements |
| 💳 **Adhésion & boutique** | Adhésions en ligne, paiements, espace membre |
| 📺 **Streaming** | Détection de live Twitch, embeds, overlays de session pour les streamers |
| 🔐 **Espace membre** | Compte, activité, inscriptions, parties, amis, confidentialité (RGPD), sécurité |

### Côté équipe - le back-office (ERP)

Un back-office complet pour piloter l'association sans friction :

- **Événements** : création, inscriptions, sélection de jeux, lancement et supervision des sessions (jusqu'au slot individuel).
- **Catalogue de jeux** : synchronisation depuis Google Sheets + enrichissement IGDB, gestion des `.apworld` (import GitHub, suivi des versions), tutoriels d'installation.
- **Weekly Runs** : templates, programmation, suivi.
- **Adhésions & paiements** : suivi, rattachement des paiements.
- **Modération & communauté** : succès, gestion des utilisateurs, modération.
- **Contenu** : actualités, pages d'aide Archipelago.
- **Intégrations** : synchronisation de rôles Discord, configuration des serveurs de session.

---

## 🏗️ Architecture

Monodépôt orienté **DDD / CQRS** côté API. Ce dépôt contient le site et l'API ; les services qui font tourner
les parties vivent dans des dépôts satellites (voir plus bas).

```text
archilan.fr/
├── frontend/        # Next.js 16 (App Router) · React 19 · TypeScript 6 · Tailwind 4 · TanStack Query
├── api/             # Symfony 8.1 · PHP 8.4+ · DDD + CQRS (23 contextes) · Doctrine · Messenger
├── deploy/          # Déploiement continu tiré par la machine de prod (script + timer systemd)
├── docs/            # Exploitation : release, déploiement, Traefik, volumes de session, remontée d'erreurs
├── ops/             # Outillage de LAN (diffusion locale des streams)
├── runner/          # Premier service Python de génération (mai-juin 2026), remplacé par l'orchestrateur, plus déployé
├── scripts/         # gates.sh, setup-worktree.sh, tests de bout en bout
├── _bmad-output/    # Planification et implémentation : PRD, architecture, epics, stories
└── .github/         # CI (qualité, sécurité, images, release)
```

**Pile d'exécution** : PostgreSQL 17 · Mercure (temps réel SSE) · MinIO (stockage objet) · RabbitMQ (messages asynchrones) · Traefik · Docker · GitHub Actions → images GHCR. Les images de prod tournent en PHP 8.5 et Node 26 ; `composer.json` exige PHP 8.4 au minimum.

**Flux d'une partie** : inscription → sélection de jeux + YAML → l'API demande à l'**orchestrateur** de lancer un serveur Archipelago dédié → le **bridge** remonte la progression en temps réel → le **frontend** affiche l'état via Mercure.

### Dépôts satellites

| Dépôt | Rôle | Langage |
|---|---|---|
| [archilan-orchestrateur](https://github.com/ArchiLAN-dev/archilan-orchestrateur) | Cycle de vie des conteneurs de session (un serveur Archipelago par partie) | Go |
| [Archipelago-Bridge](https://github.com/ArchiLAN-dev/Archipelago-Bridge) | Pont REST et WebSocket entre l'API et chaque serveur Archipelago | Python |
| [archilan-archipelago](https://github.com/ArchiLAN-dev/archilan-archipelago) | Image Archipelago : génération multiworld, introspection des apworlds | Python |
| [archilan-orchestrateur-client](https://github.com/ArchiLAN-dev/archilan-orchestrateur-client) | Client PHP de l'orchestrateur | PHP |
| [archilan-bridge-client](https://github.com/ArchiLAN-dev/archilan-bridge-client) | Client PHP du bridge | PHP |
| [archilan-bridge-client-bundle](https://github.com/ArchiLAN-dev/archilan-bridge-client-bundle) | Bundle Symfony qui câble le client du bridge | PHP |

L'API consomme les trois clients PHP par Composer. L'orchestrateur, le bridge et l'image Archipelago sont publiés
sur GHCR et déployés par `docker-compose.prod.yml`. Les gates et la protection de branche décrites plus bas ne
couvrent que ce dépôt. Les satellites ont leurs propres tests ; leur CI de test et leur protection de branche sont
en cours de mise en place (décembre 2026) : voir l'onglet Actions de chacun pour l'état réel.

### Contextes métier (api/src)

23 contextes, liste de référence : `DddArchitectureValidator::CONTEXTS` (un test échoue si `api/CLAUDE.md` s'en écarte).

`Identity` · `Events` · `Registrations` · `GameSelection` · `CatalogSync` · `Sessions` · `SessionConfig` · `WeeklyRuns` · `PersonalRuns` · `Community` · `Content` · `Membership` · `Payments` · `Streaming` · `Communications` · `Realtime` · `Legal` · `Wallet` · `Notes` · `Surveys` · `Trackers` · `GameProposals` · `Shared`

---

## 🧪 Exigence d'ingénierie

Le projet est tenu par des **quality gates** exécutées en CI (`.github/workflows/`) et localement :

| Workflow (check) | Quand | Contrôles | Effet |
|---|---|---|---|
| **Backend Quality** (`Backend`) | chaque PR et push vers `develop` / `main` qui touche `api/` | `composer validate` · `composer audit` · PHPStan niveau max + strict-rules, sans baseline · PHP-CS-Fixer · validateur d'architecture DDD maison · Rector (dry-run) · PHPUnit sur ParaTest et PostgreSQL 17, 0 notice / dépréciation / avertissement toléré | **check requis** |
| | push vers `develop` / `main` | plancher de couverture de lignes (65 %) | bloque le push |
| **Frontend Quality** (`Frontend`) | chaque PR et push qui touche `frontend/` | `pnpm audit` (high et plus) · ESLint 0 avertissement · `tsc` strict · Jest · build Next | **check requis** |
| **Security** | chaque PR, push, et chaque lundi | gitleaks sur tout l'historique · `composer audit` · `pnpm audit` · semgrep (`p/php`, `p/typescript`, `p/security-audit`, les erreurs échouent) | visible sur la PR, non requis |
| | chaque lundi | ZAP baseline passif sur la prod | rapport seulement |
| **Docker Publish** | push vers `develop` / `main`, tags | Trivy (HIGH et CRITICAL corrigeables) avant le push de chaque image ; exemptions datées dans `.trivyignore` | une image vulnérable n'est pas publiée |
| **Deploy script** | changement de `deploy/` | shellcheck | |
| **Release** | fusion d'une PR `release/*` ou `hotfix/*` dans `main` | tag, release GitHub depuis le CHANGELOG, images, retour vers `develop` | |
| **Lighthouse** | à la demande | audit Lighthouse CI du build | indicatif |

Les jobs agrégateurs `Backend` et `Frontend` tournent toujours (`if: always()`) : une PR qui ne touche pas `api/`
n'est jamais bloquée par un check sauté, et une PR qui y touche ne passe pas si un job échoue.

Une commande par couche rejoue les mêmes étapes que la CI : `composer gates` (API) · `pnpm gates` (frontend).
`./scripts/gates.sh` lance les deux en parallèle, PHPUnit sur ParaTest.

Chaque fonctionnalité trace une **story** (méthode BMAD), respecte les frontières DDD (Domaine ← Application ← Infrastructure / Présentation) et n'introduit aucun effet de bord aux frontières. Frontières domaine pures, composants React purs, une unité de travail = une transaction.

---

## ⚡ Démarrage rapide (développement)

**Prérequis** : Docker, Node 26 + pnpm (via corepack), PHP 8.4 ou plus + Composer, Symfony CLI, une clé SSH
GitHub (Composer récupère les clients PHP par `git@github.com`).

```bash
# 0. Dépôts satellites, que docker-compose.yml construit en local (dossiers ignorés par git)
git clone https://github.com/ArchiLAN-dev/archilan-orchestrateur.git orchestrateur
git clone https://github.com/ArchiLAN-dev/Archipelago-Bridge.git bridge
git clone https://github.com/ArchiLAN-dev/archilan-archipelago.git archipelago

# 1. Services locaux (PostgreSQL, Mercure, RabbitMQ, MinIO, orchestrateur...)
#    Le .env racine ne contient que des valeurs de développement.
docker compose up -d

# 2. API (http://localhost:8000), surcharges locales dans api/.env.local
cd api
composer install
symfony server:start --port=8000

# 3. Frontend (http://localhost:3000)
cd frontend
cp .env.example .env.local
pnpm install
pnpm dev
```

Les endpoints applicatifs sont versionnés sous `/api/v1`.

> ⚠️ Ne jamais commiter de secrets réels ni de fichiers d'override locaux (`.env.local`, `.env.prod`).

---

## 📚 Documentation

- 📄 **PRD** : `_bmad-output/planning-artifacts/prd.md`
- 🏛️ **Architecture** : `_bmad-output/planning-artifacts/architecture.md`
- 🎨 **UX / Design** : `_bmad-output/planning-artifacts/ux-design-specification.md`
- 🗺️ **Epics & stories** : `_bmad-output/planning-artifacts/epics/` · `_bmad-output/implementation-artifacts/` (une story par fichier)
- 🤖 **Standards agents** : `CLAUDE.md` (racine), `api/CLAUDE.md`, `frontend/AGENTS.md`
- 🧰 **Exploitation** : `docs/` (processus de release, déploiement continu, Traefik, volumes de session, remontée d'erreurs)

---

## ⚖️ Licence

Le code de ce dépôt est distribué sous la **Licence publique de l'Union européenne (EUPL) v1.2**, voir [`LICENSE`](LICENSE).
© 2026 Jean Marius.

Vous pouvez l'utiliser, le modifier et l'héberger, par exemple pour une autre association. Une version modifiée que vous
distribuez ou que vous rendez accessible en ligne reste sous EUPL, avec son code source.

**Ne sont pas couverts par cette licence :**

- le nom et le logo ArchiLAN ;
- les visuels de `frontend/public/` (logo, photos d'événements, cadres d'avatar, icônes) ;
- les contenus saisis sur le site (textes, images, succès, récompenses).

Une réutilisation prend son propre nom et son propre habillage. Les dépendances (Archipelago, wasmoon, paquets npm et
Composer) restent sous leur propre licence.

---

<div align="center">

**ArchiLAN** - association loi 1901, Clermont-Ferrand · La maison francophone d'Archipelago

[🌐 archilan.fr](https://archilan.fr) · [🎲 Archipelago](https://archipelago.gg)

</div>
