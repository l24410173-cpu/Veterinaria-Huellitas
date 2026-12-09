# Veterinaria Huellitas

Sistema web para la administración de una clínica veterinaria. Permite gestionar clientes, mascotas, veterinarios, citas, consultas médicas, diagnósticos, recetas, medicamentos, servicios, pagos y reportes, utilizando una base de datos MySQL compartida por los módulos del sistema.

## Datos del equipo

- **24410214 — Joselyn Contreras Bustillos**
- **24410173 — Omar Ali Loya Reyes**

## 1. Descripción del proyecto

Veterinaria Huellitas es un sistema web desarrollado para centralizar la información y las actividades de una clínica veterinaria. Su objetivo es facilitar el registro y seguimiento de las mascotas, la administración de citas, la atención médica y el control de pagos.

El sistema cuenta con tres roles de acceso:

- **Administrador:** administra clientes, mascotas, citas, veterinarios, catálogos, pagos y reportes. También puede acceder a la atención clínica.
- **Cliente:** consulta sus mascotas, solicita citas, revisa el historial médico y consulta sus pagos.
- **Veterinario:** consulta su agenda y registra consultas, diagnósticos y recetas de las mascotas atendidas.

Los roles de Administrador y Cliente corresponden a los contemplados en la propuesta. El rol de Veterinario se incorporó como una ampliación para que las actividades de atención médica se realicen desde una cuenta propia.

## 2. Tecnologías y arquitectura

El proyecto utiliza una arquitectura web basada en PHP y MySQL.

| Capa | Tecnologías y herramientas |
|---|---|
| Interfaz | HTML5, CSS y JavaScript |
| Lógica del sistema | PHP |
| Acceso a datos | PDO y consultas preparadas |
| Base de datos | MySQL 8.0 o compatible |
| Reportes | Generación de documentos PDF desde PHP |
| Control de versiones | Git y GitHub |
| Entorno de desarrollo | PyCharm y servidor integrado de PHP |

La conexión a la base de datos se centraliza en `codigo/config/Database.php`. Los datos de conexión se obtienen del archivo `codigo/.env`, que no se incluye en el repositorio.

Todos los módulos utilizan la misma base de datos MySQL: `veterinaria_huellitas`.

Para el desarrollo local se utiliza el servidor integrado de PHP (`php -S`), por lo que no se requiere Apache ni XAMPP para ejecutar el proyecto con este procedimiento.

## 3. Requisitos para ejecutar el proyecto

- PHP 8.1 o posterior.
- Extensiones PHP `PDO` y `pdo_mysql`.
- MySQL 8.0 o compatible.
- Git.
- PyCharm o un editor de código.
- Navegador web actualizado.

## 4. Instalación y configuración

### 4.1 Obtener el proyecto

Clonar el repositorio:

```bash
git clone https://github.com/l24410173-cpu/Veterinaria-Huellitas.git
```

Entrar a la carpeta del proyecto:

```bash
cd Veterinaria-Huellitas
```
### 4.2 Crear la base de datos

El proyecto incluye el instalador `bd/instalar.sql`, que ejecuta los scripts de creación de tablas, vistas, procedimientos, funciones, disparadores, roles y datos de prueba.

El instalador debe ejecutarse desde la carpeta `bd`, utilizando el cliente interactivo de MySQL.

Desde PowerShell:

```powershell
cd .\bd
mysql --no-defaults --commands=ON --default-character-set=utf8mb4 --protocol=TCP -h 127.0.0.1 -P 3306 -u root -p
```

La instalación se comprobó con MySQL 9.7.2. El parámetro `--commands=ON` permite ejecutar las instrucciones `SOURCE` anidadas del instalador. Si se utiliza una versión anterior del cliente que no admite este parámetro y ya tiene habilitado `SOURCE`, se puede omitir.

El puerto `3306` corresponde a la instancia predeterminada del ejemplo. Si se utiliza una instancia independiente de pruebas, cambiarlo por el puerto correspondiente (por ejemplo, `3307`).

