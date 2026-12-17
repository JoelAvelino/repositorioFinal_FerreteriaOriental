CREATE DATABASE IF NOT EXISTS `ferreteria_oriental` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `ferreteria_oriental`;

CREATE TABLE IF NOT EXISTS `categoria` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nombre` VARCHAR(150) NOT NULL,
    `descripcion` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_categoria_nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `marca` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nombre` VARCHAR(150) NOT NULL,
    `pais_origen` VARCHAR(120) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_marca_nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `proveedor` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nombre` VARCHAR(150) NOT NULL,
    `contacto` VARCHAR(150) NOT NULL,
    `telefono` VARCHAR(30) NULL,
    `correo` VARCHAR(150) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_proveedor_nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `producto` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nombre` VARCHAR(150) NOT NULL,
    `descripcion` TEXT NULL,
    `id_categoria` INT UNSIGNED NOT NULL,
    `id_marca` INT UNSIGNED NOT NULL,
    `id_proveedor` INT UNSIGNED NOT NULL,
    `stock` INT NOT NULL DEFAULT 0,
    `stock_reservado` INT UNSIGNED NOT NULL DEFAULT 0,
    `precio_compra` DECIMAL(10,2) NULL,
    `precio_venta` DECIMAL(10,2) NULL,
    `pasillo` VARCHAR(50) NULL,
    `estante` VARCHAR(50) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_producto_categoria` (`id_categoria`),
    KEY `idx_producto_marca` (`id_marca`),
    KEY `idx_producto_proveedor` (`id_proveedor`),
    KEY `idx_producto_pasillo` (`pasillo`),
    CONSTRAINT `fk_producto_categoria`
        FOREIGN KEY (`id_categoria`) REFERENCES `categoria` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_producto_marca`
        FOREIGN KEY (`id_marca`) REFERENCES `marca` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_producto_proveedor`
        FOREIGN KEY (`id_proveedor`) REFERENCES `proveedor` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `chk_producto_precios_no_negativos`
        CHECK (
            (`precio_compra` IS NULL OR `precio_compra` >= 0)
            AND (`precio_venta` IS NULL OR `precio_venta` >= 0)
        ),
    CONSTRAINT `chk_producto_ubicacion_completa`
        CHECK (
            (`pasillo` IS NULL AND `estante` IS NULL)
            OR (
                `pasillo` IS NOT NULL
                AND CHAR_LENGTH(TRIM(`pasillo`)) > 0
                AND (
                    `estante` IS NULL
                    OR CHAR_LENGTH(TRIM(`estante`)) > 0
                )
            )
        )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `historial_precio` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `id_producto` INT UNSIGNED NULL,
    `codigo_producto` INT UNSIGNED NOT NULL,
    `nombre_producto` VARCHAR(150) NOT NULL,
    `precio_anterior` DECIMAL(10,2) NULL,
    `precio_nuevo` DECIMAL(10,2) NULL,
    `area_responsable` VARCHAR(50) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_historial_precio_producto` (`id_producto`),
    KEY `idx_historial_precio_codigo_fecha` (`codigo_producto`, `created_at`, `id`),
    KEY `idx_historial_precio_fecha_id` (`created_at`, `id`),
    CONSTRAINT `fk_historial_precio_producto`
        FOREIGN KEY (`id_producto`) REFERENCES `producto` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `chk_historial_precio_no_negativo`
        CHECK (
            (`precio_anterior` IS NULL OR `precio_anterior` >= 0)
            AND (`precio_nuevo` IS NULL OR `precio_nuevo` >= 0)
        )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cliente` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nombre` VARCHAR(150) NOT NULL,
    `telefono` VARCHAR(30) NULL,
    `correo` VARCHAR(150) NULL,
    `direccion` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_cliente_correo` (`correo`),
    UNIQUE KEY `uk_cliente_telefono` (`telefono`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `metodo_pago` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nombre` VARCHAR(150) NOT NULL,
    `codigo` VARCHAR(64) NULL,
    `descripcion` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_metodo_pago_nombre` (`nombre`),
    UNIQUE KEY `uk_metodo_pago_codigo` (`codigo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `metodo_pago` (`nombre`, `codigo`, `descripcion`)
VALUES ('Mercado Pago', 'mercado_pago', 'Checkout Pro')
ON DUPLICATE KEY UPDATE `codigo` = VALUES(`codigo`);

