-- Upgrade only from the pre-Checkout-Pro schema: the target columns and tables
-- below must not already exist. Do not apply after importing the post-integration
-- database/schema.sql; that schema already represents the migration's end state.

ALTER TABLE `producto`
    ADD COLUMN `stock_reservado` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `stock`;

ALTER TABLE `metodo_pago`
    ADD COLUMN `codigo` VARCHAR(64) NULL AFTER `nombre`,
    ADD UNIQUE KEY `uk_metodo_pago_codigo` (`codigo`);

INSERT INTO `metodo_pago` (`nombre`, `codigo`, `descripcion`)
VALUES ('Mercado Pago', 'mercado_pago', 'Checkout Pro')
ON DUPLICATE KEY UPDATE `codigo` = VALUES(`codigo`);

ALTER TABLE `venta`
    ADD COLUMN `estado` VARCHAR(24) NOT NULL DEFAULT 'completada' AFTER `total`,
    ADD COLUMN `solicitud_idempotencia` CHAR(36) NULL AFTER `estado`,
    ADD UNIQUE KEY `uk_venta_solicitud_idempotencia` (`solicitud_idempotencia`),
    ADD CONSTRAINT `chk_venta_estado` CHECK (
        `estado` IN ('completada', 'pendiente_pago', 'pagada', 'cancelada', 'rechazada', 'expirada')
    );

CREATE TABLE `orden_mercado_pago` (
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

CREATE TABLE `reserva_inventario` (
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

CREATE TABLE `evento_mercado_pago` (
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
