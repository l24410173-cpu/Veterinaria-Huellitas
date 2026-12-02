USE veterinaria_huellitas;

-- Rol para consultar la informacion de la veterinaria
CREATE ROLE IF NOT EXISTS 'rol_huellitas_lectura'@'%';

-- Rol para realizar operaciones sobre los registros
CREATE ROLE IF NOT EXISTS 'rol_huellitas_operacion'@'%';

-- Permisos de lectura sobre las tablas y vistas
GRANT SELECT ON veterinaria_huellitas.*
TO 'rol_huellitas_lectura'@'%';

-- Permisos para insertar, modificar y eliminar registros
GRANT INSERT, UPDATE, DELETE ON veterinaria_huellitas.*
TO 'rol_huellitas_operacion'@'%';

-- Permiso para ejecutar procedimientos y funciones almacenadas
GRANT EXECUTE ON veterinaria_huellitas.*
TO 'rol_huellitas_operacion'@'%';
