# syntax=docker/dockerfile:1

# Which PHP to build for. The versions supported are the ones in the CI matrix
# (.github/workflows/php.yml); docker-compose.yml passes the one asked for.
ARG PHP_VERSION=8.5

FROM composer:2 AS composer

# Compiles the extensions. Only the results leave this stage, so the compiler and the -dev
# packages never reach the image the tests run in.
FROM php:${PHP_VERSION}-cli-alpine AS extensions

RUN apk add --no-cache $PHPIZE_DEPS postgresql-dev libzip-dev icu-dev
RUN docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql zip intl

# Bundled into the PHP 8.5 image, left out of the 8.6 one. Composer does not object, because
# symfony/polyfill-mbstring claims to provide it; PHPUnit does, and refuses to start.
RUN php -m | grep -qx mbstring || { apk add --no-cache oniguruma-dev && docker-php-ext-install mbstring; }

# The coverage driver, apart from the rest because nothing but the `coverage` target needs it:
# pcov 1.0.12 does not compile against PHP 8.6, and that must not keep the suite from running
# there. Built from its source archive, since the PHP 8.6 images ship neither pecl nor pear.
FROM extensions AS pcov

ADD --checksum=sha256:fdd07cad8e2ff42f0c9f095d84aeef11dab0fde7a008805f61883cbcb1b3f12b \
    https://github.com/krakjoe/pcov/archive/refs/tags/v1.0.12.tar.gz /tmp/pcov.tar.gz
RUN set -eux; \
    mkdir -p /usr/src/php/ext/pcov; \
    tar -xzf /tmp/pcov.tar.gz -C /usr/src/php/ext/pcov --strip-components=1; \
    docker-php-ext-install pcov

# What the tests run in.
FROM php:${PHP_VERSION}-cli-alpine AS app

RUN apk add --no-cache git unzip libpq libzip icu-libs oniguruma

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY --from=extensions /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=extensions /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/

ENV COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /app

# Dependencies are resolved from composer.json alone, before the sources are copied, so editing
# src/ or tests/ reuses this layer. They are resolved inside the image on purpose: vendor/ on the
# host belongs to whatever PHP the host runs, and says nothing about the version tested here.
#
# DEPENDENCIES mirrors the CI matrix: `highest`, or `lowest` for --prefer-lowest.
ARG DEPENDENCIES=highest
COPY composer.json ./
RUN set -eux; \
    case "$DEPENDENCIES" in \
        highest) flags='' ;; \
        lowest)  flags='--prefer-lowest' ;; \
        *) echo "DEPENDENCIES must be 'highest' or 'lowest', got '$DEPENDENCIES'" >&2; exit 1 ;; \
    esac; \
    composer update --prefer-dist --no-interaction --no-progress --no-autoloader $flags; \
    composer clear-cache

COPY . .
RUN composer dump-autoload --no-interaction

CMD ["composer", "test"]

# The same image with the coverage driver added, for `composer test-cover`.
FROM app AS coverage

COPY --from=pcov /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=pcov /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/

CMD ["composer", "test-cover"]
