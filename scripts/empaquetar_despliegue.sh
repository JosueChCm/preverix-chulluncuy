#!/usr/bin/env bash
# Enmienda E35: genera dist/preverix-despliegue.zip con la aplicación lista para subir.
# Incluye app/, prompts/, schemas/, config/config.example.php, los .htaccess,
# los SQL de despliegue y la guía. Excluye .env, config/config.php, app/config.php,
# tests/, phpunit.phar, phpunit.xml, .git, .venv-p4, registros y cachés.
# No sube nada: solo crea el zip y revisa que no lleve secretos.
# Uso: bash scripts/empaquetar_despliegue.sh
set -euo pipefail
cd "$(dirname "$0")/.."

SALIDA="dist/preverix-despliegue.zip"
mkdir -p dist
rm -f "$SALIDA"

for f in database/schema_completo.sql database/seed_demo.sql; do
  [ -f "$f" ] || { echo "Falta $f: ejecuta antes bash scripts/generar_sql_despliegue.sh" >&2; exit 1; }
done

LISTA="$(mktemp)"
trap 'rm -f "$LISTA"' EXIT
{
  find app prompts schemas -type f \
    ! -path 'app/config.php' ! -path 'app/logs/*' ! -name '*.log' ! -name '*.bak' ! -name '.env*'
  printf '%s\n' .htaccess config/.htaccess config/config.example.php \
    database/schema_completo.sql database/seed_demo.sql database/despliegue_usuario.sql \
    docs/despliegue-pasos.md .env.example
} | sort -u > "$LISTA"

# Barrera final: nada prohibido puede entrar aunque cambie la lista.
if grep -E '(^|/)(\.env|\.git|tests|\.venv-p4)(/|$)|phpunit|(^|/)config/config\.php$|^app/config\.php$' "$LISTA" | grep -v '^\.env\.example$'; then
  echo "La lista contiene archivos prohibidos." >&2; exit 1
fi

PY=""
for c in .venv-p4/Scripts/python.exe python3 python py; do
  if "$c" -c "import zipfile" >/dev/null 2>&1; then PY="$c"; break; fi
done
[ -n "$PY" ] || { echo "Se necesita Python 3 para crear el zip." >&2; exit 1; }
"$PY" -X utf8 - "$SALIDA" "$LISTA" <<'EOF'
import sys, zipfile
salida, lista = sys.argv[1], sys.argv[2]
with zipfile.ZipFile(salida, 'w', zipfile.ZIP_DEFLATED) as z:
    for linea in open(lista, encoding='utf-8'):
        ruta = linea.strip()
        if ruta:
            z.write(ruta, 'preverix/' + ruta)
EOF

# Revisión de secretos sobre lo empaquetado: claves de Gemini y asignaciones con valor.
if xargs grep -nE 'AIza[0-9A-Za-z_-]{20,}|(DB_PASS|DB_RO_PASS|GEMINI_API_KEY|N8N_TOKEN)=[^[:space:]]+' < "$LISTA" | grep -v 'CAMBIA_ESTE'; then
  echo "Posible secreto en el paquete: revisa las líneas anteriores." >&2; rm -f "$SALIDA"; exit 1
fi

echo "Generado $SALIDA con $(wc -l < "$LISTA") archivos."
