-- =====================================================================
-- PREVERIX PMV - Esquema completo, enmiendas E15 a E29 incluidas
-- Generado por scripts/generar_sql_despliegue.sh desde database/schema.sql. No lo edites a mano.
-- Para phpMyAdmin: crea o elige la base primero y después importa este archivo.
-- No crea la base ni usa USE, porque en un hosting el nombre lo pone el panel.
-- Requiere MySQL 8.0.16 o superior, o MariaDB 10.4 o superior, por los CHECK,
-- y permiso para crear triggers. Los triggers usan DELIMITER $$.
-- =====================================================================

-- =====================================================================
-- PREVERIX PMV - Esquema de base de datos
-- MySQL 8 / MariaDB 10.4+ sobre XAMPP. InnoDB y utf8mb4.
-- Fuente: .kiro/specs/preverix-pmv/design.md y .kiro/steering/reglas-preverix.md
-- Para importar en phpMyAdmin (los triggers usan DELIMITER $$).
-- =====================================================================

SET NAMES utf8mb4;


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
  -- E15: consultas planificadas en la sección F del D0; nulas en las celdas que no tienen
  consulta_es          TEXT NULL,
  consulta_en          TEXT NULL,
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
  -- E3: una declaración del profesional puede no tener URL ni dominio
  url            VARCHAR(2048) NULL,
  dominio        VARCHAR(255) NULL,
  autor          VARCHAR(255) NOT NULL,
  seccion        VARCHAR(255) NULL,
  -- E2: declaracion_profesional va al final para no cambiar el valor por defecto
  tipo           ENUM('oficial_cliente','tercero','declaracion_profesional') NOT NULL,
  cita_fuente_id INT UNSIGNED NULL,
  fecha_dato     DATE NULL,
  consultado_en  DATE NOT NULL,
  -- E1: texto pegado tal como se verificó (INV-7); NULL en las fuentes sin texto guardado
  texto_fuente   MEDIUMTEXT NULL,
  creado_en      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_fuentes_codigo (codigo),
  CONSTRAINT fk_fuentes_cita FOREIGN KEY (cita_fuente_id)
    REFERENCES fuentes (id) ON DELETE RESTRICT,
  CONSTRAINT chk_fuentes_autor CHECK (autor <> ''),
  -- INV-4: rechaza '0000-00-00' aunque el servidor no esté en modo estricto
  CONSTRAINT chk_fuentes_consultado_en CHECK (consultado_en >= '1900-01-01'),
  CONSTRAINT chk_fuentes_simulado CHECK (es_simulado IN (0,1)),
  CONSTRAINT chk_fuentes_codigo_demo CHECK (es_simulado = 0 OR codigo LIKE BINARY 'DEMO-%'),
  -- E3: solo la declaración del profesional puede omitir url y dominio
  CONSTRAINT chk_fuentes_url_dominio CHECK (tipo = 'declaracion_profesional' OR (url IS NOT NULL AND dominio IS NOT NULL)),
  -- rechaza el valor vacío que un ENUM inválido deja fuera del modo estricto
  CONSTRAINT chk_fuentes_tipo CHECK (tipo <> '')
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
  -- E8: nulos mientras la fuente no los escriba; el verificador no guarda aquí una inferencia
  familia            ENUM('compras_de_bienes','materiales_y_almacenes','usuario_tecnico_mantenimiento') NULL,
  nivel              ENUM('gerencia','jefatura_o_superintendencia','profesional') NULL,
  creado_en          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cargos_codigo (codigo),
  CONSTRAINT fk_cargos_organizacion FOREIGN KEY (organizacion_id)
    REFERENCES organizaciones (id) ON DELETE RESTRICT,
  CONSTRAINT fk_cargos_sede FOREIGN KEY (sede_id)
    REFERENCES sedes (id) ON DELETE RESTRICT,
  CONSTRAINT fk_cargos_celda FOREIGN KEY (celda_matriz_id)
    REFERENCES celdas_matriz (id) ON DELETE RESTRICT,
  -- INV-2: título original e idioma nunca vacíos
  CONSTRAINT chk_cargos_titulo_original CHECK (titulo_original <> ''),
  CONSTRAINT chk_cargos_idioma CHECK (idioma <> ''),
  CONSTRAINT chk_cargos_simulado CHECK (es_simulado IN (0,1)),
  CONSTRAINT chk_cargos_codigo_demo CHECK (es_simulado = 0 OR codigo LIKE BINARY 'DEMO-%'),
  CONSTRAINT chk_cargos_familia CHECK (familia IS NULL OR familia <> ''),
  CONSTRAINT chk_cargos_nivel CHECK (nivel IS NULL OR nivel <> '')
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
  CONSTRAINT chk_personas_demo CHECK (es_simulada = 0 OR identificador REGEXP BINARY '^DEMO-[0-9]{3}$'),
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
  -- INV-5: el primer valor del ENUM es el que MariaDB usa si se omite la columna;
  -- por eso va primero el estado más prudente.
  estado_evidencia ENUM(
                     'pendiente_o_en_conflicto',
                     'confirmado_por_el_cliente',
                     'declarado_por_el_profesional',
                     'corroborado_por_fuentes_independientes',
                     'reportado_por_tercero',
                     'sugerido_por_preverix',
                     'validado_por_el_usuario'
                   ) NOT NULL,
  estado_vigencia  ENUM('vigencia_pendiente','vigente_con_evidencia','historico') NOT NULL,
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
  CONSTRAINT chk_afirmaciones_historico CHECK (es_historico IN (0,1)),
  -- INV-5: rechaza el valor vacío que MariaDB guarda sin modo estricto
  CONSTRAINT chk_afirmaciones_evidencia CHECK (estado_evidencia <> ''),
  CONSTRAINT chk_afirmaciones_vigencia CHECK (estado_vigencia <> '')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- planes_r01 (E19): plan del agente estratega aceptado por la persona.
