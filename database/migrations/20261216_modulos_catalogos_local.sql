-- Destino exclusivo: ferreteria_oriental en MariaDB local puerto 3307.
-- Requiere respaldo verificado, mantenimiento sin escrituras y confirmacion
-- del servidor antes de usar este archivo. Nunca ejecutar con --force.
-- CREATE/DROP PROCEDURE hacen commits implicitos. Si falla, detenerse y
-- diagnosticar antes de repetir o eliminar el procedimiento.
USE `ferreteria_oriental`;

DELIMITER //
CREATE PROCEDURE `fo_modulos_catalogos_local`()
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF DATABASE() <> 'ferreteria_oriental' OR @@port <> 3307 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Destino local no confirmado.';
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME IN ('permiso_rol', 'excepcion_permiso_usuario')
          AND COLUMN_NAME = 'accion'
          AND COLUMN_TYPE = 'enum(''consultar'',''agregar'',''modificar'',''eliminar'')') <> 2
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El esquema de acciones no coincide.';
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME IN ('modulo', 'rol', 'permiso_rol', 'excepcion_permiso_usuario')
          AND ENGINE = 'InnoDB') <> 4
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las tablas requeridas no usan InnoDB.';
    END IF;

    START TRANSACTION;
    IF (SELECT COUNT(*) FROM `rol` WHERE `codigo` = 'administrador') <> 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No se encontro el rol Administrador.';
    END IF;
    IF EXISTS (SELECT 1 FROM `modulo`
               WHERE `id` IN (11, 12, 13)
                  OR `codigo` IN ('categorias', 'marcas', 'proveedores'))
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Los identificadores o codigos ya existen.';
    END IF;

    INSERT INTO `modulo` (`id`, `codigo`, `nombre`, `activo`) VALUES
        (11, 'categorias', 'Categorías', 1),
        (12, 'marcas', 'Marcas', 1),
        (13, 'proveedores', 'Proveedores', 1);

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
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No se crearon las doce concesiones esperadas.';
    END IF;
    COMMIT;
END//
DELIMITER ;

CALL `fo_modulos_catalogos_local`();
DROP PROCEDURE `fo_modulos_catalogos_local`;
