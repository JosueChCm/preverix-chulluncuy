-- =====================================================================
-- PREVERIX PMV - Esquema de base de datos
-- MySQL 8 / MariaDB 10.4+ sobre XAMPP. InnoDB y utf8mb4.
-- Fuente: .kiro/specs/preverix-pmv/design.md y .kiro/steering/reglas-preverix.md
-- Para importar en phpMyAdmin (los triggers usan DELIMITER $$).
-- =====================================================================

SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS preverix
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE preverix;

-- ---------------------------------------------------------------------
-- expedientes (versionada, INV-6). Enmienda: pais NOT NULL
-- ---------------------------------------------------------------------
CREATE TABLE expedientes (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  cliente         VARCHAR(255) NOT NULL,
  pais            VARCHAR(100) NOT NULL,
  oferta          VARCHAR(255) NOT NULL,
  ruta            ENUM('R00','R01') NOT NULL,
  objetivo        TEXT NOT NULL,
  profundidad     ENUM('estandar','ampliada') NOT NULL,
  modo            ENUM('desde_cero','continuidad') NOT NULL,
  formato_reporte ENUM('pagina_web_imprimible') NOT NULL DEFAULT 'pagina_web_imprimible',
  version         INT UNSIGNED NOT NULL DEFAULT 1,
  anterior_id     INT UNSIGNED NULL,
  es_historico    TINYINT(1) NOT NULL DEFAULT 0,
  creado_en       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_expedientes_anterior FOREIGN KEY (anterior_id)
    REFERENCES expedientes (id) ON DELETE RESTRICT,
  CONSTRAINT chk_expedientes_historico CHECK (es_historico IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- organizaciones
-- ---------------------------------------------------------------------
CREATE TABLE organizaciones (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  expediente_id    INT UNSIGNED NOT NULL,
  razon_social     VARCHAR(255) NOT NULL,
  nombre_comercial VARCHAR(255) NOT NULL,
  alias_es         VARCHAR(255) NOT NULL,
  alias_en         VARCHAR(255) NOT NULL,
  dominio_oficial  VARCHAR(255) NOT NULL,
  creado_en        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_organizaciones_expediente FOREIGN KEY (expediente_id)
    REFERENCES expedientes (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- sedes (apoyo, DD-1)
-- ---------------------------------------------------------------------
CREATE TABLE sedes (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  expediente_id INT UNSIGNED NOT NULL,
  nombre        ENUM('corporativo','operaciones') NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sedes_expediente_nombre (expediente_id, nombre),
  CONSTRAINT fk_sedes_expediente FOREIGN KEY (expediente_id)
    REFERENCES expedientes (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- celdas_matriz
-- ---------------------------------------------------------------------
CREATE TABLE celdas_matriz (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  expediente_id        INT UNSIGNED NOT NULL,
  familia              ENUM('compras_de_bienes','materiales_y_almacenes','usuario_tecnico_mantenimiento') NOT NULL,
  nivel                ENUM('gerencia','jefatura_o_superintendencia','profesional') NOT NULL,
  aplica               TINYINT(1) NOT NULL DEFAULT 1,
  prioridad            ENUM('alta','media','baja') NOT NULL,
  es_critica           TINYINT(1) NOT NULL DEFAULT 0,
  estado_investigacion ENUM('sin_iniciar','en_curso','cubierta','con_vacios') NOT NULL DEFAULT 'sin_iniciar',
  PRIMARY KEY (id),
  CONSTRAINT fk_celdas_expediente FOREIGN KEY (expediente_id)
    REFERENCES expedientes (id) ON DELETE RESTRICT,
  CONSTRAINT chk_celdas_aplica CHECK (aplica IN (0,1)),
  CONSTRAINT chk_celdas_critica CHECK (es_critica IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- fuentes (INV-4). Enmienda: codigo y es_simulado
-- ---------------------------------------------------------------------
CREATE TABLE fuentes (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  codigo         VARCHAR(50) NOT NULL,
  es_simulado    TINYINT(1) NOT NULL DEFAULT 0,
  url            VARCHAR(2048) NOT NULL,
  dominio        VARCHAR(255) NOT NULL,
  autor          VARCHAR(255) NOT NULL,
  seccion        VARCHAR(255) NULL,
  tipo           ENUM('oficial_cliente','tercero') NOT NULL,
  cita_fuente_id INT UNSIGNED NULL,
  fecha_dato     DATE NULL,
  consultado_en  DATE NOT NULL,
  creado_en      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_fuentes_codigo (codigo),
  CONSTRAINT fk_fuentes_cita FOREIGN KEY (cita_fuente_id)
    REFERENCES fuentes (id) ON DELETE RESTRICT,
  CONSTRAINT chk_fuentes_autor CHECK (autor <> ''),
  CONSTRAINT chk_fuentes_simulado CHECK (es_simulado IN (0,1)),
  CONSTRAINT chk_fuentes_codigo_demo CHECK (es_simulado = 0 OR codigo LIKE 'DEMO-%')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- cargos (INV-2, INV-3). Enmienda: codigo y es_simulado
-- ---------------------------------------------------------------------
CREATE TABLE cargos (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  codigo             VARCHAR(50) NOT NULL,
  es_simulado        TINYINT(1) NOT NULL DEFAULT 0,
  organizacion_id    INT UNSIGNED NOT NULL,
  sede_id            INT UNSIGNED NULL,
  celda_matriz_id    INT UNSIGNED NULL,
  titulo_original    VARCHAR(255) NOT NULL,
  idioma             ENUM('es','en') NOT NULL,
  titulo_normalizado VARCHAR(255) NULL,
  titulo_traducido   VARCHAR(255) NULL,
  familia            ENUM('compras_de_bienes','materiales_y_almacenes','usuario_tecnico_mantenimiento') NOT NULL,
  nivel              ENUM('gerencia','jefatura_o_superintendencia','profesional') NOT NULL,
  creado_en          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cargos_codigo (codigo),
  CONSTRAINT fk_cargos_organizacion FOREIGN KEY (organizacion_id)
    REFERENCES organizaciones (id) ON DELETE RESTRICT,
  CONSTRAINT fk_cargos_sede FOREIGN KEY (sede_id)
    REFERENCES sedes (id) ON DELETE RESTRICT,
  CONSTRAINT fk_cargos_celda FOREIGN KEY (celda_matriz_id)
    REFERENCES celdas_matriz (id) ON DELETE RESTRICT,
  CONSTRAINT chk_cargos_simulado CHECK (es_simulado IN (0,1)),
  CONSTRAINT chk_cargos_codigo_demo CHECK (es_simulado = 0 OR codigo LIKE 'DEMO-%')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- personas (INV-3, INV-8): sin campo cargo, sin correo ni teléfono
-- ---------------------------------------------------------------------
CREATE TABLE personas (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  identificador     VARCHAR(50) NOT NULL,
  nombre_visible    VARCHAR(255) NOT NULL,
  es_simulada       TINYINT(1) NOT NULL DEFAULT 1,
  fuente_oficial_id INT UNSIGNED NULL,
  creado_en         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_personas_identificador (identificador),
  CONSTRAINT fk_personas_fuente FOREIGN KEY (fuente_oficial_id)
    REFERENCES fuentes (id) ON DELETE RESTRICT,
  CONSTRAINT chk_personas_simulada CHECK (es_simulada IN (0,1)),
  CONSTRAINT chk_personas_demo CHECK (es_simulada = 0 OR identificador REGEXP '^DEMO-[0-9]{3}$'),
  CONSTRAINT chk_personas_real_con_fuente CHECK (es_simulada = 1 OR fuente_oficial_id IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- vinculos (INV-3, versionada INV-6): cargo_id admite nulo
-- ---------------------------------------------------------------------
CREATE TABLE vinculos (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  persona_id      INT UNSIGNED NOT NULL,
  organizacion_id INT UNSIGNED NOT NULL,
  cargo_id        INT UNSIGNED NULL,
  fecha_inicio    DATE NULL,
  fecha_fin       DATE NULL,
  version         INT UNSIGNED NOT NULL DEFAULT 1,
  anterior_id     INT UNSIGNED NULL,
  es_historico    TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  CONSTRAINT fk_vinculos_persona FOREIGN KEY (persona_id)
    REFERENCES personas (id) ON DELETE RESTRICT,
  CONSTRAINT fk_vinculos_organizacion FOREIGN KEY (organizacion_id)
    REFERENCES organizaciones (id) ON DELETE RESTRICT,
  CONSTRAINT fk_vinculos_cargo FOREIGN KEY (cargo_id)
    REFERENCES cargos (id) ON DELETE RESTRICT,
  CONSTRAINT fk_vinculos_anterior FOREIGN KEY (anterior_id)
    REFERENCES vinculos (id) ON DELETE RESTRICT,
  CONSTRAINT chk_vinculos_historico CHECK (es_historico IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- afirmaciones (INV-1, INV-5, INV-6)
-- ---------------------------------------------------------------------
CREATE TABLE afirmaciones (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  fuente_id        INT UNSIGNED NOT NULL,
  entidad_tipo     ENUM('organizacion','sede','cargo','persona','vinculo') NOT NULL,
  entidad_id       INT UNSIGNED NOT NULL,
  atributo         VARCHAR(255) NOT NULL,
  valor            TEXT NOT NULL,
  cita_literal     TEXT NOT NULL,
  estado_evidencia ENUM(
                     'confirmado_por_el_cliente',
                     'declarado_por_el_profesional',
                     'corroborado_por_fuentes_independientes',
                     'reportado_por_tercero',
                     'sugerido_por_preverix',
                     'pendiente_o_en_conflicto',
                     'validado_por_el_usuario'
                   ) NOT NULL,
  estado_vigencia  ENUM('vigente_con_evidencia','vigencia_pendiente','historico') NOT NULL,
  version          INT UNSIGNED NOT NULL DEFAULT 1,
  anterior_id      INT UNSIGNED NULL,
  es_historico     TINYINT(1) NOT NULL DEFAULT 0,
  creado_en        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_afirmaciones_entidad (entidad_tipo, entidad_id),
  CONSTRAINT fk_afirmaciones_fuente FOREIGN KEY (fuente_id)
    REFERENCES fuentes (id) ON DELETE RESTRICT,
  CONSTRAINT fk_afirmaciones_anterior FOREIGN KEY (anterior_id)
    REFERENCES afirmaciones (id) ON DELETE RESTRICT,
  CONSTRAINT chk_afirmaciones_historico CHECK (es_historico IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- acciones (versionada INV-6)
-- ---------------------------------------------------------------------
CREATE TABLE acciones (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  expediente_id INT UNSIGNED NOT NULL,
  tipo          VARCHAR(50) NOT NULL,
  responsable   VARCHAR(255) NOT NULL,
  fecha         DATE NOT NULL,
  canal         VARCHAR(255) NOT NULL,
  estado        ENUM('pendiente','en_gestion','completado','bloqueado','no_requerido') NOT NULL,
  fuente_id     INT UNSIGNED NULL,
  resultado     TEXT NULL,
  version       INT UNSIGNED NOT NULL DEFAULT 1,
  anterior_id   INT UNSIGNED NULL,
  es_historico  TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  CONSTRAINT fk_acciones_expediente FOREIGN KEY (expediente_id)
    REFERENCES expedientes (id) ON DELETE RESTRICT,
  CONSTRAINT fk_acciones_fuente FOREIGN KEY (fuente_id)
    REFERENCES fuentes (id) ON DELETE RESTRICT,
  CONSTRAINT fk_acciones_anterior FOREIGN KEY (anterior_id)
    REFERENCES acciones (id) ON DELETE RESTRICT,
  CONSTRAINT chk_acciones_historico CHECK (es_historico IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- validaciones (apoyo, versionada INV-6)
-- ---------------------------------------------------------------------
CREATE TABLE validaciones (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  afirmacion_id INT UNSIGNED NOT NULL,
  nota          VARCHAR(500) NOT NULL,
  version       INT UNSIGNED NOT NULL DEFAULT 1,
  anterior_id   INT UNSIGNED NULL,
  es_historico  TINYINT(1) NOT NULL DEFAULT 0,
  creado_en     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_validaciones_afirmacion FOREIGN KEY (afirmacion_id)
    REFERENCES afirmaciones (id) ON DELETE RESTRICT,
  CONSTRAINT fk_validaciones_anterior FOREIGN KEY (anterior_id)
    REFERENCES validaciones (id) ON DELETE RESTRICT,
  CONSTRAINT chk_validaciones_nota CHECK (CHAR_LENGTH(nota) BETWEEN 1 AND 500),
  CONSTRAINT chk_validaciones_historico CHECK (es_historico IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- registro_descartes (apoyo, INV-1)
-- ---------------------------------------------------------------------
CREATE TABLE registro_descartes (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  texto_afirmacion TEXT NOT NULL,
  motivo           ENUM(
                     'falta_de_fuente',
                     'fuente_inexistente',
                     'sin_respaldo_en_el_texto',
                     'esquema_invalido',
                     'rechazada_por_usuario',
                     'estado_invalido'
                   ) NOT NULL,
  lote_id          VARCHAR(64) NULL,
  fecha_rechazo    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- llamadas_ia, informes_auditoria, prompts_usados (apoyo, design §3.3)
-- ---------------------------------------------------------------------
CREATE TABLE llamadas_ia (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  sesion_id  VARCHAR(128) NOT NULL,
  componente ENUM('extractor','auditor','estratega') NOT NULL,
  creado_en  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_llamadas_sesion (sesion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE informes_auditoria (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  resultado   ENUM('completo','parcial') NOT NULL,
  json_salida LONGTEXT NOT NULL,
  creado_en   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE prompts_usados (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  componente     ENUM('extractor','auditor','estratega') NOT NULL,
  prompt_version VARCHAR(50) NOT NULL,
  lote_id        VARCHAR(64) NULL,
  creado_en      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- Triggers
-- =====================================================================
DELIMITER $$

-- INV-2: titulo_original inmutable
CREATE TRIGGER trg_cargos_titulo_original
BEFORE UPDATE ON cargos
FOR EACH ROW
BEGIN
  IF NOT (NEW.titulo_original <=> OLD.titulo_original) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-2: titulo_original no se puede modificar';
  END IF;
END$$

-- INV-6: filas históricas inmutables
CREATE TRIGGER trg_expedientes_historico
BEFORE UPDATE ON expedientes
FOR EACH ROW
BEGIN
  IF OLD.es_historico = 1 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-6: no se puede modificar una fila historica de expedientes';
  END IF;
END$$

CREATE TRIGGER trg_afirmaciones_historico
BEFORE UPDATE ON afirmaciones
FOR EACH ROW
BEGIN
  IF OLD.es_historico = 1 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-6: no se puede modificar una fila historica de afirmaciones';
  END IF;
END$$

CREATE TRIGGER trg_vinculos_historico
BEFORE UPDATE ON vinculos
FOR EACH ROW
BEGIN
  IF OLD.es_historico = 1 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-6: no se puede modificar una fila historica de vinculos';
  END IF;
END$$

CREATE TRIGGER trg_acciones_historico
BEFORE UPDATE ON acciones
FOR EACH ROW
BEGIN
  IF OLD.es_historico = 1 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-6: no se puede modificar una fila historica de acciones';
  END IF;
END$$

CREATE TRIGGER trg_validaciones_historico
BEFORE UPDATE ON validaciones
FOR EACH ROW
BEGIN
  IF OLD.es_historico = 1 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-6: no se puede modificar una fila historica de validaciones';
  END IF;
END$$

DELIMITER ;
