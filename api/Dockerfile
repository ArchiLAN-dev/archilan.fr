# Patch PHP épinglé (et non le tag flottant 8.6) : le tag flottant 8.5-cli-alpine servait encore 8.5.11 le jour du
# correctif PHP2Shell (CVE-2026-109618 / CVE-2026-109619, corrigées en 8.5.12). PHP 8.6 depuis la story 33.35, en
# même temps que l image web.
FROM php:8.6.0-cli-alpine

# Les paquets Alpine de l'image de base vieillissent avec le tag php auquel elle est épinglée.
# `apk upgrade` récupère les correctifs de sécurité publiés depuis. Sans lui, le worker est resté
# sur postgresql-libs 18.4-r0 et le gate Trivy a bloqué la publication de la v0.16.1 sur la vague
# de CVE PostgreSQL 18.5 (36 HIGH, toutes corrigées en amont).
#
# Attention : cette ligne ne se rejoue que si la couche est reconstruite. Le workflow de
# publication met les couches en cache (`cache-from: type=gha,scope=api-worker`), donc un
# Dockerfile inchangé pendant des mois continue de servir une couche apk figée. Quand une CVE
# corrigée apparaît sans changement de code, forcer la reconstruction en purgeant le scope de
# cache buildx (aucun run en vol) ou en touchant cette ligne.
RUN apk upgrade --no-cache  # rebuild 2026-12-03 : CVE-2026-140044 (busybox), CVE-2026-107494/124709 (openssl), CVE-2026-11979 (libxml2)

# Increase upload limits for large .apworld files
RUN echo "upload_max_filesize = 200M" > /usr/local/etc/php/conf.d/uploads.ini \
    && echo "post_max_size = 200M" >> /usr/local/etc/php/conf.d/uploads.ini

# zip et gd : le worker lit les archives de sortie (MeasureSessionSlotsJob, epic 56) et les images, comme
# l'image web. Sans zip, toutes les mesures de slots echouaient en prod (#1224). composer.json exige ext-zip et
# ext-gd : composer install echoue au build si une extension manque, au lieu d'une erreur au premier job.
RUN apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS rabbitmq-c-dev postgresql-dev icu-dev libzip-dev libpng-dev libjpeg-turbo-dev \
        libwebp-dev freetype-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install pdo_pgsql intl bcmath zip gd \
    && pecl install amqp \
    && docker-php-ext-enable amqp \
    && apk del .build-deps \
    && apk add --no-cache git rabbitmq-c postgresql-libs icu-libs libzip libpng libjpeg-turbo libwebp freetype

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock ./
RUN --mount=type=secret,id=composer_token \
    COMPOSER_AUTH="{\"github-oauth\":{\"github.com\":\"$(cat /run/secrets/composer_token)\"}}" \
    composer install --no-dev --optimize-autoloader --no-interaction --no-scripts

COPY . .
RUN composer run-script post-install-cmd --no-interaction 2>/dev/null || true \
    && php bin/console cache:warmup --env=prod

# Story 33.34: the version this image carries (the release tag, without the v), read by GET /api/v1/version.
# Last so a new version only rebuilds this layer.
ARG APP_VERSION=
ENV APP_VERSION=$APP_VERSION

# PHP may use 512M for one message (a nightly apworld update holds a file of tens of MiB, Bugsink 2026-11-20 to
# 2026-12-03); --memory-limit=128M still restarts the worker between two messages once it grew past 128M.
CMD ["php", "-d", "memory_limit=512M", "bin/console", "messenger:consume", "async", "scheduler_default", \
     "--time-limit=3600", "--memory-limit=128M", "-vv"]
