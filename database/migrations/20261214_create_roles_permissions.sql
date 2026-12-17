-- Roles, usuarios, modulos, permisos y auditoria.
-- Precondiciones:
-- 1. Confirmar MariaDB 10.4.32 y seleccionar ferreteria_oriental.
-- 2. Respaldar la base antes de ejecutar esta migracion.
-- 3. Verificar que ninguna de las seis tablas creadas aqui exista.
-- 4. No ejecutar database/schema.sql ni la migracion de Mercado Pago sobre
--    una base existente para aplicar este cambio.
-- Orden: rol, usuario, modulo, permiso_rol, excepcion_permiso_usuario,
-- auditoria_seguridad; luego se insertan catalogos y permisos iniciales.
-- Esta migracion es de una sola ejecucion. El DDL de MariaDB hace commits
-- implicitos; si falla parcialmente, inspeccionar el estado antes de continuar.
-- No crea usuarios ni establece la cuenta Administrador Raiz.

CREATE TABLE `rol` (
    `id` TINYINT UNSIGNED NOT NULL,
    `codigo` ENUM('administrador', 'ventas', 'almacen') NOT NULL,
    `nombre` VARCHAR(40) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rol_codigo` (`codigo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `usuario` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nombre_usuario` VARCHAR(80) NOT NULL,
    `nombre` VARCHAR(150) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `id_rol` TINYINT UNSIGNED NOT NULL,
    `activo` TINYINT(1) NOT NULL DEFAULT 1,
    `es_administrador_raiz` TINYINT(1) NOT NULL DEFAULT 0,
    `version_sesion` INT UNSIGNED NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_usuario_nombre_usuario` (`nombre_usuario`),
    KEY `idx_usuario_rol_activo` (`id_rol`, `activo`),
    KEY `idx_usuario_raiz_activo` (`es_administrador_raiz`, `activo`),
    CONSTRAINT `fk_usuario_rol`
        FOREIGN KEY (`id_rol`) REFERENCES `rol` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `chk_usuario_activo` CHECK (`activo` IN (0, 1)),
    CONSTRAINT `chk_usuario_administrador_raiz`
        CHECK (`es_administrador_raiz` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `modulo` (
    `id` TINYINT UNSIGNED NOT NULL,
    `codigo` VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `nombre` VARCHAR(100) NOT NULL,
    `activo` TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_modulo_codigo` (`codigo`),
    CONSTRAINT `chk_modulo_activo` CHECK (`activo` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `permiso_rol` (
    `id_rol` TINYINT UNSIGNED NOT NULL,
    `id_modulo` TINYINT UNSIGNED NOT NULL,
    `accion` ENUM('visualizar', 'leer', 'insertar', 'modificar', 'eliminar') NOT NULL,
    PRIMARY KEY (`id_rol`, `id_modulo`, `accion`),
    KEY `idx_permiso_rol_modulo` (`id_modulo`),
    CONSTRAINT `fk_permiso_rol_rol`
        FOREIGN KEY (`id_rol`) REFERENCES `rol` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_permiso_rol_modulo`
        FOREIGN KEY (`id_modulo`) REFERENCES `modulo` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `excepcion_permiso_usuario` (
    `id_usuario` BIGINT UNSIGNED NOT NULL,
    `id_modulo` TINYINT UNSIGNED NOT NULL,
    `accion` ENUM('visualizar', 'leer', 'insertar', 'modificar', 'eliminar') NOT NULL,
    `efecto` ENUM('permitir', 'denegar') NOT NULL,
    `creado_por` BIGINT UNSIGNED NOT NULL,
    `actualizado_por` BIGINT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id_usuario`, `id_modulo`, `accion`),
    KEY `idx_excepcion_modulo` (`id_modulo`),
    KEY `idx_excepcion_creado_por` (`creado_por`),
    KEY `idx_excepcion_actualizado_por` (`actualizado_por`),
    CONSTRAINT `fk_excepcion_usuario`
        FOREIGN KEY (`id_usuario`) REFERENCES `usuario` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_excepcion_modulo`
        FOREIGN KEY (`id_modulo`) REFERENCES `modulo` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_excepcion_creado_por`
        FOREIGN KEY (`creado_por`) REFERENCES `usuario` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_excepcion_actualizado_por`
        FOREIGN KEY (`actualizado_por`) REFERENCES `usuario` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `auditoria_seguridad` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `actor_usuario_id` BIGINT UNSIGNED NULL,
    `tipo_evento` VARCHAR(64) NOT NULL,
    `tipo_objetivo` VARCHAR(40) NOT NULL,
    `id_objetivo` BIGINT UNSIGNED NULL,
    `detalle` LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_auditoria_fecha` (`created_at`, `id`),
    KEY `idx_auditoria_actor_fecha` (`actor_usuario_id`, `created_at`, `id`),
    KEY `idx_auditoria_objetivo` (`tipo_objetivo`, `id_objetivo`, `created_at`),
    CONSTRAINT `fk_auditoria_actor`
        FOREIGN KEY (`actor_usuario_id`) REFERENCES `usuario` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `chk_auditoria_detalle_json`
        CHECK (`detalle` IS NULL OR JSON_VALID(`detalle`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `rol` (`id`, `codigo`, `nombre`) VALUES
    (1, 'administrador', 'Administrador'),
    (2, 'ventas', 'Ventas'),
    (3, 'almacen', 'Almacén');

INSERT INTO `modulo` (`id`, `codigo`, `nombre`) VALUES
    (1, 'productos', 'Productos'),
    (2, 'ubicaciones', 'Ubicaciones'),
    (3, 'clientes', 'Clientes'),
    (4, 'metodos_pago', 'Métodos de pago'),
    (5, 'ventas', 'Ventas'),
    (6, 'historial_ventas', 'Historial de ventas'),
    (7, 'precios', 'Precios'),
    (8, 'historial_precios', 'Historial de precios'),
    (9, 'usuarios', 'Usuarios'),
    (10, 'roles_permisos', 'Roles y permisos');

-- Administrador: las cinco acciones para todos los modulos.
INSERT INTO `permiso_rol` (`id_rol`, `id_modulo`, `accion`)
SELECT 1, `m`.`id`, `a`.`accion`
FROM `modulo` AS `m`
CROSS JOIN (
    SELECT 'visualizar' AS `accion`
    UNION ALL SELECT 'leer'
    UNION ALL SELECT 'insertar'
    UNION ALL SELECT 'modificar'
    UNION ALL SELECT 'eliminar'
) AS `a`;

-- Ventas: visualizar se concede junto con leer para los modulos accesibles.
INSERT INTO `permiso_rol` (`id_rol`, `id_modulo`, `accion`) VALUES
    (2, 1, 'visualizar'), (2, 1, 'leer'),
    (2, 3, 'visualizar'), (2, 3, 'leer'), (2, 3, 'insertar'),
    (2, 4, 'visualizar'), (2, 4, 'leer'), (2, 4, 'insertar'),
    (2, 5, 'visualizar'), (2, 5, 'leer'), (2, 5, 'insertar'),
    (2, 6, 'visualizar'), (2, 6, 'leer'),
    (2, 7, 'visualizar'), (2, 7, 'leer'),
    (2, 8, 'visualizar'), (2, 8, 'leer');

-- Almacen: lectura de productos y acceso completo a ubicaciones.
INSERT INTO `permiso_rol` (`id_rol`, `id_modulo`, `accion`) VALUES
    (3, 1, 'visualizar'), (3, 1, 'leer'),
    (3, 2, 'visualizar'), (3, 2, 'leer'), (3, 2, 'insertar'),
    (3, 2, 'modificar'), (3, 2, 'eliminar');
