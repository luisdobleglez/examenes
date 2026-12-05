-- ──────────────────────────────────────────────────────────────────────────────
-- Migración a producción: exámenes, grupos, reapertura de entregas y fotos de perfil
-- ──────────────────────────────────────────────────────────────────────────────
-- • Se puede ejecutar varias veces: solo crea las tablas y columnas que falten.
--   No borra ni modifica datos existentes.
-- • Ejecútalo con la base de datos de producción ya seleccionada (en phpMyAdmin:
--   entra en la base de datos y usa la pestaña SQL). No lleva USE a propósito.
-- • Requisitos: MySQL 5.7+ / 8 o MariaDB 10.2+, tablas InnoDB y que
--   `usuarios`.`id` sea INT (con signo), como en init.sql; si no, fallarán las
--   claves foráneas que apuntan a usuarios.
-- • Haz una copia de seguridad (Exportar) antes de ejecutarlo.
-- ──────────────────────────────────────────────────────────────────────────────

SET NAMES utf8mb4;

-- ── Columnas de usuarios que usa la aplicación ───────────────────────────────

SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'imagen_perfil') = 0,
  'ALTER TABLE `usuarios` ADD COLUMN `imagen_perfil` varchar(255) DEFAULT NULL AFTER `telefono`',
  'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'cambiar_password') = 0,
  'ALTER TABLE `usuarios` ADD COLUMN `cambiar_password` tinyint(1) NOT NULL DEFAULT 0 AFTER `rol`',
  'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ── Módulos formativos ───────────────────────────────────────────────────────

CREATE TABLE IF NOT EXISTS `modulos` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nombre` varchar(150) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `modulos` (`nombre`) VALUES
  ('Lenguaje de Marcas y Sistemas de Gestión de la Información'),
  ('Desarrollo de interfaces');

-- ── Exámenes ─────────────────────────────────────────────────────────────────

CREATE TABLE IF NOT EXISTS `examenes` (
  `id` int NOT NULL AUTO_INCREMENT,
  `titulo` varchar(200) NOT NULL,
  `grado` enum('DAM','DAW','DAM/DAW') NOT NULL,
  `modulo_id` int NOT NULL,
  `enunciado` mediumtext NULL COMMENT 'HTML básico',
  `chuleta` mediumtext NULL COMMENT 'HTML básico: ayuda que el estudiante puede consultar durante el examen',
  `duracion_minutos` smallint unsigned NULL,
  `estado` enum('borrador','publicado','cerrado') NOT NULL DEFAULT 'borrador',
  `solo_grupos` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = solo para los grupos asignados',
  `creado_por` int NULL,
  `creado` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `actualizado` datetime NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `modulo_id` (`modulo_id`),
  KEY `creado_por` (`creado_por`),
  CONSTRAINT `fk_examenes_modulo` FOREIGN KEY (`modulo_id`) REFERENCES `modulos` (`id`),
  CONSTRAINT `fk_examenes_creador` FOREIGN KEY (`creado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Si la tabla ya existía de antes, le falta la columna de grupos
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'examenes' AND COLUMN_NAME = 'solo_grupos') = 0,
  'ALTER TABLE `examenes` ADD COLUMN `solo_grupos` tinyint(1) NOT NULL DEFAULT 0 COMMENT ''1 = solo para los grupos asignados'' AFTER `estado`',
  'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Chuleta del examen (ayuda que el estudiante consulta durante el examen)
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'examenes' AND COLUMN_NAME = 'chuleta') = 0,
  'ALTER TABLE `examenes` ADD COLUMN `chuleta` mediumtext NULL COMMENT ''HTML básico: ayuda que el estudiante puede consultar durante el examen'' AFTER `enunciado`',
  'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

