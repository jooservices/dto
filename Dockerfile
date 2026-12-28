# PHP 8.5 CLI (Trixie) — local + CI tooling image for jooservices/dto
FROM php:8.5-cli-trixie@sha256:e33c9c494e41d56e18c4e9609b98dbdeac68682916cd7d2917582492a6e15618 AS php-base

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        unzip \
        libicu76 \
        libicu-dev \
        $PHPIZE_DEPS \
    && docker-php-ext-install -j$(nproc) intl \
    && pecl install pcov \
    && docker-php-ext-enable pcov \
    && apt-get purge -y --auto-remove libicu-dev libc6-dev linux-libc-dev $PHPIZE_DEPS \
    && php --ri intl > /dev/null \
    && rm -rf /var/lib/apt/lists/* \
    && groupadd --gid 10001 dto \
    && useradd --uid 10001 --gid 10001 --create-home --shell /usr/sbin/nologin dto

# The pinned upstream image can predate Debian security repository updates.
RUN apt-get update \
    && apt-get upgrade -y --no-install-recommends \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2.10.3 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_HOME=/tmp/composer

WORKDIR /app
USER 10001:10001

CMD ["php", "-v"]

# Branch coverage is needed only by the changed-source PR gate.
FROM php-base AS php-coverage

USER root
RUN apt-get update \
    && apt-get install -y --no-install-recommends $PHPIZE_DEPS \
    && pecl install xdebug-3.5.3 \
    && docker-php-ext-enable xdebug \
    && apt-get purge -y --auto-remove libc6-dev linux-libc-dev $PHPIZE_DEPS \
    && rm -rf /var/lib/apt/lists/*
USER 10001:10001
