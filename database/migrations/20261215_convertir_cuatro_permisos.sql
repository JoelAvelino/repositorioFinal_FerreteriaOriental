-- PREPARADA, NO EJECUTADA. Requiere aprobacion y mantenimiento sin escrituras.
-- Respaldar la base externamente y ensayar la recuperacion antes de ejecutarla.
-- No repetir si falla: el DDL de MariaDB hace commits implicitos. Conservar
-- las tablas fo_* y revisar el punto de fallo antes de restaurar o continuar.
-- El reporte contiene todos los usuarios y modulos, incluidos inactivos.
-- fo_reporte_permisos_4 compara permisos; fo_reporte_accesos_4 compara
-- autorizacion anterior/nueva por ruta, lectura de datos y consultas auxiliares.
-- Salvo lectura_por_escritura, anterior <> nuevo indica perdida (1 a 0)
-- o ampliacion (0 a 1) de autorizacion.
-- lectura_por_escritura identifica la lectura nueva derivada de una escritura;
-- su valor anterior es 0 porque el mecanismo no existia en el modelo anterior.
-- Los reportes describen autorizacion, no existencia de datos, CSRF o exito de SQL.
-- La restauracion requiere detener escrituras y recuperar el esquema y filas
-- originales desde el respaldo externo y las tablas fo_*; reconciliar cualquier
-- cambio posterior antes de restaurar. No reescribir auditoria_seguridad.

