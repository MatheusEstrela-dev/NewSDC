#!/bin/sh
set -eu

: "${PATRONI_NAME:?PATRONI_NAME ausente}"
: "${PATRONI_POSTGRESQL_DATA_DIR:?PATRONI_POSTGRESQL_DATA_DIR ausente}"
: "${PATRONI_SUPERUSER_PASSWORD:?PATRONI_SUPERUSER_PASSWORD ausente}"
: "${PATRONI_REPLICATION_PASSWORD:?PATRONI_REPLICATION_PASSWORD ausente}"

managed_marker="/var/lib/postgresql/.patroni-managed-${PATRONI_NAME}"
if [ -f "$PATRONI_POSTGRESQL_DATA_DIR/PG_VERSION" ] \
    && [ ! -f "$managed_marker" ] \
    && [ "${PATRONI_ALLOW_EXISTING_DATA:-false}" != "true" ]; then
    echo "PGDATA existente: preparar backup e adocao antes de definir PATRONI_ALLOW_EXISTING_DATA=true." >&2
    exit 1
fi

if [ "$(id -u)" = "0" ]; then
    if [ "${ETCD_EMBEDDED:-false}" = "true" ]; then
        mkdir -p /etcd-data
        chown -R postgres:postgres /etcd-data
        chmod 700 /etcd-data
    fi
    mkdir -p "$PATRONI_POSTGRESQL_DATA_DIR" /run/patroni /var/run/postgresql
    chown postgres:postgres "$PATRONI_POSTGRESQL_DATA_DIR" /run/patroni /var/run/postgresql
    chmod 700 "$PATRONI_POSTGRESQL_DATA_DIR" /run/patroni
    # O Patroni roda como postgres e precisa abrir o watchdog (patroni.yml).
    if [ -c /dev/watchdog ]; then
        chown postgres:postgres /dev/watchdog
    elif [ "${PATRONI_WATCHDOG_MODE:-required}" = "required" ]; then
        echo "AVISO: watchdog 'required' sem /dev/watchdog: este membro nao vira lider. Carregue o softdog no host e passe o device, ou use PATRONI_WATCHDOG_MODE=off." >&2
    fi
    touch "$managed_marker"
    chown postgres:postgres "$managed_marker"
    exec gosu postgres "$0" "$@"
fi

umask 077
python3 - <<'PY'
import os
import yaml

with open('/etc/patroni/patroni.yml', encoding='utf-8') as source:
    configuration = yaml.safe_load(source)
for parameter in ['shared_buffers', 'effective_cache_size', 'maintenance_work_mem']:
    override = os.environ.get('PATRONI_MEMORY_' + parameter.upper())
    if override:
        configuration['postgresql']['parameters'][parameter] = override

# off | automatic | required (padrao do patroni.yml: required).
watchdog_mode = os.environ.get('PATRONI_WATCHDOG_MODE', '').strip().lower()
if watchdog_mode:
    configuration.setdefault('watchdog', {})['mode'] = watchdog_mode

def coerce(value):
    lowered = value.strip().lower()
    if lowered in ('true', 'false'):
        return lowered == 'true'
    return value.strip()


# Tags e parametros por membro via env; sem as envs, nada muda nos membros atuais.
# PATRONI_TAG_<NOME>=valor e PATRONI_LOCAL_PARAM_<param>=valor (param em minusculas).
for key, value in os.environ.items():
    if key.startswith('PATRONI_TAG_') and value != '':
        configuration.setdefault('tags', {})[key[len('PATRONI_TAG_'):].lower()] = coerce(value)
    elif key.startswith('PATRONI_LOCAL_PARAM_') and value != '':
        configuration['postgresql']['parameters'][key[len('PATRONI_LOCAL_PARAM_'):]] = value
with open('/run/patroni/patroni.yml', 'w', encoding='utf-8') as target:
    yaml.safe_dump(configuration, target)
PY
if [ "${ETCD_EMBEDDED:-false}" = "true" ]; then
    exec python3 /usr/local/bin/supervise.py "$@"
fi
exec "$@"
