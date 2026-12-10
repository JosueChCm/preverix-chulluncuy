#!/usr/bin/env bash
# =====================================================================
# PREVERIX PMV - Genera los SQL de despliegue (enmienda E35)
#
#   database/schema_completo.sql  esquema consolidado, sin CREATE DATABASE ni USE,
#                                 para importarlo en la base ya creada en phpMyAdmin
#   database/seed_demo.sql        datos DEMO del seed más los datos de las migraciones
#
# El esquema de database/schema.sql ya trae las enmiendas de estructura E15,
# E19, E22, E23 y los triggers de E29, que es lo que aplican las migraciones
# e15, e19, e22, e23 y e28. Los datos de e26, la fuente DEMO-A2-F, ya están en
# seed.sql. Este script agrega a seed_demo.sql los datos de e28, las fuentes
# DEMO-ATQ, en ese orden. Vuelve a ejecutarlo después de cambiar schema.sql,
# seed.sql o una migración.
# Uso, desde la raíz:  bash scripts/generar_sql_despliegue.sh
# =====================================================================
set -euo pipefail
cd "$(dirname "$0")/.."

origen_schema=database/schema.sql
origen_seed=database/seed.sql
mig_e28=database/migraciones/e28_fuentes_ataque.sql
destino_schema=database/schema_completo.sql
destino_seed=database/seed_demo.sql

for f in "$origen_schema" "$origen_seed" "$mig_e28"; do
    [ -f "$f" ] || { echo "Falta $f" >&2; exit 1; }
done

cabecera() {
    cat <<EOF
-- =====================================================================
-- PREVERIX PMV - $1
-- Generado por scripts/generar_sql_despliegue.sh desde $2. No lo edites a mano.
-- Para phpMyAdmin: crea o elige la base primero y después importa este archivo.
-- No crea la base ni usa USE, porque en un hosting el nombre lo pone el panel.
-- Requiere MySQL 8.0.16 o superior, o MariaDB 10.4 o superior, por los CHECK,
-- y permiso para crear triggers. Los triggers usan DELIMITER \$\$.
-- =====================================================================

EOF
}

# --- Esquema: se quitan CREATE DATABASE, su línea de juego de caracteres y USE.
{
    cabecera "Esquema completo, enmiendas E15 a E29 incluidas" "$origen_schema"
    awk '
        /^CREATE DATABASE/ { saltar = 1; next }
        saltar && /;[[:space:]]*$/ { saltar = 0; next }
        saltar { next }
        /^USE [a-z_]+;[[:space:]]*$/ { next }
        { print }
    ' "$origen_schema"
} > "$destino_schema"

# --- Datos: seed sin USE, más el INSERT de fuentes de e28, antes de los controles.
insert_e28=$(awk '
    /^INSERT INTO fuentes/ { dentro = 1 }
    dentro { print }
    dentro && /;[[:space:]]*$/ { exit }
' "$mig_e28")
[ -n "$insert_e28" ] || { echo "No se encontró el INSERT de fuentes en $mig_e28" >&2; exit 1; }

{
    cabecera "Datos DEMO del seed y de las migraciones e26 y e28" "$origen_seed y $mig_e28"
    awk -v bloque="$insert_e28" '
        /^USE [a-z_]+;[[:space:]]*$/ { next }
        /^-- Verificación de mínimos/ && !hecho {
            print "-- Migración e28, enmienda E29: fuentes de ataque DEMO-ATQ-1 a DEMO-ATQ-5."
            print "-- database/reiniciar_ataques.sql las borra si no se quieren en la demostración."
            print bloque
            print ""
            hecho = 1
        }
        { print }
    ' "$origen_seed" \
    | sed -e "s/^SELECT 'fuentes = 10'                  AS control/SELECT 'fuentes = 15'                  AS control/" \
          -e "s/^\(SELECT 'fuente A2 E26 = 1'.*\)$/\1\nSELECT 'fuentes DEMO-ATQ E29 = 5'      AS control, COUNT(*) AS total FROM fuentes WHERE codigo LIKE BINARY 'DEMO-ATQ-%';/"
} > "$destino_seed"

# Comprobaciones mínimas del resultado.
grep -q "^CREATE DATABASE\|^USE " "$destino_schema" && { echo "schema_completo.sql todavía tiene CREATE DATABASE o USE" >&2; exit 1; }
grep -q "^USE " "$destino_seed" && { echo "seed_demo.sql todavía tiene USE" >&2; exit 1; }
grep -q "DEMO-ATQ-5" "$destino_seed" || { echo "seed_demo.sql no tiene las fuentes de ataque" >&2; exit 1; }

echo "Generados: $destino_schema ($(grep -c '^CREATE TABLE' "$destino_schema") tablas, $(grep -c '^CREATE TRIGGER' "$destino_schema") triggers) y $destino_seed."
