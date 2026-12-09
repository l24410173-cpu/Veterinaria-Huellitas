# Manual técnico — Veterinaria Huellitas

**Proyecto:** Veterinaria Huellitas
**Base de datos:** `veterinaria_huellitas`
**Aplicación:** PHP con PDO
**Motor:** MySQL 8.0.16 o posterior

Este documento describe la versión del proyecto contenida en el repositorio. Los nombres de tablas, campos y objetos de base de datos corresponden a los scripts de la carpeta `bd/`.

---

## 1. Arquitectura

### 1.1 Diagrama de componentes

```mermaid
flowchart TD
    U[Usuario: administrador, cliente o veterinario]
    B[Navegador web]
    P[Aplicación PHP\nHTML, CSS y JavaScript]
    A[Autenticación y control de roles\nSesiones y CSRF]
    C[Database.php\nConexión PDO]
    E[codigo/.env\nParámetros locales]
    M[Servidor MySQL\nveterinaria_huellitas]
    V[Vistas, procedimientos, función\ny disparadores]
    R[reportes_pdf.php]
    PDF[pdf_huellitas.php\nGenerador PDF]
    D[Archivo PDF]

    U --> B --> P
    P --> A
    P --> C
    E --> C
    C --> M
    M --> V
    P --> R
    R --> C
    R --> PDF --> D
    D --> B
```

### 1.2 Descripción

- **Interfaz:** el navegador presenta las pantallas del sistema. La interfaz se desarrolla con HTML, CSS y JavaScript.
- **Aplicación:** PHP procesa el inicio de sesión, las solicitudes, las validaciones y las reglas de acceso por rol. El punto de entrada es `codigo/public/index.php`; los módulos se encuentran en archivos PHP dentro de `codigo/`.
- **Conexión:** `codigo/config/Database.php` centraliza la conexión PDO. Obtiene los parámetros de `codigo/.env`; el archivo no se versiona.
- **Base de datos:** MySQL almacena usuarios, clientes, veterinarios, mascotas, citas, atención clínica, recetas, pagos y bitácora. Las reglas de negocio que pertenecen a la base de datos se implementan con vistas, procedimientos, función y disparadores.
- **Reportes:** `codigo/reportes_pdf.php` consulta las vistas de MySQL con fechas y filtros. `codigo/pdf_huellitas.php` construye el documento PDF sin una biblioteca externa adicional.

Las consultas con valores variables utilizan PDO y parámetros preparados. Los nombres de vistas, columnas de fecha y filtros dinámicos de los reportes se seleccionan desde una configuración fija del programa, no directamente desde los valores enviados por el usuario.

---

## 2. Diccionario de datos

La base de datos contiene 14 tablas. Todas utilizan InnoDB. `PK` indica clave primaria, `FK` clave foránea, `UQ` valor único y `AI` autoincremental. Cuando no se indica `NOT NULL`, el campo permite `NULL`.

### 2.1 `usuarios`

Almacena las cuentas de acceso y el rol de cada persona.

| Campo | Tipo | Restricciones | Descripción |
|---|---|---|---|
| `id` | `INT UNSIGNED` | PK, AI | Identificador de la cuenta. |
| `nombre` | `VARCHAR(120)` | NOT NULL | Nombre visible del usuario. |
| `correo` | `VARCHAR(190)` | NOT NULL, UQ | Correo utilizado para iniciar sesión. |
| `password_hash` | `VARCHAR(255)` | NOT NULL | Hash de contraseña; no guarda la contraseña en texto plano. |
| `rol` | `ENUM('administrador','cliente','veterinario')` | NOT NULL | Rol de aplicación. |
| `activo` | `TINYINT(1)` | NOT NULL, DEFAULT 1 | Indica si la cuenta está habilitada. |
| `creado_en` | `TIMESTAMP` | NOT NULL, DEFAULT CURRENT_TIMESTAMP | Fecha y hora de creación. |

### 2.2 `clientes`

Guarda los datos de contacto asociados a una cuenta con rol cliente.

