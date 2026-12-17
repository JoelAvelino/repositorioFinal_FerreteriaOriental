ALTER TABLE `producto`
    ADD CONSTRAINT `chk_producto_precios_no_negativos`
        CHECK (
            (`precio_compra` IS NULL OR `precio_compra` >= 0)
            AND (`precio_venta` IS NULL OR `precio_venta` >= 0)
        );

ALTER TABLE `historial_precio`
    ADD CONSTRAINT `chk_historial_precio_no_negativo`
        CHECK (
            (`precio_anterior` IS NULL OR `precio_anterior` >= 0)
            AND (`precio_nuevo` IS NULL OR `precio_nuevo` >= 0)
        );

ALTER TABLE `venta`
    DROP CONSTRAINT `chk_venta_total`,
    ADD CONSTRAINT `chk_venta_total` CHECK (`total` >= 0);

ALTER TABLE `detalle_venta`
    DROP CONSTRAINT `chk_detalle_venta_importes`,
    ADD CONSTRAINT `chk_detalle_venta_importes`
        CHECK (`precio_unitario` >= 0 AND `subtotal` >= 0);