Después de ingresar la contraseña, comprobar el puerto y el directorio de datos dentro del cliente MySQL:

```sql
SELECT @@port, @@datadir;
```

Solo si ambos corresponden a la instancia que se desea instalar, ejecutar:

```sql
SOURCE instalar.sql;
```

El instalador ejecuta los archivos SQL en el orden correspondiente.

**Importante:** el script `01_esquema.sql` contiene `DROP DATABASE IF EXISTS`. El instalador está pensado para una instalación limpia y puede eliminar la base de datos existente. Antes de ejecutarlo sobre una instalación con información, realiza un respaldo. Para comprobar que el instalador es repetible, utilizar una instancia de pruebas independiente, sin afectar la base de datos original.

Guardar de forma privada la contraseña generada para `huellitas_app` durante la instalación. Al terminar, salir del cliente MySQL:

```sql
EXIT;
```

### 4.3 Configurar las credenciales

Regresar a la raíz del repositorio desde la carpeta `bd` y copiar el archivo de ejemplo si todavía no existe `codigo/.env`:

```powershell
cd ..
Copy-Item .\codigo\.env.example .\codigo\.env
```

Editar `codigo/.env` con los datos de conexión correspondientes:

```ini
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=veterinaria_huellitas
DB_USER=huellitas_app
DB_PASS=
APP_ENV=development
```

Ajustar `DB_PORT` al puerto de la instancia instalada; si se utilizó el puerto `3307`, establecer `DB_PORT=3307` en la copia de pruebas de la aplicación. No modificar el archivo `.env` de la aplicación original para realizar pruebas independientes.

El script de usuarios y roles crea la cuenta de aplicación `huellitas_app` con una contraseña generada por MySQL. Se debe utilizar la contraseña que devuelve MySQL durante la instalación y colocarla en `DB_PASS`.

El archivo `.env` contiene información local de conexión y está excluido del repositorio. Se debe compartir únicamente `.env.example`, nunca las credenciales reales.

### 4.4 Iniciar el servidor

Abrir una terminal en la carpeta `codigo`:

```powershell
cd codigo
```

Ejecutar:

```powershell
php -S 127.0.0.1:8000 -t public
```

Abrir en el navegador:

```text
http://127.0.0.1:8000
```

El servidor integrado de PHP se utiliza para desarrollo y pruebas, no como servidor de producción.

## 5. Usuarios de prueba

El script de datos de prueba incluye cuentas para los tres roles principales del sistema.

La contraseña inicial de las cuentas de demostración es:

```text
Huellitas123*
```

| Rol | Correo | Acceso principal |
|---|---|---|
| Administrador | admin@huellitas.test | Administración general y reportes |
| Cliente | cliente@huellitas.test | Mascotas, citas, historial y pagos |
| Veterinario | veterinario@huellitas.test | Agenda y atención clínica |

Estas cuentas son para pruebas y demostración del proyecto. No deben utilizarse como credenciales de un sistema publicado.

## 6. Módulos implementados

| Módulo | Funcionalidad |
|---|---|
| Autenticación | Inicio y cierre de sesión, verificación de contraseñas y control de acceso por rol. |
| Clientes | Registro, edición y activación o desactivación de clientes. |
| Mascotas | Registro, edición, búsqueda y consulta del historial de mascotas. |
| Citas | Registro, consulta y actualización del estado de las citas. |
| Veterinarios | Administración de perfiles y estado de los veterinarios. |
| Agenda veterinaria | Consulta de las citas asignadas al veterinario, con filtros por fecha y estado. |
| Atención clínica | Registro de consultas, diagnósticos y recetas. |
| Catálogos | Administración de servicios, medicamentos y diagnósticos. |
| Pagos | Registro de pagos, consulta y actualización de estados permitidos. |
| Área del cliente | Consulta de mascotas propias, citas, historial médico, recetas y pagos. |
| Reportes | Consulta de información administrativa y generación de cuatro reportes PDF parametrizados. |

## 7. Requerimientos funcionales y criterios de aceptación

