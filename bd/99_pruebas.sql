-- Veterinaria Huellitas | Pruebas de las reglas de negocio
-- Ejecutar como administrador de MySQL en una instancia de desarrollo:
-- mysql --default-character-set=utf8mb4 -u root -p --force -t veterinaria_huellitas < 99_pruebas.sql
-- Requiere 01 a 06 instalados. No ejecutar simultaneamente con la aplicacion.
-- Los ERROR 1644 (45000) indicados son esperados: --force permite continuar.
-- La funcion total pagado devuelve cero para un cliente inexistente; no genera SIGNAL.
-- Se usan identificadores obtenidos de la BD y una marca exclusiva por ejecucion.
-- Las rutinas hacen COMMIT propio: se eliminan sus registros de prueba al final.
-- Los AUTO_INCREMENT pueden avanzar incluso con ROLLBACK; no se reinician.
USE veterinaria_huellitas;
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
-- Igualar la collation de la marca a las columnas de la base.
SET @p99_marca = CONVERT(CONCAT('PRUEBA99-', UUID()) USING utf8mb4) COLLATE utf8mb4_unicode_ci;
SET @p99_mascota = (SELECT id FROM mascotas ORDER BY id LIMIT 1);
SET @p99_cliente = (SELECT cliente_id FROM mascotas WHERE id = @p99_mascota);
SET @p99_vet = (SELECT id FROM veterinarios WHERE activo = 1 ORDER BY id LIMIT 1);
SET @p99_servicio = (SELECT id FROM servicios WHERE activo = 1 AND duracion_minutos > 0 ORDER BY id LIMIT 1);
SET @p99_fecha = TIMESTAMPADD(DAY, 2, GREATEST(NOW(), COALESCE((SELECT MAX(fecha_hora) FROM citas), NOW())));
SET @p99_cita_futura = NULL;
SET @p99_cita_clinica = NULL;
SET @p99_pago = NULL;
SET @p99_forzar_fallo = 0;
SELECT '00 - Datos de prueba' AS prueba, @p99_marca AS marca,
       @p99_mascota AS mascota_id, @p99_cliente AS cliente_id,
       @p99_vet AS veterinario_id, @p99_servicio AS servicio_id,
       @p99_fecha AS fecha_futura;
SELECT IF(@p99_mascota IS NOT NULL AND @p99_cliente IS NOT NULL AND @p99_vet IS NOT NULL AND @p99_servicio IS NOT NULL, 'OK', 'FALLO: faltan datos de demostracion') AS preparacion;

-- 01: sp_registrar_cita: registro valido, fecha pasada, empalme, FK y servicio.
SELECT '01A - Cita futura valida' AS prueba;
CALL sp_registrar_cita(@p99_mascota, @p99_vet, @p99_servicio, @p99_fecha, CONCAT(@p99_marca, '-cita'));
SET @p99_cita_futura = (SELECT MAX(id) FROM citas WHERE motivo = (CONCAT(@p99_marca, '-cita') COLLATE utf8mb4_unicode_ci));
SELECT IF(COUNT(*) = 1, 'OK', 'FALLO') AS cita_creada
FROM citas WHERE id = @p99_cita_futura AND estado = 'Programada';

SELECT '01B - RECHAZO esperado: La fecha de la cita debe ser futura' AS prueba;
CALL sp_registrar_cita(@p99_mascota, @p99_vet, @p99_servicio, NOW() - INTERVAL 1 DAY, CONCAT(@p99_marca, '-pasada'));
SELECT '01C - RECHAZO esperado: Existe una cita que se empalma con el horario' AS prueba;
CALL sp_registrar_cita(@p99_mascota, @p99_vet, @p99_servicio, @p99_fecha, CONCAT(@p99_marca, '-empalme'));
SELECT '01D - RECHAZO esperado: El veterinario no existe o esta inactivo' AS prueba;
CALL sp_registrar_cita(@p99_mascota, 0, @p99_servicio, @p99_fecha + INTERVAL 1 DAY, CONCAT(@p99_marca, '-vet'));
SELECT '01E - RECHAZO esperado: La mascota no existe' AS prueba;
CALL sp_registrar_cita(0, @p99_vet, @p99_servicio, @p99_fecha + INTERVAL 1 DAY, CONCAT(@p99_marca, '-mascota'));
SELECT '01F - RECHAZO esperado: El servicio no existe o no esta disponible' AS prueba;
CALL sp_registrar_cita(@p99_mascota, @p99_vet, 0, @p99_fecha + INTERVAL 1 DAY, CONCAT(@p99_marca, '-servicio'));
SELECT IF(COUNT(*) = 1, 'OK', 'FALLO') AS solo_cita_valida
FROM citas WHERE LEFT(motivo, CHAR_LENGTH(@p99_marca)) = (@p99_marca COLLATE utf8mb4_unicode_ci);