| Campo | Tipo | Restricciones | Descripción |
|---|---|---|---|
| `id` | `INT UNSIGNED` | PK, AI | Identificador del cliente. |
| `usuario_id` | `INT UNSIGNED` | NOT NULL, UQ, FK → `usuarios.id` | Cuenta de acceso del cliente. |
| `telefono` | `VARCHAR(25)` | NULL | Teléfono de contacto. |
| `direccion` | `VARCHAR(180)` | NULL | Domicilio. |
| `ciudad` | `VARCHAR(100)` | NULL | Ciudad de residencia. |

### 2.3 `veterinarios`

Contiene la información profesional de cada veterinario.

| Campo | Tipo | Restricciones | Descripción |
|---|---|---|---|
| `id` | `INT UNSIGNED` | PK, AI | Identificador del veterinario. |
| `usuario_id` | `INT UNSIGNED` | NOT NULL, UQ, FK → `usuarios.id` | Cuenta de acceso relacionada. |
| `cedula_profesional` | `VARCHAR(60)` | NOT NULL, UQ | Cédula profesional. |
| `especialidad` | `VARCHAR(120)` | NULL | Especialidad profesional. |
| `telefono` | `VARCHAR(25)` | NULL | Teléfono de contacto. |
| `activo` | `TINYINT(1)` | NOT NULL, DEFAULT 1 | Disponibilidad del perfil. |

### 2.4 `mascotas`

Registra las mascotas y el cliente propietario.

| Campo | Tipo | Restricciones | Descripción |
|---|---|---|---|
| `id` | `INT UNSIGNED` | PK, AI | Identificador de la mascota. |
| `cliente_id` | `INT UNSIGNED` | NOT NULL, FK → `clientes.id` | Cliente propietario. |
| `nombre` | `VARCHAR(100)` | NOT NULL | Nombre de la mascota. |
| `especie` | `VARCHAR(50)` | NOT NULL | Especie. |
| `raza` | `VARCHAR(100)` | NULL | Raza. |
| `fecha_nacimiento` | `DATE` | NULL | Fecha de nacimiento. |
| `peso` | `DECIMAL(6,2)` | NULL | Peso registrado. |
| `sexo` | `ENUM('Macho','Hembra','No especificado')` | NOT NULL, DEFAULT 'No especificado' | Sexo registrado. |
| `notas` | `TEXT` | NULL | Observaciones generales. |

### 2.5 `servicios`

Catálogo de servicios veterinarios disponibles.

| Campo | Tipo | Restricciones | Descripción |
|---|---|---|---|
| `id` | `INT UNSIGNED` | PK, AI | Identificador del servicio. |
| `nombre` | `VARCHAR(120)` | NOT NULL, UQ | Nombre del servicio. |
| `descripcion` | `TEXT` | NULL | Descripción. |
| `precio` | `DECIMAL(10,2)` | NOT NULL, DEFAULT 0, CHECK (`precio >= 0`) | Precio en moneda nacional. |
| `duracion_minutos` | `SMALLINT UNSIGNED` | NOT NULL, DEFAULT 30 | Duración usada para validar empalmes de citas. |
| `activo` | `TINYINT(1)` | NOT NULL, DEFAULT 1 | Indica si puede seleccionarse. |

### 2.6 `citas`

Agenda las citas entre mascota, veterinario y servicio.

| Campo | Tipo | Restricciones | Descripción |
|---|---|---|---|
| `id` | `INT UNSIGNED` | PK, AI | Identificador de la cita. |
| `mascota_id` | `INT UNSIGNED` | NOT NULL, FK → `mascotas.id` | Mascota citada. |
| `veterinario_id` | `INT UNSIGNED` | NOT NULL, FK → `veterinarios.id` | Veterinario asignado. |
| `servicio_id` | `INT UNSIGNED` | NOT NULL, FK → `servicios.id` | Servicio solicitado. |
| `fecha_hora` | `DATETIME` | NOT NULL, INDEX `idx_citas_fecha` | Fecha y hora de la cita. |
| `estado` | `ENUM('Programada','Confirmada','En atención','Atendida','Cancelada','No asistió')` | NOT NULL, DEFAULT 'Programada', INDEX `idx_citas_estado` | Estado de la cita. |
| `motivo` | `TEXT` | NULL | Motivo indicado. |
| `creado_en` | `TIMESTAMP` | NOT NULL, DEFAULT CURRENT_TIMESTAMP | Fecha de registro. |

