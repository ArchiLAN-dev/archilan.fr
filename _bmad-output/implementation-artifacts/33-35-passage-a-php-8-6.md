# Story 33.35: Passage à PHP 8.6 (images et CI)

**Status:** blocked (extension amqp, voir Blocage)
**Epic:** 33 - Nettoyage et standards
**Date:** 2026-12-02
**Origine :** PR Dependabot #1232, qui ne montait que l'image worker (`php:8.6.0-cli-alpine`).

## Story

En tant que mainteneur,
je veux l'API sur PHP 8.6 partout où elle tourne (worker, web, CI),
afin de rester sur la branche PHP courante sans faire tourner deux versions différentes en prod.

## Contexte

- Prod en PHP 8.5.12 : `api/Dockerfile` (worker, `php:8.5.12-cli-alpine`) et `api/Dockerfile.web`
  (`dunglas/frankenphp:1.13.5-php8.5.12-alpine`). La CI teste en 8.5 (`.github/actions/api-setup`).
- #1232 montait le seul worker : web et worker auraient divergé, et sa CI verte ne prouvait rien
  (la CI reste en 8.5, les images ne se construisent pas sur une PR).
- FrankenPHP publie `1.14.0-php8.6.0-alpine` depuis le 2026-11-24.
- `composer.json` exige `php: ^8.4` et rector cible PHP 8.4 (`withPhpSets(php84: true)`) : inchangés, le code reste
  compatible 8.4 (postes de dev). Seul le runtime monte.

## Critères d'acceptation

1. Worker sur `php:8.6.0-cli-alpine`, web sur `dunglas/frankenphp:1.14.0-php8.6.0-alpine` (patch épinglé, comme
   aujourd'hui).
2. La CI backend (phpstan, rector, cs-fixer, phpunit) tourne en PHP 8.6 et reste verte, sans dépréciation.
3. Les deux images se construisent avec toutes leurs extensions (pdo_pgsql, intl, bcmath, amqp, zip, gd, opcache côté
   web) et `bin/console` démarre en prod.
4. #1232 est fermée, remplacée par cette story.

## Tâches

- [x] Dockerfiles worker et web (AC 1)
- [x] `api-setup` en 8.6 (AC 2)
- [ ] Build local des deux images + smoke test (AC 3) - bloqué, voir Blocage
- [ ] PR, CI verte, fermeture de #1232 (AC 2, 4)

## Blocage (2026-12-02)

Build local des deux images en échec, deux causes :

- **amqp 2.2.0 ne compile pas en PHP 8.6** (`INI_STR` et `XtOffsetOf` retirés du moteur), dans les deux images.
  Le correctif amont est mergé (php-amqp/php-amqp#643, 2026-12-01) mais pas encore publié : 2.2.0 est la dernière
  version sur PECL. Bloquant : Messenger passe par amqp.
- **`pecl` n'existe plus dans `php:8.6-cli-alpine`** (PEAR retiré de l'image officielle). Le worker doit installer
  amqp autrement : PIE, ou `install-php-extensions` comme l'image web.

CI de la PR #1236 en PHP 8.6 : phpunit vert (4169 tests), mais **php-cs-fixer 3.95 refuse PHP 8.6** (syntaxe
supportée jusqu'à 8.5). `setUnsupportedPhpVersionAllowed(true)` le contournerait, au prix d'un fixer donné instable :
attendre une version qui supporte 8.6.

Reprise : dès qu'une version amqp > 2.2.0 sort sur PECL et qu'un php-cs-fixer supporte 8.6, remplacer
`pecl install amqp` dans `api/Dockerfile`, monter php-cs-fixer, rebuild des deux images, smoke test (`php -m`,
`bin/console about --env=prod`).

## Notes de déploiement

- FrankenPHP passe aussi de 1.13.5 à 1.14.0 (mineure) : vérifier le Caddyfile au premier démarrage.
- Les images ne sont construites qu'au merge sur develop (`docker-publish.yml`) : surveiller ce run et le scan Trivy.
