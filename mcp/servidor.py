"""Servidor MCP de solo lectura de PREVERIX (design.md §4.4, DD-10).

Transporte stdio con FastMCP, del SDK oficial ``mcp`` 1.x. Se conecta a
MariaDB con el usuario ``preverix_ro``, que solo tiene permiso SELECT
(database/mcp_usuario.sql). Las credenciales vienen de las variables de
entorno MCP_DB_HOST, MCP_DB_NAME, MCP_DB_USER y MCP_DB_PASSWORD.

Reglas:
- Solo SELECT preparados con parámetros; no se acepta SQL libre.
- Como máximo 50 filas por respuesta.
- Nunca se devuelve un correo ni un teléfono (INV-8): la base no tiene esas
  columnas, y los textos que vienen de las fuentes se filtran por si los citan.
- Por stdio, stdout es el canal del protocolo: los avisos van a stderr.
"""

from __future__ import annotations

import os
import re
import sys
from contextlib import contextmanager
from typing import Any, Iterator

import pymysql
from mcp.server.fastmcp import FastMCP
from mcp.types import ToolAnnotations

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
    faltan = [v for v in ("MCP_DB_HOST", "MCP_DB_NAME", "MCP_DB_USER", "MCP_DB_PASSWORD") if v not in os.environ]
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


if __name__ == "__main__":
    servidor.run("stdio")