### 2.7 `consultas`

Guarda la atención clínica asociada a una cita. Una cita puede tener como máximo una consulta.

| Campo | Tipo | Restricciones | Descripción |
|---|---|---|---|
| `id` | `INT UNSIGNED` | PK, AI | Identificador de la consulta. |
| `cita_id` | `INT UNSIGNED` | NOT NULL, UQ, FK → `citas.id` | Cita atendida. La restricción UNIQUE impide duplicar consultas para una cita. |
| `sintomas` | `TEXT` | NULL | Síntomas reportados. |
| `observaciones` | `TEXT` | NULL | Observaciones clínicas. |
| `tratamiento` | `TEXT` | NULL | Tratamiento indicado. |
| `fecha_consulta` | `DATETIME` | NOT NULL, DEFAULT CURRENT_TIMESTAMP | Fecha de atención. |

### 2.8 `diagnosticos`

Catálogo de diagnósticos clínicos.

| Campo | Tipo | Restricciones | Descripción |
|---|---|---|---|
| `id` | `INT UNSIGNED` | PK, AI | Identificador del diagnóstico. |
| `nombre` | `VARCHAR(150)` | NOT NULL, UQ | Nombre del diagnóstico. |
| `descripcion` | `TEXT` | NULL | Descripción. |

### 2.9 `consulta_diagnostico`

Tabla de relación entre consultas y diagnósticos; permite asociar varios diagnósticos a una consulta.

| Campo | Tipo | Restricciones | Descripción |
|---|---|---|---|
| `consulta_id` | `INT UNSIGNED` | NOT NULL, PK compuesta, FK → `consultas.id` | Consulta relacionada. |
| `diagnostico_id` | `INT UNSIGNED` | NOT NULL, PK compuesta, FK → `diagnosticos.id` | Diagnóstico relacionado. |
| `notas` | `TEXT` | NULL | Notas asociadas al diagnóstico en esa consulta. |

La clave primaria está formada por (`consulta_id`, `diagnostico_id`), por lo que la misma pareja no puede repetirse.

### 2.10 `medicamentos`

Catálogo de medicamentos disponibles para las recetas.

| Campo | Tipo | Restricciones | Descripción |
|---|---|---|---|
| `id` | `INT UNSIGNED` | PK, AI | Identificador del medicamento. |
| `nombre` | `VARCHAR(150)` | NOT NULL, INDEX `idx_medicamentos_nombre` | Nombre. |
| `presentacion` | `VARCHAR(100)` | NULL | Presentación. |
| `descripcion` | `TEXT` | NULL | Descripción. |
| `activo` | `TINYINT(1)` | NOT NULL, DEFAULT 1 | Indica si puede utilizarse en nuevas recetas. |

### 2.11 `recetas`

Encabezado de las recetas emitidas durante una consulta.

| Campo | Tipo | Restricciones | Descripción |
|---|---|---|---|
| `id` | `INT UNSIGNED` | PK, AI | Identificador de la receta. |
| `consulta_id` | `INT UNSIGNED` | NOT NULL, FK → `consultas.id` | Consulta que origina la receta. |
| `fecha_emision` | `DATETIME` | NOT NULL, DEFAULT CURRENT_TIMESTAMP | Fecha de emisión. |
| `indicaciones_generales` | `TEXT` | NULL | Indicaciones generales de la receta. |

### 2.12 `detalle_receta`

Contiene los medicamentos y las indicaciones específicas de una receta.

