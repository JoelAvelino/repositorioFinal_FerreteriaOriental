-- CANDIDATA PARA PRODUCCION: NO EJECUTADA NI VALIDADA EN EL HOSTING.
-- Requiere revision del esquema real, respaldo completo con restauracion
-- ensayada, mantenimiento sin escrituras y aprobacion del responsable.
--
-- Seleccionar previamente la base de produccion y sustituir NULL por su
-- nombre exacto, entre comillas SQL. Confirmar tambien servidor y cuenta
-- fuera de este archivo: el nombre de la base NO identifica el servidor.
-- No usar una herramienta que continue despues de errores ni mysql --force.
-- Confirmar antes que no existe el procedimiento indicado abajo.
-- CREATE/DROP PROCEDURE hacen commit implicito. Si falla, detenerse: el
-- procedimiento puede quedar instalado; no repetir ni borrarlo sin revision.
-- Requiere privilegios de consulta sobre information_schema y las tablas,
-- INSERT en modulo y permiso_rol, CREATE ROUTINE, EXECUTE y ALTER ROUTINE.
-- Conservar un respaldo externo: no existe rollback automatico tras COMMIT.

SET @fo_base_produccion_confirmada = NULL;

DELIMITER //
CREATE PROCEDURE `fo_catalogos_produccion_20261216`()
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF DATABASE() IS NULL
       OR @fo_base_produccion_confirmada IS NULL
       OR @fo_base_produccion_confirmada = ''
       OR BINARY DATABASE() <> BINARY @fo_base_produccion_confirmada
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Base de produccion no confirmada.';
    END IF;

    IF (SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME IN ('modulo', 'rol', 'permiso_rol', 'excepcion_permiso_usuario')
          AND TABLE_TYPE = 'BASE TABLE' AND ENGINE = 'InnoDB') <> 4
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Faltan tablas InnoDB requeridas.';
    END IF;

    IF (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME IN ('permiso_rol', 'excepcion_permiso_usuario')
          AND COLUMN_NAME = 'accion'
          AND COLUMN_TYPE = 'enum(''consultar'',''agregar'',''modificar'',''eliminar'')'
          AND IS_NULLABLE = 'NO') <> 2
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Se requieren los cuatro permisos actuales.';
    END IF;

    IF EXISTS (SELECT 1 FROM information_schema.TRIGGERS
               WHERE TRIGGER_SCHEMA = DATABASE()
                 AND EVENT_OBJECT_TABLE IN ('modulo', 'permiso_rol'))
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Hay triggers en tablas afectadas; revisar antes.';
    END IF;

    IF @@foreign_key_checks <> 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Activar foreign_key_checks antes de continuar.';
    END IF;

    START TRANSACTION;

    IF (SELECT COUNT(*) FROM `rol` WHERE `codigo` = 'administrador') <> 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No hay un unico rol Administrador.';
    END IF;
    IF (SELECT COUNT(DISTINCT `codigo`) FROM `modulo` WHERE `codigo` IN (
        'productos', 'ubicaciones', 'clientes', 'metodos_pago', 'ventas',
        'historial_ventas', 'precios', 'historial_precios', 'usuarios', 'roles_permisos'
    )) <> 10 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Faltan modulos existentes requeridos.';
    END IF;
    IF EXISTS (SELECT 1 FROM `modulo`
               WHERE `id` IN (11, 12, 13)
                  OR `codigo` IN ('categorias', 'marcas', 'proveedores'))
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Modulos o identificadores existentes; revisar.';
    END IF;
    IF EXISTS (SELECT 1 FROM `permiso_rol` WHERE `id_modulo` IN (11, 12, 13))
       OR EXISTS (SELECT 1 FROM `excepcion_permiso_usuario` WHERE `id_modulo` IN (11, 12, 13))
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Existen permisos huerfanos; revisar.';
    END IF;

    INSERT INTO `modulo` (`id`, `codigo`, `nombre`, `activo`) VALUES
        (11, 'categorias', 'Categorías', 1),
        (12, 'marcas', 'Marcas', 1),
        (13, 'proveedores', 'Proveedores', 1);
    IF ROW_COUNT() <> 3 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No se crearon exactamente tres modulos.';
    END IF;

    INSERT INTO `permiso_rol` (`id_rol`, `id_modulo`, `accion`)
    SELECT `r`.`id`, `m`.`id`, `a`.`accion`
    FROM `rol` AS `r`
    INNER JOIN `modulo` AS `m` ON `m`.`id` IN (11, 12, 13)
    CROSS JOIN (
        SELECT 'consultar' AS `accion`
        UNION ALL SELECT 'agregar'
        UNION ALL SELECT 'modificar'
        UNION ALL SELECT 'eliminar'
    ) AS `a`
    WHERE `r`.`codigo` = 'administrador';
    IF ROW_COUNT() <> 12 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No se crearon exactamente doce concesiones.';
    END IF;

    COMMIT;
END//
DELIMITER ;

CALL `fo_catalogos_produccion_20261216`();
DROP PROCEDURE `fo_catalogos_produccion_20261216`;
