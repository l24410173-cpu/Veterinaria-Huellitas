USE veterinaria_huellitas;

-- Recrear exclusivamente las cuentas y roles de este proyecto.
DROP USER IF EXISTS 'huellitas_app'@'127.0.0.1';
DROP USER IF EXISTS 'huellitas_app'@'localhost';
DROP ROLE IF EXISTS
    'rol_huellitas_lectura'@'%',
    'rol_huellitas_operacion'@'%',
    'rol_huellitas_app'@'%';

CREATE ROLE 'rol_huellitas_app'@'%';

-- Permisos necesarios para los modulos actualmente implementados.
GRANT SELECT, INSERT, UPDATE ON veterinaria_huellitas.usuarios TO 'rol_huellitas_app'@'%';
GRANT SELECT, INSERT, UPDATE ON veterinaria_huellitas.clientes TO 'rol_huellitas_app'@'%';
GRANT SELECT, INSERT, UPDATE ON veterinaria_huellitas.veterinarios TO 'rol_huellitas_app'@'%';
GRANT SELECT, INSERT ON veterinaria_huellitas.mascotas TO 'rol_huellitas_app'@'%';
GRANT SELECT, INSERT, UPDATE ON veterinaria_huellitas.servicios TO 'rol_huellitas_app'@'%';
GRANT SELECT, UPDATE ON veterinaria_huellitas.citas TO 'rol_huellitas_app'@'%';
GRANT SELECT ON veterinaria_huellitas.consultas TO 'rol_huellitas_app'@'%';
GRANT SELECT, INSERT, UPDATE ON veterinaria_huellitas.diagnosticos TO 'rol_huellitas_app'@'%';
GRANT SELECT, INSERT ON veterinaria_huellitas.consulta_diagnostico TO 'rol_huellitas_app'@'%';
GRANT SELECT, INSERT, UPDATE ON veterinaria_huellitas.medicamentos TO 'rol_huellitas_app'@'%';
GRANT SELECT, INSERT ON veterinaria_huellitas.recetas TO 'rol_huellitas_app'@'%';
GRANT SELECT, INSERT ON veterinaria_huellitas.detalle_receta TO 'rol_huellitas_app'@'%';
GRANT SELECT, INSERT, UPDATE ON veterinaria_huellitas.pagos TO 'rol_huellitas_app'@'%';

-- Las rutinas se ejecutan con los permisos de su definidor.
GRANT EXECUTE ON PROCEDURE veterinaria_huellitas.sp_registrar_cita TO 'rol_huellitas_app'@'%';
GRANT EXECUTE ON PROCEDURE veterinaria_huellitas.sp_registrar_consulta TO 'rol_huellitas_app'@'%';

-- La contrasena se genera durante la instalacion: no se almacena en Git.
CREATE USER 'huellitas_app'@'127.0.0.1' IDENTIFIED BY RANDOM PASSWORD;
GRANT 'rol_huellitas_app'@'%' TO 'huellitas_app'@'127.0.0.1';
SET DEFAULT ROLE 'rol_huellitas_app'@'%' TO 'huellitas_app'@'127.0.0.1';
GRANT EXECUTE ON FUNCTION veterinaria_huellitas.fn_total_pagado_cliente
TO 'huellitas_app'@'127.0.0.1';

-- Permisos de lectura para los reportes.
GRANT SELECT ON veterinaria_huellitas.v_citas_detalle
TO 'rol_huellitas_app'@'%';

GRANT SELECT ON veterinaria_huellitas.v_consultas_detalle
TO 'rol_huellitas_app'@'%';

GRANT SELECT ON veterinaria_huellitas.v_pagos_detalle
TO 'rol_huellitas_app'@'%';

GRANT EXECUTE ON FUNCTION veterinaria_huellitas.fn_total_pagado_cliente
TO 'rol_huellitas_app'@'%';

GRANT EXECUTE ON PROCEDURE veterinaria_huellitas.sp_historial_mascota
TO 'rol_huellitas_app'@'%';

GRANT UPDATE (nombre, especie, raza, fecha_nacimiento, peso, sexo, notas)
ON veterinaria_huellitas.mascotas
TO 'rol_huellitas_app'@'%';

GRANT SELECT ON veterinaria_huellitas.v_mascotas_atendidas
TO 'rol_huellitas_app'@'%';