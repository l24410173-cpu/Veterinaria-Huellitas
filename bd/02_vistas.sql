USE veterinaria_huellitas;

CREATE OR REPLACE VIEW v_citas_detalle AS
SELECT c.id AS cita_id,c.fecha_hora,c.estado,c.motivo,m.nombre AS mascota,m.especie,
       u.nombre AS propietario,u.correo AS correo_propietario,uv.nombre AS veterinario,
       s.nombre AS servicio,s.precio,c.mascota_id,c.veterinario_id,c.servicio_id,cl.id AS cliente_id
FROM citas c JOIN mascotas m ON m.id=c.mascota_id
JOIN clientes cl ON cl.id=m.cliente_id JOIN usuarios u ON u.id=cl.usuario_id
JOIN veterinarios v ON v.id=c.veterinario_id JOIN usuarios uv ON uv.id=v.usuario_id
JOIN servicios s ON s.id=c.servicio_id;

CREATE OR REPLACE VIEW v_consultas_detalle AS
SELECT co.id AS consulta_id,co.fecha_consulta,co.sintomas,co.observaciones,co.tratamiento,
       c.id AS cita_id,m.nombre AS mascota,u.nombre AS propietario,uv.nombre AS veterinario,
       COALESCE((SELECT GROUP_CONCAT(d.nombre ORDER BY d.nombre SEPARATOR ', ')
                 FROM consulta_diagnostico cd JOIN diagnosticos d ON d.id=cd.diagnostico_id
                 WHERE cd.consulta_id=co.id),'Sin diagnóstico registrado') AS diagnosticos,
       c.mascota_id,c.veterinario_id,c.servicio_id,cl.id AS cliente_id,s.nombre AS servicio,m.especie
FROM consultas co JOIN citas c ON c.id=co.cita_id JOIN mascotas m ON m.id=c.mascota_id
JOIN clientes cl ON cl.id=m.cliente_id JOIN usuarios u ON u.id=cl.usuario_id
JOIN veterinarios v ON v.id=c.veterinario_id JOIN usuarios uv ON uv.id=v.usuario_id
JOIN servicios s ON s.id=c.servicio_id;

-- Una fila por atención; el reporte cuenta también las mascotas distintas.
CREATE OR REPLACE VIEW v_mascotas_atendidas AS
SELECT consulta_id,fecha_consulta,cita_id,mascota_id,mascota,especie,propietario,
       veterinario_id,veterinario,servicio_id,servicio
FROM v_consultas_detalle;

CREATE OR REPLACE VIEW v_pagos_detalle AS
SELECT p.id AS pago_id,p.monto,p.metodo_pago,p.estado AS estado_pago,p.fecha_pago,p.referencia,
       c.id AS cita_id,c.fecha_hora,m.nombre AS mascota,u.nombre AS propietario,s.nombre AS servicio,
       cl.id AS cliente_id,c.servicio_id,c.mascota_id
FROM pagos p JOIN citas c ON c.id=p.cita_id JOIN mascotas m ON m.id=c.mascota_id
JOIN clientes cl ON cl.id=m.cliente_id JOIN usuarios u ON u.id=cl.usuario_id
JOIN servicios s ON s.id=c.servicio_id;
