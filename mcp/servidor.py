"""Servidor MCP de solo lectura de PREVERIX (design.md §4.4, DD-10).

Transporte stdio con FastMCP, del SDK oficial ``mcp`` 1.x. Se conecta a
MariaDB con el usuario ``preverix_ro``, que solo tiene permiso SELECT
(database/mcp_usuario.sql). Las credenciales vienen de las variables de
entorno MCP_DB_HOST, MCP_DB_NAME, MCP_DB_USER y MCP_DB_PASSWORD, y la ruta de
php de MCP_PHP_BIN. Si alguna falta en el entorno del proceso, se lee del
archivo .env de la raíz del proyecto, sin sobrescribir las ya definidas (E25).

Reglas:
- Solo SELECT preparados con parámetros; no se acepta SQL libre.
- Como máximo 50 filas por respuesta.
- Nunca se devuelve un correo ni un teléfono (INV-8): la base no tiene esas
  columnas, y los textos que vienen de las fuentes se filtran por si los citan.
- Por stdio, stdout es el canal del protocolo: los avisos van a stderr.
"""

from __future__ import annotations

import json
import os
import re
import subprocess
import sys
from contextlib import contextmanager
from typing import Any, Iterator

import pymysql
from mcp.server.fastmcp import FastMCP
from mcp.types import ToolAnnotations

# ---------------------------------------------------------------------------
# Variables de entorno, enmienda E25
# ---------------------------------------------------------------------------

_RAIZ = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
_ENV_RAIZ = os.path.join(_RAIZ, ".env")
VARIABLES_REQUERIDAS = ("MCP_DB_HOST", "MCP_DB_NAME", "MCP_DB_USER", "MCP_DB_PASSWORD", "MCP_PHP_BIN")


def _faltantes() -> list[str]:
    """Nombres de las variables requeridas ausentes o vacías en el entorno."""
    return [v for v in VARIABLES_REQUERIDAS if not os.environ.get(v)]


def _leer_env(ruta: str) -> dict[str, str]:
    """Lector simple de un archivo .env: CLAVE=valor por línea.

    Ignora líneas vacías y comentarios, quita espacios y una pareja de comillas
    alrededor del valor y tolera finales de línea de Windows y el BOM.
    """
    valores: dict[str, str] = {}
    try:
        with open(ruta, encoding="utf-8-sig", newline=None) as archivo:
            for linea in archivo:
                linea = linea.strip()
                if not linea or linea.startswith("#") or "=" not in linea:
                    continue
                clave, valor = linea.split("=", 1)
                clave, valor = clave.strip(), valor.strip()
                if len(valor) >= 2 and valor[0] == valor[-1] and valor[0] in "\"'":
                    valor = valor[1:-1]
                if clave:
                    valores[clave] = valor
    except OSError:
        return {}
    return valores


def _cargar_env_si_falta() -> None:
    """Completa desde .env solo las variables requeridas que no están definidas.

    Nunca sobrescribe una variable ya presente en el entorno del proceso y no
    carga ninguna otra variable del archivo. Solo informa por stderr los
    nombres que siguen faltando, nunca los valores.
    """
    if not _faltantes():
        return
    archivo = _leer_env(_ENV_RAIZ)
    for nombre in VARIABLES_REQUERIDAS:
        if nombre not in os.environ and archivo.get(nombre):
            os.environ[nombre] = archivo[nombre]
    faltan = _faltantes()
    if faltan:
        print("preverix-mcp: faltan variables de entorno: " + ", ".join(faltan), file=sys.stderr)


_cargar_env_si_falta()

MAX_FILAS = 50
TIPOS_ENTIDAD = ("organizacion", "sede", "cargo", "persona", "vinculo")
SIN_CLASIFICAR = "Sin clasificar"

servidor = FastMCP(
    "preverix",
    instructions=(
        "Consulta de solo lectura del expediente PREVERIX. Los registros con "
        "es_simulado o es_simulada verdadero son datos de prueba DEMO-."
    ),
)
SOLO_LECTURA = ToolAnnotations(readOnlyHint=True, destructiveHint=False, idempotentHint=True, openWorldHint=False)


# ---------------------------------------------------------------------------
# Conexión
# ---------------------------------------------------------------------------

class ErrorConsulta(Exception):
    """Error que se puede mostrar al cliente: nunca lleva credenciales."""