| Campo | Tipo | Restricciones | Descripción |
|---|---|---|---|
| `id` | `INT UNSIGNED` | PK, AI | Identificador del renglón. |
| `receta_id` | `INT UNSIGNED` | NOT NULL, FK → `recetas.id` | Receta a la que pertenece. |
| `medicamento_id` | `INT UNSIGNED` | NOT NULL, FK → `medicamentos.id` | Medicamento indicado. |
| `dosis` | `VARCHAR(100)` | NOT NULL | Dosis indicada. |
| `frecuencia` | `VARCHAR(100)` | NOT NULL | Frecuencia de administración. |
| `duracion` | `VARCHAR(100)` | NOT NULL | Duración indicada. |
| `cantidad` | `INT UNSIGNED` | NOT NULL, DEFAULT 1 | Cantidad registrada. |
| `instrucciones` | `TEXT` | NULL | Instrucciones adicionales. |

### 2.13 `pagos`

Registra los pagos asociados a una cita.

| Campo | Tipo | Restricciones | Descripción |
|---|---|---|---|
| `id` | `INT UNSIGNED` | PK, AI | Identificador del pago. |
| `cita_id` | `INT UNSIGNED` | NOT NULL, FK → `citas.id` | Cita que se paga. |
| `monto` | `DECIMAL(10,2)` | NOT NULL, CHECK (`monto > 0`) | Importe del pago. |
| `metodo_pago` | `ENUM('Efectivo','Tarjeta de crédito','Tarjeta de débito','Transferencia','Otro')` | NOT NULL | Método utilizado. |
| `estado` | `ENUM('Pendiente','Pagado','Cancelado','Reembolsado')` | NOT NULL, DEFAULT 'Pendiente' | Estado del pago. |
| `fecha_pago` | `DATETIME` | NULL | Fecha efectiva cuando corresponde. |
| `referencia` | `VARCHAR(120)` | NULL | Referencia u observación del pago. |

Incluye el índice `idx_pagos_estado_fecha` sobre (`estado`, `fecha_pago`).

### 2.14 `bitacora_pagos`

Registra las inserciones y modificaciones de pagos generadas por los disparadores de auditoría.

| Campo | Tipo | Restricciones | Descripción |
|---|---|---|---|
| `id` | `INT UNSIGNED` | PK, AI | Identificador del movimiento de bitácora. |
| `pago_id` | `INT UNSIGNED` | NOT NULL | Identificador del pago afectado. En el script no se declara una FK para este campo. |
| `accion` | `VARCHAR(20)` | NOT NULL | Tipo de operación: `INSERT` o `UPDATE`. |
| `estado_anterior` | `VARCHAR(30)` | NULL, DEFAULT NULL | Estado anterior, cuando existe. |
| `estado_nuevo` | `VARCHAR(30)` | NULL, DEFAULT NULL | Estado resultante. |
| `monto` | `DECIMAL(10,2)` | NOT NULL | Monto registrado para el movimiento. |
| `usuario_bd` | `VARCHAR(100)` | NOT NULL | Usuario MySQL reportado por `USER()`. |
| `fecha_registro` | `DATETIME` | NOT NULL, DEFAULT CURRENT_TIMESTAMP | Fecha y hora de auditoría. |

---

## 3. Matriz de permisos

### 3.1 Roles de la aplicación

Los roles de aplicación se almacenan en `usuarios.rol`. PHP vuelve a consultar el usuario activo y valida el rol en cada ruta protegida. Los perfiles de cliente y veterinario se limitan además a los registros relacionados con su propia cuenta.

| Acción o módulo | Administrador | Cliente | Veterinario |
|---|:---:|:---:|:---:|
| Iniciar y cerrar sesión | Sí | Sí | Sí |
| Administrar clientes y propietarios | Sí | No | No |
| Administrar mascotas | Sí | No | No |
| Consultar mascotas propias | No aplica | Sí | No |
| Registrar y administrar citas | Sí | Solicita citas para mascotas propias | Consulta citas asignadas |
| Consultar agenda | Acceso administrativo | No | Solo agenda propia |
| Administrar perfiles de veterinarios | Sí | No | No |
| Administrar servicios, medicamentos y diagnósticos | Sí | No | No |
| Registrar consultas | Acceso administrativo | No | Sí, para citas asignadas |
| Asignar diagnósticos y registrar recetas | Acceso administrativo | Consulta su historial y recetas | Sí, para consultas de su ámbito |
| Administrar pagos | Sí | Consulta pagos propios | No |
| Generar reportes PDF | Sí | No | No |

