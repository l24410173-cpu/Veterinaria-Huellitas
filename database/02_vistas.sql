USE veterinaria_huellitas;

CREATE OR REPLACE VIEW v_citas_detalle AS
SELECT
    c.id AS cita_id,
    c.fecha_hora,
    c.estado,
    c.motivo,
    m.nombre AS mascota,
    m.especie,
    u.nombre AS propietario,
    u.correo AS correo_propietario,
    uv.nombre AS veterinario,
    s.nombre AS servicio,
    s.precio
FROM citas c
INNER JOIN mascotas m ON m.id = c.mascota_id
INNER JOIN clientes cl ON cl.id = m.cliente_id
INNER JOIN usuarios u ON u.id = cl.usuario_id
INNER JOIN veterinarios v ON v.id = c.veterinario_id
INNER JOIN usuarios uv ON uv.id = v.usuario_id
INNER JOIN servicios s ON s.id = c.servicio_id;

CREATE OR REPLACE VIEW v_consultas_detalle AS
SELECT
    co.id AS consulta_id,
    co.fecha_consulta,
    co.sintomas,
    co.observaciones,
    co.tratamiento,
    c.id AS cita_id,
    m.nombre AS mascota,
    u.nombre AS propietario,
    uv.nombre AS veterinario,
    COALESCE(
        (
            SELECT GROUP_CONCAT(d.nombre ORDER BY d.nombre SEPARATOR ', ')
            FROM consulta_diagnostico cd
            INNER JOIN diagnosticos d ON d.id = cd.diagnostico_id
            WHERE cd.consulta_id = co.id
        ),
        'Sin diagnóstico registrado'
    ) AS diagnosticos
FROM consultas co
INNER JOIN citas c ON c.id = co.cita_id
INNER JOIN mascotas m ON m.id = c.mascota_id
INNER JOIN clientes cl ON cl.id = m.cliente_id
INNER JOIN usuarios u ON u.id = cl.usuario_id
INNER JOIN veterinarios v ON v.id = c.veterinario_id
INNER JOIN usuarios uv ON uv.id = v.usuario_id;

CREATE OR REPLACE VIEW v_pagos_detalle AS
SELECT
    p.id AS pago_id,
    p.monto,
    p.metodo_pago,
    p.estado AS estado_pago,
    p.fecha_pago,
    p.referencia,
    c.id AS cita_id,
    c.fecha_hora,
    m.nombre AS mascota,
    u.nombre AS propietario,
    s.nombre AS servicio
FROM pagos p
INNER JOIN citas c ON c.id = p.cita_id
INNER JOIN mascotas m ON m.id = c.mascota_id
INNER JOIN clientes cl ON cl.id = m.cliente_id
INNER JOIN usuarios u ON u.id = cl.usuario_id
INNER JOIN servicios s ON s.id = c.servicio_id;