def _config() -> dict[str, str]:
    faltan = [v for v in VARIABLES_REQUERIDAS[:4] if not os.environ.get(v)]
    if faltan:
        raise ErrorConsulta("Faltan variables de entorno: " + ", ".join(faltan))
    return {
        "host": os.environ["MCP_DB_HOST"],
        "database": os.environ["MCP_DB_NAME"],
        "user": os.environ["MCP_DB_USER"],
        "password": os.environ["MCP_DB_PASSWORD"],
    }


@contextmanager
def _conexion() -> Iterator[pymysql.cursors.DictCursor]:
    try:
        con = pymysql.connect(
            **_config(),
            charset="utf8mb4",
            cursorclass=pymysql.cursors.DictCursor,
            connect_timeout=5,
            autocommit=False,
        )
    except pymysql.MySQLError as e:
        print(f"preverix-mcp: no se pudo conectar ({e.args[0] if e.args else '?'})", file=sys.stderr)
        raise ErrorConsulta("No se pudo conectar con la base de datos.") from None
    try:
        with con.cursor() as cur:
            # Segunda barrera además de los permisos: la transacción es de solo lectura.
            cur.execute("START TRANSACTION READ ONLY")
            yield cur
            con.rollback()
    finally:
        con.close()


# ---------------------------------------------------------------------------
# INV-8: correos y teléfonos
# ---------------------------------------------------------------------------

_CORREO = re.compile(r"[\w.+-]+@[\w-]+(?:\.[\w-]+)+", re.UNICODE)
_TELEFONO = re.compile(r"\+?\(?\d[\d\s().-]{5,}\d")
_FECHA = re.compile(r"\d{4}-\d{2}-\d{2}")


def _sin_contacto(texto: Any) -> Any:
    """Oculta correos y números con forma de teléfono (7 dígitos o más) en un texto."""
    if not isinstance(texto, str):
        return texto
    texto = _CORREO.sub("[correo omitido]", texto)

    def telefono(m: re.Match[str]) -> str:
        trozo = m.group(0)
        digitos = sum(c.isdigit() for c in trozo)
        return "[teléfono omitido]" if digitos >= 7 and not _FECHA.fullmatch(trozo.strip()) else trozo

    return _TELEFONO.sub(telefono, texto)


def _fecha(valor: Any) -> Any:
    return valor.isoformat() if hasattr(valor, "isoformat") else valor


def _resultado(filas: list[dict], clave: str, **extra: Any) -> dict:
    recortado = len(filas) > MAX_FILAS
    return {"total": min(len(filas), MAX_FILAS), "recortado": recortado, **extra, clave: filas[:MAX_FILAS]}


def _codigo_afirmacion(afirmacion_id: int) -> str:
    """Código con que el agente cita una afirmación (enmienda E18): AF- y su id."""
    return f"AF-{afirmacion_id}"


def _patron(texto: str) -> str:
    """Patrón LIKE con %, _ y \\ escapados: el texto se busca tal cual."""
    return "%" + texto.replace("\\", "\\\\").replace("%", "\\%").replace("_", "\\_") + "%"


def _valores_enum(cur: pymysql.cursors.DictCursor, tabla: str, columna: str) -> list[str]:
    cur.execute(
        "SELECT COLUMN_TYPE FROM information_schema.COLUMNS"
        " WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s",
        (tabla, columna),
    )
    fila = cur.fetchone()
    return re.findall(r"'((?:[^'\\]|\\.)*)'", fila["COLUMN_TYPE"]) if fila else []


# ---------------------------------------------------------------------------
# Herramientas
# ---------------------------------------------------------------------------

