-- Consultas exclusivamente de lectura para la migracion de roles y permisos.
-- Ejecutar manualmente en phpMyAdmin despues de seleccionar ferreteria_oriental.
-- No ejecutar la migracion si la base o la version no son las esperadas.

-- 1. Base seleccionada y version del servidor.
SELECT
    DATABASE() AS base_seleccionada,
    DATABASE() = 'ferreteria_oriental' AS es_base_objetivo;

SELECT
    VERSION() AS version_servidor,
    @@version_comment AS distribucion;

-- 2. Objetos visibles en la base seleccionada.
SHOW FULL TABLES;

-- 3. Existencia de las nueve tablas de negocio comunicadas.
SELECT esperado.nombre_tabla,
       CASE WHEN existente.TABLE_NAME IS NULL THEN 0 ELSE 1 END AS existe
FROM (
    SELECT 'categoria' AS nombre_tabla
    UNION ALL SELECT 'cliente'
    UNION ALL SELECT 'detalle_venta'
    UNION ALL SELECT 'historial_precio'
    UNION ALL SELECT 'marca'
    UNION ALL SELECT 'metodo_pago'
    UNION ALL SELECT 'producto'
    UNION ALL SELECT 'proveedor'
    UNION ALL SELECT 'venta'
) AS esperado
LEFT JOIN information_schema.TABLES AS existente
    ON existente.TABLE_SCHEMA = DATABASE()
    AND existente.TABLE_NAME = esperado.nombre_tabla
ORDER BY esperado.nombre_tabla;

-- 4. Conflictos con los seis nombres que la migracion necesita crear.
-- Un resultado en esta consulta requiere detenerse e inspeccionar el objeto.
SELECT TABLE_NAME AS nombre_objeto,
       TABLE_TYPE AS tipo_objeto,
       ENGINE AS motor
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
      'rol',
      'usuario',
      'modulo',
      'permiso_rol',
      'excepcion_permiso_usuario',
      'auditoria_seguridad'
  )
ORDER BY TABLE_NAME;

-- 5. Conflictos potenciales de nombres de restricciones en la base.
-- Un resultado requiere revisar antes de importar la migracion.
SELECT TABLE_NAME AS tabla,
       CONSTRAINT_NAME AS restriccion,
       CONSTRAINT_TYPE AS tipo
FROM information_schema.TABLE_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA = DATABASE()
  AND CONSTRAINT_NAME IN (
      'fk_usuario_rol',
      'fk_permiso_rol_rol',
      'fk_permiso_rol_modulo',
      'fk_excepcion_usuario',
      'fk_excepcion_modulo',
      'fk_excepcion_creado_por',
      'fk_excepcion_actualizado_por',
      'fk_auditoria_actor',
      'chk_usuario_activo',
      'chk_usuario_administrador_raiz',
      'chk_modulo_activo',
      'chk_auditoria_detalle_json'
  )
ORDER BY CONSTRAINT_NAME;

-- 6. Consultas opcionales de estado previo.
-- Copiar y ejecutar cada SELECT por separado solo si la consulta 4 confirma
-- que existen las tablas requeridas por esa consulta. La consulta de permisos
-- requiere tanto `rol` como `permiso_rol`. Asi, el bloque principal puede
-- ejecutarse completo aunque ninguna tabla de autenticacion exista.
-- No seleccionan usuarios, contrasenas, hashes ni credenciales.
-- SELECT `id`, `codigo`, `nombre` FROM `rol` ORDER BY `id`;

-- SELECT `id`, `codigo`, `nombre`, `activo` FROM `modulo` ORDER BY `id`;

-- SELECT r.`codigo` AS `rol`, COUNT(p.`id_rol`) AS `concesiones`
-- FROM `rol` AS r
-- LEFT JOIN `permiso_rol` AS p ON p.`id_rol` = r.`id`
-- GROUP BY r.`id`, r.`codigo`
-- ORDER BY r.`id`;

-- SELECT COUNT(*) AS `total_usuarios`,
--        COALESCE(SUM(`activo` = 1), 0) AS `usuarios_activos`,
--        COALESCE(SUM(`es_administrador_raiz` = 1 AND `activo` = 1), 0) AS `raices_activas`
-- FROM `usuario`;

-- SELECT COUNT(*) AS `total_excepciones`
-- FROM `excepcion_permiso_usuario`;
