FROM composer:2.10.3@sha256:af98f42dfff7c68ba8d53c2164fd9fde1087b7d449514baa38c418b1f6bc4bac AS composer

FROM pdftk/pdftk:3.3.3@sha256:9f74d786872a6a98a6540adbd83457e4f037be2d30d14f5d4a71c1600851b3cd AS pdftk

FROM php:8.4-fpm-alpine3.23@sha256:c83f71367cd5c109727a8b544a0a8450e5c58eb87b1f7ce024955962eea54ba0 AS base


RUN adduser -D -g '' appuser && \
  chown -R appuser:appuser /tmp

RUN apk add --upgrade --no-cache apk-tools
RUN apk upgrade --no-cache
# TODO Remove this once alpine upgrade available as it patches a vulnerability
RUN apk update && apk add --upgrade "glib==2.86.5-r0" "zlib==1.4-r0" "tiff==4.7.2-r0" "libexpat==2.11.0-r0" "krb5-libs==1.22.4-r0" "libxml2=2.13.9-r2" sqlite-libs

RUN apk update \
    && apk add --no-cache openjdk8-jre libpng \
    && apk add --no-cache --virtual .build-dependencies $PHPIZE_DEPS autoconf gcc make musl-dev pkgconfig zlib-dev libpng-dev linux-headers \
    && apk del expat \
    && docker-php-ext-install gd \
    && docker-php-ext-install sockets

COPY --from=ghcr.io/php/pie:bin@sha256:65d91cecb73cb1fd03ae2a892d8ec76b25d34468532c0c2032afa9c412cf8b43 /pie /usr/bin/pie

# only install poppler-utils and imagemagick, used by visual diff tests, if VISUAL_TESTS is set to true in the build stage
ARG VISUAL_TESTS=false
RUN if [ "$VISUAL_TESTS" = "true" ] ; then apk add --no-cache poppler-utils imagemagick imagemagick-dev \
    && pie install --no-cache imagick/imagick:^3.7; fi

# Install composer dependencies
COPY --chown=root:root service-pdf/composer.json /app/composer.json
COPY --chown=root:root service-pdf/composer.lock /app/composer.lock
COPY --from=composer /usr/bin/composer /usr/bin/
RUN composer check-platform-reqs --no-dev -d /app \
    && composer install --prefer-dist --no-interaction --no-cache --no-scripts --no-dev --optimize-autoloader -d /app \
    && chown -R root:root /app/vendor \
    && find /app/vendor -name composer.lock -delete \
    && rm /app/composer.json \
    && rm /usr/bin/composer


COPY --from=pdftk /usr/bin/pdftk /usr/bin/
RUN mkdir /usr/share/java
COPY --from=pdftk /usr/share/java/pdftk.jar /usr/share/java

COPY --chown=root:root shared /shared
COPY --chown=root:root service-pdf /app
COPY --chown=root:root shared/docker/app/app-php.ini /usr/local/etc/php/conf.d/
COPY --chown=root:root shared/docker/php-mitigations.ini /usr/local/etc/php/conf.d/

WORKDIR /app

# Enable debug if needed. Should only be used locally.
ARG ENABLE_XDEBUG=0
RUN set -e; if [ "$ENABLE_XDEBUG" = "1" ] ; then \
        pie install xdebug/xdebug:^3.4 ; \
        echo "xdebug.mode = develop,debug" >> /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini ; \
        echo "xdebug.discover_client_host = true" >> /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini ; \
        echo "xdebug.client_host = host.docker.internal" >> /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini ; \
        echo "xdebug.start_with_request = yes" >> /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini ; \
        echo "xdebug.log = /tmp/xdebug.log" >> /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini ; \
        echo "xdebug.idekey = PHPSTORM" >> /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini ; \
        touch /tmp/xdebug.log ; \
        chown appuser:appuser /tmp/xdebug.log ; \
    fi

# Clean up build dependencies, but only after everything else we need has been installed
RUN apk del .build-dependencies

USER appuser

VOLUME [ "/tmp" ]

CMD ["/app/bin/start.sh"]

FROM base AS composer-tools

USER root
COPY --from=composer /usr/bin/composer /usr/bin/
WORKDIR /app

FROM base AS test-runner

USER root
RUN chown -R appuser:appuser /app/vendor

COPY --chown=root:root service-pdf/composer.json /app/composer.json
COPY --chown=root:root service-pdf/composer.lock /app/composer.lock
COPY --from=composer /usr/bin/composer /usr/bin/

RUN composer check-platform-reqs -d /app \
    && composer install --prefer-dist --no-interaction --no-cache --no-scripts --optimize-autoloader -d /app \
    && chown -R root:root /app/vendor \
    && find /app/vendor -name composer.lock -delete \
    && rm /app/composer.json \
    && rm /usr/bin/composer

USER appuser

COPY --chown=root:root service-pdf/phpunit.xml /app/phpunit.xml
COPY --chown=root:root service-pdf/psalm.xml /app/psalm.xml

FROM base AS production

USER root
RUN rm -rf /app/test-tools
RUN rm -rf /app/tests
USER appuser