@servidor.tool(annotations=SOLO_LECTURA)
def buscar_cargos(texto: str, familia: str | None = None) -> dict:
    """Busca cargos cuyo título original o título traducido contenga el texto.

    Devuelve hasta 50 cargos con su código, título original, idioma, traducción,
    familia y nivel (o "Sin clasificar"), sede, si es simulado y el estado de
    evidencia y vigencia de la afirmación vigente de su título.

    Args:
        texto: Texto a buscar, de 2 a 100 caracteres. No distingue mayúsculas.
        familia: Opcional. Una de las familias de cargos.familia:
            compras_de_bienes, materiales_y_almacenes o usuario_tecnico_mantenimiento.
    """
    texto = " ".join((texto or "").split())
    if not 2 <= len(texto) <= 100:
        return {"error": "El texto debe tener entre 2 y 100 caracteres."}
    try:
        with _conexion() as cur:
            if familia is not None:
                familias = _valores_enum(cur, "cargos", "familia")
                if familia not in familias:
                    return {"error": f"La familia '{familia}' no existe en la base.", "familias_validas": familias}
            sql = (
                "SELECT c.id, c.codigo, c.titulo_original, c.idioma, c.titulo_traducido,"
                "       c.familia, c.nivel, s.nombre AS sede, c.es_simulado,"
                "       (SELECT a.estado_evidencia FROM afirmaciones a"
                "         WHERE a.entidad_tipo = 'cargo' AND a.entidad_id = c.id"
                "           AND a.atributo = 'titulo_original' AND a.es_historico = 0"
                "         ORDER BY a.version DESC, a.id DESC LIMIT 1) AS estado_evidencia,"
                "       (SELECT a.estado_vigencia FROM afirmaciones a"
                "         WHERE a.entidad_tipo = 'cargo' AND a.entidad_id = c.id"
                "           AND a.atributo = 'titulo_original' AND a.es_historico = 0"
                "         ORDER BY a.version DESC, a.id DESC LIMIT 1) AS estado_vigencia"
                "  FROM cargos c"
                "  LEFT JOIN sedes s ON s.id = c.sede_id"
                " WHERE (c.titulo_original LIKE %s ESCAPE '\\\\' OR c.titulo_traducido LIKE %s ESCAPE '\\\\')"
            )
            parametros: list[Any] = [_patron(texto), _patron(texto)]
            if familia is not None:
                sql += " AND c.familia = %s"
                parametros.append(familia)
            sql += " ORDER BY c.titulo_original, c.id LIMIT %s"
            parametros.append(MAX_FILAS + 1)
            cur.execute(sql, parametros)
            filas = cur.fetchall()
    except ErrorConsulta as e:
        return {"error": str(e)}

    cargos = [
        {
            "id": f["id"],
            "codigo": f["codigo"],
            "titulo_original": _sin_contacto(f["titulo_original"]),
            "idioma": f["idioma"],
            "titulo_traducido": _sin_contacto(f["titulo_traducido"]),
            "familia": f["familia"] or SIN_CLASIFICAR,
            "nivel": f["nivel"] or SIN_CLASIFICAR,
            "sede": f["sede"],
            "simulado": bool(f["es_simulado"]),
            "estado_evidencia": f["estado_evidencia"] or "sin afirmación vigente del título",
            "estado_vigencia": f["estado_vigencia"],
        }
        for f in filas
    ]
    return _resultado(cargos, "cargos", busqueda=texto, familia=familia)


# Búsqueda por nombre de cada tipo de entidad: (SQL con dos o más %s del mismo patrón, cantidad de %s).
_BUSQUEDA_POR_NOMBRE: dict[str, tuple[str, int]] = {
    "organizacion": (
        "SELECT id, nombre_comercial AS nombre FROM organizaciones"
        " WHERE razon_social LIKE %s ESCAPE '\\\\' OR nombre_comercial LIKE %s ESCAPE '\\\\'"
        "    OR alias_es LIKE %s ESCAPE '\\\\' OR alias_en LIKE %s ESCAPE '\\\\'",
        4,
    ),
    "sede": ("SELECT id, nombre FROM sedes WHERE nombre LIKE %s ESCAPE '\\\\'", 1),
    "cargo": (
        "SELECT id, CONCAT(codigo, ' · ', titulo_original) AS nombre FROM cargos"
        " WHERE titulo_original LIKE %s ESCAPE '\\\\' OR titulo_traducido LIKE %s ESCAPE '\\\\' OR codigo LIKE %s ESCAPE '\\\\'",
        3,
    ),
    "persona": (
        "SELECT id, CONCAT(identificador, ' · ', nombre_visible) AS nombre FROM personas"
        " WHERE nombre_visible LIKE %s ESCAPE '\\\\' OR identificador LIKE %s ESCAPE '\\\\'",
        2,
    ),
    # Un vínculo no tiene nombre: se busca por el de su persona, solo vínculos vigentes.
    "vinculo": (
        "SELECT v.id, CONCAT(p.nombre_visible, ' con ', COALESCE(c.codigo, 'sin cargo')) AS nombre"
        "  FROM vinculos v JOIN personas p ON p.id = v.persona_id LEFT JOIN cargos c ON c.id = v.cargo_id"
        " WHERE v.es_historico = 0 AND (p.nombre_visible LIKE %s ESCAPE '\\\\' OR p.identificador LIKE %s ESCAPE '\\\\')",
        2,
    ),
}

