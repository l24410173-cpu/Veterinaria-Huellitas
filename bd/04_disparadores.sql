USE veterinaria_huellitas;

-- La tabla bitacora_pagos se define en 01_esquema.sql.
DROP TRIGGER IF EXISTS trg_pagos_validar_insert;
DROP TRIGGER IF EXISTS trg_pagos_validar_update;
DROP TRIGGER IF EXISTS trg_pagos_auditoria_insert;
DROP TRIGGER IF EXISTS trg_pagos_auditoria_update;

DELIMITER //

CREATE TRIGGER trg_pagos_validar_insert
BEFORE INSERT ON pagos
FOR EACH ROW
BEGIN
    IF NEW.monto <= 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'El monto del pago debe ser mayor a cero';
    END IF;
    IF NEW.estado NOT IN ('Pendiente', 'Pagado') THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Estado inicial del pago no permitido';
    END IF;
    IF NEW.estado = 'Pagado' AND NEW.fecha_pago IS NULL THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Un pago marcado como Pagado debe tener fecha de pago';
    END IF;
    IF NEW.estado = 'Pendiente' AND NEW.fecha_pago IS NOT NULL THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Un pago pendiente no debe tener fecha de pago';
    END IF;
END//

CREATE TRIGGER trg_pagos_validar_update
BEFORE UPDATE ON pagos
FOR EACH ROW
BEGIN
    IF NEW.monto <= 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'El monto del pago debe ser mayor a cero';
    END IF;
    IF OLD.estado <> NEW.estado AND NOT (
        (OLD.estado = 'Pendiente' AND NEW.estado IN ('Pagado', 'Cancelado'))
        OR (OLD.estado = 'Pagado' AND NEW.estado = 'Reembolsado')
    ) THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Cambio de estado del pago no permitido';
    END IF;
    IF NEW.estado IN ('Pagado', 'Reembolsado') AND NEW.fecha_pago IS NULL THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'El pago debe conservar su fecha de pago';
    END IF;
    IF NEW.estado IN ('Pendiente', 'Cancelado') AND NEW.fecha_pago IS NOT NULL THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'El pago no debe tener fecha de pago';
    END IF;
END//

CREATE TRIGGER trg_pagos_auditoria_insert
AFTER INSERT ON pagos
FOR EACH ROW
BEGIN
    INSERT INTO bitacora_pagos (
        pago_id, accion, estado_anterior, estado_nuevo, monto, usuario_bd
    ) VALUES (NEW.id, 'INSERT', NULL, NEW.estado, NEW.monto, USER());
END//

CREATE TRIGGER trg_pagos_auditoria_update
AFTER UPDATE ON pagos
FOR EACH ROW
BEGIN
    INSERT INTO bitacora_pagos (
        pago_id, accion, estado_anterior, estado_nuevo, monto, usuario_bd
    ) VALUES (NEW.id, 'UPDATE', OLD.estado, NEW.estado, NEW.monto, USER());
END//

DELIMITER ;
