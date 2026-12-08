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
    DECLARE v_activo TINYINT DEFAULT NULL;
    DECLARE v_mascota INT UNSIGNED DEFAULT NULL;
    DECLARE v_duracion INT DEFAULT NULL;
    DECLARE v_cita_id INT UNSIGNED;
    DECLARE v_conflictos INT DEFAULT 0;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    IF p_fecha_hora IS NULL
       OR p_fecha_hora <= NOW() THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'La fecha de la cita debe ser futura';
    END IF;

    SELECT activo INTO v_activo
    FROM veterinarios
    WHERE id = p_veterinario_id
    FOR UPDATE;

    IF v_activo IS NULL OR v_activo = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'El veterinario no existe o esta inactivo';
    END IF;

    SELECT id INTO v_mascota
    FROM mascotas
    WHERE id = p_mascota_id
    FOR UPDATE;

    IF v_mascota IS NULL THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'La mascota no existe';
    END IF;

    SELECT duracion_minutos INTO v_duracion
    FROM servicios
    WHERE id = p_servicio_id AND activo = 1
    FOR SHARE;

    IF v_duracion IS NULL OR v_duracion <= 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'El servicio no existe o no esta disponible';
    END IF;

    SELECT COUNT(*) INTO v_conflictos
    FROM citas c
    INNER JOIN servicios s
        ON s.id = c.servicio_id
    WHERE (
        c.veterinario_id = p_veterinario_id
        OR c.mascota_id = p_mascota_id
    )
    AND c.estado NOT IN ('Cancelada', 'No asistió')
    AND c.fecha_hora <
        TIMESTAMPADD(MINUTE, v_duracion, p_fecha_hora)
    AND TIMESTAMPADD(
        MINUTE, s.duracion_minutos, c.fecha_hora
    ) > p_fecha_hora;

    IF v_conflictos > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Existe una cita que se empalma con el horario';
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

    SET v_cita_id = LAST_INSERT_ID();

    COMMIT;

    SELECT v_cita_id AS cita_registrada;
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
    DECLARE v_existe INT DEFAULT 0;

SELECT COUNT(*)
INTO v_existe
FROM clientes
WHERE id = p_cliente_id;

IF p_cliente_id IS NULL OR v_existe = 0 THEN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'El cliente no existe';
END IF;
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

DROP PROCEDURE IF EXISTS sp_registrar_consulta;

DELIMITER //

CREATE PROCEDURE sp_registrar_consulta(
    IN p_cita_id INT UNSIGNED,
    IN p_veterinario_id INT UNSIGNED,
    IN p_sintomas TEXT,
    IN p_observaciones TEXT,
    IN p_tratamiento TEXT
)
BEGIN
    DECLARE v_estado VARCHAR(30) DEFAULT NULL;
    DECLARE v_veterinario INT UNSIGNED;
    DECLARE v_consulta_id INT UNSIGNED;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    SELECT estado, veterinario_id
    INTO v_estado, v_veterinario
    FROM citas
    WHERE id = p_cita_id
    FOR UPDATE;

    IF v_estado IS NULL THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'La cita no existe';
    END IF;

    IF p_veterinario_id IS NULL OR (
        p_veterinario_id <> 0
        AND p_veterinario_id <> v_veterinario
    ) THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'La cita no pertenece al veterinario';
    END IF;

    IF v_estado IN ('Cancelada', 'No asistió') THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'La cita no puede ser atendida';
    END IF;

    IF EXISTS (
        SELECT 1 FROM consultas
        WHERE cita_id = p_cita_id
    ) THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'La cita ya tiene una consulta registrada';
    END IF;

    IF TRIM(COALESCE(p_sintomas, '')) = ''
       AND TRIM(COALESCE(p_observaciones, '')) = ''
       AND TRIM(COALESCE(p_tratamiento, '')) = '' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Registra al menos un dato clinico';
    END IF;

    INSERT INTO consultas (
        cita_id,
        sintomas,
        observaciones,
        tratamiento
    )
    VALUES (
        p_cita_id,
        p_sintomas,
        p_observaciones,
        p_tratamiento
    );

    SET v_consulta_id = LAST_INSERT_ID();

    UPDATE citas
    SET estado = 'Atendida'
    WHERE id = p_cita_id;

    COMMIT;

    SELECT v_consulta_id AS consulta_registrada;
END//

DELIMITER ;