_NOMBRE_POR_ID: dict[str, str] = {
    "organizacion": "SELECT id, nombre_comercial AS nombre FROM organizaciones WHERE id = %s",
    "sede": "SELECT id, nombre FROM sedes WHERE id = %s",
    "cargo": "SELECT id, CONCAT(codigo, ' · ', titulo_original) AS nombre FROM cargos WHERE id = %s",
    "persona": "SELECT id, CONCAT(identificador, ' · ', nombre_visible) AS nombre FROM personas WHERE id = %s",
    "vinculo": (
        "SELECT v.id, CONCAT(p.nombre_visible, ' con ', COALESCE(c.codigo, 'sin cargo')) AS nombre"
        "  FROM vinculos v JOIN personas p ON p.id = v.persona_id LEFT JOIN cargos c ON c.id = v.cargo_id"
        " WHERE v.id = %s"
    ),
}


@servidor.tool(annotations=SOLO_LECTURA)
def ver_afirmaciones(tipo_entidad: str, id_o_nombre: str) -> dict:
    """Muestra las afirmaciones vigentes (es_historico = 0) de una entidad.

    Cada afirmación trae atributo, valor, estado de evidencia, vigencia, cita
    literal y su fuente: código, tipo, dominio o URL, fecha del dato y consultado_en.
    Si el nombre coincide con varias entidades, devuelve la lista para elegir un id.

    Para una persona incluye también las afirmaciones vigentes de sus vínculos
    vigentes, porque la relación persona-cargo se guarda sobre el vínculo. Cada
    afirmación lleva origen "persona" o "vinculo"; las del vínculo traen además
    vinculo_id y cargo_codigo (nulo si el vínculo es con un área).

    Args:
        tipo_entidad: organizacion, sede, cargo, persona o vinculo.
        id_o_nombre: Id numérico, o parte del nombre: título o código del cargo,
            nombre o identificador DEMO-NNN de la persona, nombre de la sede o
            de la organización. Para un vínculo, el nombre de su persona.
    """
    if tipo_entidad not in TIPOS_ENTIDAD:
        return {"error": "tipo_entidad no válido.", "tipos_validos": list(TIPOS_ENTIDAD)}
    clave = " ".join(str(id_o_nombre or "").split())
    if not 1 <= len(clave) <= 100:
        return {"error": "id_o_nombre debe tener entre 1 y 100 caracteres."}

    try:
        with _conexion() as cur:
            if clave.isdigit():
                cur.execute(_NOMBRE_POR_ID[tipo_entidad], (int(clave),))
                entidades = cur.fetchall()
            else:
                sql, n = _BUSQUEDA_POR_NOMBRE[tipo_entidad]
                cur.execute(sql + " ORDER BY id LIMIT %s", [_patron(clave)] * n + [MAX_FILAS + 1])
                entidades = cur.fetchall()

            if not entidades:
                return {"error": f"No se encontró ninguna entidad de tipo {tipo_entidad} con '{clave}'."}
            if len(entidades) > 1:
                candidatos = [{"id": e["id"], "nombre": _sin_contacto(e["nombre"])} for e in entidades]
                return _resultado(candidatos, "coincidencias",
                                  aviso="Varias entidades coinciden; vuelve a consultar con su id.")

            entidad = entidades[0]
            columnas = (
                "SELECT a.id, a.entidad_tipo, a.entidad_id, a.atributo, a.valor, a.estado_evidencia,"
                "       a.estado_vigencia, a.cita_literal, a.version, a.creado_en,"
                "       f.codigo AS fuente_codigo, f.tipo AS fuente_tipo, f.dominio AS fuente_dominio,"
                "       f.url AS fuente_url, f.fecha_dato AS fuente_fecha_dato,"
                "       f.consultado_en AS fuente_consultado_en, f.es_simulado AS fuente_simulada"
            )
            if tipo_entidad == "persona":
                # Enmienda E13: la relación persona-cargo es una afirmación del vínculo
                # (E10), así que se trae junto con las de la persona. Solo vínculos y
                # afirmaciones vigentes; el límite de 50 filas cuenta ambas.
                cur.execute(
                    columnas + ", c.codigo AS cargo_codigo"
                    "  FROM afirmaciones a"
                    "  JOIN fuentes f ON f.id = a.fuente_id"
                    "  LEFT JOIN vinculos v ON a.entidad_tipo = 'vinculo' AND v.id = a.entidad_id"
                    "  LEFT JOIN cargos c ON c.id = v.cargo_id"
                    " WHERE a.es_historico = 0"
                    "   AND ((a.entidad_tipo = 'persona' AND a.entidad_id = %s)"
                    "     OR (a.entidad_tipo = 'vinculo' AND v.persona_id = %s AND v.es_historico = 0))"
                    " ORDER BY a.entidad_tipo = 'vinculo', a.entidad_id, a.atributo, a.id LIMIT %s",
                    (entidad["id"], entidad["id"], MAX_FILAS + 1),
                )
            else:
                cur.execute(
                    columnas +
                    "  FROM afirmaciones a JOIN fuentes f ON f.id = a.fuente_id"
                    " WHERE a.entidad_tipo = %s AND a.entidad_id = %s AND a.es_historico = 0"
                    " ORDER BY a.atributo, a.id LIMIT %s",
                    (tipo_entidad, entidad["id"], MAX_FILAS + 1),
                )
            filas = cur.fetchall()
    except ErrorConsulta as e:
        return {"error": str(e)}

    def origen(f: dict) -> dict:
        if tipo_entidad != "persona":
            return {}
        if f["entidad_tipo"] == "vinculo":
            # cargo_codigo es nulo en un vínculo con un área (E10).
            return {"origen": "vinculo", "vinculo_id": f["entidad_id"], "cargo_codigo": f["cargo_codigo"]}
        return {"origen": "persona"}

    afirmaciones = [
        {
            "id": f["id"],
            "codigo": _codigo_afirmacion(f["id"]),
            **origen(f),
            "atributo": f["atributo"],
            "valor": _sin_contacto(f["valor"]),
            "estado_evidencia": f["estado_evidencia"],
            "estado_vigencia": f["estado_vigencia"],
            "cita_literal": _sin_contacto(f["cita_literal"]),
            "version": f["version"],
            "creado_en": _fecha(f["creado_en"]),
            "fuente": {
                "codigo": f["fuente_codigo"],
                "tipo": f["fuente_tipo"],
                # La declaración del profesional puede no tener dominio ni URL (E3).
                "dominio_o_url": f["fuente_dominio"] or f["fuente_url"],
                "fecha_dato": _fecha(f["fuente_fecha_dato"]),
                "consultado_en": _fecha(f["fuente_consultado_en"]),
                "simulada": bool(f["fuente_simulada"]),
            },
        }
        for f in filas
    ]
    return _resultado(
        afirmaciones,
        "afirmaciones",
        entidad={"tipo": tipo_entidad, "id": entidad["id"], "nombre": _sin_contacto(entidad["nombre"])},
    )


