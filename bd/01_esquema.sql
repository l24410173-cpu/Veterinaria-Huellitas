DROP DATABASE IF EXISTS veterinaria_huellitas;
CREATE DATABASE IF NOT EXISTS veterinaria_huellitas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE veterinaria_huellitas;
SET NAMES utf8mb4;
CREATE TABLE usuarios (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nombre VARCHAR(120) NOT NULL,
 correo VARCHAR(190) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 rol ENUM('administrador','cliente','veterinario') NOT NULL,
 activo TINYINT(1) NOT NULL DEFAULT 1,
 creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE clientes (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 usuario_id INT UNSIGNED NOT NULL UNIQUE,
 telefono VARCHAR(25),
 direccion VARCHAR(180),
 ciudad VARCHAR(100),
 CONSTRAINT fk_clientes_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB;
CREATE TABLE veterinarios (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 usuario_id INT UNSIGNED NOT NULL UNIQUE,
 cedula_profesional VARCHAR(60) NOT NULL UNIQUE,
 especialidad VARCHAR(120),
 telefono VARCHAR(25),
 activo TINYINT(1) NOT NULL DEFAULT 1,
 CONSTRAINT fk_veterinarios_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB;
CREATE TABLE mascotas (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 cliente_id INT UNSIGNED NOT NULL,
 nombre VARCHAR(100) NOT NULL,
 especie VARCHAR(50) NOT NULL,
 raza VARCHAR(100),
 fecha_nacimiento DATE,
 peso DECIMAL(6,2),
 sexo ENUM('Macho','Hembra','No especificado') NOT NULL DEFAULT 'No especificado',
 notas TEXT,
 CONSTRAINT fk_mascotas_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id)
) ENGINE=InnoDB;
CREATE TABLE servicios (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nombre VARCHAR(120) NOT NULL UNIQUE,
 descripcion TEXT,
 precio DECIMAL(10,2) NOT NULL DEFAULT 0 CHECK (precio >= 0),
 duracion_minutos SMALLINT UNSIGNED NOT NULL DEFAULT 30,
 activo TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;
CREATE TABLE citas (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 mascota_id INT UNSIGNED NOT NULL,
 veterinario_id INT UNSIGNED NOT NULL,
 servicio_id INT UNSIGNED NOT NULL,
 fecha_hora DATETIME NOT NULL,
 estado ENUM('Programada','Confirmada','En atención','Atendida','Cancelada','No asistió') NOT NULL DEFAULT 'Programada',
 motivo TEXT,
 creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_citas_mascota FOREIGN KEY (mascota_id) REFERENCES mascotas(id),
 CONSTRAINT fk_citas_veterinario FOREIGN KEY (veterinario_id) REFERENCES veterinarios(id),
 CONSTRAINT fk_citas_servicio FOREIGN KEY (servicio_id) REFERENCES servicios(id),
 INDEX idx_citas_fecha (fecha_hora), INDEX idx_citas_estado (estado)
) ENGINE=InnoDB;
CREATE TABLE consultas (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 cita_id INT UNSIGNED NOT NULL UNIQUE,
 sintomas TEXT,
 observaciones TEXT,
 tratamiento TEXT,
 fecha_consulta DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_consultas_cita FOREIGN KEY (cita_id) REFERENCES citas(id)
) ENGINE=InnoDB;
CREATE TABLE diagnosticos (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nombre VARCHAR(150) NOT NULL UNIQUE,
 descripcion TEXT
) ENGINE=InnoDB;
CREATE TABLE consulta_diagnostico (
 consulta_id INT UNSIGNED NOT NULL,
 diagnostico_id INT UNSIGNED NOT NULL,
 notas TEXT,
 PRIMARY KEY (consulta_id, diagnostico_id),
 CONSTRAINT fk_cd_consulta FOREIGN KEY (consulta_id) REFERENCES consultas(id),
 CONSTRAINT fk_cd_diagnostico FOREIGN KEY (diagnostico_id) REFERENCES diagnosticos(id)
) ENGINE=InnoDB;
CREATE TABLE medicamentos (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nombre VARCHAR(150) NOT NULL,
 presentacion VARCHAR(100),
 descripcion TEXT,
 activo TINYINT(1) NOT NULL DEFAULT 1,
 INDEX idx_medicamentos_nombre (nombre)
) ENGINE=InnoDB;
CREATE TABLE recetas (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 consulta_id INT UNSIGNED NOT NULL,
 fecha_emision DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 indicaciones_generales TEXT,
 CONSTRAINT fk_recetas_consulta FOREIGN KEY (consulta_id) REFERENCES consultas(id)
) ENGINE=InnoDB;
CREATE TABLE detalle_receta (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 receta_id INT UNSIGNED NOT NULL,
 medicamento_id INT UNSIGNED NOT NULL,
 dosis VARCHAR(100) NOT NULL,
 frecuencia VARCHAR(100) NOT NULL,
 duracion VARCHAR(100) NOT NULL,
 cantidad INT UNSIGNED NOT NULL DEFAULT 1,
 instrucciones TEXT,
 CONSTRAINT fk_detalle_receta_receta FOREIGN KEY (receta_id) REFERENCES recetas(id),
 CONSTRAINT fk_detalle_receta_medicamento FOREIGN KEY (medicamento_id) REFERENCES medicamentos(id)
) ENGINE=InnoDB;
CREATE TABLE pagos (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 cita_id INT UNSIGNED NOT NULL,
 monto DECIMAL(10,2) NOT NULL CHECK (monto > 0),
 metodo_pago ENUM('Efectivo','Tarjeta de crédito','Tarjeta de débito','Transferencia','Otro') NOT NULL,
 estado ENUM('Pendiente','Pagado','Cancelado','Reembolsado') NOT NULL DEFAULT 'Pendiente',
 fecha_pago DATETIME NULL,
 referencia VARCHAR(120),
 CONSTRAINT fk_pagos_cita FOREIGN KEY (cita_id) REFERENCES citas(id),
 INDEX idx_pagos_estado_fecha (estado, fecha_pago)
) ENGINE=InnoDB;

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