**Control en PHP:** `requireRole()` valida la sesión, vuelve a consultar el estado y rol de la cuenta, y responde con acceso denegado cuando el rol no está autorizado. Las rutas del cliente usan el identificador obtenido de la sesión para recuperar sus registros. La agenda y la atención clínica del veterinario se restringen a su perfil y a sus citas.

### 3.2 Usuario y rol de MySQL

La aplicación utiliza una sola cuenta MySQL de conexión, no una cuenta distinta por cada rol de aplicación:

- **Usuario:** `huellitas_app`@`127.0.0.1`.
- **Rol MySQL:** `rol_huellitas_app`@`%`.
- El rol se asigna como rol predeterminado de `huellitas_app`.
- La contraseña se genera durante la instalación con `IDENTIFIED BY RANDOM PASSWORD`; se copia al archivo local `codigo/.env` y no se sube al repositorio.

### 3.3 Privilegios concedidos al rol MySQL

| Objeto | Privilegios |
|---|---|
| `usuarios` | SELECT, INSERT, UPDATE |
| `clientes` | SELECT, INSERT, UPDATE |
| `veterinarios` | SELECT, INSERT, UPDATE |
| `mascotas` | SELECT, INSERT; UPDATE únicamente en `nombre`, `especie`, `raza`, `fecha_nacimiento`, `peso`, `sexo` y `notas` |
| `servicios` | SELECT, INSERT, UPDATE |
| `citas` | SELECT, UPDATE |
| `consultas` | SELECT |
| `diagnosticos` | SELECT, INSERT, UPDATE |
| `consulta_diagnostico` | SELECT, INSERT |
| `medicamentos` | SELECT, INSERT, UPDATE |
| `recetas` | SELECT, INSERT |
| `detalle_receta` | SELECT, INSERT |
| `pagos` | SELECT, INSERT, UPDATE |
| `v_citas_detalle` | SELECT |
| `v_consultas_detalle` | SELECT |
| `v_pagos_detalle` | SELECT |
| `v_mascotas_atendidas` | SELECT |
| `sp_registrar_cita` | EXECUTE |
| `sp_registrar_consulta` | EXECUTE |
| `sp_historial_mascota` | EXECUTE |
| `fn_total_pagado_cliente` | EXECUTE |

Además, el instalador otorga `EXECUTE` sobre `fn_total_pagado_cliente` directamente a `huellitas_app`@`127.0.0.1`, así como al rol `rol_huellitas_app`@`%`. No se concede `DELETE` ni privilegio global `ALL PRIVILEGES` a la cuenta de aplicación. La tabla `bitacora_pagos` se alimenta mediante los disparadores de auditoría.

**Importante:** los privilegios MySQL son los permisos técnicos de la cuenta compartida por PDO. La separación entre administrador, cliente y veterinario se aplica en PHP mediante sesión, rol y filtros de pertenencia; no son tres cuentas MySQL diferentes.

---

## 4. Lógica en el servidor

### 4.1 Vistas

| Objeto | Propósito y regla | RF relacionados |
|---|---|---|
| `v_citas_detalle` | Integra cita, mascota, propietario, veterinario y servicio para consultar datos completos de las citas. | RF-08, RF-16, RF-17 |
| `v_consultas_detalle` | Integra consulta, cita, mascota, propietario, veterinario y servicio; concatena los diagnósticos asociados y muestra un texto cuando no hay diagnóstico. | RF-11, RF-16, RF-17 |
| `v_mascotas_atendidas` | Presenta una fila por atención con fecha de consulta y datos de mascota, veterinario y servicio. | RF-17 |
| `v_pagos_detalle` | Relaciona el pago con cita, mascota, cliente y servicio, incluyendo estado, método y fecha. | RF-14, RF-16, RF-17 |

Las vistas no reciben parámetros. Los filtros de los reportes se aplican desde PHP sobre estas vistas.

### 4.2 Procedimientos almacenados y función

