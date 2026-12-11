#!/bin/sh
set -e

# Espera a que MySQL acepte conexiones y crea las tablas (no hace nada si ya existen).
tries=0
until php bin/install.php >/dev/null 2>&1; do
    tries=$((tries + 1))
    if [ "$tries" -ge 30 ]; then
        echo "No se pudo conectar con la base de datos." >&2
        php bin/install.php
        exit 1
    fi
    sleep 2
done

exec "$@"
