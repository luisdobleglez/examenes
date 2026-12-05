# Exámenes

Aplicación web en PHP para crear y hacer exámenes en línea en el aula.

## Qué hace

**Profesorado (administrador)**

- Crea exámenes con preguntas de tipo test, de respuesta corta (se corrigen solas) y de desarrollo, con un editor que admite bloques de código resaltados.
- Asigna cada examen a todo el alumnado o solo a algunos grupos, con duración opcional.
- Añade a cada examen una chuleta que el alumnado puede consultar durante el examen.
- Revisa las entregas, las reabre si hace falta y descarga cada examen en PDF.
- Consulta la actividad del navegador de cada alumno durante el examen.
- Gestiona usuarios, grupos y fotos de perfil.

**Alumnado**

- Hace los exámenes que tiene asignados, con autoguardado cada minuto y cuenta atrás si el examen tiene duración.
- Al entregar, descarga su examen en PDF.

## Vigilancia durante el examen

Mientras el alumno hace el examen, el navegador registra en el servidor:

- las salidas de la página (otra pestaña, otra ventana u otra aplicación) y su duración;
- si la ventana deja de estar maximizada;
- los intentos de pegar o arrastrar texto a las respuestas (pegar está bloqueado);
- los intentos de abrir las herramientas de desarrollo (los atajos y el clic derecho están bloqueados).

El profesor lo ve en la página de actividad de cada entrega. Es un indicio, no una prueba: no detecta otros dispositivos.

## Puesta en marcha en local (Docker)

Requisitos: Docker y Composer.

```bash
# 1. Dependencias PHP (Dompdf, para los PDF)
composer install

# 2. Configuración de la base de datos para Docker
cp src/inc/config.local.php src/inc/config.php

# 3. Arrancar
docker compose up -d --build
```

- Aplicación: <http://localhost:5555>
- phpMyAdmin: <http://localhost:5554>

Usuario inicial: `admin@example.com`, contraseña `CambiaEsto123`. Cámbiala nada más entrar.

La base de datos se crea la primera vez a partir de `docker/db/init.sql` y `docker/db/examenes.sql`.

## Producción

1. Sube el contenido de `src/` al servidor, incluida la carpeta `src/vendor` que genera `composer install`.
2. Copia `src/inc/config.prod.ejemplo.php` como `src/inc/config.php` en el servidor y rellena los datos de la base de datos.
3. Ejecuta `docker/db/migracion-produccion.sql` en la base de datos. Se puede lanzar varias veces sin problema: solo añade lo que falta.

Las carpetas `src/vendor` y `src/uploads` están protegidas con `.htaccess` (Apache).

## Tecnología

PHP 8.2 con MySQL 8, sin framework. TinyMCE para los editores, highlight.js para el código y Dompdf para los PDF.
