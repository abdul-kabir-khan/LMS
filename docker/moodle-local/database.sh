#!/bin/sh
set -eu
if [ ! -s "$PGDATA/PG_VERSION" ]; then
    initdb --locale=C --encoding=UTF8 --auth-local=trust --auth-host=scram-sha-256 --username=localroot --pwfile=/run/secrets/root-key >/dev/null
    printf '%s\n' 'host all all all scram-sha-256' >> "$PGDATA/pg_hba.conf"
fi
if [ ! -f "$PGDATA/.ready" ]; then
    pg_ctl -D "$PGDATA" -o "-k /tmp -c listen_addresses=''" -w start
    export PGHOST=/tmp PGUSER=localroot
    if ! psql -d postgres -tAc "SELECT 1 FROM pg_roles WHERE rolname='learning'" | grep -q 1; then
        key=$(cat /run/secrets/learning-key)
        case "$key" in *[!a-f0-9]*|'') exit 1;; esac
        psql -v ON_ERROR_STOP=1 -d postgres <<SQL
CREATE ROLE learning LOGIN PASSWORD '$key';
SQL
    fi
    if ! psql -d postgres -tAc "SELECT 1 FROM pg_database WHERE datname='learning'" | grep -q 1; then
        createdb --owner=learning learning
    fi
    pg_ctl -D "$PGDATA" -m fast -w stop
    touch "$PGDATA/.ready"
fi
exec postgres -k /tmp -c listen_addresses='*' -c shared_buffers=32MB -c max_connections=30
