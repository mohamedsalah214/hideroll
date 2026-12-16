# One container runs everything: FrankenPHP (web), the queue worker and the
# scheduler, behind a single port.
#
#   docker compose up -d   →   open https://your-domain (or http://localhost:8000)

FROM dunglas/frankenphp:1-php8.6-trixie

RUN install-php-extensions intl zip pcntl pdo_sqlite pdo_mysql pdo_pgsql opcache sodium \
    && apt-get update \
    && apt-get install -y --no-install-recommends supervisor curl unzip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock* ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

COPY . .
RUN composer dump-autoload --optimize --no-dev \
    && cp docker/Caddyfile /etc/caddy/Caddyfile \
    && cp docker/supervisord.conf /etc/supervisor/conf.d/hideroll.conf \
    && chmod +x docker/entrypoint.sh

ENV APP_ENV=production \
    APP_DEBUG=false \
    APP_URL=http://localhost:8000 \
    APP_LOCALE=en \
    APP_FALLBACK_LOCALE=en \
    APP_TIMEZONE=UTC \
    LOG_CHANNEL=stderr \
    DB_CONNECTION=sqlite \
    DB_DATABASE=/app/storage/database/hideroll.sqlite \
    SESSION_DRIVER=database \
    CACHE_STORE=database \
    QUEUE_CONNECTION=database \
    HIDEROLL_STORAGE_PATH=/app/storage/app/hideroll \
    SERVER_NAME=:8000

EXPOSE 8000
VOLUME ["/app/storage"]

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD curl -fsS http://127.0.0.1:8000/up || exit 1

ENTRYPOINT ["docker/entrypoint.sh"]
CMD ["supervisord", "-c", "/etc/supervisor/supervisord.conf"]
