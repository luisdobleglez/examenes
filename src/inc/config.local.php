<?php
// ──────────────────────────────────────────────────────────────────────────────
// Configuración de base de datos — ENTORNO LOCAL (Docker)
// ──────────────────────────────────────────────────────────────────────────────
// Uso: en local, asegúrate de que config.php apunte a este archivo:
//   copy src\inc\config.local.php src\inc\config.php   (Windows)
//   cp   src/inc/config.local.php  src/inc/config.php  (Linux/Mac)
// ──────────────────────────────────────────────────────────────────────────────

return [
    'db_host' => 'db',
    'db_user' => 'user',
    'db_pass' => 'password',
    'db_name' => 'exam',
];