-- 02: sp_historial_mascota: historial existente y mascota inexistente.
SELECT '02A - Historial de mascota existente (incluye la cita de prueba)' AS prueba;
CALL sp_historial_mascota(@p99_mascota);
SELECT '02B - RECHAZO esperado: La mascota no existe' AS prueba;
CALL sp_historial_mascota(0);

-- 03: sp_registrar_consulta: fixture propia en el pasado para no atender una cita futura.
-- Esta cita se inserta directamente solo para preparar el escenario de prueba.
INSERT INTO citas (mascota_id, veterinario_id, servicio_id, fecha_hora, estado, motivo)
SELECT @p99_mascota, @p99_vet, @p99_servicio, NOW() - INTERVAL 1 DAY, 'Confirmada', CONCAT(@p99_marca, '-clinica')
WHERE @p99_mascota IS NOT NULL AND @p99_vet IS NOT NULL AND @p99_servicio IS NOT NULL;
SET @p99_cita_clinica = (SELECT MAX(id) FROM citas WHERE motivo = (CONCAT(@p99_marca, '-clinica') COLLATE utf8mb4_unicode_ci));
SELECT '03A - RECHAZO esperado: La cita no existe' AS prueba;
CALL sp_registrar_consulta(0, @p99_vet, 'Prueba', NULL, NULL);
SELECT '03B - RECHAZO esperado: La cita no pertenece al veterinario' AS prueba;
CALL sp_registrar_consulta(@p99_cita_clinica, @p99_vet + 1, 'Prueba', NULL, NULL);
SELECT '03C - RECHAZO esperado: Registra al menos un dato clinico' AS prueba;
CALL sp_registrar_consulta(@p99_cita_clinica, @p99_vet, '', '', '');
UPDATE citas SET estado = 'Cancelada' WHERE id = @p99_cita_clinica AND motivo = (CONCAT(@p99_marca, '-clinica') COLLATE utf8mb4_unicode_ci);
SELECT '03D - RECHAZO esperado: La cita no puede ser atendida' AS prueba;
CALL sp_registrar_consulta(@p99_cita_clinica, @p99_vet, 'Prueba', NULL, NULL);
UPDATE citas SET estado = 'Confirmada' WHERE id = @p99_cita_clinica AND motivo = (CONCAT(@p99_marca, '-clinica') COLLATE utf8mb4_unicode_ci);
SELECT IF((SELECT COUNT(*) FROM consultas WHERE cita_id = @p99_cita_clinica) = 0 AND
          (SELECT estado FROM citas WHERE id = @p99_cita_clinica) = 'Confirmada', 'OK', 'FALLO') AS rechazos_sin_consulta;

-- 04: transaccion de consulta: provocar un fallo DESPUES del INSERT,
-- cuando la rutina intenta actualizar la cita. El disparador de prueba
-- solo afecta esta cita y esta sesion. Se elimina al terminar el escenario.
DROP TRIGGER IF EXISTS trg_99_pruebas_fallo_consulta;
DELIMITER //
CREATE TRIGGER trg_99_pruebas_fallo_consulta
BEFORE UPDATE ON citas FOR EACH ROW
BEGIN
    IF COALESCE(@p99_forzar_fallo, 0) = 1
       AND OLD.id = @p99_cita_clinica
       AND NEW.estado = 'Atendida' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'PRUEBA99: fallo controlado al actualizar la cita';
    END IF;
