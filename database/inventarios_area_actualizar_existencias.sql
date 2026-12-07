-- Ejecutar una sola vez en almacen_farmacia. No altera el stock de bodega.
ALTER TABLE inventarios_area_detalle ADD COLUMN existencia_inicial BIGINT NULL DEFAULT NULL AFTER existencia;
