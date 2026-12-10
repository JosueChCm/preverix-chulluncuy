#!/usr/bin/env bash
# =====================================================================
# PREVERIX PMV - Revisión de secretos en todo el historial de git (E32, S4)
#
# Busca en cada commit de todas las ramas:
#   - claves de Google con el prefijo AIza
#   - claves con el prefijo sk-
#   - bloques de clave privada
#   - contraseñas, claves y tokens asignados en texto, con = o como clave JSON,
#     sin contar los vacíos ni los de ejemplo CAMBIA_ESTA_CLAVE y CAMBIA_ESTE_TOKEN
#   - archivos .env versionados alguna vez, salvo .env.example
#
# Nunca imprime un valor encontrado: solo el patrón, el commit corto, el
# archivo y cuántas coincidencias hay. Termina con código 0 si no encontró
# nada y con 1 si encontró algo.
# Uso, desde la raíz del repositorio:  bash scripts/revisar_secretos.sh
# =====================================================================
set -u

if ! git rev-parse --git-dir > /dev/null 2>&1; then
    echo "No estás dentro de un repositorio git." >&2
    exit 2
fi

# Nombre del patrón y expresión PCRE. Los valores nunca salen de los filtros.
PATRONES=(
    "clave de Google AIza|AIza[0-9A-Za-z_-]{30,}"
    "clave con prefijo sk-|\bsk-[A-Za-z0-9_-]{20,}"
    "bloque de clave privada|-----BEGIN [A-Z ]*PRIVATE KEY-----"
    'contraseña o token en texto|(?i)((?<![$\w])(password|passwd|pwd|db_pass|db_ro_pass|mcp_db_password|contrase(n|ñ)a|secret|api_key|gemini_api_key|n8n_token|token)\b\s*=\s*["\x27]?[^\s"\x27$(),;\x60]{6,}|["\x27](password|passwd|pwd|secret|api_key|token|clave)["\x27]\s*:\s*["\x27][^"\x27\s]{6,}["\x27])'
)

# Valores que no cuentan como secreto: ejemplos documentados y referencias a variables.
es_ejemplo() {
    grep -qiE "CAMBIA_ESTA_CLAVE|CAMBIA_ESTE_TOKEN|getenv|os\.environ|preverix_env|\\\$env|\{\{|<|tu_clave|ejemplo|example|xxxx|\*\*\*"
}

hallazgos=0
commits=$(git rev-list --all)
total_commits=$(printf '%s\n' "$commits" | grep -c . || true)

echo "Revisando $total_commits commits de todas las ramas."
echo

for entrada in "${PATRONES[@]}"; do
    nombre=${entrada%%|*}
    patron=${entrada#*|}
    lineas=""
    for c in $commits; do
        # git grep -o deja solo la coincidencia; el valor se filtra aquí y nunca se imprime.
        salida=$(git grep -I -o -P -e "$patron" "$c" -- . ':(exclude)scripts/revisar_secretos.sh' 2>/dev/null \
            | while IFS= read -r linea; do
                  ruta=${linea#*:}; ruta=${ruta%%:*}
                  valor=${linea#*:*:}
                  if ! printf '%s' "$valor" | es_ejemplo; then
                      printf '%s %s\n' "${c:0:8}" "$ruta"
                  fi
              done | sort | uniq -c)
        [ -n "$salida" ] && lineas+="$salida"$'\n'
    done
    if [ -n "$lineas" ]; then
        n=$(printf '%s' "$lineas" | awk '{s+=$1} END {print s+0}')
        hallazgos=$((hallazgos + n))
        echo "ENCONTRADO  $nombre: $n coincidencias"
        printf '%s' "$lineas" | awk '{printf "            commit %s  archivo %s  (%s)\n", $2, $3, $1}' | sort -u
    else
        echo "OK          $nombre: ninguna"
    fi
done

# Archivos .env que estuvieron en algún commit. Se informa aunque estuviera
# vacío: un .env no debe versionarse nunca. Para cada uno se dice cuántas
# líneas con valor tenía, sin mostrar nombres ni valores.
envs=$(git log --all --pretty=format: --name-only --diff-filter=AMR \
        | grep -E '(^|/)\.env(\.[^/]*)?$' | grep -vE '(^|/)\.env\.example$' | sort -u)
if [ -n "$envs" ]; then
    n=$(printf '%s\n' "$envs" | grep -c .)
    hallazgos=$((hallazgos + n))
    echo "ENCONTRADO  archivo .env versionado: $n"
    while IFS= read -r archivo; do
        for c in $(git log --all --format=%H --diff-filter=AMR -- "$archivo"); do
            con_valor=$(git show "$c:$archivo" 2>/dev/null | grep -cE '^[^#=]+=[[:space:]]*[^[:space:]]' || true)
            echo "            $archivo  commit ${c:0:8}  líneas con valor: $con_valor"
        done
    done <<< "$envs"
else
    echo "OK          archivo .env versionado: ninguno"
fi

echo
if [ "$hallazgos" -eq 0 ]; then
    echo "Resumen: sin secretos en el historial."
    exit 0
fi
echo "Resumen: $hallazgos hallazgos. Revisa cada archivo; si un secreto llegó a un commit, cámbialo en su servicio aunque lo borres del historial."
exit 1