END//
DELIMITER ;
SET @p99_forzar_fallo = 1;
SELECT '04A - RECHAZO esperado: PRUEBA99: fallo controlado al actualizar la cita' AS prueba;
CALL sp_registrar_consulta(@p99_cita_clinica, @p99_vet, 'Prueba de rollback', NULL, NULL);
SET @p99_forzar_fallo = 0;
SELECT (SELECT COUNT(*) FROM consultas WHERE cita_id = @p99_cita_clinica) AS consultas_despues_del_fallo,
       (SELECT estado FROM citas WHERE id = @p99_cita_clinica) AS estado_despues_del_fallo,
       IF((SELECT COUNT(*) FROM consultas WHERE cita_id = @p99_cita_clinica) = 0 AND
          (SELECT estado FROM citas WHERE id = @p99_cita_clinica) = 'Confirmada', 'OK', 'FALLO') AS rollback_consulta;
DROP TRIGGER IF EXISTS trg_99_pruebas_fallo_consulta;

SELECT '04B - Consulta valida y COMMIT de ambas tablas' AS prueba;
CALL sp_registrar_consulta(@p99_cita_clinica, @p99_vet, 'Sintomas de prueba', 'Observacion de prueba', 'Tratamiento de prueba');
SELECT (SELECT COUNT(*) FROM consultas WHERE cita_id = @p99_cita_clinica) AS consultas,
       (SELECT estado FROM citas WHERE id = @p99_cita_clinica) AS estado,
       IF((SELECT COUNT(*) FROM consultas WHERE cita_id = @p99_cita_clinica) = 1 AND
          (SELECT estado FROM citas WHERE id = @p99_cita_clinica) = 'Atendida', 'OK', 'FALLO') AS commit_consulta;
SELECT '04C - RECHAZO esperado: La cita ya tiene una consulta registrada' AS prueba;
CALL sp_registrar_consulta(@p99_cita_clinica, @p99_vet, 'Duplicada', NULL, NULL);
SELECT IF(COUNT(*) = 1, 'OK', 'FALLO') AS consulta_no_duplicada FROM consultas WHERE cita_id = @p99_cita_clinica;

-- 05: fn_total_pagado_cliente: comparar resultado con suma independiente.
SELECT '05A - Funcion: cliente valido' AS prueba;
SET @p99_total = fn_total_pagado_cliente(@p99_cliente);
SET @p99_esperado = (SELECT COALESCE(SUM(monto), 0.00) FROM v_pagos_detalle WHERE cliente_id = @p99_cliente AND estado_pago = 'Pagado');
SELECT @p99_total AS total_funcion, @p99_esperado AS total_vista, IF(@p99_total = @p99_esperado, 'OK', 'FALLO') AS comparacion;
SELECT '05B - RECHAZO esperado: El cliente no existe' AS prueba;

DELIMITER //

DROP PROCEDURE IF EXISTS sp_prueba_cliente_inexistente//

CREATE PROCEDURE sp_prueba_cliente_inexistente()
BEGIN
    DECLARE v_error BOOLEAN DEFAULT FALSE;
    DECLARE v_total DECIMAL(10,2) DEFAULT NULL;

    DECLARE CONTINUE HANDLER FOR SQLSTATE '45000'
        SET v_error = TRUE;

    SELECT fn_total_pagado_cliente(0) INTO v_total;

    IF v_error THEN
        SELECT 'OK - Se rechazo correctamente al cliente inexistente' AS resultado;
    ELSE
        SELECT 'FALLO - La funcion acepto al cliente inexistente' AS resultado;
    END IF;
END//

DELIMITER ;

CALL sp_prueba_cliente_inexistente();
DROP PROCEDURE sp_prueba_cliente_inexistente;