Los siguientes requerimientos describen las funciones del sistema y su estado en la versión final.

| ID | Módulo | Nombre | Rol principal | Descripción | Criterios de aceptación | Prioridad | Estado |
|---|---|---|---|---|---|---|---|
| RF-01 | Autenticación | Iniciar sesión | Todos | Permite ingresar mediante correo y contraseña. | Se verifica la contraseña con `password_verify`; si los datos no son válidos, se muestra un mensaje genérico y no se inicia sesión. | Alta | Implementado |
| RF-02 | Autenticación | Cerrar sesión | Todos | Permite terminar la sesión del usuario. | Al cerrar sesión se destruye la sesión y se regresa al inicio de sesión. | Alta | Implementado |
| RF-03 | Seguridad | Control de acceso por rol | Todos | Restringe el acceso a las funciones según el rol de la cuenta. | Las páginas protegidas verifican la sesión y el rol en el servidor; los accesos no autorizados se rechazan. | Alta | Implementado |
| RF-04 | Clientes | Administrar clientes | Administrador | Permite registrar, consultar, editar y activar o desactivar clientes. | Los datos se guardan en MySQL y se validan los campos requeridos y el correo. | Alta | Implementado |
| RF-05 | Mascotas | Administrar mascotas | Administrador | Permite registrar, consultar, editar y buscar mascotas asociadas a clientes. | Cada mascota se relaciona con un cliente existente y se puede consultar su historial. | Alta | Implementado |
| RF-06 | Veterinarios | Administrar veterinarios | Administrador | Permite registrar y modificar perfiles de veterinarios y controlar su estado. | Cada perfil se relaciona con un usuario y se valida la cédula profesional. | Alta | Implementado |
| RF-07 | Servicios | Administrar servicios | Administrador | Permite mantener el catálogo de servicios veterinarios. | Se pueden registrar y editar servicios, controlar su estado y validar sus precios. | Alta | Implementado |
| RF-08 | Citas | Gestionar citas | Administrador | Permite registrar citas y actualizar su estado. | La cita debe relacionarse con una mascota, un veterinario y un servicio existentes. | Alta | Implementado |
| RF-09 | Citas | Solicitar cita | Cliente | Permite solicitar una cita para una mascota propia. | Se valida la propiedad de la mascota, la fecha, el veterinario, el servicio y la disponibilidad. | Alta | Implementado |
| RF-10 | Agenda | Consultar agenda | Veterinario | Permite consultar las citas asignadas al veterinario. | Solo se muestran sus citas y se permite filtrar por fecha y estado. | Alta | Implementado |
| RF-11 | Atención clínica | Registrar consulta y diagnóstico | Veterinario | Permite documentar la consulta médica y relacionar diagnósticos. | Se valida la cita y el veterinario correspondiente; la información se registra en la base de datos. | Alta | Implementado |
| RF-12 | Recetas | Registrar recetas | Veterinario | Permite registrar recetas y sus detalles de medicamentos. | La receta se relaciona con una consulta y cada detalle con un medicamento existente. | Media | Implementado |
| RF-13 | Catálogos | Administrar medicamentos y diagnósticos | Administrador | Permite mantener los catálogos utilizados durante la atención clínica. | Se pueden registrar, editar y controlar los elementos de los catálogos. | Media | Implementado |
| RF-14 | Pagos | Administrar pagos | Administrador | Permite registrar pagos asociados a citas y actualizar su estado. | Se valida que el monto sea positivo y que los cambios de estado respeten las transiciones permitidas. | Alta | Implementado |
| RF-15 | Área del cliente | Consultar información propia | Cliente | Permite consultar mascotas, citas, historial médico, recetas y pagos propios. | El cliente solo puede consultar información relacionada con su cuenta. | Alta | Implementado |
| RF-16 | Reportes | Consultar resumen administrativo | Administrador | Permite consultar información de citas, consultas e ingresos por rango de fechas. | La información se obtiene de la base de datos y los ingresos consideran los pagos realizados. | Media | Implementado |
| RF-17 | Reportes PDF | Generar cuatro reportes parametrizados | Administrador | Permite generar reportes PDF de citas, mascotas atendidas, consultas médicas e ingresos. | Cada reporte permite indicar un rango de fechas y aplicar sus filtros correspondientes. Los ingresos suman únicamente pagos `Pagado`. | Alta | Implementado |