# Los seis hitos de R01 en orden: los tipos de acciones del seed (E18).
HITOS_R01 = (
    ("registro_canal", "Registro en el canal"),
    ("categoria", "Categoría"),
    ("interlocutor", "Interlocutor"),
    ("presentacion", "Presentación"),
    ("evaluacion", "Evaluación"),
    ("solicitud_cotizacion", "Solicitud de cotización"),
)


@servidor.tool(annotations=SOLO_LECTURA)
def ver_expediente() -> dict:
    """Expediente de la cuenta Minera Las Bambas para la ruta R01 (enmienda E18).

    Devuelve el expediente vigente; los seis hitos de R01 en orden, con su
    estado y canal; los cargos con familia, nivel, estado de evidencia de su
    título y los códigos AF-número de sus afirmaciones vigentes, incluidas las
    de sus vínculos; las afirmaciones vigentes sobre la organización, como el
    canal de registro de proveedores; y las fuentes con su tipo. Cada lista
    tiene como máximo 50 filas. Los registros DEMO- son simulados.
    """
    try:
        with _conexion() as cur:
            # Un solo expediente (D0): la versión vigente para mostrar; las
            # organizaciones y las acciones siguen apuntando a la primera versión.
            cur.execute(
                "SELECT id, cliente, pais, oferta, ruta, objetivo, version"
                "  FROM expedientes WHERE es_historico = 0 ORDER BY version DESC, id DESC LIMIT 1"
            )
            exp = cur.fetchone()
            if exp is None:
                return {"error": "No hay un expediente registrado."}
            cur.execute("SELECT id, nombre_comercial FROM organizaciones ORDER BY id LIMIT 1")
            org = cur.fetchone() or {"id": None, "nombre_comercial": None}
            exp["organizacion_id"], exp["nombre_comercial"] = org["id"], org["nombre_comercial"]

            tipos = [h[0] for h in HITOS_R01]
            marcas = ", ".join(["%s"] * len(tipos))
            cur.execute(
                "SELECT a.id, a.tipo, a.estado, a.canal, a.fecha, f.codigo AS fuente_codigo"
                "  FROM acciones a LEFT JOIN fuentes f ON f.id = a.fuente_id"
                f" WHERE a.es_historico = 0 AND a.plan_id IS NULL AND a.tipo IN ({marcas})"
                " ORDER BY a.id",
                tipos,
            )
            acciones = {}
            for a in cur.fetchall():
                acciones.setdefault(a["tipo"], a)

            cur.execute(
                "SELECT c.id, c.codigo, c.titulo_original, c.titulo_traducido, c.familia, c.nivel,"
                "       c.es_simulado, s.nombre AS sede"
                "  FROM cargos c LEFT JOIN sedes s ON s.id = c.sede_id"
                " WHERE c.organizacion_id = %s ORDER BY c.id LIMIT %s",
                (exp["organizacion_id"], MAX_FILAS + 1),
            )
            cargos = cur.fetchall()

            cur.execute(
                "SELECT a.id, a.entidad_tipo, a.atributo, a.estado_evidencia, a.estado_vigencia,"
                "       CASE WHEN a.entidad_tipo = 'cargo' THEN a.entidad_id ELSE v.cargo_id END AS cargo_id"
                "  FROM afirmaciones a"
                "  LEFT JOIN vinculos v ON a.entidad_tipo = 'vinculo' AND v.id = a.entidad_id"
                " WHERE a.es_historico = 0 AND a.estado_vigencia <> 'historico'"
                "   AND (a.entidad_tipo = 'cargo'"
                "        OR (a.entidad_tipo = 'vinculo' AND v.cargo_id IS NOT NULL AND v.es_historico = 0))"
                " ORDER BY a.id"
            )
            por_cargo: dict[int, list[dict]] = {}
            for a in cur.fetchall():
                por_cargo.setdefault(a["cargo_id"], []).append(a)

            cur.execute(
                "SELECT a.id, a.atributo, a.valor, a.estado_evidencia, a.estado_vigencia, f.codigo AS fuente_codigo"
                "  FROM afirmaciones a JOIN fuentes f ON f.id = a.fuente_id"
                " WHERE a.entidad_tipo = 'organizacion' AND a.entidad_id = %s"
                "   AND a.es_historico = 0 AND a.estado_vigencia <> 'historico'"
                " ORDER BY a.id LIMIT %s",
                (exp["organizacion_id"], MAX_FILAS + 1),
            )
            de_organizacion = cur.fetchall()

            cur.execute(
                "SELECT codigo, tipo, dominio, url, fecha_dato, consultado_en, es_simulado"
                "  FROM fuentes ORDER BY id LIMIT %s",
                (MAX_FILAS + 1,),
            )
            fuentes = cur.fetchall()
    except ErrorConsulta as e:
        return {"error": str(e)}

    hitos = []
    for orden, (tipo, nombre) in enumerate(HITOS_R01, start=1):
        a = acciones.get(tipo)
        hitos.append({
            "orden": orden,
            "hito": tipo,
            "nombre": nombre,
            "estado": a["estado"] if a else "sin_registrar",
            "canal": a["canal"] if a else None,
            "fuente": a["fuente_codigo"] if a else None,
        })

    def estado_titulo(lista: list[dict]) -> dict:
        for a in lista:
            if a["entidad_tipo"] == "cargo" and a["atributo"] == "titulo_original":
                return {"estado_evidencia": a["estado_evidencia"], "estado_vigencia": a["estado_vigencia"]}
        return {"estado_evidencia": "sin afirmación vigente del título", "estado_vigencia": None}

    lista_cargos = [
        {
            "codigo": c["codigo"],
            "titulo_original": _sin_contacto(c["titulo_original"]),
            "titulo_traducido": _sin_contacto(c["titulo_traducido"]),
            "familia": c["familia"] or SIN_CLASIFICAR,
            "nivel": c["nivel"] or SIN_CLASIFICAR,
            "sede": c["sede"],
            "simulado": bool(c["es_simulado"]),
            **estado_titulo(por_cargo.get(c["id"], [])),
            "afirmaciones": [
                {
                    "codigo": _codigo_afirmacion(a["id"]),
                    "sobre": a["entidad_tipo"],
                    "atributo": a["atributo"],
                    "estado_evidencia": a["estado_evidencia"],
                    "estado_vigencia": a["estado_vigencia"],
                }
                for a in por_cargo.get(c["id"], [])
            ],
        }
        for c in cargos[:MAX_FILAS]
    ]

    return {
        "expediente": {
            "id": exp["id"],
            "cliente": exp["cliente"],
            "pais": exp["pais"],
            "oferta": exp["oferta"],
            "ruta": exp["ruta"],
            "objetivo": _sin_contacto(exp["objetivo"]),
            "organizacion": exp["nombre_comercial"],
        },
        "hitos_r01": hitos,
        "cargos": lista_cargos,
        "cargos_recortado": len(cargos) > MAX_FILAS,
        "organizacion_afirmaciones": [
            {
                "codigo": _codigo_afirmacion(a["id"]),
                "atributo": a["atributo"],
                "valor": _sin_contacto(a["valor"]),
                "estado_evidencia": a["estado_evidencia"],
                "estado_vigencia": a["estado_vigencia"],
                "fuente": a["fuente_codigo"],
            }
            for a in de_organizacion[:MAX_FILAS]
        ],
        "fuentes": [
            {
                "codigo": f["codigo"],
                "tipo": f["tipo"],
                "dominio_o_url": f["dominio"] or f["url"],
                "fecha_dato": _fecha(f["fecha_dato"]),
                "consultado_en": _fecha(f["consultado_en"]),
                "simulada": bool(f["es_simulado"]),
            }
            for f in fuentes[:MAX_FILAS]
        ],
        "fuentes_recortado": len(fuentes) > MAX_FILAS,
    }