| Objeto | Parámetros | Propósito y regla de negocio | RF relacionados |
|---|---|---|---|
| `sp_registrar_cita` | `p_mascota_id INT UNSIGNED`, `p_veterinario_id INT UNSIGNED`, `p_servicio_id INT UNSIGNED`, `p_fecha_hora DATETIME`, `p_motivo TEXT` | Registra una cita dentro de una transacción. Rechaza fecha nula o no futura, veterinario inexistente/inactivo, mascota inexistente, servicio inexistente/inactivo o sin duración válida, y empalmes de horario del mismo veterinario o mascota. Inserta la cita con estado `Programada`. Ante error ejecuta `ROLLBACK` y vuelve a propagar el error. | RF-08, RF-09 |
| `sp_historial_mascota` | `p_mascota_id INT UNSIGNED` | Devuelve citas y datos clínicos de una mascota, con sus diagnósticos agrupados. Genera `SIGNAL` si la mascota no existe. Es una consulta de lectura. | RF-15 |
| `fn_total_pagado_cliente` | `p_cliente_id INT UNSIGNED` | Devuelve `DECIMAL(10,2)` con la suma de los pagos del cliente cuyo estado es `Pagado`. Si el cliente no existe o el parámetro es nulo, genera `SIGNAL` con el mensaje `El cliente no existe`. | RF-15, resumen del panel del cliente |
| `sp_registrar_consulta` | `p_cita_id INT UNSIGNED`, `p_veterinario_id INT UNSIGNED`, `p_sintomas TEXT`, `p_observaciones TEXT`, `p_tratamiento TEXT` | Comprueba que la cita exista, pertenezca al veterinario indicado (el valor `0` permite la ruta administrativa), no esté cancelada ni marcada como `No asistió`, no tenga ya una consulta y contenga al menos un dato clínico. Inserta la consulta y cambia la cita a `Atendida` en una sola transacción. Ante error ejecuta `ROLLBACK` y propaga el error. | RF-11 |

**Consumo desde PHP:** el módulo del cliente llama a `sp_registrar_cita` y `sp_historial_mascota`; el panel del cliente ejecuta `SELECT fn_total_pagado_cliente(?)`; el módulo de atención clínica llama a `sp_registrar_consulta`. Así, esas reglas se ejecutan en MySQL y no se duplican como lógica alternativa en PHP.

### 4.3 Disparadores

| Disparador | Momento | Regla implementada | RF relacionados |
|---|---|---|---|
| `trg_pagos_validar_insert` | BEFORE INSERT en `pagos` | Exige monto mayor a cero; solo permite iniciar con estado `Pendiente` o `Pagado`; un pago `Pagado` debe tener `fecha_pago` y uno `Pendiente` no debe tenerla. | RF-14 |
| `trg_pagos_validar_update` | BEFORE UPDATE en `pagos` | Mantiene monto positivo y limita transiciones: `Pendiente` → `Pagado` o `Cancelado`; `Pagado` → `Reembolsado`. Valida la coherencia de `fecha_pago` con el estado. | RF-14 |
| `trg_pagos_auditoria_insert` | AFTER INSERT en `pagos` | Inserta en `bitacora_pagos` el pago, acción, estado nuevo, monto y usuario MySQL. | RF-14, auditoría |
| `trg_pagos_auditoria_update` | AFTER UPDATE en `pagos` | Guarda en `bitacora_pagos` el estado anterior y nuevo, monto, usuario MySQL y acción. | RF-14, auditoría |

Los disparadores de validación usan `SIGNAL SQLSTATE '45000'` para rechazar operaciones que no cumplen las reglas. Los disparadores de auditoría dejan el registro de los cambios aceptados.

### 4.4 Tratamiento de errores

Los errores previstos de las rutinas y disparadores utilizan `SIGNAL`. Los módulos PHP reconocen los mensajes de negocio permitidos y los presentan de forma comprensible. Los errores no previstos se registran en el log del servidor y se sustituyen por un mensaje general; no se muestran credenciales, consultas ni trazas al usuario.

---

## 5. Transacciones

### 5.1 Registro de cita (`sp_registrar_cita`)