## 8. Reportes PDF

El sistema cuenta con cuatro reportes en formato PDF. Todos están restringidos al Administrador y permiten establecer un rango de fechas y aplicar filtros.

| Reporte | Fecha utilizada | Parámetros y filtros |
|---|---|---|
| Citas | Fecha de la cita (`fecha_hora`) | Rango de fechas, veterinario, servicio y estado. |
| Mascotas atendidas | Fecha de consulta (`fecha_consulta`) | Rango de fechas, mascota, veterinario y servicio. |
| Consultas médicas | Fecha de consulta (`fecha_consulta`) | Rango de fechas, mascota, veterinario y diagnóstico. |
| Ingresos | Fecha de pago (`fecha_pago`) | Rango de fechas, cliente, estado del pago, servicio y método de pago. |

Para el reporte de ingresos, el total se calcula únicamente con los pagos cuyo estado sea `Pagado`. Los pagos pendientes, cancelados o reembolsados no se consideran ingresos cobrados.

La generación de los documentos se encuentra en `codigo/reportes_pdf.php` y utiliza las vistas de la base de datos para consultar la información.

## 9. Base de datos

La base de datos se llama `veterinaria_huellitas` y está organizada en 14 tablas relacionadas. Se utiliza MySQL con el motor InnoDB, claves primarias, claves foráneas, restricciones e índices para mantener la integridad de la información.

### Descripción de las tablas

| Tabla | Descripción |
|---|---|
| `usuarios` | Almacena las cuentas de acceso, contraseñas almacenadas mediante hash, roles y estado. |
| `clientes` | Guarda la información de los clientes relacionada con su usuario. |
| `veterinarios` | Guarda los datos profesionales de los veterinarios relacionados con sus usuarios. |
| `mascotas` | Registra las mascotas y el cliente al que pertenecen. |
| `servicios` | Almacena el catálogo de servicios, precios, duración y estado. |
| `citas` | Registra las citas, su fecha, mascota, veterinario, servicio y estado. |
| `consultas` | Guarda los datos de la atención médica realizada durante una cita. |
| `diagnosticos` | Contiene el catálogo de diagnósticos. |
| `consulta_diagnostico` | Relaciona las consultas con uno o varios diagnósticos. |
| `medicamentos` | Contiene el catálogo de medicamentos. |
| `recetas` | Almacena las recetas relacionadas con las consultas. |
| `detalle_receta` | Guarda los medicamentos, dosis, frecuencia, duración y cantidad de cada receta. |
| `pagos` | Registra los pagos asociados a las citas. |
| `bitacora_pagos` | Registra las acciones realizadas sobre los pagos para mantener una bitácora de auditoría. |

### Vistas, procedimientos, función y disparadores

Además de las tablas, la base de datos incorpora objetos para facilitar las consultas y proteger la consistencia de la información.

**Vistas:**

- `v_citas_detalle`: presenta información relacionada de las citas, mascotas, propietarios, veterinarios y servicios.
- `v_consultas_detalle`: concentra información de consultas, mascotas, propietarios, veterinarios y diagnósticos.
- `v_mascotas_atendidas`: permite consultar las mascotas que cuentan con atención médica registrada.
- `v_pagos_detalle`: relaciona los pagos con citas, mascotas, clientes y servicios.

**Procedimientos almacenados:**

- `sp_registrar_cita`: registra una cita y valida la fecha, las entidades relacionadas y los conflictos de horario.
- `sp_historial_mascota`: consulta el historial de una mascota.
- `sp_registrar_consulta`: registra una consulta y actualiza el estado de la cita correspondiente.

**Función:**

