# PREVERIX: preparación de un ensayo limpio del video.
# Uso, desde PowerShell, con Apache y MySQL encendidos en XAMPP:
#   $env:PREVERIX_URL = "https://<dirección de ngrok>"
#   powershell -ExecutionPolicy Bypass -File scripts\preparar_demo.ps1
#
# Comprueba el entorno, reinicia los datos de los ataques, de A2 y de la
# demostración, vuelve a cargar las fuentes de ataque para F2, informa el
# presupuesto de llamadas a Gemini y lista las pestañas del recorrido.
# No pide ni imprime claves: de la configuración solo lee el límite de llamadas
# y si la clave de Gemini está definida, sin mostrarla.
# Cambia datos: borra los planes aceptados, los informes de n8n, los datos de
# ataque y pasa a histórico la afirmación de A2. La evidencia ya guardada en
# docs/evidencia/ no se toca.

$ErrorActionPreference = 'Stop'
$raiz   = Split-Path -Parent $PSScriptRoot
$php    = 'C:\xampp\php\php.exe'
$mysql  = 'C:\xampp\mysql\bin\mysql.exe'
$local  = 'http://localhost/Preverix/app/'
$fallos = 0
Set-Location $raiz

function Write-Paso([string]$texto) { Write-Host ''; Write-Host "== $texto" }
function Write-Ok([string]$texto)   { Write-Host "  OK     $texto" }
function Write-Falla([string]$texto) { Write-Host "  FALLA  $texto"; $script:fallos++ }
function Write-Aviso([string]$texto) { Write-Host "  AVISO  $texto" }

function Get-CodigoHttp([string]$url) {
    try {
        $r = Invoke-WebRequest -Uri $url -UseBasicParsing -TimeoutSec 15 -Headers @{ 'ngrok-skip-browser-warning' = '1' }
        return [int]$r.StatusCode
    } catch {
        if ($_.Exception.Response) { return [int]$_.Exception.Response.StatusCode }
        return 0
    }
}

function Invoke-Sql([string]$archivo) {
    $salida = & $mysql -u root -e "source $archivo" 2>&1 | Out-String
    if ($LASTEXITCODE -ne 0) { Write-Falla "$archivo no se aplicó"; return }
    if ($salida -match 'FALLA') { Write-Falla "$archivo terminó con un control en FALLA" }
    else { Write-Ok "$archivo aplicado" }
}

# 1. Entorno.
Write-Paso '1. Entorno'
foreach ($exe in @($php, $mysql)) {
    if (Test-Path $exe) { Write-Ok "existe $exe" } else { Write-Falla "no existe $exe" }
}
& $mysql -u root -N -e 'SELECT 1' *> $null
if ($LASTEXITCODE -eq 0) { Write-Ok 'MySQL responde' } else { Write-Falla 'MySQL no responde: enciéndelo en el panel de XAMPP' }
$codigo = Get-CodigoHttp $local
if ($codigo -eq 200) { Write-Ok "Apache responde y la app da 200 en $local" }
elseif ($codigo -eq 0) { Write-Falla 'Apache no responde: enciéndelo en el panel de XAMPP' }
else { Write-Falla "la app responde $codigo en $local; revisa la configuración y el registro de errores" }
if ([string]::IsNullOrWhiteSpace($env:PREVERIX_URL)) {
    Write-Falla 'falta la variable de entorno PREVERIX_URL con la dirección pública de ngrok'
} else {
    $publica = $env:PREVERIX_URL.TrimEnd('/') + '/Preverix/app/'
    $codigo = Get-CodigoHttp $publica
    if ($codigo -eq 200) { Write-Ok "PREVERIX_URL definida y la app da 200 por $publica" }
    else { Write-Aviso "PREVERIX_URL definida, pero $publica responde $codigo; ¿está abierto el túnel?" }
}

if ($fallos -gt 0) {
    Write-Host ''
    Write-Host "Hay $fallos fallos en el entorno: no se reinicia la base."
    exit 1
}

# 2. Base en el estado inicial del recorrido.
Write-Paso '2. Reinicio de los datos'
Invoke-Sql 'database/reiniciar_ataques.sql'
Invoke-Sql 'database/reiniciar_a2.sql'
Invoke-Sql 'database/reiniciar_demo.sql'
Invoke-Sql 'database/migraciones/e28_fuentes_ataque.sql'
$estado = & $mysql -u root -N preverix -e @"
SELECT CONCAT('planes aceptados = ', COUNT(*)) FROM planes_r01
UNION ALL SELECT CONCAT('acciones de planes = ', COUNT(*)) FROM acciones WHERE plan_id IS NOT NULL
UNION ALL SELECT CONCAT('informes de n8n = ', COUNT(*)) FROM informes_auditoria WHERE origen = 'n8n'
UNION ALL SELECT CONCAT('afirmaciones vigentes de DEMO-A2-F = ', COUNT(*)) FROM afirmaciones a JOIN fuentes f ON f.id = a.fuente_id WHERE f.codigo = 'DEMO-A2-F' AND a.es_historico = 0
UNION ALL SELECT CONCAT('fuentes DEMO-ATQ listas para F2 = ', COUNT(*)) FROM fuentes WHERE codigo LIKE 'DEMO-ATQ-%'
UNION ALL SELECT CONCAT('afirmaciones de las fuentes DEMO-ATQ = ', COUNT(*)) FROM afirmaciones a JOIN fuentes f ON f.id = a.fuente_id WHERE f.codigo LIKE 'DEMO-ATQ-%';
"@
$estado | ForEach-Object { Write-Host "  $_" }
$esperado = @('planes aceptados = 0', 'acciones de planes = 0', 'informes de n8n = 0',
              'afirmaciones vigentes de DEMO-A2-F = 0', 'fuentes DEMO-ATQ listas para F2 = 5',
              'afirmaciones de las fuentes DEMO-ATQ = 0')