DELIMITER //
CREATE PROCEDURE `fo_convertir_cuatro_permisos`()
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME IN ('permiso_rol', 'excepcion_permiso_usuario')
          AND COLUMN_NAME = 'accion'
          AND COLUMN_TYPE = 'enum(''visualizar'',''leer'',''insertar'',''modificar'',''eliminar'')') <> 2
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El esquema de acciones no coincide con el esperado.';
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME IN ('fo_permiso_rol_respaldo_4', 'fo_excepcion_respaldo_4',
                             'fo_reporte_permisos_4', 'fo_reporte_accesos_4')) <> 0
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ya existen tablas de respaldo o reporte; detener la migracion.';
    END IF;
    IF EXISTS (SELECT 1 FROM `permiso_rol`
               WHERE `accion` NOT IN ('visualizar','leer','insertar','modificar','eliminar'))
       OR EXISTS (SELECT 1 FROM `excepcion_permiso_usuario`
                  WHERE `accion` NOT IN ('visualizar','leer','insertar','modificar','eliminar')
                     OR `efecto` NOT IN ('permitir','denegar'))
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Existen acciones o efectos invalidos; detener la migracion.';
    END IF;
    IF (SELECT COUNT(*) FROM `modulo` WHERE `codigo` IN (
        'productos', 'ubicaciones', 'clientes', 'metodos_pago', 'ventas',
        'historial_ventas', 'precios', 'historial_precios', 'usuarios', 'roles_permisos'
    )) <> 10
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Faltan modulos requeridos para el informe de accesos.';
    END IF;

    CREATE TABLE `fo_permiso_rol_respaldo_4` LIKE `permiso_rol`;
    CREATE TABLE `fo_excepcion_respaldo_4` LIKE `excepcion_permiso_usuario`;
    CREATE TABLE `fo_reporte_permisos_4` (
        `id_usuario` BIGINT UNSIGNED NOT NULL,
        `nombre_usuario` VARCHAR(80) NOT NULL,
        `id_modulo` TINYINT UNSIGNED NOT NULL,
        `modulo` VARCHAR(40) NOT NULL,
        `usuario_activo` TINYINT NOT NULL,
        `modulo_activo` TINYINT NOT NULL,
        `raiz` TINYINT NOT NULL,
        `visualizar_rol` TINYINT NOT NULL,
        `leer_rol` TINYINT NOT NULL,
        `excepcion_visualizar` VARCHAR(8) NULL,
        `excepcion_leer` VARCHAR(8) NULL,
        `visualizar_anterior` TINYINT NOT NULL,
        `leer_anterior` TINYINT NOT NULL,
        `insertar_anterior` TINYINT NOT NULL,
        `modificar_anterior` TINYINT NOT NULL,
        `eliminar_anterior` TINYINT NOT NULL,
        `consultar_configurado` TINYINT NOT NULL,
        `consultar_nuevo` TINYINT NOT NULL,
        `lectura_anterior` TINYINT NOT NULL,
        `lectura_nueva` TINYINT NOT NULL,
        `revision_parcial` TINYINT NOT NULL,
        PRIMARY KEY (`id_usuario`, `id_modulo`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    CREATE TABLE `fo_reporte_accesos_4` (
        `id_usuario` BIGINT UNSIGNED NOT NULL,
        `tipo` VARCHAR(30) NOT NULL,
        `alcance` VARCHAR(60) NOT NULL,
        `anterior` TINYINT NOT NULL,
        `nuevo` TINYINT NOT NULL,
        PRIMARY KEY (`id_usuario`, `tipo`, `alcance`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    INSERT INTO `fo_permiso_rol_respaldo_4` SELECT * FROM `permiso_rol`;
    INSERT INTO `fo_excepcion_respaldo_4` SELECT * FROM `excepcion_permiso_usuario`;

    ALTER TABLE `permiso_rol` MODIFY `accion`
        ENUM('visualizar','leer','insertar','modificar','eliminar','consultar','agregar') NOT NULL;
    ALTER TABLE `excepcion_permiso_usuario` MODIFY `accion`
        ENUM('visualizar','leer','insertar','modificar','eliminar','consultar','agregar') NOT NULL;

    START TRANSACTION;
    INSERT INTO `permiso_rol` (`id_rol`, `id_modulo`, `accion`)
    SELECT v.`id_rol`, v.`id_modulo`, 'consultar'
    FROM `fo_permiso_rol_respaldo_4` v
    INNER JOIN `fo_permiso_rol_respaldo_4` l
        ON l.`id_rol` = v.`id_rol` AND l.`id_modulo` = v.`id_modulo`
        AND l.`accion` = 'leer'
    WHERE v.`accion` = 'visualizar';
    UPDATE `permiso_rol` SET `accion` = 'agregar' WHERE `accion` = 'insertar';
    DELETE FROM `permiso_rol` WHERE `accion` IN ('visualizar', 'leer');

    -- Una denegacion prevalece; si ambas permiten, conservar la de visualizar.
    -- Se preservan ambas filas originales y sus metadatos en el respaldo.
    INSERT INTO `excepcion_permiso_usuario`
        (`id_usuario`, `id_modulo`, `accion`, `efecto`, `creado_por`, `actualizado_por`, `created_at`, `updated_at`)
    SELECT e.`id_usuario`, e.`id_modulo`, 'consultar', e.`efecto`,
           e.`creado_por`, e.`actualizado_por`, e.`created_at`, e.`updated_at`
    FROM `fo_excepcion_respaldo_4` e
    WHERE e.`accion` IN ('visualizar', 'leer') AND
      ((e.`efecto` = 'denegar'
           AND (e.`accion` = 'visualizar' OR NOT EXISTS (
               SELECT 1 FROM `fo_excepcion_respaldo_4` d
               WHERE d.`id_usuario` = e.`id_usuario` AND d.`id_modulo` = e.`id_modulo`
                 AND d.`accion` = 'visualizar' AND d.`efecto` = 'denegar'
           )))
       OR (e.`accion` = 'visualizar' AND e.`efecto` = 'permitir' AND EXISTS (
               SELECT 1 FROM `fo_excepcion_respaldo_4` p
               WHERE p.`id_usuario` = e.`id_usuario` AND p.`id_modulo` = e.`id_modulo`
                 AND p.`accion` = 'leer' AND p.`efecto` = 'permitir'
           )));
    UPDATE `excepcion_permiso_usuario`
    SET `accion` = 'agregar', `updated_at` = `updated_at` WHERE `accion` = 'insertar';
    DELETE FROM `excepcion_permiso_usuario` WHERE `accion` IN ('visualizar', 'leer');

    INSERT INTO `fo_reporte_permisos_4`
    SELECT z.`id_usuario`, z.`nombre_usuario`, z.`id_modulo`, z.`modulo`,
           z.`usuario_activo`, z.`modulo_activo`, z.`raiz`,
           z.`visualizar_rol`, z.`leer_rol`, z.`excepcion_visualizar`, z.`excepcion_leer`,
           z.`visualizar_anterior`, z.`leer_anterior`, z.`insertar_anterior`,
           z.`modificar_anterior`, z.`eliminar_anterior`, z.`consultar_nuevo`,
           IF(z.`usuario_activo` = 0 OR z.`modulo_activo` = 0, 0,
              IF(z.`raiz` = 1, 1, z.`consultar_nuevo`)),
           IF(z.`usuario_activo` = 0 OR z.`modulo_activo` = 0, 0,
              IF(z.`raiz` = 1, 1, z.`visualizar_anterior` AND z.`leer_anterior`)),
           IF(z.`usuario_activo` = 0 OR z.`modulo_activo` = 0, 0,
              IF(z.`raiz` = 1, 1, z.`consultar_nuevo` OR z.`escritura_nueva`)),
           COALESCE(((z.`excepcion_visualizar` = 'permitir' AND z.`excepcion_leer` IS NULL)
            OR (z.`excepcion_leer` = 'permitir' AND z.`excepcion_visualizar` IS NULL)), 0)
    FROM (
        SELECT u.`id` AS `id_usuario`, u.`nombre_usuario`, m.`id` AS `id_modulo`, m.`codigo` AS `modulo`,
               u.`activo` AS `usuario_activo`, m.`activo` AS `modulo_activo`,
               u.`es_administrador_raiz` AS `raiz`,
               (rv.`id_rol` IS NOT NULL) AS `visualizar_rol`,
               (rl.`id_rol` IS NOT NULL) AS `leer_rol`,
               ev.`efecto` AS `excepcion_visualizar`, el.`efecto` AS `excepcion_leer`,
               COALESCE(ev.`efecto` = 'permitir', rv.`id_rol` IS NOT NULL) AS `visualizar_anterior`,
               COALESCE(el.`efecto` = 'permitir', rl.`id_rol` IS NOT NULL) AS `leer_anterior`,
               COALESCE(ei.`efecto` = 'permitir', ri.`id_rol` IS NOT NULL) AS `insertar_anterior`,
               COALESCE(em.`efecto` = 'permitir', rm.`id_rol` IS NOT NULL) AS `modificar_anterior`,
               COALESCE(ee.`efecto` = 'permitir', re.`id_rol` IS NOT NULL) AS `eliminar_anterior`,
               COALESCE(ec.`efecto` = 'permitir', rc.`id_rol` IS NOT NULL) AS `consultar_nuevo`,
               (EXISTS (
                    SELECT 1 FROM `permiso_rol` w
                    WHERE w.`id_rol` = u.`id_rol` AND w.`id_modulo` = m.`id`
                      AND w.`accion` IN ('agregar', 'modificar', 'eliminar')
                      AND NOT EXISTS (
                          SELECT 1 FROM `excepcion_permiso_usuario` d
                          WHERE d.`id_usuario` = u.`id` AND d.`id_modulo` = m.`id`
                            AND d.`accion` = w.`accion` AND d.`efecto` = 'denegar'
                      )
                ) OR EXISTS (
                    SELECT 1 FROM `excepcion_permiso_usuario` a
                    WHERE a.`id_usuario` = u.`id` AND a.`id_modulo` = m.`id`
                      AND a.`accion` IN ('agregar', 'modificar', 'eliminar') AND a.`efecto` = 'permitir'
                )) AS `escritura_nueva`
        FROM `usuario` u CROSS JOIN `modulo` m
        LEFT JOIN `fo_permiso_rol_respaldo_4` rv ON rv.`id_rol` = u.`id_rol` AND rv.`id_modulo` = m.`id` AND rv.`accion` = 'visualizar'
        LEFT JOIN `fo_permiso_rol_respaldo_4` rl ON rl.`id_rol` = u.`id_rol` AND rl.`id_modulo` = m.`id` AND rl.`accion` = 'leer'
        LEFT JOIN `fo_permiso_rol_respaldo_4` ri ON ri.`id_rol` = u.`id_rol` AND ri.`id_modulo` = m.`id` AND ri.`accion` = 'insertar'
        LEFT JOIN `fo_permiso_rol_respaldo_4` rm ON rm.`id_rol` = u.`id_rol` AND rm.`id_modulo` = m.`id` AND rm.`accion` = 'modificar'
        LEFT JOIN `fo_permiso_rol_respaldo_4` re ON re.`id_rol` = u.`id_rol` AND re.`id_modulo` = m.`id` AND re.`accion` = 'eliminar'
        LEFT JOIN `fo_excepcion_respaldo_4` ev ON ev.`id_usuario` = u.`id` AND ev.`id_modulo` = m.`id` AND ev.`accion` = 'visualizar'
        LEFT JOIN `fo_excepcion_respaldo_4` el ON el.`id_usuario` = u.`id` AND el.`id_modulo` = m.`id` AND el.`accion` = 'leer'
        LEFT JOIN `fo_excepcion_respaldo_4` ei ON ei.`id_usuario` = u.`id` AND ei.`id_modulo` = m.`id` AND ei.`accion` = 'insertar'
        LEFT JOIN `fo_excepcion_respaldo_4` em ON em.`id_usuario` = u.`id` AND em.`id_modulo` = m.`id` AND em.`accion` = 'modificar'
        LEFT JOIN `fo_excepcion_respaldo_4` ee ON ee.`id_usuario` = u.`id` AND ee.`id_modulo` = m.`id` AND ee.`accion` = 'eliminar'
        LEFT JOIN `permiso_rol` rc ON rc.`id_rol` = u.`id_rol` AND rc.`id_modulo` = m.`id` AND rc.`accion` = 'consultar'
        LEFT JOIN `excepcion_permiso_usuario` ec ON ec.`id_usuario` = u.`id` AND ec.`id_modulo` = m.`id` AND ec.`accion` = 'consultar'
    ) z;

    -- Rutas GET: las administrativas exigen ademas rol administrador o raiz.
    INSERT INTO `fo_reporte_accesos_4`
    SELECT r.`id_usuario`, 'ruta_get', r.`modulo`,
           IF(r.`usuario_activo` = 0 OR r.`modulo_activo` = 0
              OR (r.`modulo` IN ('usuarios', 'roles_permisos')
                  AND r.`raiz` = 0 AND ro.`codigo` <> 'administrador'), 0,
              IF(r.`raiz` = 1, 1, r.`visualizar_anterior`
                 AND (r.`modulo` NOT IN ('usuarios', 'roles_permisos') OR r.`leer_anterior`))),
           IF(r.`modulo` IN ('usuarios', 'roles_permisos')
              AND r.`raiz` = 0 AND ro.`codigo` <> 'administrador', 0, r.`lectura_nueva`)
    FROM `fo_reporte_permisos_4` r
    INNER JOIN `usuario` u ON u.`id` = r.`id_usuario`
    INNER JOIN `rol` ro ON ro.`id` = u.`id_rol`
    WHERE r.`modulo` IN ('productos', 'ubicaciones', 'clientes', 'metodos_pago', 'ventas',
                         'historial_ventas', 'precios', 'historial_precios', 'usuarios', 'roles_permisos');

    -- Lectura de registros dentro de GET; Ventas solo contiene el formulario de alta.
    INSERT INTO `fo_reporte_accesos_4`
    SELECT r.`id_usuario`, 'lectura_datos', r.`modulo`,
           IF(r.`usuario_activo` = 0 OR r.`modulo_activo` = 0
              OR (r.`modulo` IN ('usuarios', 'roles_permisos')
                  AND r.`raiz` = 0 AND ro.`codigo` <> 'administrador'), 0,
              IF(r.`raiz` = 1, 1, r.`visualizar_anterior` AND r.`leer_anterior`)),
           IF(r.`modulo` IN ('usuarios', 'roles_permisos')
              AND r.`raiz` = 0 AND ro.`codigo` <> 'administrador', 0, r.`lectura_nueva`)
    FROM `fo_reporte_permisos_4` r
    INNER JOIN `usuario` u ON u.`id` = r.`id_usuario`
    INNER JOIN `rol` ro ON ro.`id` = u.`id_rol`
    WHERE r.`modulo` IN ('productos', 'ubicaciones', 'clientes', 'metodos_pago',
                         'historial_ventas', 'precios', 'historial_precios', 'usuarios', 'roles_permisos');

    INSERT INTO `fo_reporte_accesos_4`
    SELECT r.`id_usuario`, 'lectura_por_escritura', r.`modulo`, 0,
           IF(r.`modulo` IN ('usuarios', 'roles_permisos')
              AND r.`raiz` = 0 AND ro.`codigo` <> 'administrador', 0,
              r.`lectura_nueva` = 1 AND r.`consultar_nuevo` = 0)
    FROM `fo_reporte_permisos_4` r
    INNER JOIN `usuario` u ON u.`id` = r.`id_usuario`
    INNER JOIN `rol` ro ON ro.`id` = u.`id_rol`
    WHERE r.`modulo` IN ('productos', 'ubicaciones', 'clientes', 'metodos_pago', 'ventas',
                         'historial_ventas', 'precios', 'historial_precios', 'usuarios', 'roles_permisos');

    -- Antes estos catalogos exigian Visualizar y alguna escritura de Productos.
    INSERT INTO `fo_reporte_accesos_4`
    SELECT r.`id_usuario`, t.`tipo`, c.`ruta`,
           IF(r.`usuario_activo` = 0 OR r.`modulo_activo` = 0, 0,
              IF(r.`raiz` = 1, 1, r.`visualizar_anterior`
                 AND (r.`insertar_anterior` OR r.`modificar_anterior` OR r.`eliminar_anterior`)
                 AND (t.`tipo` = 'ruta_get' OR r.`leer_anterior`))),
           r.`lectura_nueva`
    FROM `fo_reporte_permisos_4` r
    CROSS JOIN (SELECT 'categorias' AS `ruta` UNION ALL SELECT 'marcas' UNION ALL SELECT 'proveedores') c
    CROSS JOIN (SELECT 'ruta_get' AS `tipo` UNION ALL SELECT 'lectura_datos') t
    WHERE r.`modulo` = 'productos';

    -- Edicion directa y opciones de categoria, marca y proveedor en Productos.
    INSERT INTO `fo_reporte_accesos_4`
    SELECT r.`id_usuario`, 'ruta_get', 'productos_editar',
           IF(r.`usuario_activo` = 0 OR r.`modulo_activo` = 0, 0,
              IF(r.`raiz` = 1, 1, r.`visualizar_anterior` AND r.`leer_anterior` AND r.`modificar_anterior`)),
           IF(r.`usuario_activo` = 0 OR r.`modulo_activo` = 0, 0,
              IF(r.`raiz` = 1, 1, r.`modificar_anterior`))
    FROM `fo_reporte_permisos_4` r WHERE r.`modulo` = 'productos';

    INSERT INTO `fo_reporte_accesos_4`
    SELECT r.`id_usuario`, 'auxiliar_get', 'productos_categorias_marcas_proveedores',
           IF(r.`usuario_activo` = 0 OR r.`modulo_activo` = 0, 0,
              IF(r.`raiz` = 1, 1, r.`visualizar_anterior` AND r.`leer_anterior`)),
           r.`lectura_nueva`
    FROM `fo_reporte_permisos_4` r WHERE r.`modulo` = 'productos';

    -- Ventas: opciones auxiliares y permiso de POST antes dependian tambien
    -- de Leer en Productos, Clientes y Metodos de pago; ahora solo de Agregar Ventas.
    INSERT INTO `fo_reporte_accesos_4`
    SELECT s.`id_usuario`, t.`tipo`, 'ventas_productos_clientes_metodos_pago',
           IF(s.`usuario_activo` = 0 OR s.`modulo_activo` = 0 OR p.`modulo_activo` = 0
              OR c.`modulo_activo` = 0 OR mp.`modulo_activo` = 0, 0,
              IF(s.`raiz` = 1, 1, s.`insertar_anterior`
                 AND (t.`tipo` = 'auxiliar_post' OR s.`visualizar_anterior`)
                 AND p.`leer_anterior` AND c.`leer_anterior` AND mp.`leer_anterior`)),
           IF(s.`usuario_activo` = 0 OR s.`modulo_activo` = 0, 0,
              IF(s.`raiz` = 1, 1, s.`insertar_anterior`))
    FROM `fo_reporte_permisos_4` s
    INNER JOIN `fo_reporte_permisos_4` p ON p.`id_usuario` = s.`id_usuario` AND p.`modulo` = 'productos'
    INNER JOIN `fo_reporte_permisos_4` c ON c.`id_usuario` = s.`id_usuario` AND c.`modulo` = 'clientes'
    INNER JOIN `fo_reporte_permisos_4` mp ON mp.`id_usuario` = s.`id_usuario` AND mp.`modulo` = 'metodos_pago'
    CROSS JOIN (SELECT 'auxiliar_get' AS `tipo` UNION ALL SELECT 'auxiliar_post') t
    WHERE s.`modulo` = 'ventas';
    COMMIT;

    ALTER TABLE `permiso_rol` MODIFY `accion`
        ENUM('consultar','agregar','modificar','eliminar') NOT NULL;
    ALTER TABLE `excepcion_permiso_usuario` MODIFY `accion`
        ENUM('consultar','agregar','modificar','eliminar') NOT NULL;
END//
DELIMITER ;

CALL `fo_convertir_cuatro_permisos`();
DROP PROCEDURE `fo_convertir_cuatro_permisos`;