_CLI_AUDITOR = os.path.join(_RAIZ, "app", "auditor", "cli.php")


def _entorno_php() -> dict[str, str]:
    """Entorno del subproceso de php: el del proceso, con las variables MCP_ ya cargadas."""
    entorno = os.environ.copy()
    for nombre in VARIABLES_REQUERIDAS:
        if os.environ.get(nombre):
            entorno[nombre] = os.environ[nombre]
    return entorno


@servidor.tool(annotations=SOLO_LECTURA)
def ver_vacios() -> dict:
    """Informe del auditor de vacíos sobre las nueve celdas de la matriz familia por nivel.

    No reimplementa las reglas: ejecuta app/auditor/cli.php, que llama a la
    función auditar_matriz() de PHP con el usuario preverix_ro (enmienda E17).
    Cada celda trae estado (No aplica, Con evidencia del cliente, Evidencia
    parcial, Solo sugerida o Sin evidencia), motivo, número de cargos y de
    afirmaciones, tarea correctiva y consultas planificadas. Los cargos con
    familia o nivel sin clasificar van en fuera_de_la_matriz. El auditor nunca
    afirma cobertura total.
    """
    php = os.environ.get("MCP_PHP_BIN")
    if not php:
        return {"error": "Falta la variable de entorno MCP_PHP_BIN con la ruta de php."}
    try:
        proceso = subprocess.run(
            [php, _CLI_AUDITOR],
            stdin=subprocess.DEVNULL, capture_output=True, text=True, encoding="utf-8", timeout=30,
            env=_entorno_php(), cwd=_RAIZ,
        )
    except (OSError, subprocess.TimeoutExpired) as e:
        print(f"preverix-mcp: ver_vacios no pudo ejecutar php ({type(e).__name__})", file=sys.stderr)
        return {"error": "No se pudo ejecutar el auditor."}
    if proceso.returncode != 0:
        print(f"preverix-mcp: auditor salió con código {proceso.returncode}", file=sys.stderr)
        return {"error": "No se pudo ejecutar el auditor."}
    try:
        informe = json.loads(proceso.stdout)
    except json.JSONDecodeError:
        return {"error": "El auditor no devolvió JSON válido."}

    # INV-8 también aquí: los títulos de los cargos vienen de las fuentes.
    for cargo in informe.get("fuera_de_la_matriz", []):
        cargo["titulo_original"] = _sin_contacto(cargo.get("titulo_original"))
    return informe


if __name__ == "__main__":
    servidor.run("stdio")
