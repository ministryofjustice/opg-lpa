FROM composer:2.10.3@sha256:af98f42dfff7c68ba8d53c2164fd9fde1087b7d449514baa38c418b1f6bc4bac AS composer

FROM php:8.4-fpm-alpine3.23@sha256:c83f71367cd5c109727a8b544a0a8450e5c58eb87b1f7ce024955962eea54ba0 AS base

RUN adduser -D -g '' appuser && chown appuser:appuser /tmp
COPY --chown=root:root shared/docker/php-mitigations.ini /usr/local/etc/php/conf.d/
RUN apk add --upgrade --no-cache apk-tools "libxml2=2.13.9-r2"
RUN apk upgrade --no-cache

RUN apk update && apk add --upgrade "zlib==1.4-r0" "libxml2=2.13.9-r2" sqlite-libs

COPY --from=ghcr.io/php/pie:bin@sha256:65d91cecb73cb1fd03ae2a892d8ec76b25d34468532c0c2032afa9c412cf8b43 /pie /usr/bin/pie

RUN apk add --update --no-cache --virtual .build-dependencies $PHPIZE_DEPS linux-headers && \
  pie install xdebug/xdebug:^3.4 && \
  docker-php-ext-install sockets &&\
  touch /tmp/xdebug.log &&\
  chown appuser:appuser /tmp/xdebug.log

# Install composer dependencies
COPY --chown=root:root shared/composer.json /shared/composer.json
COPY --chown=root:root shared/composer.lock /shared/composer.lock
COPY --from=composer /usr/bin/composer /usr/bin/
RUN composer check-platform-reqs -d /shared \
  && composer install --prefer-dist --no-interaction --no-cache --no-scripts --optimize-autoloader -d /shared

# Shared files
COPY --chown=root:root shared/module /shared/module
COPY --chown=root:root shared/src /shared/src
COPY --chown=root:root shared/phpunit.xml /shared/phpunit.xml
COPY --chown=root:root shared/psalm.xml /shared/psalm.xml

WORKDIR /shared

# Remove composer build-time artifacts and secure composer dependencies
RUN rm /usr/bin/composer /shared/composer.json /shared/composer.lock && \
  chown -R root:root /shared/vendor

# Clean up build dependencies, but only after everything else we need has been installed
RUN apk del .build-dependencies

FROM base AS composer-tools

USER root
COPY --from=composer /usr/bin/composer /usr/bin/
WORKDIR /shared

FROM base AS test-runner