1. Inicia una transacción.
2. Valida que la fecha sea futura.
3. Bloquea y valida el veterinario; bloquea y valida la mascota.
4. Consulta y valida el servicio activo y su duración.
5. Verifica que no exista empalme para el veterinario o la mascota, considerando la duración de los servicios y excluyendo citas canceladas o de inasistencia.
6. Inserta la cita en estado `Programada`.
7. Confirma con `COMMIT`.

Si falla una validación o una operación SQL, el manejador de excepciones ejecuta `ROLLBACK` y `RESIGNAL`. La cita no queda registrada parcialmente.

### 5.2 Registro de consulta (`sp_registrar_consulta`)

1. Inicia una transacción y bloquea la fila de la cita con `SELECT ... FOR UPDATE`.
2. Comprueba que la cita exista, que corresponda al veterinario, que pueda atenderse y que no tenga otra consulta.
3. Exige que se capture al menos uno de estos datos: síntomas, observaciones o tratamiento.
4. Inserta la consulta.
5. Actualiza el estado de la cita a `Atendida`.
6. Confirma ambos cambios con `COMMIT`.

Si falla cualquier validación o escritura, el manejador ejecuta `ROLLBACK` y `RESIGNAL`; no queda una consulta insertada sin actualizar la cita.

### 5.3 Otras operaciones transaccionales de la aplicación

- **Módulos administrativos:** las operaciones POST de veterinarios, catálogos, diagnósticos, recetas y pagos se ejecutan dentro de una transacción PDO. PHP confirma con `commit()` si termina correctamente y ejecuta `rollBack()` ante una excepción.
- **Atención clínica:** el registro principal de la consulta se delega a `sp_registrar_consulta`, que controla su propia transacción en MySQL. PHP evita abrir una transacción externa para esa acción.
- **Pagos:** el registro o actualización del pago se ejecuta dentro de la transacción PDO. Los disparadores validan la operación y escriben la bitácora; si la operación se revierte, el cambio de pago y su auditoría también se revierten.
- **Historial del cliente:** antes de leer la rutina de historial y las recetas, PHP inicia una transacción y comprueba con bloqueo de lectura que la mascota pertenezca al cliente de la sesión. Después consulta el historial y las recetas, y confirma con `commit()`.

---

## 6. Instalación

### 6.1 Requisitos

- PHP 8.1 o posterior.
- Extensiones PHP `PDO` y `pdo_mysql` habilitadas.
- MySQL 8.0.16 o posterior, o una versión compatible con la sintaxis utilizada (roles, procedimientos, funciones, disparadores, restricciones `CHECK` y `SELECT ... FOR SHARE`).
- Cliente de línea de comandos `mysql`.
- Git para clonar el repositorio.
- Navegador web actualizado.
- No se requiere Apache, XAMPP, Composer ni una biblioteca PDF externa para el procedimiento descrito; se utiliza el servidor integrado de PHP y el generador del proyecto.

### 6.2 Obtener el proyecto

```powershell
git clone https://github.com/l24410173-cpu/Veterinaria-Huellitas.git
cd Veterinaria-Huellitas
```

### 6.3 Instalar la base de datos

**Advertencia:** `bd/01_esquema.sql` comienza con `DROP DATABASE IF EXISTS veterinaria_huellitas`. El instalador elimina y vuelve a crear esa base de datos. Debe utilizarse para una instalación limpia; antes de ejecutarlo en una base con información que se quiera conservar, hay que realizar un respaldo.

Desde PowerShell, entrar a la carpeta `bd` y abrir el cliente MySQL:

```powershell
cd .\bd
mysql --no-defaults --commands=ON --default-character-set=utf8mb4 --protocol=TCP -h 127.0.0.1 -P 3306 -u root -p
```

La instalación fue comprobada con MySQL 9.7.2. El parámetro `--commands=ON` habilita los comandos SOURCE anidados. En versiones anteriores que no admitan este parámetro y tengan SOURCE habilitado, puede omitirse. Si se utiliza una instancia independiente, ajustar el puerto correspondiente, por ejemplo 3307. Antes de ejecutar el instalador, verificar el puerto y directorio de datos mediante `SELECT @@port, @@datadir;`. Solo continuar si corresponden a la instancia deseada. En el indicador `mysql>` ejecutar:

