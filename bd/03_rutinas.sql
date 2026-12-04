USE veterinaria_huellitas;

DROP PROCEDURE IF EXISTS sp_registrar_cita;
DROP PROCEDURE IF EXISTS sp_historial_mascota;
DROP FUNCTION IF EXISTS fn_total_pagado_cliente;

DELIMITER //

CREATE PROCEDURE sp_registrar_cita(
    IN p_mascota_id INT UNSIGNED,
    IN p_veterinario_id INT UNSIGNED,
    IN p_servicio_id INT UNSIGNED,
    IN p_fecha_hora DATETIME,
    IN p_motivo TEXT
)
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM mascotas WHERE id = p_mascota_id
    ) THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'La mascota no existe';
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM veterinarios
        WHERE id = p_veterinario_id AND activo = 1
    ) THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'El veterinario no existe o esta inactivo';
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM servicios
        WHERE id = p_servicio_id AND activo = 1
    ) THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'El servicio no existe o esta inactivo';
    END IF;

    IF p_fecha_hora IS NULL OR p_fecha_hora <= NOW() THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'La fecha de la cita debe ser futura';
    END IF;

    INSERT INTO citas (
        mascota_id,
        veterinario_id,
        servicio_id,
        fecha_hora,
        estado,
        motivo
    )
    VALUES (
        p_mascota_id,
        p_veterinario_id,
        p_servicio_id,
        p_fecha_hora,
        'Programada',
        p_motivo
    );

    SELECT LAST_INSERT_ID() AS cita_registrada;
END//

CREATE PROCEDURE sp_historial_mascota(
    IN p_mascota_id INT UNSIGNED
)
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM mascotas WHERE id = p_mascota_id
    ) THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'La mascota no existe';
    END IF;

    SELECT
        m.id AS mascota_id,
        m.nombre AS mascota,
        c.id AS cita_id,
        co.id AS consulta_id,
        co.fecha_consulta,
        co.sintomas,
        co.observaciones,
        co.tratamiento,
        GROUP_CONCAT(
            DISTINCT d.nombre
            ORDER BY d.nombre
            SEPARATOR ', '
        ) AS diagnosticos
    FROM mascotas m
    INNER JOIN citas c
        ON c.mascota_id = m.id
    LEFT JOIN consultas co
        ON co.cita_id = c.id
    LEFT JOIN consulta_diagnostico cd
        ON cd.consulta_id = co.id
    LEFT JOIN diagnosticos d
        ON d.id = cd.diagnostico_id
    WHERE m.id = p_mascota_id
    GROUP BY
        m.id, m.nombre, c.id, co.id,
        co.fecha_consulta, co.sintomas,
        co.observaciones, co.tratamiento
    ORDER BY c.fecha_hora DESC;
END//

CREATE FUNCTION fn_total_pagado_cliente(
    p_cliente_id INT UNSIGNED
)
RETURNS DECIMAL(10,2)
READS SQL DATA
BEGIN
    DECLARE v_total DECIMAL(10,2) DEFAULT 0.00;

    SELECT COALESCE(SUM(p.monto), 0.00)
    INTO v_total
    FROM pagos p
    INNER JOIN citas c ON c.id = p.cita_id
    INNER JOIN mascotas m ON m.id = c.mascota_id
    WHERE m.cliente_id = p_cliente_id
      AND p.estado = 'Pagado';

    RETURN v_total;
END//

DELIMITER ;