CREATE TABLE IF NOT EXISTS `venta` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `folio` VARCHAR(32) NOT NULL,
    `id_cliente` INT UNSIGNED NOT NULL,
    `id_metodo_pago` INT UNSIGNED NOT NULL,
    `total` DECIMAL(12,2) NOT NULL,
    `estado` VARCHAR(24) NOT NULL DEFAULT 'completada',
    `solicitud_idempotencia` CHAR(36) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_venta_folio` (`folio`),
    UNIQUE KEY `uk_venta_solicitud_idempotencia` (`solicitud_idempotencia`),
    KEY `idx_venta_cliente` (`id_cliente`),
    KEY `idx_venta_metodo_pago` (`id_metodo_pago`),
    CONSTRAINT `fk_venta_cliente`
        FOREIGN KEY (`id_cliente`) REFERENCES `cliente` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_venta_metodo_pago`
        FOREIGN KEY (`id_metodo_pago`) REFERENCES `metodo_pago` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `chk_venta_total` CHECK (`total` >= 0),
    CONSTRAINT `chk_venta_estado` CHECK (
        `estado` IN ('completada', 'pendiente_pago', 'pagada', 'cancelada', 'rechazada', 'expirada')
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `detalle_venta` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `id_venta` BIGINT UNSIGNED NOT NULL,
    `id_producto` INT UNSIGNED NOT NULL,
    `cantidad` INT UNSIGNED NOT NULL,
    `precio_unitario` DECIMAL(10,2) NOT NULL,
    `subtotal` DECIMAL(12,2) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_detalle_venta_producto` (`id_venta`, `id_producto`),
    KEY `idx_detalle_venta_producto` (`id_producto`),
    CONSTRAINT `fk_detalle_venta_venta`
        FOREIGN KEY (`id_venta`) REFERENCES `venta` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_detalle_venta_producto`
        FOREIGN KEY (`id_producto`) REFERENCES `producto` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `chk_detalle_venta_cantidad` CHECK (`cantidad` > 0),
    CONSTRAINT `chk_detalle_venta_importes` CHECK (`precio_unitario` >= 0 AND `subtotal` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `orden_mercado_pago` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `id_venta` BIGINT UNSIGNED NOT NULL,
    `id_orden_externa` VARCHAR(128) NULL,
    `referencia_externa` VARCHAR(64) NOT NULL,
    `clave_idempotencia_creacion` CHAR(36) NOT NULL,
    `hash_solicitud` CHAR(64) NOT NULL,
    `estado` VARCHAR(32) NOT NULL DEFAULT 'pendiente',
    `importe` DECIMAL(12,2) NOT NULL,
    `moneda` CHAR(3) NOT NULL DEFAULT 'MXN',
    `checkout_url` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_mp_order_venta` (`id_venta`),
    UNIQUE KEY `uk_mp_order_externa` (`id_orden_externa`),
    UNIQUE KEY `uk_mp_order_referencia` (`referencia_externa`),
    UNIQUE KEY `uk_mp_order_idempotencia` (`clave_idempotencia_creacion`),
    KEY `idx_mp_order_estado_fecha` (`estado`, `created_at`),
    CONSTRAINT `fk_mp_order_venta`
        FOREIGN KEY (`id_venta`) REFERENCES `venta` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `chk_mp_order_importe` CHECK (`importe` > 0),
    CONSTRAINT `chk_mp_order_moneda` CHECK (`moneda` = 'MXN'),
    CONSTRAINT `chk_mp_order_estado` CHECK (
        `estado` IN ('pendiente', 'orden_creada', 'pagada', 'rechazada', 'cancelada', 'expirada', 'error')
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reserva_inventario` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `id_venta` BIGINT UNSIGNED NOT NULL,
    `id_producto` INT UNSIGNED NOT NULL,
    `nombre_producto` VARCHAR(150) NOT NULL,
    `cantidad` INT UNSIGNED NOT NULL,
    `estado` VARCHAR(16) NOT NULL DEFAULT 'reservada',
    `expira_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_reserva_venta_producto` (`id_venta`, `id_producto`),
    KEY `idx_reserva_producto_estado` (`id_producto`, `estado`),
    KEY `idx_reserva_estado_expiracion` (`estado`, `expira_at`),
    CONSTRAINT `fk_reserva_venta`
        FOREIGN KEY (`id_venta`) REFERENCES `venta` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_reserva_producto`
        FOREIGN KEY (`id_producto`) REFERENCES `producto` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `chk_reserva_cantidad` CHECK (`cantidad` > 0),
    CONSTRAINT `chk_reserva_estado` CHECK (`estado` IN ('reservada', 'liberada', 'consumida'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `evento_mercado_pago` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `id_evento_externo` VARCHAR(128) NOT NULL,
    `id_orden_externa` VARCHAR(128) NULL,
    `tipo_evento` VARCHAR(80) NOT NULL,
    `hash_payload` CHAR(64) NOT NULL,
    `estado` VARCHAR(16) NOT NULL DEFAULT 'recibido',
    `received_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `processed_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_mp_evento_externo` (`id_evento_externo`),
    KEY `idx_mp_evento_orden` (`id_orden_externa`),
    KEY `idx_mp_evento_estado_fecha` (`estado`, `received_at`),
    CONSTRAINT `chk_mp_evento_estado` CHECK (`estado` IN ('recibido', 'procesado', 'ignorado'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rol` (
    `id` TINYINT UNSIGNED NOT NULL,
    `codigo` ENUM('administrador', 'ventas', 'almacen') NOT NULL,
    `nombre` VARCHAR(40) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_rol_codigo` (`codigo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `usuario` (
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

CREATE TABLE IF NOT EXISTS `modulo` (
    `id` TINYINT UNSIGNED NOT NULL,
    `codigo` VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `nombre` VARCHAR(100) NOT NULL,
    `activo` TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_modulo_codigo` (`codigo`),
    CONSTRAINT `chk_modulo_activo` CHECK (`activo` IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `permiso_rol` (
    `id_rol` TINYINT UNSIGNED NOT NULL,
    `id_modulo` TINYINT UNSIGNED NOT NULL,
    `accion` ENUM('consultar', 'agregar', 'modificar', 'eliminar') NOT NULL,
    PRIMARY KEY (`id_rol`, `id_modulo`, `accion`),
    KEY `idx_permiso_rol_modulo` (`id_modulo`),
    CONSTRAINT `fk_permiso_rol_rol`
        FOREIGN KEY (`id_rol`) REFERENCES `rol` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_permiso_rol_modulo`
        FOREIGN KEY (`id_modulo`) REFERENCES `modulo` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `excepcion_permiso_usuario` (
    `id_usuario` BIGINT UNSIGNED NOT NULL,
    `id_modulo` TINYINT UNSIGNED NOT NULL,
    `accion` ENUM('consultar', 'agregar', 'modificar', 'eliminar') NOT NULL,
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

CREATE TABLE IF NOT EXISTS `auditoria_seguridad` (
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

INSERT IGNORE INTO `rol` (`id`, `codigo`, `nombre`) VALUES
    (1, 'administrador', 'Administrador'),
    (2, 'ventas', 'Ventas'),
    (3, 'almacen', 'Almacén');

INSERT IGNORE INTO `modulo` (`id`, `codigo`, `nombre`) VALUES
    (1, 'productos', 'Productos'),
    (2, 'ubicaciones', 'Ubicaciones'),
    (3, 'clientes', 'Clientes'),
    (4, 'metodos_pago', 'Métodos de pago'),
    (5, 'ventas', 'Ventas'),
    (6, 'historial_ventas', 'Historial de ventas'),
    (7, 'precios', 'Precios'),
    (8, 'historial_precios', 'Historial de precios'),
    (9, 'usuarios', 'Usuarios'),
    (10, 'roles_permisos', 'Roles y permisos'),
    (11, 'categorias', 'Categorías'),
    (12, 'marcas', 'Marcas'),
    (13, 'proveedores', 'Proveedores');

-- Seed inicial solo cuando la matriz aun no contiene concesiones.
INSERT INTO `permiso_rol` (`id_rol`, `id_modulo`, `accion`)
SELECT `matriz`.`id_rol`, `matriz`.`id_modulo`, `matriz`.`accion`
FROM (
    SELECT 1 AS `id_rol`, `m`.`id` AS `id_modulo`, `a`.`accion` AS `accion`
    FROM `modulo` AS `m`
    CROSS JOIN (
        SELECT 'consultar' AS `accion`
        UNION ALL SELECT 'agregar'
        UNION ALL SELECT 'modificar'
        UNION ALL SELECT 'eliminar'
    ) AS `a`
    UNION ALL SELECT 2, 1, 'consultar'
    UNION ALL SELECT 2, 3, 'consultar'
    UNION ALL SELECT 2, 3, 'agregar'
    UNION ALL SELECT 2, 4, 'consultar'
    UNION ALL SELECT 2, 4, 'agregar'
    UNION ALL SELECT 2, 5, 'consultar'
    UNION ALL SELECT 2, 5, 'agregar'
    UNION ALL SELECT 2, 6, 'consultar'
    UNION ALL SELECT 2, 7, 'consultar'
    UNION ALL SELECT 2, 8, 'consultar'
    UNION ALL SELECT 3, 1, 'consultar'
    UNION ALL SELECT 3, 2, 'consultar'
    UNION ALL SELECT 3, 2, 'agregar'
    UNION ALL SELECT 3, 2, 'modificar'
    UNION ALL SELECT 3, 2, 'eliminar'
) AS `matriz`
WHERE NOT EXISTS (SELECT 1 FROM `permiso_rol`);
