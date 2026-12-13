#!/bin/sh
set -eu

if [ "${APP_ENV:-}" != "production" ] || [ "${APP_DEBUG:-true}" != "false" ]; then
    echo "Refusing to start: APP_ENV=production and APP_DEBUG=false are required." >&2
    exit 1
fi
if [ -z "${APP_KEY:-}" ]; then
    echo "Refusing to start: APP_KEY is required and is never generated at container startup." >&2
    exit 1
fi
case "${MAIL_MAILER:-}" in
    ''|log|array)
        echo "Refusing to start: configure a real production MAIL_MAILER (normally smtp)." >&2
        exit 1
        ;;
esac

mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
php artisan config:cache
php artisan view:cache

exec "$@"