- `fn_total_pagado_cliente`: calcula el total de pagos realizados por un cliente.

**Disparadores:**

- `trg_pagos_validar_insert`: valida los datos de un pago al insertarlo.
- `trg_pagos_validar_update`: valida las modificaciones y transiciones de estado de un pago.
- `trg_pagos_auditoria_insert`: registra en la bitácora la creación de un pago.
- `trg_pagos_auditoria_update`: registra en la bitácora las modificaciones de un pago.

## 10. Diagrama entidad-relación

El siguiente diagrama representa las tablas y los campos definidos en `bd/01_esquema.sql`, incluyendo claves primarias y foráneas.

```mermaid
erDiagram
    USUARIOS ||--o| CLIENTES : perfil
    USUARIOS ||--o| VETERINARIOS : perfil
    CLIENTES ||--o{ MASCOTAS : posee
    VETERINARIOS ||--o{ CITAS : atiende
    SERVICIOS ||--o{ CITAS : corresponde
    MASCOTAS ||--o{ CITAS : agenda
    CITAS ||--o| CONSULTAS : genera
    CONSULTAS ||--o{ CONSULTA_DIAGNOSTICO : clasifica
    DIAGNOSTICOS ||--o{ CONSULTA_DIAGNOSTICO : asignado
    CONSULTAS ||--o{ RECETAS : prescribe
    RECETAS ||--o{ DETALLE_RECETA : contiene
    MEDICAMENTOS ||--o{ DETALLE_RECETA : indicado
    CITAS ||--o{ PAGOS : recibe

    USUARIOS {
        int id PK
        varchar nombre
        varchar correo UK
        varchar password_hash
        enum rol
        tinyint activo
        timestamp creado_en
    }

    CLIENTES {
        int id PK
        int usuario_id FK,UK
        varchar telefono
        varchar direccion
        varchar ciudad
    }

    VETERINARIOS {
        int id PK
        int usuario_id FK,UK
        varchar cedula_profesional UK
        varchar especialidad
        varchar telefono
        tinyint activo
    }

    MASCOTAS {
        int id PK
        int cliente_id FK
        varchar nombre
        varchar especie
        varchar raza
        date fecha_nacimiento
        decimal peso
        enum sexo
        text notas
    }

    SERVICIOS {
        int id PK
        varchar nombre UK
        text descripcion
        decimal precio
        smallint duracion_minutos
        tinyint activo
    }

    CITAS {
        int id PK
        int mascota_id FK
        int veterinario_id FK
        int servicio_id FK
        datetime fecha_hora
        enum estado
        text motivo
        timestamp creado_en
    }

    CONSULTAS {
        int id PK
        int cita_id FK,UK
        text sintomas
        text observaciones
        text tratamiento
        datetime fecha_consulta
    }

    DIAGNOSTICOS {
        int id PK
        varchar nombre UK
        text descripcion
    }

    CONSULTA_DIAGNOSTICO {
        int consulta_id PK,FK
        int diagnostico_id PK,FK
        text notas
    }

    MEDICAMENTOS {
        int id PK
        varchar nombre
        varchar presentacion
        text descripcion
        tinyint activo
    }

    RECETAS {
        int id PK
        int consulta_id FK
        datetime fecha_emision
        text indicaciones_generales
    }

    DETALLE_RECETA {
        int id PK
        int receta_id FK
        int medicamento_id FK
        varchar dosis
        varchar frecuencia
        varchar duracion
        int cantidad
        text instrucciones
    }

    PAGOS {
        int id PK
        int cita_id FK
        decimal monto
        enum metodo_pago
        enum estado
        datetime fecha_pago
        varchar referencia
    }

    BITACORA_PAGOS {
        int id PK
        int pago_id
        varchar accion
        varchar estado_anterior
        varchar estado_nuevo
        decimal monto
        varchar usuario_bd
        datetime fecha_registro
    }
```

La tabla `bitacora_pagos` almacena el identificador del pago auditado, pero no tiene una clave foránea declarada en el esquema actual.