-- 06: validacion BEFORE INSERT de pagos, con SQL directo.
-- Todos los cambios de pagos y su auditoria se revierten juntos.
START TRANSACTION;
SELECT '06A - RECHAZO esperado: El monto del pago debe ser mayor a cero' AS prueba;
INSERT INTO pagos (cita_id, monto, metodo_pago, estado, referencia) VALUES (@p99_cita_clinica, 0, 'Efectivo', 'Pendiente', CONCAT(@p99_marca, '-monto'));
SELECT '06B - RECHAZO esperado: Estado inicial del pago no permitido' AS prueba;
INSERT INTO pagos (cita_id, monto, metodo_pago, estado, referencia) VALUES (@p99_cita_clinica, 125.00, 'Efectivo', 'Cancelado', CONCAT(@p99_marca, '-estado'));
SELECT '06C - RECHAZO esperado: Un pago marcado como Pagado debe tener fecha de pago' AS prueba;
INSERT INTO pagos (cita_id, monto, metodo_pago, estado, referencia) VALUES (@p99_cita_clinica, 125.00, 'Efectivo', 'Pagado', CONCAT(@p99_marca, '-sinfecha'));
SELECT '06D - RECHAZO esperado: Un pago pendiente no debe tener fecha de pago' AS prueba;
INSERT INTO pagos (cita_id, monto, metodo_pago, estado, fecha_pago, referencia) VALUES (@p99_cita_clinica, 125.00, 'Efectivo', 'Pendiente', NOW(), CONCAT(@p99_marca, '-confecha'));
SELECT IF(COUNT(*) = 0, 'OK', 'FALLO') AS inserciones_invalidas_ausentes FROM pagos WHERE cita_id = @p99_cita_clinica;

SELECT '06E - Insercion valida y auditoria AFTER INSERT' AS prueba;
INSERT INTO pagos (cita_id, monto, metodo_pago, estado, referencia) VALUES (@p99_cita_clinica, 125.00, 'Efectivo', 'Pendiente', CONCAT(@p99_marca, '-pago'));
SET @p99_pago = (SELECT MAX(id) FROM pagos WHERE referencia = (CONCAT(@p99_marca, '-pago') COLLATE utf8mb4_unicode_ci) AND cita_id = @p99_cita_clinica);
SELECT IF(COUNT(*) = 1, 'OK', 'FALLO') AS auditoria_insert
FROM bitacora_pagos WHERE pago_id = @p99_pago AND accion = 'INSERT' AND estado_anterior IS NULL AND estado_nuevo = 'Pendiente' AND monto = 125.00 AND usuario_bd = CONVERT(USER() USING utf8mb4) COLLATE utf8mb4_unicode_ci AND fecha_registro IS NOT NULL;
SELECT IF(fn_total_pagado_cliente(@p99_cliente) = @p99_total, 'OK', 'FALLO') AS pendiente_no_suma;

-- 07: validacion BEFORE UPDATE y auditoria AFTER UPDATE.
SELECT '07A - RECHAZO esperado: El monto del pago debe ser mayor a cero' AS prueba;
UPDATE pagos SET monto = -1 WHERE id = @p99_pago;
SELECT '07B - RECHAZO esperado: El pago debe conservar su fecha de pago' AS prueba;
UPDATE pagos SET estado = 'Pagado', fecha_pago = NULL WHERE id = @p99_pago;
SELECT '07C - RECHAZO esperado: El pago no debe tener fecha de pago' AS prueba;
UPDATE pagos SET fecha_pago = NOW() WHERE id = @p99_pago;
SELECT IF(COUNT(*) = 1, 'OK', 'FALLO') AS pago_no_modificado FROM pagos WHERE id = @p99_pago AND monto = 125.00 AND estado = 'Pendiente' AND fecha_pago IS NULL;
SELECT IF(COUNT(*) = 1, 'OK', 'FALLO') AS rechazos_no_auditados FROM bitacora_pagos WHERE pago_id = @p99_pago;