```sql
SOURCE instalar.sql;
```

El instalador ejecuta en orden `01_esquema.sql`, `02_vistas.sql`, `03_rutinas.sql`, `04_disparadores.sql`, `05_usuarios_roles.sql` y `06_datos.sql`.

Durante `05_usuarios_roles.sql`, MySQL crea `huellitas_app`@`127.0.0.1` con una contraseña aleatoria. Conservar la contraseña que devuelve MySQL; se utilizará en el siguiente paso. Al terminar:

```sql
EXIT;
```

### 6.4 Configurar la conexión PHP

Regresar a la raíz del repositorio si la terminal continúa dentro de `bd`:

```powershell
cd ..
Copy-Item .\codigo\.env.example .\codigo\.env
```

Editar `codigo/.env` y establecer los valores del entorno local:

```ini
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=veterinaria_huellitas
DB_USER=huellitas_app
DB_PASS=PEGAR_AQUI_LA_CONTRASENA_GENERADA_POR_MYSQL
APP_ENV=development
```

Ajustar `DB_PORT` al puerto de la instancia utilizada y sustituir el valor de `DB_PASS` por la contraseña aleatoria que devolvió MySQL. No subir `codigo/.env` a GitHub ni compartir su contraseña. El archivo `codigo/.env.example` contiene solo nombres de variables y valores de ejemplo.

### 6.5 Iniciar la aplicación

Desde la raíz del repositorio:

```powershell
cd .\codigo
php -S 127.0.0.1:8000 -t public
```

Mantener abierta esa terminal mientras se utiliza la aplicación. Abrir en el navegador:

```text
http://127.0.0.1:8000
```

El servidor integrado de PHP está destinado al desarrollo y las pruebas.

### 6.6 Datos de demostración y pruebas

El archivo `bd/06_datos.sql` carga los registros de demostración. Las cuentas de prueba y sus contraseñas iniciales están descritas en el `README.md` del repositorio; deben utilizarse únicamente en un entorno de demostración.

Para ejecutar las comprobaciones de base de datos, abrir el cliente MySQL conectado a `veterinaria_huellitas` y ejecutar desde la carpeta `bd`:

```sql
SOURCE 99_pruebas.sql;
```

Las pruebas incluyen casos válidos y rechazos esperados mediante `SIGNAL`. No se debe volver a ejecutar `instalar.sql` para realizar pruebas ordinarias, porque reconstruye la base de datos.

---

## Archivos principales relacionados

| Archivo | Responsabilidad |
|---|---|
| `bd/01_esquema.sql` | Creación de la base de datos, tablas, claves, índices y restricciones. |
| `bd/02_vistas.sql` | Vistas de citas, consultas, mascotas atendidas y pagos. |
| `bd/03_rutinas.sql` | Procedimientos almacenados y función de total pagado. |
| `bd/04_disparadores.sql` | Validaciones y auditoría de pagos. |
| `bd/05_usuarios_roles.sql` | Rol MySQL, cuenta de aplicación y privilegios. |
| `bd/06_datos.sql` | Datos iniciales y cuentas de demostración. |
| `bd/99_pruebas.sql` | Pruebas de procedimientos, función, transacciones y disparadores. |
| `bd/instalar.sql` | Instalador que ejecuta los scripts en orden. |
| `codigo/config/Database.php` | Conexión PDO y lectura de `.env`. |
| `codigo/public/index.php` | Entrada, autenticación, sesiones, control de roles y paneles. |
| `codigo/cliente.php` | Funciones del área del cliente. |
| `codigo/agenda_veterinario.php` | Agenda del veterinario. |
| `codigo/modulos.php` | Veterinarios, atención clínica, catálogos, pagos y reportes administrativos. |
| `codigo/reportes_pdf.php` | Consulta parametrizada de las vistas y armado de los cuatro reportes. |
| `codigo/pdf_huellitas.php` | Generación del archivo PDF sin dependencia externa. |