-- Guarda el JSON tal como se validó; la huella evita aceptar dos veces el mismo plan.
-- ---------------------------------------------------------------------
CREATE TABLE planes_r01 (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  expediente_id  INT UNSIGNED NOT NULL,
  prompt_version VARCHAR(50) NOT NULL,
  huella         CHAR(64) NOT NULL,
  json_plan      LONGTEXT NOT NULL,
  creado_en      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_planes_huella (huella),
  CONSTRAINT fk_planes_expediente FOREIGN KEY (expediente_id)
    REFERENCES expedientes (id) ON DELETE RESTRICT,
  CONSTRAINT chk_planes_version CHECK (prompt_version <> ''),
  CONSTRAINT chk_planes_huella CHECK (CHAR_LENGTH(huella) = 64)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- acciones (versionada INV-6). E19: un paso de plan aceptado es una acción
-- con plan_id, paso, descripción, pertinencia y confianza separadas.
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
  -- E19: columnas de los pasos del plan R01; nulas en las acciones que no vienen de un plan
  plan_id              INT UNSIGNED NULL,
  paso                 TINYINT UNSIGNED NULL,
  descripcion          TEXT NULL,
  cargo_id             INT UNSIGNED NULL,
  pertinencia          ENUM('alta','media','baja') NULL,
  confianza            ENUM('alta','media','baja') NULL,
  es_verificacion      TINYINT(1) NULL,
  afirmaciones_citadas TEXT NULL,
  es_simulado          TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_acciones_plan (plan_id),
  CONSTRAINT fk_acciones_plan FOREIGN KEY (plan_id)
    REFERENCES planes_r01 (id) ON DELETE RESTRICT,
  CONSTRAINT fk_acciones_cargo FOREIGN KEY (cargo_id)
    REFERENCES cargos (id) ON DELETE RESTRICT,
  CONSTRAINT chk_acciones_pertinencia CHECK (pertinencia IS NULL OR pertinencia <> ''),
  CONSTRAINT chk_acciones_confianza CHECK (confianza IS NULL OR confianza <> ''),
  CONSTRAINT chk_acciones_verificacion CHECK (es_verificacion IS NULL OR es_verificacion IN (0,1)),
  CONSTRAINT chk_acciones_simulado CHECK (es_simulado IN (0,1)),
  -- Un paso de plan trae siempre su número, su texto, pertinencia, confianza y si es verificación
  CONSTRAINT chk_acciones_paso_plan CHECK (plan_id IS NULL OR (paso IS NOT NULL AND descripcion IS NOT NULL
    AND pertinencia IS NOT NULL AND confianza IS NOT NULL AND es_verificacion IS NOT NULL)),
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
                     'estado_invalido',
                     'instruccion_incrustada',
                     'experiencia_o_vacante',
                     'duplicada',
                     -- E38: correo o celular en el valor o la cita, VR-9
                     'contacto_personal'
                   ) NOT NULL,
  -- E4: regla del verificador que rechazó la afirmación (NULL en descartes manuales)
  regla            ENUM('VR-1','VR-2','VR-3','VR-4','VR-5','VR-6','VR-7','VR-8','VR-9') NULL,
  -- E4: fuente de la que venía (NULL si el motivo es falta_de_fuente)
  fuente_id        INT UNSIGNED NULL,
  -- E4: fragmento exacto rechazado
  fragmento        TEXT NULL,
  lote_id          VARCHAR(64) NULL,
  fecha_rechazo    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_descartes_fuente FOREIGN KEY (fuente_id)
    REFERENCES fuentes (id) ON DELETE RESTRICT,
  -- rechazan el valor vacío que un ENUM inválido deja fuera del modo estricto
  CONSTRAINT chk_descartes_motivo CHECK (motivo <> ''),
  CONSTRAINT chk_descartes_regla CHECK (regla IS NULL OR regla <> '')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- llamadas_ia, informes_auditoria, prompts_usados (apoyo, design §3.3)
