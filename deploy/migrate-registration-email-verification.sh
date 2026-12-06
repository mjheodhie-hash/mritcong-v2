#!/usr/bin/env bash
# Prepare the same PostgreSQL trust configuration used at application startup.
set -euo pipefail
cd /var/www/html 2>/dev/null || cd "$(dirname "$0")/.."
export PGSSLROOTCERT=/etc/ssl/certs/ca-certificates.crt
if [[ -n "${MRITCONG_DB_CA_PEM:-}" ]]; then
    ca=$(mktemp)
    trap 'rm -f "$ca"' EXIT
    printf '%s\n' "$MRITCONG_DB_CA_PEM" > "$ca"
    chmod 600 "$ca"
    export PGSSLROOTCERT="$ca"
fi
unset MRITCONG_DB_CA_PEM
php deploy/migrate-registration-email-verification.php