CREATE TABLE IF NOT EXISTS `preguntas` (
  `id` int NOT NULL AUTO_INCREMENT,
  `examen_id` int NOT NULL,
  `tipo` enum('test','corta','desarrollo') NOT NULL,
  `orden` smallint unsigned NOT NULL DEFAULT 0,
  `enunciado` mediumtext NOT NULL COMMENT 'HTML básico',
  `puntuacion` decimal(5,2) NOT NULL DEFAULT 1.00,
  `respuesta_esperada` mediumtext NULL,
  `permite_codigo` tinyint(1) NOT NULL DEFAULT 0,
  `lenguaje_codigo` varchar(30) NULL COMMENT 'Lenguaje por defecto para highlight.js',
  PRIMARY KEY (`id`),
  KEY `examen_orden` (`examen_id`, `orden`),
  CONSTRAINT `fk_preguntas_examen` FOREIGN KEY (`examen_id`) REFERENCES `examenes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `opciones` (
  `id` int NOT NULL AUTO_INCREMENT,
  `pregunta_id` int NOT NULL,
  `orden` smallint unsigned NOT NULL DEFAULT 0,
  `texto` text NOT NULL COMMENT 'HTML básico',
  `es_correcta` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `pregunta_orden` (`pregunta_id`, `orden`),
  CONSTRAINT `fk_opciones_pregunta` FOREIGN KEY (`pregunta_id`) REFERENCES `preguntas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `intentos` (
  `id` int NOT NULL AUTO_INCREMENT,
  `examen_id` int NOT NULL,
  `usuario_id` int NOT NULL,
  `iniciado` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `entregado` datetime NULL DEFAULT NULL,
  `reabierto` datetime NULL DEFAULT NULL COMMENT 'Última vez que el profesor reabrió la entrega',
  `nota` decimal(5,2) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `examen_usuario` (`examen_id`, `usuario_id`),
  KEY `usuario_id` (`usuario_id`),
  CONSTRAINT `fk_intentos_examen` FOREIGN KEY (`examen_id`) REFERENCES `examenes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_intentos_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Si la tabla ya existía de antes, le falta la columna de reapertura
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'intentos' AND COLUMN_NAME = 'reabierto') = 0,
  'ALTER TABLE `intentos` ADD COLUMN `reabierto` datetime NULL DEFAULT NULL COMMENT ''Última vez que el profesor reabrió la entrega'' AFTER `entregado`',
  'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

CREATE TABLE IF NOT EXISTS `respuestas` (
  `id` int NOT NULL AUTO_INCREMENT,
  `intento_id` int NOT NULL,
  `pregunta_id` int NOT NULL,
  `opcion_id` int NULL,
  `texto` mediumtext NULL COMMENT 'HTML básico',
  `puntuacion` decimal(5,2) NULL DEFAULT NULL COMMENT 'NULL = sin corregir',
  `comentario_corrector` text NULL,
  `actualizado` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `intento_pregunta` (`intento_id`, `pregunta_id`),
  KEY `pregunta_id` (`pregunta_id`),
  KEY `opcion_id` (`opcion_id`),
  CONSTRAINT `fk_respuestas_intento` FOREIGN KEY (`intento_id`) REFERENCES `intentos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_respuestas_pregunta` FOREIGN KEY (`pregunta_id`) REFERENCES `preguntas` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_respuestas_opcion` FOREIGN KEY (`opcion_id`) REFERENCES `opciones` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Grupos de estudiantes ────────────────────────────────────────────────────

CREATE TABLE IF NOT EXISTS `grupos` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `creado` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `grupo_usuario` (
  `grupo_id` int NOT NULL,
  `usuario_id` int NOT NULL,
  `asignado` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`grupo_id`, `usuario_id`),
  KEY `usuario_id` (`usuario_id`),
  CONSTRAINT `fk_grupo_usuario_grupo` FOREIGN KEY (`grupo_id`) REFERENCES `grupos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_grupo_usuario_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `examen_grupo` (
  `examen_id` int NOT NULL,
  `grupo_id` int NOT NULL,
  PRIMARY KEY (`examen_id`, `grupo_id`),
  KEY `grupo_id` (`grupo_id`),
  CONSTRAINT `fk_examen_grupo_examen` FOREIGN KEY (`examen_id`) REFERENCES `examenes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_examen_grupo_grupo` FOREIGN KEY (`grupo_id`) REFERENCES `grupos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Registro de actividad del navegador durante el examen (vigilancia antitrampas):
-- salidas de la pestaña o de la ventana, ventana no maximizada, pegados, abandono…
CREATE TABLE IF NOT EXISTS `eventos_intento` (
  `id` int NOT NULL AUTO_INCREMENT,
  `intento_id` int NOT NULL,
  `tipo` varchar(30) NOT NULL,
  `detalle` varchar(255) NULL DEFAULT NULL,
  `segundos` int NULL DEFAULT NULL COMMENT 'Duración de la salida, si procede',
  `creado` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `intento_id` (`intento_id`),
  CONSTRAINT `fk_eventos_intento` FOREIGN KEY (`intento_id`) REFERENCES `intentos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Comprobación final: debe salir una fila por tabla, todas con OK ──────────

SELECT t.tabla,
       IF(i.TABLE_NAME IS NULL, 'FALTA', 'OK') AS estado
FROM (SELECT 'usuarios' AS tabla UNION ALL SELECT 'modulos' UNION ALL SELECT 'examenes'
      UNION ALL SELECT 'preguntas' UNION ALL SELECT 'opciones' UNION ALL SELECT 'intentos'
      UNION ALL SELECT 'respuestas' UNION ALL SELECT 'grupos' UNION ALL SELECT 'grupo_usuario'
      UNION ALL SELECT 'examen_grupo' UNION ALL SELECT 'eventos_intento') t
LEFT JOIN information_schema.TABLES i
       ON i.TABLE_SCHEMA = DATABASE() AND i.TABLE_NAME = t.tabla;
