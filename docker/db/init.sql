CREATE DATABASE IF NOT EXISTS exam CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE exam;

CREATE TABLE IF NOT EXISTS `usuarios` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `apellidos` varchar(150) DEFAULT NULL,
  `dni` varchar(30) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `telefono` varchar(20) DEFAULT NULL,
  `imagen_perfil` varchar(255) DEFAULT NULL,
  `empresa` varchar(180) DEFAULT NULL,
  `tutor_centro` varchar(180) DEFAULT NULL,
  `tutor_empresa` varchar(180) DEFAULT NULL,
  `rol` enum('student','admin') NOT NULL DEFAULT 'student',
  `cambiar_password` tinyint(1) NOT NULL DEFAULT 0,
  `fecha_registro` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `dni` (`dni`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Administrador inicial para una instalación nueva.
-- Usuario: admin@example.com · contraseña: CambiaEsto123 (cámbiala nada más entrar, en «Cambiar contraseña»).
INSERT INTO `usuarios` (`id`, `nombre`, `apellidos`, `email`, `password`, `rol`, `cambiar_password`) VALUES
(1, 'admin', 'Administrador', 'admin@example.com', '$2y$10$lI/CtYObBJjX2MWJEugf7e0zMO2tSQrCdg3.xlInqvpNE9RVFTYDK', 'admin', 1)
ON DUPLICATE KEY UPDATE id = id;
