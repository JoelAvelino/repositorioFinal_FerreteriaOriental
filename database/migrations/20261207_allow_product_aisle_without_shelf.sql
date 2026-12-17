ALTER TABLE `producto`
    DROP CONSTRAINT `chk_producto_ubicacion_completa`,
    ADD CONSTRAINT `chk_producto_ubicacion_completa`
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
        );
