-- ──────────────────────────────────────────────────────────────────────────────
-- Exámenes
-- ──────────────────────────────────────────────────────────────────────────────
-- Formato de los campos de texto enriquecido (marcados como "HTML básico"):
--   Se guarda HTML restringido a estas etiquetas, que la app debe sanear al guardar:
--     <p> <br> <strong> (B) <em> (K) <ul> <ol> <li>
--     <pre><code class="language-xxx"> ... </code></pre>   → bloque de código,
--       resaltado en el navegador con highlight.js (xxx = html, css, js, php, xml…)
--     <code> → código en línea
-- ──────────────────────────────────────────────────────────────────────────────

USE exam;

-- Módulos formativos (tabla aparte para poder añadir más sin tocar el esquema)
CREATE TABLE IF NOT EXISTS `modulos` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nombre` varchar(150) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `modulos` (`nombre`) VALUES
  ('Lenguaje de Marcas y Sistemas de Gestión de la Información'),
  ('Desarrollo de interfaces');

-- Examen
CREATE TABLE IF NOT EXISTS `examenes` (
  `id` int NOT NULL AUTO_INCREMENT,
  `titulo` varchar(200) NOT NULL,
  `grado` enum('DAM','DAW','DAM/DAW') NOT NULL,
  `modulo_id` int NOT NULL,
  `enunciado` mediumtext NULL COMMENT 'HTML básico',
  `duracion_minutos` smallint unsigned NULL,
  `estado` enum('borrador','publicado','cerrado') NOT NULL DEFAULT 'borrador',
  `creado_por` int NULL,
  `creado` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `actualizado` datetime NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `modulo_id` (`modulo_id`),
  KEY `creado_por` (`creado_por`),
  CONSTRAINT `fk_examenes_modulo` FOREIGN KEY (`modulo_id`) REFERENCES `modulos` (`id`),
  CONSTRAINT `fk_examenes_creador` FOREIGN KEY (`creado_por`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Preguntas del examen
--   test       → opciones en `opciones`
--   corta      → `respuesta_esperada` = respuesta(s) válida(s), una por línea
--   desarrollo → `respuesta_esperada` = guía de corrección (HTML básico);
--                `permite_codigo` habilita bloques de código en la respuesta del alumno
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

-- Opciones de las preguntas tipo test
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

-- Cada vez que un alumno hace un examen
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

-- Respuesta del alumno a cada pregunta
--   test                → `opcion_id`
--   corta / desarrollo  → `texto` (HTML básico, con bloques de código si la pregunta lo permite)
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

-- Grupos de alumnos (nombre libre) y pertenencia (un alumno puede estar en varios grupos)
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

-- Asignación de exámenes a grupos.
-- examenes.solo_grupos = 0: lo ven todos los estudiantes; 1: solo los de los grupos de examen_grupo
ALTER TABLE `examenes`
  ADD COLUMN `solo_grupos` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = solo para los grupos asignados' AFTER `estado`;

-- Chuleta: contenido de ayuda (HTML básico) que el estudiante puede consultar mientras hace el examen
ALTER TABLE `examenes`
  ADD COLUMN `chuleta` mediumtext NULL COMMENT 'HTML básico: ayuda que el estudiante puede consultar durante el examen' AFTER `enunciado`;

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