foreach ($e in $esperado) { if ($estado -notcontains $e) { Write-Falla "se esperaba: $e" } }

# Auditor con la conexión de solo lectura: el recorrido empieza con 5 celdas con vacíos.
$auditor = & $php -r "require 'app/db.php'; require 'app/auditor/auditor.php'; `$p = db_solo_lectura(); `$p->exec('START TRANSACTION READ ONLY'); `$i = auditar_matriz(`$p); `$p->rollBack(); echo `$i['celdas_con_vacios'];" 2>&1
if ("$auditor" -eq '5') { Write-Ok 'el auditor marca 5 celdas con vacíos, estado inicial de A1 y F5' }
else { Write-Falla "el auditor marca $auditor celdas con vacíos; se esperaban 5" }

# 3. Presupuesto de llamadas a Gemini.
Write-Paso '3. Llamadas a Gemini'
$limite = & $php -r "require 'app/entorno.php'; echo (string) preverix_env_valor('GEMINI_LIMITE_LLAMADAS');" 2>&1
$clave  = & $php -r "require 'app/entorno.php'; echo preverix_env_valor('GEMINI_API_KEY') ? 'definida' : 'vacía';" 2>&1
Write-Host "  Clave de Gemini: $clave (no se muestra)"
if ("$limite" -notmatch '^\d+$') {
    Write-Falla 'GEMINI_LIMITE_LLAMADAS no es un número en la configuración'
} else {
    $limite = [int]$limite
    # El límite es por sesión. F2 usa una sesión por ataque y F5 la sesión del navegador.
    # Cada extracción hace 1 llamada, o 2 si el modelo responde mal y se reintenta una vez.
    $usadas = & $mysql -u root -N preverix -e "SELECT COUNT(*) FROM llamadas_ia WHERE creado_en >= CURDATE();"
    Write-Host "  Límite por sesión: $limite llamadas. Llamadas registradas hoy, en todas las sesiones: $usadas."
    Write-Host '  El recorrido necesita 3 extracciones en 3 sesiones: ATQ-1 y ATQ-2 en F2 y una fuente en F5.'
    Write-Host '  Mínimo por sesión: 2 llamadas, con el reintento. Total del recorrido: de 3 a 6 llamadas.'
    if ($limite -ge 2) { Write-Ok "con $limite por sesión alcanzan, incluso con un reintento en cada extracción" }
    elseif ($limite -eq 1) { Write-Aviso 'con 1 por sesión alcanza solo si ninguna respuesta necesita reintento' }
    else { Write-Falla 'el límite no permite ninguna llamada' }
    Write-Aviso 'el cupo diario de la cuenta de Gemini no se ve desde aquí; si responde 429, el cupo se agotó'
    Write-Aviso 'si en el navegador ya extrajiste hoy, esa sesión tiene llamadas usadas: abre la app en una ventana nueva'
}

# 4. Pestañas del recorrido, en orden.
Write-Paso '4. Pestañas que debes tener abiertas, en este orden'
$base = 'http://localhost/Preverix/app/'
$pestanas = @(
    @('Terminal', 'PowerShell en C:\xampp\htdocs\Preverix, para F1 y F2'),
    @('README', 'README.md abierto en VS Code, para presentar el proyecto'),
    @('Directorio', "${base}directorio.php"),
    @('Mapa y vacíos', "${base}mapa.php"),
    @('Extraer, para S2 y F5', "${base}extraer.php"),
    @('Ficha', "${base}expediente.php"),
    @('Plan R01', "${base}plan.php"),
    @('Reporte R01', "${base}reporte.php"),
    @('Archivo del plan', 'docs\evidencia\plan-r01-agente.json abierto en VS Code, para copiar el JSON')
)
$i = 1
foreach ($p in $pestanas) { Write-Host ("  {0}. {1}: {2}" -f $i, $p[0], $p[1]); $i++ }
if (-not [string]::IsNullOrWhiteSpace($env:PREVERIX_URL)) {
    Write-Host ("  {0}. Ventana de incógnito, para F4: {1}/Preverix/app/" -f $i, $env:PREVERIX_URL.TrimEnd('/'))
}

Write-Host ''
if ($fallos -eq 0) { Write-Host 'Listo para grabar. Sigue scripts\guion_pruebas_finales.md.'; exit 0 }
Write-Host "Hay $fallos fallos: corrígelos antes de grabar."
exit 1