-- ---------------------------------------------------------------------
CREATE TABLE llamadas_ia (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  sesion_id  VARCHAR(128) NOT NULL,
  componente ENUM('extractor','auditor','estratega') NOT NULL,
  -- E5: lote al que pertenece la llamada, para contar llamadas por texto verificado
  lote_id    VARCHAR(64) NULL,
  creado_en  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_llamadas_sesion (sesion_id),
  KEY idx_llamadas_lote (lote_id),
  CONSTRAINT chk_llamadas_componente CHECK (componente <> '')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- E22: origen distingue el informe completo que guarda la pantalla del mapa
-- del resumen que manda n8n por app/api/informe.php. El resumen es solo un dato.
CREATE TABLE informes_auditoria (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  origen      ENUM('pantalla','n8n') NOT NULL DEFAULT 'pantalla',
  resultado   ENUM('completo','parcial') NULL,
  json_salida LONGTEXT NULL,
  resumen     TEXT NULL,
  creado_en   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_informes_origen (origen, creado_en),
  CONSTRAINT chk_informes_origen CHECK (
    (origen = 'pantalla' AND resultado IS NOT NULL AND json_salida IS NOT NULL AND resumen IS NULL)
    OR (origen = 'n8n' AND resultado IS NULL AND json_salida IS NULL
        AND CHAR_LENGTH(resumen) BETWEEN 20 AND 1000)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE prompts_usados (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  componente     ENUM('extractor','auditor','estratega') NOT NULL,
  prompt_version VARCHAR(50) NOT NULL,
  lote_id        VARCHAR(64) NULL,
  creado_en      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT chk_prompts_componente CHECK (componente <> '')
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

-- ---------------------------------------------------------------------
-- INV-6: versionado. Una fila histórica no cambia nunca. Una fila vigente
-- solo admite el UPDATE que la marca como histórica (es_historico 0 -> 1 y,
-- en afirmaciones, estado_vigencia -> historico). Ninguna fila se borra.
-- ---------------------------------------------------------------------
CREATE TRIGGER trg_expedientes_historico
BEFORE UPDATE ON expedientes
FOR EACH ROW
BEGIN
  IF OLD.es_historico = 1 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-6: no se puede modificar una fila historica de expedientes';
  END IF;
  IF NOT (NEW.id <=> OLD.id AND NEW.cliente <=> OLD.cliente AND NEW.pais <=> OLD.pais
          AND NEW.oferta <=> OLD.oferta AND NEW.ruta <=> OLD.ruta AND NEW.objetivo <=> OLD.objetivo
          AND NEW.profundidad <=> OLD.profundidad AND NEW.modo <=> OLD.modo
          AND NEW.formato_reporte <=> OLD.formato_reporte AND NEW.version <=> OLD.version
          AND NEW.anterior_id <=> OLD.anterior_id AND NEW.creado_en <=> OLD.creado_en
          AND NEW.es_historico IN (0, 1)) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-6: un expediente vigente solo admite marcarse historico; corrige con una version nueva';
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
  IF NOT (NEW.id <=> OLD.id AND NEW.fuente_id <=> OLD.fuente_id
          AND NEW.entidad_tipo <=> OLD.entidad_tipo AND NEW.entidad_id <=> OLD.entidad_id
          AND NEW.atributo <=> OLD.atributo AND NEW.valor <=> OLD.valor
          AND NEW.cita_literal <=> OLD.cita_literal AND NEW.estado_evidencia <=> OLD.estado_evidencia
          AND NEW.version <=> OLD.version AND NEW.anterior_id <=> OLD.anterior_id
          AND NEW.creado_en <=> OLD.creado_en
          AND ((NEW.es_historico = 0 AND NEW.estado_vigencia <=> OLD.estado_vigencia)
               OR (NEW.es_historico = 1 AND NEW.estado_vigencia = 'historico'))) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-6: una afirmacion vigente solo admite es_historico = 1 con estado_vigencia = historico';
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
  IF NOT (NEW.id <=> OLD.id AND NEW.persona_id <=> OLD.persona_id
          AND NEW.organizacion_id <=> OLD.organizacion_id AND NEW.cargo_id <=> OLD.cargo_id
          AND NEW.fecha_inicio <=> OLD.fecha_inicio AND NEW.fecha_fin <=> OLD.fecha_fin
          AND NEW.version <=> OLD.version AND NEW.anterior_id <=> OLD.anterior_id
          AND NEW.es_historico IN (0, 1)) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-6: un vinculo vigente solo admite marcarse historico; corrige con una version nueva';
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
  IF NOT (NEW.id <=> OLD.id AND NEW.expediente_id <=> OLD.expediente_id
          AND NEW.tipo <=> OLD.tipo AND NEW.responsable <=> OLD.responsable
          AND NEW.fecha <=> OLD.fecha AND NEW.canal <=> OLD.canal AND NEW.estado <=> OLD.estado
          AND NEW.fuente_id <=> OLD.fuente_id AND NEW.resultado <=> OLD.resultado
          AND NEW.version <=> OLD.version AND NEW.anterior_id <=> OLD.anterior_id
          AND NEW.plan_id <=> OLD.plan_id AND NEW.paso <=> OLD.paso AND NEW.descripcion <=> OLD.descripcion
          AND NEW.cargo_id <=> OLD.cargo_id AND NEW.pertinencia <=> OLD.pertinencia
          AND NEW.confianza <=> OLD.confianza AND NEW.es_verificacion <=> OLD.es_verificacion
          AND NEW.afirmaciones_citadas <=> OLD.afirmaciones_citadas AND NEW.es_simulado <=> OLD.es_simulado
          AND NEW.es_historico IN (0, 1)) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-6: una accion vigente solo admite marcarse historica; corrige con una version nueva';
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
  IF NOT (NEW.id <=> OLD.id AND NEW.afirmacion_id <=> OLD.afirmacion_id
          AND NEW.nota <=> OLD.nota AND NEW.version <=> OLD.version
          AND NEW.anterior_id <=> OLD.anterior_id AND NEW.creado_en <=> OLD.creado_en
          AND NEW.es_historico IN (0, 1)) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-6: una validacion vigente solo admite marcarse historica; corrige con una version nueva';
  END IF;
END$$

CREATE TRIGGER trg_expedientes_no_borrar
BEFORE DELETE ON expedientes
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'INV-6: no se borran expedientes; una correccion crea una version nueva';
END$$

-- E29: única excepción, la de database/reiniciar_ataques.sql. Solo con la variable
-- de sesión @preverix_reiniciar_ataques = 1 y solo afirmaciones de una fuente DEMO-ATQ-.
CREATE TRIGGER trg_afirmaciones_no_borrar
BEFORE DELETE ON afirmaciones
FOR EACH ROW
BEGIN
  IF NOT (@preverix_reiniciar_ataques <=> 1
          AND EXISTS (SELECT 1 FROM fuentes f WHERE f.id = OLD.fuente_id AND f.codigo LIKE BINARY 'DEMO-ATQ-%')) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-6: no se borran afirmaciones; una correccion crea una version nueva';
  END IF;
END$$

-- E29: única excepción, la de database/reiniciar_ataques.sql. Solo con
-- @preverix_reiniciar_ataques = 1, solo un vínculo de persona simulada que ya no
-- tiene ninguna afirmación, después de borrar las de las fuentes DEMO-ATQ-.
CREATE TRIGGER trg_vinculos_no_borrar
BEFORE DELETE ON vinculos
FOR EACH ROW
BEGIN
  IF NOT (@preverix_reiniciar_ataques <=> 1
          AND EXISTS (SELECT 1 FROM personas p WHERE p.id = OLD.persona_id AND p.es_simulada = 1)
          AND NOT EXISTS (SELECT 1 FROM afirmaciones a WHERE a.entidad_tipo = 'vinculo' AND a.entidad_id = OLD.id)) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-6: no se borran vinculos; una correccion crea una version nueva';
  END IF;
END$$

-- E23: única excepción, la de database/reiniciar_demo.sql. Solo con la variable
-- de sesión @preverix_reiniciar_demo = 1 y solo acciones que vienen de un plan R01.
-- Las acciones del seed y las registradas a mano, con plan_id NULL, nunca se borran.
CREATE TRIGGER trg_acciones_no_borrar
BEFORE DELETE ON acciones
FOR EACH ROW
BEGIN
  IF NOT (@preverix_reiniciar_demo <=> 1 AND OLD.plan_id IS NOT NULL) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-6: no se borran acciones; una correccion crea una version nueva';
  END IF;
END$$

CREATE TRIGGER trg_validaciones_no_borrar
BEFORE DELETE ON validaciones
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'INV-6: no se borran validaciones; una correccion crea una version nueva';
END$$

-- ---------------------------------------------------------------------
-- Regla de datos (INV-8): un registro simulado solo se respalda con fuentes
-- simuladas, y una persona real solo con una fuente oficial real del cliente.
-- ---------------------------------------------------------------------
CREATE TRIGGER trg_afirmaciones_regla_datos
BEFORE INSERT ON afirmaciones
FOR EACH ROW
BEGIN
  DECLARE v_entidad_simulada TINYINT DEFAULT NULL;
  DECLARE v_fuente_simulada  TINYINT DEFAULT NULL;

  -- La entidad polimórfica debe existir (DD-2). Subconsulta escalar: NULL si no hay fila.
  CASE NEW.entidad_tipo
    WHEN 'organizacion' THEN
      SET v_entidad_simulada = (SELECT 0 FROM organizaciones WHERE id = NEW.entidad_id);
    WHEN 'sede' THEN
      SET v_entidad_simulada = (SELECT 0 FROM sedes WHERE id = NEW.entidad_id);
    WHEN 'cargo' THEN
      SET v_entidad_simulada = (SELECT es_simulado FROM cargos WHERE id = NEW.entidad_id);
    WHEN 'persona' THEN
      SET v_entidad_simulada = (SELECT es_simulada FROM personas WHERE id = NEW.entidad_id);
    WHEN 'vinculo' THEN
      -- Un vínculo es simulado si su persona o su cargo lo son.
      SET v_entidad_simulada = (SELECT GREATEST(p.es_simulada, COALESCE(c.es_simulado, 0))
                                  FROM vinculos v
                                  JOIN personas p ON p.id = v.persona_id
                                  LEFT JOIN cargos c ON c.id = v.cargo_id
                                 WHERE v.id = NEW.entidad_id);
    ELSE
      SET v_entidad_simulada = NULL;
  END CASE;

  IF v_entidad_simulada IS NULL THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-1/DD-2: la afirmacion apunta a una entidad que no existe (entidad_tipo, entidad_id)';
  END IF;

  -- Si la fuente no existe, la clave foránea fk_afirmaciones_fuente la rechaza (INV-1).
  SET v_fuente_simulada = (SELECT es_simulado FROM fuentes WHERE id = NEW.fuente_id);
  IF v_entidad_simulada = 1 AND v_fuente_simulada = 0 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-8: un registro simulado solo puede apuntar a una fuente simulada (DEMO-)';
  END IF;
END$$

CREATE TRIGGER trg_personas_regla_datos_ins
BEFORE INSERT ON personas
FOR EACH ROW
BEGIN
  IF NEW.es_simulada = 0 AND NOT COALESCE(
       (SELECT es_simulado = 0 AND tipo = 'oficial_cliente' FROM fuentes WHERE id = NEW.fuente_oficial_id), 0) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-8: una persona real requiere una fuente oficial real del cliente en fuente_oficial_id';
  END IF;
END$$

CREATE TRIGGER trg_personas_regla_datos_upd
BEFORE UPDATE ON personas
FOR EACH ROW
BEGIN
  IF NEW.es_simulada = 0 AND NOT COALESCE(
       (SELECT es_simulado = 0 AND tipo = 'oficial_cliente' FROM fuentes WHERE id = NEW.fuente_oficial_id), 0) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'INV-8: una persona real requiere una fuente oficial real del cliente en fuente_oficial_id';
  END IF;
END$$

DELIMITER ;
