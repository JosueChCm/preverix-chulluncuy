# Flujo n8n de PREVERIX: auditoría de vacíos con resumen

Enmienda E22. El flujo `flujo_auditoria.json` lee el informe del auditor, decide si hay vacíos, pide a Gemini un resumen de cinco líneas y lo manda a PREVERIX para que el código lo valide y lo guarde como dato.

n8n solo lee y resume. La escritura la valida y la hace el código PHP de `app/api/informe.php`. El resumen no cambia afirmaciones, cargos ni acciones, y no se envía por correo ni por mensaje a nadie.

## Los cinco nodos

| Orden | Nodo | Qué hace |
|---|---|---|
| 1 | Disparador manual | Arranca el flujo cuando pulsas Execute workflow. |
| 2 | Leer auditoria | GET a `app/api/auditoria.php` con el encabezado `X-Preverix-Token`. |
| 3 | Hay vacios | IF: sigue solo si `celdas_con_vacios` es mayor que 0. Si no hay vacíos, el flujo termina sin escribir nada. |
| 4 | Resumir con Gemini | Resume en cinco líneas solo con los datos del JSON, sin correos, direcciones web ni promesas de cotización. |
| 5 | Guardar informe | POST a `app/api/informe.php` con el JSON `{"resumen": "..."}` y el mismo encabezado. |

El archivo no trae claves, tokens ni credenciales. Solo usa tres variables de entorno de n8n y una credencial de n8n que creas tú.

## Variables que debes definir

| Variable | Valor | Para qué |
|---|---|---|
| `PREVERIX_BASE_URL` | `http://host.docker.internal` si n8n corre en Docker; `http://localhost` si corre con npx | Dirección del Apache de XAMPP. El flujo le agrega `/Preverix/app/api/...`. |
| `PREVERIX_N8N_TOKEN` | El mismo valor de `N8N_TOKEN` del archivo `.env` de PREVERIX | Encabezado `X-Preverix-Token`. |
| `PREVERIX_GEMINI_MODEL` | `models/` seguido del mismo modelo que tienes en `GEMINI_MODEL` del `.env` | Modelo del nodo de Gemini. |
| `N8N_BLOCK_ENV_ACCESS_IN_NODE` | `false` | Permite que los nodos lean las variables con `$env`. |

En el `.env` de PREVERIX también deben estar:

- `N8N_TOKEN`: un valor largo y aleatorio, de al menos 32 caracteres. El valor de ejemplo `CAMBIA_ESTE_TOKEN` no funciona a propósito: con él, los endpoints responden 500.
- `AUDITORIA_EXIGE_TOKEN=1`: `auditoria.php` exige el encabezado siempre. Con 0 acepta peticiones sin encabezado, pero si llega uno errado igual responde 401.

Si tu `.env` aún no tiene `N8N_TOKEN`, genera uno en PowerShell sin mostrarlo, desde la raíz del proyecto:

```powershell
$b = New-Object byte[] 24
[System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($b)
Add-Content -Path .env -Value ("N8N_TOKEN=" + -join ($b | ForEach-Object { $_.ToString('x2') })) -Encoding utf8
Remove-Variable b
```

No copies el token en el chat, en capturas, en la bitácora ni en el flujo.

## Levantar n8n en local

Antes de nada:

1. Arranca Apache y MySQL en el panel de XAMPP.
2. Comprueba que se abre `http://localhost/Preverix/app/`.

En PowerShell, desde la raíz del proyecto, carga el token en la sesión sin mostrarlo:

```powershell
$env:PREVERIX_N8N_TOKEN = ((Get-Content .env | Select-String '^N8N_TOKEN=').Line -replace '^N8N_TOKEN=', '')
$env:PREVERIX_GEMINI_MODEL = 'models/' + ((Get-Content .env | Select-String '^GEMINI_MODEL=').Line -replace '^GEMINI_MODEL=', '')
$env:N8N_BLOCK_ENV_ACCESS_IN_NODE = 'false'
```

### Opción A: Docker

```powershell
docker run -it --rm --name n8n -p 5678:5678 -v n8n_data:/home/node/.n8n `
  -e PREVERIX_BASE_URL=http://host.docker.internal `
  -e PREVERIX_N8N_TOKEN -e PREVERIX_GEMINI_MODEL -e N8N_BLOCK_ENV_ACCESS_IN_NODE `
  docker.n8n.io/n8nio/n8n
```

`-e PREVERIX_N8N_TOKEN` sin valor copia la variable de la sesión, así el token no queda escrito en el comando. Dentro del contenedor, `localhost` es el propio contenedor; por eso se usa `host.docker.internal` para llegar al Apache de Windows.

### Opción B: npx

Necesita Node.js.

```powershell
$env:PREVERIX_BASE_URL = 'http://localhost'
npx n8n
```

En los dos casos abre `http://localhost:5678` y crea la cuenta local de n8n.

## Importar el flujo

1. En n8n, menú Workflows, crea un flujo vacío, abre el menú de tres puntos y elige Import from File. Selecciona `n8n/flujo_auditoria.json`.
2. Abre el nodo Resumir con Gemini. En Credential elige Create new credential, tipo Google Gemini, y pega allí tu clave de Gemini. La clave queda guardada cifrada en n8n, no en el repositorio. Ponle de nombre Google Gemini PREVERIX.
3. Comprueba que el campo Model del nodo muestra la expresión de `PREVERIX_GEMINI_MODEL`. Si tu versión de n8n trae el nodo con otros nombres de campos, vuelve a elegir el modelo en ese campo con la misma expresión.
4. Pulsa Execute workflow.

## Qué debes ver

- Leer auditoria en verde, con `celdas_con_vacios` y las nueve celdas.
- Hay vacios con el ítem en la salida true.
- Resumir con Gemini con un texto de cinco líneas en `content.parts[0].text`.
- Guardar informe con la respuesta 201 y el `id` del informe.

Cada fallo se ve en el nodo Guardar informe:

- **401:** el token no coincide con el `.env`.
- **422:** el resumen no cumple las reglas, y la respuesta trae los motivos. Por ejemplo, tiene más de 1000 caracteres, un correo, una dirección web, la expresión cobertura total o la promesa de una cotización. No se guarda nada.
- **500:** falta `N8N_TOKEN` en el `.env` o tiene el valor de ejemplo.

Para ver lo guardado, en phpMyAdmin:

```sql
SELECT id, origen, resumen, creado_en FROM informes_auditoria WHERE origen = 'n8n' ORDER BY id DESC;
```

## Límites

- La llamada a Gemini la hace n8n, no PREVERIX, y no se cuenta en `llamadas_ia`.
- Pendiente: decidir si n8n queda en local o se expone con ngrok. Ver la sección E de `docs/bitacora-dia5.md`.
