#!/usr/bin/env bash
set -euo pipefail
cd /var/www/html
fail(){ printf '%s\n' "Startup blocked: $1" >&2; exit 1; }
[[ "${PORT:-8080}" == 8080 ]] || fail 'Set PORT=8080.'
[[ "${APP_ENV:-}" == production && "${APP_DEBUG:-}" == false ]] || fail 'Use production and debug=false.'
[[ "${SESSION_SECURE_COOKIE:-}" == true ]] || fail 'Secure cookies are required.'
# The default Laravel mailer remains in memory; only explicitly scoped outbox jobs can use Brevo.
[[ "${MAIL_MAILER:-}" == array ]] || fail 'Default mailer must remain array.'
mail_queue=''
case "${MRITCONG_QA_MAIL_ENABLED:-false}:${MRITCONG_LIVE_MAIL_ENABLED:-false}" in
    false:false) [[ "${MRITCONG_DELIVERY_ENABLED:-false}" == false && "${MRITCONG_INVITATIONS_ENABLED:-false}" == false ]] || fail 'Keep delivery flags disabled when both hosted mail modes are off.' ;;
    true:false) mail_queue='mritcong-qa-mail' ;;
    false:true) mail_queue='mritcong-live-mail'; [[ -z "${MRITCONG_QA_CREATION_EDITION_NUMBER:-}" ]] || fail 'Clear QA edition creation designation for live mail.' ;;
    *) fail 'Choose at most one hosted mail mode.' ;;
esac
if [[ -n "$mail_queue" ]]; then
    [[ "${MRITCONG_DELIVERY_ENABLED:-false}" == true && "${MRITCONG_INVITATIONS_ENABLED:-false}" == true && -n "${BREVO_API_KEY:-}" ]] || fail 'Hosted mail requires both delivery flags and a Brevo API key.'
fi
[[ -n "${APP_KEY:-}" && -n "${DB_PASSWORD:-}" ]] || fail 'Missing required application or database secret.'
[[ "${APP_URL:-}" =~ ^https://[a-zA-Z0-9-]+\.up\.railway\.app/?$ ]] || fail 'Set APP_URL to the exact generated HTTPS Railway domain.'
[[ "${DB_CONNECTION:-}" == pgsql && "${DB_HOST:-}" =~ ^[a-zA-Z0-9.-]+\.pooler\.supabase\.com$ && "${DB_PORT:-}" == 5432 && "${DB_DATABASE:-}" == postgres && "${DB_SSLMODE:-}" == verify-full && -z "${DB_URL:-}" ]] || fail 'Use the Supabase session pooler, separate DB variables and verified TLS.'
[[ "${RAILWAY_VOLUME_MOUNT_PATH:-}" == /var/www/html/storage/app/private ]] || fail 'Attach the required private volume.'
mountpoint -q /var/www/html/storage/app/private || fail 'Private volume not mounted.'
apache_args=()
case "${MRITCONG_PUBLIC_ACCESS:-false}" in
    true)
        apache_args=(-D MRITCONG_PUBLIC_ACCESS)
        printf '%s\n' 'Public access enabled; Laravel authentication and authorization remain required for personnel.'
        ;;
    false)
        [[ "${MRITCONG_PREVIEW_USER:-}" =~ ^[A-Za-z0-9._-]{3,50}$ ]] || fail 'Choose a restricted-access username (3-50 simple characters).'
        [[ -n "${MRITCONG_PREVIEW_PASSWORD:-}" ]] || fail 'Restricted-access password missing.'
        [[ ${#MRITCONG_PREVIEW_PASSWORD} -ge 16 ]] || fail 'Choose a restricted-access password of at least 16 characters.'
        [[ "${MRITCONG_PREVIEW_PASSWORD}" != *$'\n'* && "${MRITCONG_PREVIEW_PASSWORD}" != *$'\r'* ]] || fail 'Restricted-access password cannot contain line breaks.'
        ;;
    *) fail 'Set MRITCONG_PUBLIC_ACCESS to true or false.' ;;
esac
# Use the system trust bundle by default; if Supabase requires its CA, supply the official certificate as a secret variable.
export PGSSLROOTCERT=/etc/ssl/certs/ca-certificates.crt
if [[ -n "${MRITCONG_DB_CA_PEM:-}" ]]; then
    printf '%s\n' "$MRITCONG_DB_CA_PEM" > /run/mritcong-db-ca.pem
    chmod 644 /run/mritcong-db-ca.pem
    export PGSSLROOTCERT=/run/mritcong-db-ca.pem
fi
if [[ "${MRITCONG_PUBLIC_ACCESS:-false}" == false ]]; then
    printf '%s\n' "$MRITCONG_PREVIEW_PASSWORD" | htpasswd -B -i -c /run/mritcong-preview.htpasswd "$MRITCONG_PREVIEW_USER" >/dev/null
    chown root:www-data /run/mritcong-preview.htpasswd
    chmod 640 /run/mritcong-preview.htpasswd
else
    rm -f /run/mritcong-preview.htpasswd
fi
unset MRITCONG_PREVIEW_PASSWORD MRITCONG_DB_CA_PEM
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
chmod 750 storage/app/private
# No migration, seed, key generation or automatic outbox recovery on startup.
runuser -u www-data -- php deploy/preflight.php

# Ensure Apache uses only the PHP-compatible MPM.
a2dismod mpm_event mpm_worker
a2enmod mpm_prefork

apache2ctl -t "${apache_args[@]}"
if [[ -z "$mail_queue" ]]; then
    exec apache2-foreground "${apache_args[@]}"
fi
# One container, one dedicated worker. Never drain the default/historical queue.
# If either process exits, terminate the other and let the platform restart the service.
apache2-foreground "${apache_args[@]}" &
web_pid=$!
# setpriv drops privileges without a wrapper process, so signals reach the PHP worker.
# It otherwise inherits root's HOME; libpq then tries /root/.postgresql as www-data.
# Keep the existing TLS trust bundle and all application environment variables.
setpriv --reuid=www-data --regid=www-data --init-groups -- \
    env HOME=/var/www USER=www-data LOGNAME=www-data \
    php artisan queue:work database --queue="$mail_queue" --sleep=3 --tries=1 --timeout=60 --memory=192 --quiet &
worker_pid=$!
shutdown() {
    trap - TERM INT
    kill -TERM "$web_pid" "$worker_pid" 2>/dev/null || true
    wait "$web_pid" 2>/dev/null || true
    wait "$worker_pid" 2>/dev/null || true
}
trap 'shutdown; exit 0' TERM INT
printf 'Scoped hosted email worker started: %s\n' "$mail_queue"
set +e
wait -n "$web_pid" "$worker_pid"
set -e
shutdown
fail 'Web server or hosted email worker stopped; restart required.'