## 11. Cambios respecto a la propuesta

Durante el desarrollo se realizaron ajustes y ampliaciones para completar las funciones del sistema. Se conservaron los objetivos principales de la propuesta y se agregaron funciones para mejorar la administración y la atención clínica.

| Cambio realizado | Justificación | Requerimientos relacionados |
|---|---|---|
| Se incorporó el rol `veterinario` además de Administrador y Cliente. | Permite que cada veterinario consulte su propia agenda y registre la atención médica. | RF-03, RF-06, RF-10, RF-11, RF-12 |
| Se desarrolló el sistema con PHP puro y PDO, sin frameworks. | Se mantuvo una estructura sencilla y se centralizó la conexión a MySQL. | RF-01, RF-03 |
| Se utiliza el servidor integrado de PHP para desarrollo local en lugar de depender de Apache y XAMPP. | Facilita ejecutar el proyecto desde el entorno de desarrollo. | RF-01, RF-02 |
| Se agregaron procedimientos almacenados para registrar citas, consultas y consultar historiales. | Permiten centralizar validaciones y operaciones relacionadas con la base de datos. | RF-05, RF-08, RF-09, RF-11 |
| Se agregaron vistas para concentrar información de citas, consultas, mascotas atendidas y pagos. | Facilitan las consultas de los módulos y la generación de reportes. | RF-08, RF-11, RF-15, RF-16, RF-17 |
| Se agregaron disparadores y una bitácora para auditar los cambios de pagos. | Permiten validar los estados y conservar un registro de las operaciones. | RF-14 |
| Se amplió el esquema original con la tabla `bitacora_pagos`. | Se necesitaba almacenar el registro de auditoría de los pagos. | RF-14 |
| Se incorporó la administración de catálogos de servicios, medicamentos y diagnósticos. | Facilita mantener actualizada la información utilizada en la atención clínica. | RF-07, RF-12, RF-13 |
| Se completaron los cuatro reportes parametrizados en PDF. | Permiten consultar información administrativa por fechas y filtros. | RF-16, RF-17 |

Los cambios anteriores amplían la propuesta sin eliminar las funciones principales de administración de clientes, mascotas, citas, atención médica y pagos.

## 12. Estructura principal del proyecto

```text
Veterinaria-Huellitas/
│
├── bd/
│   ├── 01_esquema.sql
│   ├── 02_vistas.sql
│   ├── 03_rutinas.sql
│   ├── 04_disparadores.sql
│   ├── 05_usuarios_roles.sql
│   ├── 06_datos.sql
│   ├── 99_pruebas.sql
│   └── instalar.sql
│
├── codigo/
│   ├── config/
│   │   └── Database.php
│   ├── public/
│   │   ├── index.php
│   │   └── assets/
│   │       └── style.css
│   ├── admin_clientes.php
│   ├── admin_mascotas.php
│   ├── agenda_veterinario.php
│   ├── cliente.php
│   ├── modulos.php
│   ├── pdf_huellitas.php
│   ├── reportes_pdf.php
│   └── .env.example
│
├── docs/
│   └── manual_tecnico.md
│
└── README.md
```

## 13. Seguridad y manejo de información

El sistema contempla las siguientes medidas:

- Las contraseñas de los usuarios se almacenan mediante hashes generados con las funciones de PHP.
- El inicio de sesión verifica las credenciales contra MySQL.
- Las páginas protegidas comprueban la sesión y el rol del usuario.
- La conexión a MySQL se realiza mediante PDO y consultas preparadas.
- Las credenciales locales se almacenan en `.env`, excluido del repositorio.
- Las operaciones de la aplicación utilizan una cuenta específica de MySQL y permisos definidos mediante roles.
- Los procedimientos y disparadores realizan validaciones para algunas operaciones importantes, especialmente citas y pagos.
- La bitácora registra acciones de inserción y actualización de pagos.

## 14. Git y entrega

El proyecto se encuentra disponible en GitHub:

https://github.com/l24410173-cpu/Veterinaria-Huellitas