SELECT '07D - Transicion valida Pendiente -> Pagado' AS prueba;
UPDATE pagos SET estado = 'Pagado', fecha_pago = NOW() WHERE id = @p99_pago;
SELECT IF(fn_total_pagado_cliente(@p99_cliente) = @p99_total + 125.00, 'OK', 'FALLO') AS pagado_suma_125;
SELECT IF(COUNT(*) = 1, 'OK', 'FALLO') AS auditoria_update
FROM bitacora_pagos WHERE pago_id = @p99_pago AND accion = 'UPDATE' AND estado_anterior = 'Pendiente' AND estado_nuevo = 'Pagado' AND monto = 125.00 AND usuario_bd = CONVERT(USER() USING utf8mb4) COLLATE utf8mb4_unicode_ci AND fecha_registro IS NOT NULL;
SELECT '07E - RECHAZO esperado: Cambio de estado del pago no permitido' AS prueba;
UPDATE pagos SET estado = 'Pendiente', fecha_pago = NULL WHERE id = @p99_pago;
SELECT IF(COUNT(*) = 1, 'OK', 'FALLO') AS pago_sigue_pagado FROM pagos WHERE id = @p99_pago AND estado = 'Pagado' AND fecha_pago IS NOT NULL;
SELECT IF(COUNT(*) = 2, 'OK', 'FALLO') AS cambio_rechazado_sin_auditoria FROM bitacora_pagos WHERE pago_id = @p99_pago;

SELECT '07F - Transicion valida Pagado -> Reembolsado' AS prueba;
UPDATE pagos SET estado = 'Reembolsado' WHERE id = @p99_pago;
SELECT IF(fn_total_pagado_cliente(@p99_cliente) = @p99_total, 'OK', 'FALLO') AS reembolsado_no_suma;
SELECT IF(COUNT(*) = 1, 'OK', 'FALLO') AS auditoria_reembolso FROM bitacora_pagos WHERE pago_id = @p99_pago AND accion = 'UPDATE' AND estado_anterior = 'Pagado' AND estado_nuevo = 'Reembolsado';
SELECT id, pago_id, accion, estado_anterior, estado_nuevo, monto, usuario_bd, fecha_registro
FROM bitacora_pagos WHERE pago_id = @p99_pago ORDER BY id;

-- 08: reversibilidad de pagos y auditoria.
SELECT '08 - ROLLBACK de pago y bitacora' AS prueba;
ROLLBACK;
SELECT (SELECT COUNT(*) FROM pagos WHERE id = @p99_pago) AS pagos_despues,
       (SELECT COUNT(*) FROM bitacora_pagos WHERE pago_id = @p99_pago) AS auditoria_despues,
       IF(@p99_pago IS NOT NULL AND (SELECT COUNT(*) FROM pagos WHERE id = @p99_pago) = 0 AND
          (SELECT COUNT(*) FROM bitacora_pagos WHERE pago_id = @p99_pago) = 0 AND
          fn_total_pagado_cliente(@p99_cliente) = @p99_total, 'OK', 'FALLO') AS rollback_pagos;

-- 09: limpieza de las citas/consultas confirmadas por las rutinas.
-- No se eliminan registros ajenos a la marca unica de esta ejecucion.
SELECT '09 - Limpieza de registros propios de las pruebas' AS prueba;
START TRANSACTION;
DELETE co FROM consultas co INNER JOIN citas c ON c.id = co.cita_id
WHERE LEFT(c.motivo, CHAR_LENGTH(@p99_marca)) = (@p99_marca COLLATE utf8mb4_unicode_ci);
DELETE FROM citas WHERE LEFT(motivo, CHAR_LENGTH(@p99_marca)) = (@p99_marca COLLATE utf8mb4_unicode_ci);
COMMIT;
SELECT COUNT(*) AS citas_de_prueba_restantes, IF(COUNT(*) = 0, 'OK', 'FALLO') AS limpieza
FROM citas WHERE LEFT(motivo, CHAR_LENGTH(@p99_marca)) = (@p99_marca COLLATE utf8mb4_unicode_ci);
SELECT COUNT(*) AS disparador_de_prueba_restante, IF(COUNT(*) = 0, 'OK', 'FALLO') AS limpieza_disparador
FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = 'trg_99_pruebas_fallo_consulta';
SELECT 'FIN DE PRUEBAS: revisar los rechazos esperados y todos los indicadores OK' AS resultado;
