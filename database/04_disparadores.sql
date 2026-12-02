USE veterinaria_huellitas;

CREATE TABLE IF NOT EXISTS bitacora_pagos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pago_id INT UNSIGNED NOT NULL,
    accion VARCHAR(20) NOT NULL,
    estado_anterior VARCHAR(30) DEFAULT NULL,
    estado_nuevo VARCHAR(30) DEFAULT NULL,
    monto DECIMAL(10,2) NOT NULL,
    usuario_bd VARCHAR(100) NOT NULL,
    fecha_registro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

DROP TRIGGER IF EXISTS trg_pagos_validar_insert;
DROP TRIGGER IF EXISTS trg_pagos_validar_update;
DROP TRIGGER IF EXISTS trg_pagos_auditoria_insert;
DROP TRIGGER IF EXISTS trg_pagos_auditoria_update;

DELIMITER //

CREATE TRIGGER trg_pagos_validar_insert
BEFORE INSERT ON pagos
FOR EACH ROW
BEGIN
    IF NEW.estado = 'Pagado' AND NEW.fecha_pago IS NULL THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Un pago marcado como Pagado debe tener fecha de pago';
    END IF;
END//

CREATE TRIGGER trg_pagos_validar_update
BEFORE UPDATE ON pagos
FOR EACH ROW
BEGIN
    IF NEW.estado = 'Pagado' AND NEW.fecha_pago IS NULL THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Un pago marcado como Pagado debe tener fecha de pago';
    END IF;
END//

CREATE TRIGGER trg_pagos_auditoria_insert
AFTER INSERT ON pagos
FOR EACH ROW
BEGIN
    INSERT INTO bitacora_pagos (
        pago_id,
        accion,
        estado_anterior,
        estado_nuevo,
        monto,
        usuario_bd
    )
    VALUES (
        NEW.id,
        'INSERT',
        NULL,
        NEW.estado,
        NEW.monto,
        USER()
    );
END//

CREATE TRIGGER trg_pagos_auditoria_update
AFTER UPDATE ON pagos
FOR EACH ROW
BEGIN
    INSERT INTO bitacora_pagos (
        pago_id,
        accion,
        estado_anterior,
        estado_nuevo,
        monto,
        usuario_bd
    )
    VALUES (
        NEW.id,
        'UPDATE',
        OLD.estado,
        NEW.estado,
        NEW.monto,
        USER()
    );
END//

DELIMITER ;