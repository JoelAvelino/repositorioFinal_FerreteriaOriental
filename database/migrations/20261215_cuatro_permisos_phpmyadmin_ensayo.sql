-- BORRADOR NO VALIDADO: SOLO para ferreteria_oriental_ensayo, nunca la original.
-- NO importar el archivo completo ni ejecutarlo con el delimitador predeterminado.
-- En phpMyAdmin, seleccionar la copia y configurar el delimitador de la pestana
-- SQL como // ANTES de enviar TODO este bloque como una sola sentencia.
-- Verificar previamente, con una sentencia inocua, que el cliente no lo divide.
-- Requiere MariaDB 10.4.32, sql_mode estricto en esta misma conexion,
-- mantenimiento sin escrituras y respaldo externo con recuperacion ensayada.
-- El bloqueo por nombre NO demuestra que la copia este aislada.
-- El analizador local de phpMyAdmin no ha aceptado este bloque sin errores;
-- NO EJECUTAR hasta resolver y ensayar el analisis completo del cliente.
-- CREATE TABLE y ALTER TABLE producen commits implicitos, incluso si hay error.
-- Un ROLLBACK no deshace el DDL: ante cualquier fallo, detenerse, conservar
-- evidencia y restaurar desde el respaldo externo; NO repetir este bloque.
-- CREATE TABLE LIKE no copia claves foraneas. fo_* no sustituye un respaldo.
-- No se modifica auditoria_seguridad; las diferencias requieren revision humana.
-- Tras el bloque, ejecutar por separado las consultas de verificacion propuestas.
BEGIN NOT ATOMIC
    DECLARE total_roles_antes BIGINT UNSIGNED DEFAULT 0;
    DECLARE total_excepciones_antes BIGINT UNSIGNED DEFAULT 0;
    DECLARE total_usuarios BIGINT UNSIGNED DEFAULT 0;
    DECLARE total_modulos BIGINT UNSIGNED DEFAULT 0;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF COALESCE(DATABASE(), '') <> 'ferreteria_oriental_ensayo'
       OR VERSION() NOT LIKE '10.4.32-MariaDB%'
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Se requiere la copia de ensayo y MariaDB 10.4.32.';
    END IF;
    IF FIND_IN_SET('STRICT_ALL_TABLES', @@SESSION.sql_mode) = 0
       AND FIND_IN_SET('STRICT_TRANS_TABLES', @@SESSION.sql_mode) = 0
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La sesion debe tener modo SQL estricto.';
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME IN ('rol', 'usuario', 'modulo', 'permiso_rol',
                             'excepcion_permiso_usuario', 'auditoria_seguridad')
          AND TABLE_TYPE = 'BASE TABLE' AND ENGINE = 'InnoDB') <> 6
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Faltan tablas base InnoDB requeridas.';
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND (
          (TABLE_NAME = 'rol' AND COLUMN_NAME IN ('id', 'codigo')) OR
          (TABLE_NAME = 'usuario' AND COLUMN_NAME IN
            ('id', 'nombre_usuario', 'id_rol', 'activo', 'es_administrador_raiz')) OR
          (TABLE_NAME = 'modulo' AND COLUMN_NAME IN ('id', 'codigo', 'activo')) OR
          (TABLE_NAME = 'permiso_rol' AND COLUMN_NAME IN ('id_rol', 'id_modulo', 'accion')) OR
          (TABLE_NAME = 'excepcion_permiso_usuario' AND COLUMN_NAME IN
            ('id_usuario', 'id_modulo', 'accion', 'efecto', 'creado_por',
             'actualizado_por', 'created_at', 'updated_at'))
        )) <> 21
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Faltan columnas requeridas.';
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME IN ('permiso_rol', 'excepcion_permiso_usuario')
          AND COLUMN_NAME = 'accion'
          AND COLUMN_TYPE = 'enum(''visualizar'',''leer'',''insertar'',''modificar'',''eliminar'')'
          AND IS_NULLABLE = 'NO') <> 2
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El esquema de acciones no coincide con el esperado.';
    END IF;
    IF EXISTS (
        SELECT 1 FROM information_schema.COLUMNS c
        INNER JOIN information_schema.TABLES t
          ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
        WHERE c.TABLE_SCHEMA = DATABASE()
          AND c.TABLE_NAME IN ('permiso_rol', 'excepcion_permiso_usuario')
          AND c.COLUMN_NAME = 'accion'
          AND (c.COLUMN_DEFAULT IS NOT NULL OR c.COLUMN_COMMENT <> '' OR c.EXTRA <> ''
               OR NOT (c.COLLATION_NAME <=> t.TABLE_COLLATION))
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La columna accion tiene atributos no previstos.';
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'excepcion_permiso_usuario'
          AND COLUMN_NAME = 'efecto'
          AND COLUMN_TYPE = 'enum(''permitir'',''denegar'')' AND IS_NULLABLE = 'NO') <> 1
       OR COALESCE((SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')
                    FROM information_schema.STATISTICS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'permiso_rol'
                      AND INDEX_NAME = 'PRIMARY'), '') <> 'id_rol,id_modulo,accion'
       OR COALESCE((SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',')
                    FROM information_schema.STATISTICS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'excepcion_permiso_usuario'
                      AND INDEX_NAME = 'PRIMARY'), '') <> 'id_usuario,id_modulo,accion'
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El efecto o las claves primarias son incompatibles.';
    END IF;
    IF EXISTS (SELECT 1 FROM information_schema.STATISTICS
               WHERE TABLE_SCHEMA = DATABASE()
                 AND TABLE_NAME IN ('permiso_rol', 'excepcion_permiso_usuario')
                 AND NON_UNIQUE = 0 AND INDEX_NAME <> 'PRIMARY')
       OR (SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
           WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_SCHEMA = DATABASE()
             AND REFERENCED_COLUMN_NAME = 'id' AND (
               (TABLE_NAME = 'permiso_rol' AND COLUMN_NAME = 'id_rol'
                  AND REFERENCED_TABLE_NAME = 'rol') OR
               (TABLE_NAME = 'permiso_rol' AND COLUMN_NAME = 'id_modulo'
                  AND REFERENCED_TABLE_NAME = 'modulo') OR
               (TABLE_NAME = 'excepcion_permiso_usuario' AND COLUMN_NAME IN
                  ('id_usuario', 'creado_por', 'actualizado_por')
                  AND REFERENCED_TABLE_NAME = 'usuario') OR
               (TABLE_NAME = 'excepcion_permiso_usuario' AND COLUMN_NAME = 'id_modulo'
                  AND REFERENCED_TABLE_NAME = 'modulo')
             )) <> 6
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Indices unicos o claves foraneas incompatibles.';
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME IN ('fo_permiso_rol_respaldo_4', 'fo_excepcion_respaldo_4',
                             'fo_reporte_permisos_4', 'fo_reporte_accesos_4')) <> 0
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ya existen tablas de respaldo o reporte; detener la migracion.';
    END IF;
    IF EXISTS (SELECT 1 FROM information_schema.ROUTINES
               WHERE ROUTINE_SCHEMA = DATABASE()
                 AND ROUTINE_NAME = 'fo_convertir_cuatro_permisos')
       OR EXISTS (SELECT 1 FROM information_schema.TRIGGERS
                  WHERE TRIGGER_SCHEMA = DATABASE()
                    AND EVENT_OBJECT_TABLE IN ('permiso_rol', 'excepcion_permiso_usuario'))
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Hay una rutina previa o triggers que requieren revision.';
    END IF;
    IF EXISTS (SELECT 1 FROM `permiso_rol`
               WHERE `accion` + 0 = 0
                  OR `accion` NOT IN ('visualizar','leer','insertar','modificar','eliminar'))
       OR EXISTS (SELECT 1 FROM `excepcion_permiso_usuario`
                  WHERE `accion` + 0 = 0 OR `efecto` + 0 = 0
                     OR `accion` NOT IN ('visualizar','leer','insertar','modificar','eliminar')
                     OR `efecto` NOT IN ('permitir','denegar'))
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Existen acciones o efectos invalidos; detener la migracion.';
    END IF;
    IF (SELECT COUNT(DISTINCT `codigo`) FROM `modulo` WHERE `codigo` IN (
        'productos', 'ubicaciones', 'clientes', 'metodos_pago', 'ventas',
        'historial_ventas', 'precios', 'historial_precios', 'usuarios', 'roles_permisos'
    )) <> 10
       OR EXISTS (SELECT 1 FROM `modulo` GROUP BY `codigo` HAVING COUNT(*) > 1)
       OR NOT EXISTS (SELECT 1 FROM `rol` WHERE `codigo` = 'administrador')
       OR NOT EXISTS (SELECT 1 FROM `usuario` WHERE `activo` = 1 AND `es_administrador_raiz` = 1)
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Faltan modulos unicos o un Administrador Raiz activo.';
    END IF;
    IF EXISTS (SELECT 1 FROM `usuario` u LEFT JOIN `rol` r ON r.`id` = u.`id_rol`
               WHERE r.`id` IS NULL)
       OR EXISTS (SELECT 1 FROM `permiso_rol` p
                  LEFT JOIN `rol` r ON r.`id` = p.`id_rol`
                  LEFT JOIN `modulo` m ON m.`id` = p.`id_modulo`
                  WHERE r.`id` IS NULL OR m.`id` IS NULL)
       OR EXISTS (SELECT 1 FROM `excepcion_permiso_usuario` e
                  LEFT JOIN `usuario` u ON u.`id` = e.`id_usuario`
                  LEFT JOIN `usuario` c ON c.`id` = e.`creado_por`
                  LEFT JOIN `usuario` a ON a.`id` = e.`actualizado_por`
                  LEFT JOIN `modulo` m ON m.`id` = e.`id_modulo`
                  WHERE u.`id` IS NULL OR c.`id` IS NULL OR a.`id` IS NULL OR m.`id` IS NULL)
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Existen referencias huerfanas.';
    END IF;

    SET total_roles_antes = (SELECT COUNT(*) FROM `permiso_rol`);
    SET total_excepciones_antes = (SELECT COUNT(*) FROM `excepcion_permiso_usuario`);
    SET total_usuarios = (SELECT COUNT(*) FROM `usuario`);
    SET total_modulos = (SELECT COUNT(*) FROM `modulo`);

    -- DDL: cada CREATE TABLE implica commits; no es reversible por ROLLBACK.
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

    IF (SELECT COUNT(*) FROM `fo_permiso_rol_respaldo_4`) <> total_roles_antes
       OR (SELECT COUNT(*) FROM `fo_excepcion_respaldo_4`) <> total_excepciones_antes
       OR (SELECT COUNT(*) FROM `permiso_rol`) <> total_roles_antes
       OR (SELECT COUNT(*) FROM `excepcion_permiso_usuario`) <> total_excepciones_antes
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El respaldo interno no coincide en cantidades.';
    END IF;

    -- DDL: los ALTER producen commits implicitos.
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

    -- Compara permisos efectivos de escritura; no sustituye la autorizacion de cada ruta POST.
    INSERT INTO `fo_reporte_accesos_4`
    SELECT r.`id_usuario`, 'permiso_escritura', CONCAT(r.`modulo`, ':', a.`accion`),
           IF(r.`usuario_activo` = 0 OR r.`modulo_activo` = 0, 0,
              IF(r.`raiz` = 1, 1,
                 CASE a.`accion`
                   WHEN 'agregar' THEN r.`insertar_anterior`
                   WHEN 'modificar' THEN r.`modificar_anterior`
                   ELSE r.`eliminar_anterior`
                 END)),
           IF(r.`usuario_activo` = 0 OR r.`modulo_activo` = 0, 0,
              IF(r.`raiz` = 1, 1, COALESCE(e.`efecto` = 'permitir', p.`id_rol` IS NOT NULL)))
    FROM `fo_reporte_permisos_4` r
    INNER JOIN `usuario` u ON u.`id` = r.`id_usuario`
    CROSS JOIN (SELECT 'agregar' AS `accion` UNION ALL SELECT 'modificar'
                UNION ALL SELECT 'eliminar') a
    LEFT JOIN `permiso_rol` p ON p.`id_rol` = u.`id_rol` AND p.`id_modulo` = r.`id_modulo`
      AND p.`accion` = a.`accion`
    LEFT JOIN `excepcion_permiso_usuario` e ON e.`id_usuario` = r.`id_usuario`
      AND e.`id_modulo` = r.`id_modulo` AND e.`accion` = a.`accion`
    WHERE r.`modulo` IN ('productos', 'ubicaciones', 'clientes', 'metodos_pago', 'ventas',
                         'historial_ventas', 'precios', 'historial_precios', 'usuarios', 'roles_permisos');

    -- Validaciones de conversion antes de confirmar el DML.
    IF EXISTS (
        SELECT 1 FROM `fo_permiso_rol_respaldo_4` b
        LEFT JOIN `permiso_rol` p
          ON p.`id_rol` = b.`id_rol` AND p.`id_modulo` = b.`id_modulo`
         AND p.`accion` = CASE WHEN b.`accion` = 'insertar' THEN 'agregar' ELSE b.`accion` END
        WHERE b.`accion` IN ('insertar', 'modificar', 'eliminar') AND p.`id_rol` IS NULL
    ) OR EXISTS (
        SELECT 1 FROM `fo_excepcion_respaldo_4` b
        LEFT JOIN `excepcion_permiso_usuario` e
          ON e.`id_usuario` = b.`id_usuario` AND e.`id_modulo` = b.`id_modulo`
         AND e.`accion` = CASE WHEN b.`accion` = 'insertar' THEN 'agregar' ELSE b.`accion` END
        WHERE b.`accion` IN ('insertar', 'modificar', 'eliminar')
          AND (e.`id_usuario` IS NULL OR NOT (e.`efecto` <=> b.`efecto`)
               OR NOT (e.`creado_por` <=> b.`creado_por`)
               OR NOT (e.`actualizado_por` <=> b.`actualizado_por`)
               OR NOT (e.`created_at` <=> b.`created_at`)
               OR NOT (e.`updated_at` <=> b.`updated_at`))
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No se conservaron las acciones de escritura.';
    END IF;

    IF (SELECT COUNT(*) FROM `permiso_rol`) <>
       (SELECT COUNT(*) FROM `fo_permiso_rol_respaldo_4`
        WHERE `accion` IN ('insertar', 'modificar', 'eliminar'))
       + (SELECT COUNT(*) FROM `fo_permiso_rol_respaldo_4` v
          INNER JOIN `fo_permiso_rol_respaldo_4` l
            ON l.`id_rol` = v.`id_rol` AND l.`id_modulo` = v.`id_modulo` AND l.`accion` = 'leer'
          WHERE v.`accion` = 'visualizar')
       OR EXISTS (
          SELECT 1 FROM `fo_permiso_rol_respaldo_4` v
          INNER JOIN `fo_permiso_rol_respaldo_4` l
            ON l.`id_rol` = v.`id_rol` AND l.`id_modulo` = v.`id_modulo` AND l.`accion` = 'leer'
          LEFT JOIN `permiso_rol` p ON p.`id_rol` = v.`id_rol`
            AND p.`id_modulo` = v.`id_modulo` AND p.`accion` = 'consultar'
          WHERE v.`accion` = 'visualizar' AND p.`id_rol` IS NULL
       )
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La matriz de roles convertida no coincide.';
    END IF;

    IF (SELECT COUNT(*) FROM `excepcion_permiso_usuario`) <>
       (SELECT COUNT(*) FROM `fo_excepcion_respaldo_4`
        WHERE `accion` IN ('insertar', 'modificar', 'eliminar'))
       + (SELECT COUNT(*) FROM (
            SELECT `id_usuario`, `id_modulo`
            FROM `fo_excepcion_respaldo_4`
            WHERE `accion` IN ('visualizar', 'leer')
            GROUP BY `id_usuario`, `id_modulo`
            HAVING SUM(`efecto` = 'denegar') > 0
                OR (SUM(`accion` = 'visualizar' AND `efecto` = 'permitir') > 0
                    AND SUM(`accion` = 'leer' AND `efecto` = 'permitir') > 0)
          ) esperadas)
       OR EXISTS (
          SELECT 1 FROM `excepcion_permiso_usuario` e
          WHERE e.`accion` = 'consultar'
            AND NOT (
              (e.`efecto` = 'denegar' AND EXISTS (
                SELECT 1 FROM `fo_excepcion_respaldo_4` b
                WHERE b.`id_usuario` = e.`id_usuario` AND b.`id_modulo` = e.`id_modulo`
                  AND b.`accion` IN ('visualizar', 'leer') AND b.`efecto` = 'denegar'
              )) OR (e.`efecto` = 'permitir'
                AND NOT EXISTS (
                  SELECT 1 FROM `fo_excepcion_respaldo_4` b
                  WHERE b.`id_usuario` = e.`id_usuario` AND b.`id_modulo` = e.`id_modulo`
                    AND b.`accion` IN ('visualizar', 'leer') AND b.`efecto` = 'denegar'
                ) AND EXISTS (
                  SELECT 1 FROM `fo_excepcion_respaldo_4` b
                  WHERE b.`id_usuario` = e.`id_usuario` AND b.`id_modulo` = e.`id_modulo`
                    AND b.`accion` = 'visualizar' AND b.`efecto` = 'permitir'
                ) AND EXISTS (
                  SELECT 1 FROM `fo_excepcion_respaldo_4` b
                  WHERE b.`id_usuario` = e.`id_usuario` AND b.`id_modulo` = e.`id_modulo`
                    AND b.`accion` = 'leer' AND b.`efecto` = 'permitir'
                ))
            )
       )
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las excepciones convertidas no coinciden.';
    END IF;

    IF EXISTS (SELECT 1 FROM `permiso_rol`
               WHERE `accion` + 0 = 0 OR `accion` NOT IN ('consultar','agregar','modificar','eliminar'))
       OR EXISTS (SELECT 1 FROM `excepcion_permiso_usuario`
                  WHERE `accion` + 0 = 0 OR `accion` NOT IN ('consultar','agregar','modificar','eliminar'))
       OR (SELECT COUNT(*) FROM `fo_reporte_permisos_4`) <> total_usuarios * total_modulos
       OR (SELECT COUNT(*) FROM `fo_reporte_accesos_4`) <> total_usuarios * 69
       OR (SELECT COUNT(*) FROM `usuario`) <> total_usuarios
       OR (SELECT COUNT(*) FROM `modulo`) <> total_modulos
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Fallaron los controles de integridad o informes.';
    END IF;
    COMMIT;

    -- DDL: estos ALTER implican commits. Un fallo deja una migracion parcial.
    ALTER TABLE `permiso_rol` MODIFY `accion`
        ENUM('consultar','agregar','modificar','eliminar') NOT NULL;
    ALTER TABLE `excepcion_permiso_usuario` MODIFY `accion`
        ENUM('consultar','agregar','modificar','eliminar') NOT NULL;
    IF (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME IN ('permiso_rol', 'excepcion_permiso_usuario')
          AND COLUMN_NAME = 'accion' AND IS_NULLABLE = 'NO'
          AND COLUMN_TYPE = 'enum(''consultar'',''agregar'',''modificar'',''eliminar'')') <> 2
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Los ENUM finales no coinciden.';
    END IF;
END//
