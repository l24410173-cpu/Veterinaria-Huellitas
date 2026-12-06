<?php
declare(strict_types=1);
session_start();
require_once dirname(__DIR__) . '/config/Database.php';

function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function go(string $path): never { header('Location: ' . $path); exit; }
function requireRole(array $roles): void {
    if (empty($_SESSION['user'])) go('/');
    if (!in_array($_SESSION['user']['rol'], $roles, true)) {
        http_response_code(403);
        echo pageStart('Acceso denegado'), '<main class="panel"><h1>403 · Acceso denegado</h1><p>No tienes permisos para consultar esta pantalla.</p><a href="/?page=dashboard">Volver al inicio</a></main>', pageEnd();
        exit;
    }
}
function pageStart(string $title): string {
    return '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.e($title).' · Huellitas</title><link rel="stylesheet" href="/assets/style.css"></head><body>';
}
function pageEnd(): string { return '</body></html>'; }
$error = '';
$page = $_GET['page'] ?? 'login';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    $email = trim((string)($_POST['correo'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Escribe un correo válido y tu contraseña.';
    } else {
        try {
            $stmt = Database::connection()->prepare('SELECT id, nombre, correo, password_hash, rol, activo FROM usuarios WHERE correo = :correo LIMIT 1');
            $stmt->execute(['correo' => $email]);
            $user = $stmt->fetch();
            if ($user && (int)$user['activo'] === 1 && password_verify($password, $user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['user'] = ['id'=>(int)$user['id'], 'nombre'=>$user['nombre'], 'correo'=>$user['correo'], 'rol'=>$user['rol']];
                go('/?page=dashboard');
            }
            $error = 'No fue posible iniciar sesión. Verifica tus datos o contacta al administrador.';
        } catch (Throwable $ex) {
    $error = 'ERROR REAL: ' . $ex->getMessage();
}
    }
}
if ($page === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    go('/');
}

if ($page === 'clientes') {
    requireRole(['administrador']);

    try {
        $pdo = Database::connection();
        $stmt = $pdo->query(
            'SELECT c.id, u.nombre, u.correo, u.activo,
                    c.telefono, c.direccion, c.ciudad
             FROM clientes c
             INNER JOIN usuarios u ON u.id = c.usuario_id
             ORDER BY u.nombre'
        );
        $clientes = $stmt->fetchAll();
    } catch (Throwable $ex) {
        $clientes = [];
        $errorClientes = 'No fue posible cargar la lista de clientes.';
    }

    echo pageStart('Clientes');
    echo '<header class="topbar">
            <div class="brand">Veterinaria Huellitas</div>
            <div><a class="logout" href="/?page=dashboard">Volver al panel</a></div>
          </header>';
    echo '<main class="container">
            <section class="welcome">
              <p class="eyebrow">ADMINISTRACIÓN</p>
              <h1>Clientes</h1>
              <p>Consulta los propietarios registrados en el sistema.</p>
            </section>
            <section class="panel">';

    if (isset($errorClientes)) {
        echo '<p class="alert">' . e($errorClientes) . '</p>';
    } elseif (!$clientes) {
        echo '<p>No hay clientes registrados.</p>';
    } else {
        echo '<div style="overflow-x:auto"><table>
                <thead><tr>
                  <th>Nombre</th><th>Correo</th><th>Teléfono</th>
                  <th>Ciudad</th><th>Dirección</th>
                </tr></thead><tbody>';

        foreach ($clientes as $cliente) {
            echo '<tr>
                    <td>' . e($cliente['nombre']) . '</td>
                    <td>' . e($cliente['correo']) . '</td>
                    <td>' . e($cliente['telefono'] ?? '') . '</td>
                    <td>' . e($cliente['ciudad'] ?? '') . '</td>
                    <td>' . e($cliente['direccion'] ?? '') . '</td>
                  </tr>';
        }

        echo '</tbody></table></div>';
    }

    echo '</section></main>', pageEnd();
    exit;
}



if ($page === 'mascotas') {
    requireRole(['administrador']);

    $mensajeMascotas = '';
    $errorMascotas = '';

    // Registrar una mascota
    if ($_SERVER['REQUEST_METHOD'] === 'POST'
        && ($_POST['action'] ?? '') === 'crear_mascota') {

        $clienteId = filter_var($_POST['cliente_id'] ?? '', FILTER_VALIDATE_INT);
        $nombre = trim((string)($_POST['nombre'] ?? ''));
        $especie = trim((string)($_POST['especie'] ?? ''));
        $raza = trim((string)($_POST['raza'] ?? ''));
        $fecha = trim((string)($_POST['fecha_nacimiento'] ?? ''));
        $peso = trim((string)($_POST['peso'] ?? ''));
        $sexo = (string)($_POST['sexo'] ?? 'No especificado');
        $notas = trim((string)($_POST['notas'] ?? ''));

        $sexosPermitidos = ['Macho', 'Hembra', 'No especificado'];

        if (!$clienteId || $nombre === '' || $especie === '') {
            $errorMascotas = 'Selecciona un propietario y completa el nombre y la especie.';
        } elseif (!in_array($sexo, $sexosPermitidos, true)) {
            $errorMascotas = 'Selecciona un sexo válido.';
        } elseif ($peso !== '' && (!is_numeric($peso) || (float)$peso < 0)) {
            $errorMascotas = 'El peso debe ser un número igual o mayor que cero.';
        } elseif ($fecha !== '' && (
            !DateTimeImmutable::createFromFormat('!Y-m-d', $fecha)
            || DateTimeImmutable::createFromFormat('!Y-m-d', $fecha)->format('Y-m-d') !== $fecha
        )) {
            $errorMascotas = 'La fecha de nacimiento no es válida.';
        } else {
            try {
                $pdo = Database::connection();

                $verificar = $pdo->prepare(
                    'SELECT id FROM clientes WHERE id = ?'
                );
                $verificar->execute([$clienteId]);

                if (!$verificar->fetch()) {
                    $errorMascotas = 'El propietario seleccionado no existe.';
                } else {
                    $insertar = $pdo->prepare(
                        'INSERT INTO mascotas
                        (cliente_id, nombre, especie, raza, fecha_nacimiento, peso, sexo, notas)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                    );

                    $insertar->execute([
                        $clienteId,
                        $nombre,
                        $especie,
                        $raza !== '' ? $raza : null,
                        $fecha !== '' ? $fecha : null,
                        $peso !== '' ? $peso : null,
                        $sexo,
                        $notas !== '' ? $notas : null
                    ]);

                    go('/?page=mascotas&registrada=1');
                }
            } catch (Throwable $ex) {
                error_log($ex->getMessage());
                $errorMascotas = 'No fue posible registrar la mascota.';
            }
        }
    }

    if (isset($_GET['registrada'])) {
        $mensajeMascotas = 'La mascota se registró correctamente.';
    }

    try {
        $pdo = Database::connection();

        $stmtClientes = $pdo->query(
            'SELECT c.id, u.nombre
             FROM clientes c
             INNER JOIN usuarios u ON u.id = c.usuario_id
             ORDER BY u.nombre'
        );
        $clientesDisponibles = $stmtClientes->fetchAll();

        $stmt = $pdo->query(
            'SELECT m.id, m.nombre, m.especie, m.raza,
                    m.fecha_nacimiento, m.peso, m.sexo,
                    u.nombre AS propietario, u.correo
             FROM mascotas m
             INNER JOIN clientes c ON c.id = m.cliente_id
             INNER JOIN usuarios u ON u.id = c.usuario_id
             ORDER BY m.nombre'
        );
        $mascotas = $stmt->fetchAll();

    } catch (Throwable $ex) {
        error_log($ex->getMessage());
        $mascotas = [];
        $clientesDisponibles = [];
        $errorMascotas = 'No fue posible cargar la información de mascotas.';
    }

    echo pageStart('Mascotas');
    echo '<header class="topbar">
            <div class="brand">Veterinaria Huellitas</div>
            <div><a class="logout" href="/?page=dashboard">Volver al panel</a></div>
          </header>';

    echo '<main class="container">
            <section class="welcome">
              <p class="eyebrow">ADMINISTRACIÓN</p>
              <h1>Mascotas</h1>
              <p>Consulta y registra los pacientes de la veterinaria.</p>
            </section>';

    if ($mensajeMascotas !== '') {
        echo '<p class="alert">' . e($mensajeMascotas) . '</p>';
    }

    if ($errorMascotas !== '') {
        echo '<p class="alert">' . e($errorMascotas) . '</p>';
    }

    echo '<section class="panel">
            <h2>Registrar nueva mascota</h2>';

    if (!$clientesDisponibles) {
        echo '<p>Primero debes registrar un cliente para poder asignarle una mascota.</p>';
    } else {
        echo '<form method="post" action="/?page=mascotas">
                <input type="hidden" name="action" value="crear_mascota">

                <label for="cliente_id">Propietario</label>
                <select id="cliente_id" name="cliente_id" required>
                  <option value="">Selecciona un propietario</option>';

        foreach ($clientesDisponibles as $cliente) {
            echo '<option value="' . (int)$cliente['id'] . '">'
                . e($cliente['nombre']) . '</option>';
        }

        echo '</select>

                <label for="nombre">Nombre de la mascota</label>
                <input id="nombre" name="nombre" type="text" maxlength="100" required>

                <label for="especie">Especie</label>
                <input id="especie" name="especie" type="text" maxlength="50" required>

                <label for="raza">Raza</label>
                <input id="raza" name="raza" type="text" maxlength="100">

                <label for="fecha_nacimiento">Fecha de nacimiento</label>
                <input id="fecha_nacimiento" name="fecha_nacimiento" type="date">

                <label for="peso">Peso (kg)</label>
                <input id="peso" name="peso" type="number" min="0" step="0.01">

                <label for="sexo">Sexo</label>
                <select id="sexo" name="sexo">
                  <option value="No especificado">No especificado</option>
                  <option value="Macho">Macho</option>
                  <option value="Hembra">Hembra</option>
                </select>

                <label for="notas">Notas</label>
                <textarea id="notas" name="notas" rows="3"></textarea>

                <button type="submit">Registrar mascota</button>
              </form>';
    }

    echo '</section>
          <section class="panel">
            <h2>Mascotas registradas</h2>';

    if (!$mascotas) {
        echo '<p>No hay mascotas registradas.</p>';
    } else {
        echo '<div style="overflow-x:auto"><table>
                <thead>
                  <tr>
                    <th>Mascota</th>
                    <th>Especie</th>
                    <th>Raza</th>
                    <th>Propietario</th>
                    <th>Correo</th>
                    <th>Fecha de nacimiento</th>
                    <th>Peso</th>
                    <th>Sexo</th>
                  </tr>
                </thead>
                <tbody>';

        foreach ($mascotas as $mascota) {
            echo '<tr>
                    <td>' . e((string)$mascota['nombre']) . '</td>
                    <td>' . e((string)$mascota['especie']) . '</td>
                    <td>' . e((string)($mascota['raza'] ?? '')) . '</td>
                    <td>' . e((string)$mascota['propietario']) . '</td>
                    <td>' . e((string)$mascota['correo']) . '</td>
                    <td>' . e((string)($mascota['fecha_nacimiento'] ?? '')) . '</td>
                    <td>' . e((string)($mascota['peso'] ?? '')) . '</td>
                    <td>' . e((string)$mascota['sexo']) . '</td>
                  </tr>';
        }

        echo '</tbody></table></div>';
    }

    echo '</section></main>', pageEnd();
    exit;
}


if ($page === 'citas') {
    requireRole(['administrador']);

    $pdo = Database::connection();
    $citaError = '';
    $citaSuccess = '';


    if ($_SERVER['REQUEST_METHOD'] === 'POST' &&
        ($_POST['action'] ?? '') === 'actualizar_estado') {

        $citaId = filter_var($_POST['cita_id'] ?? '', FILTER_VALIDATE_INT);
        $nuevoEstado = $_POST['nuevo_estado'] ?? '';

        $estadosPermitidos = [
            'Programada',
            'Confirmada',
            'Atendida',
            'Cancelada'
        ];

        if (!$citaId || !in_array($nuevoEstado, $estadosPermitidos, true)) {
            $citaError = 'Los datos para actualizar la cita no son válidos.';
        } else {
            try {
                $q = $pdo->prepare(
                    'UPDATE citas SET estado = ? WHERE id = ?'
                );
                $q->execute([$nuevoEstado, $citaId]);

                go('/?page=citas&actualizada=1');
            } catch (Throwable $ex) {
                error_log($ex->getMessage());
                $citaError = 'No fue posible actualizar el estado de la cita.';
            }
        }
    }

    if (isset($_GET['actualizada'])) {
        $citaSuccess = 'El estado de la cita se actualizó correctamente.';
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' &&
        ($_POST['action'] ?? '') === 'crear_cita') {

        $mascotaId = filter_var($_POST['mascota_id'] ?? '', FILTER_VALIDATE_INT);
        $veterinarioId = filter_var($_POST['veterinario_id'] ?? '', FILTER_VALIDATE_INT);
        $servicioId = filter_var($_POST['servicio_id'] ?? '', FILTER_VALIDATE_INT);
        $fechaInput = trim($_POST['fecha_hora'] ?? '');
        $motivo = trim($_POST['motivo'] ?? '');

        $fecha = DateTime::createFromFormat('Y-m-d\TH:i', $fechaInput);
        $fechaErrores = DateTime::getLastErrors();

        if (!$mascotaId || !$veterinarioId || !$servicioId) {
            $citaError = 'Selecciona una mascota, un veterinario y un servicio.';
        } elseif (
            !$fecha ||
            ($fechaErrores !== false &&
            ($fechaErrores['warning_count'] > 0 || $fechaErrores['error_count'] > 0))
        ) {
            $citaError = 'Ingresa una fecha y hora válidas.';
        } else {
            try {
                $q = $pdo->prepare(
                    'CALL sp_registrar_cita(?, ?, ?, ?, ?)'
                );

                $q->execute([
                    $mascotaId,
                    $veterinarioId,
                    $servicioId,
                    $fecha->format('Y-m-d H:i:00'),
                    $motivo !== '' ? $motivo : null
                ]);

                $q->fetch(PDO::FETCH_ASSOC);
                $q->closeCursor();

                go('/?page=citas&registrada=1');
            } catch (PDOException $ex) {
                $mensajesPermitidos = [
                    'La fecha de la cita debe ser futura',
                    'El veterinario no existe o esta inactivo',
                    'La mascota no existe',
                    'El servicio no existe o no esta disponible',
                    'Existe una cita que se empalma con el horario'
                ];

                $mensaje = $ex->errorInfo[2] ?? '';

                if (
                    ($ex->errorInfo[0] ?? '') === '45000'
                    && in_array($mensaje, $mensajesPermitidos, true)
                ) {
                    $citaError = $mensaje;
                } else {
                    error_log($ex->getMessage());
                    $citaError = 'No fue posible registrar la cita. Revisa los datos e intenta nuevamente.';
                }
            } catch (Throwable $ex) {
                error_log($ex->getMessage());
                $citaError = 'Ocurrió un error al registrar la cita.';
            }
        }
    }

    if (isset($_GET['registrada'])) {
        $citaSuccess = 'La cita se registró correctamente.';
    }

    try {
        $mascotas = $pdo->query(
            'SELECT id, nombre, especie
             FROM mascotas
             ORDER BY nombre'
        )->fetchAll();

        $veterinarios = $pdo->query(
            'SELECT v.id, u.nombre, v.especialidad
             FROM veterinarios v
             INNER JOIN usuarios u ON u.id = v.usuario_id
             WHERE v.activo = 1
             ORDER BY u.nombre'
        )->fetchAll();

        $servicios = $pdo->query(
            'SELECT id, nombre, precio
             FROM servicios
             WHERE activo = 1
             ORDER BY nombre'
        )->fetchAll();

        $citas = $pdo->query(
            "SELECT c.id, c.fecha_hora, c.estado, c.motivo,
                    m.nombre AS mascota,
                    u.nombre AS veterinario,
                    s.nombre AS servicio
             FROM citas c
             INNER JOIN mascotas m ON m.id = c.mascota_id
             INNER JOIN veterinarios v ON v.id = c.veterinario_id
             INNER JOIN usuarios u ON u.id = v.usuario_id
             INNER JOIN servicios s ON s.id = c.servicio_id
             ORDER BY c.fecha_hora DESC"
        )->fetchAll();

    } catch (Throwable $ex) {
        error_log($ex->getMessage());
        $citaError = 'No fue posible cargar la información de las citas.';
        $mascotas = [];
        $veterinarios = [];
        $servicios = [];
        $citas = [];
    }

    echo pageStart('Gestión de citas');
    echo '<header class="topbar">
            <div class="brand">🐾 Veterinaria Huellitas</div>
            <div>'.e($_SESSION['user']['nombre']).'
              <a class="logout" href="/?page=logout">Cerrar sesión</a>
            </div>
          </header>
          <main class="container">
            <section class="welcome">
              <p class="eyebrow">GESTIÓN VETERINARIA</p>
              <h1>Agenda de citas</h1>
              <p>Registra y consulta las citas de las mascotas.</p>
              <a href="/?page=dashboard">← Volver al panel principal</a>
            </section>
            <section class="panel">
              <h2>Registrar nueva cita</h2>';

    if ($citaError !== '') {
        echo '<div class="alert">'.e($citaError).'</div>';
    }

    if ($citaSuccess !== '') {
        echo '<p class="alert">'.e($citaSuccess).'</p>';
    }

    if (!$mascotas || !$veterinarios || !$servicios) {
        echo '<p>Se necesitan mascotas, veterinarios y servicios activos para registrar una cita.</p>';
    } else {
        echo '<form method="post" action="/?page=citas">
                <input type="hidden" name="action" value="crear_cita">

                <label for="mascota_id">Mascota</label>
                <select id="mascota_id" name="mascota_id" required>
                  <option value="">Selecciona una mascota</option>';

        foreach ($mascotas as $mascota) {
            echo '<option value="'.(int)$mascota['id'].'">'.
                 e($mascota['nombre'].' - '.$mascota['especie']).
                 '</option>';
        }

        echo '</select>

              <label for="veterinario_id">Veterinario</label>
              <select id="veterinario_id" name="veterinario_id" required>
                <option value="">Selecciona un veterinario</option>';

        foreach ($veterinarios as $veterinario) {
            echo '<option value="'.(int)$veterinario['id'].'">'.
                 e($veterinario['nombre'].' - '.($veterinario['especialidad'] ?? 'General')).
                 '</option>';
        }

        echo '</select>

              <label for="servicio_id">Servicio</label>
              <select id="servicio_id" name="servicio_id" required>
                <option value="">Selecciona un servicio</option>';

        foreach ($servicios as $servicio) {
            echo '<option value="'.(int)$servicio['id'].'">'.
                 e($servicio['nombre'].' - $'.number_format((float)$servicio['precio'], 2)).
                 '</option>';
        }

        echo '</select>

              <label for="fecha_hora">Fecha y hora</label>
              <input type="datetime-local" id="fecha_hora"
                     name="fecha_hora" required
                     value="'.e(date('Y-m-d\TH:i', strtotime('+1 hour'))).'">

              <label for="motivo">Motivo de la cita</label>
              <textarea id="motivo" name="motivo"
                        rows="3" placeholder="Describe brevemente el motivo"></textarea>

              <button type="submit">Registrar cita</button>
              </form>';
    }

    echo '</section>
          <section class="panel">
            <h2>Citas registradas</h2>';

    if (!$citas) {
        echo '<p>No hay citas registradas.</p>';
    } else {
        echo '<div style="overflow-x:auto">
                <table>
                  <thead>
                    <tr>
                      <th>Mascota</th>
                      <th>Veterinario</th>
                      <th>Servicio</th>
                      <th>Fecha y hora</th>
                      <th>Estado</th>
                      <th>Motivo</th>
                      <th>Actualizar estado</th>
                    </tr>
                  </thead>
                  <tbody>';

        foreach ($citas as $cita) {
            echo '<tr>
                    <td>'.e($cita['mascota']).'</td>
                    <td>'.e($cita['veterinario']).'</td>
                    <td>'.e($cita['servicio']).'</td>
                    <td>'.e($cita['fecha_hora']).'</td>
                    <td>'.e($cita['estado']).'</td>
                    <td>'.e((string)($cita['motivo'] ?? '')).'</td>
                    <td>
                      <form method="post" action="/?page=citas">
                        <input type="hidden" name="action" value="actualizar_estado">
                        <input type="hidden" name="cita_id" value="'.(int)$cita['id'].'">
                        <select name="nuevo_estado" required>
  <option value="Programada" '.($cita['estado'] === 'Programada' ? 'selected' : '').'>Programada</option>
  <option value="Confirmada" '.($cita['estado'] === 'Confirmada' ? 'selected' : '').'>Confirmada</option>
  <option value="Atendida" '.($cita['estado'] === 'Atendida' ? 'selected' : '').'>Atendida</option>
  <option value="Cancelada" '.($cita['estado'] === 'Cancelada' ? 'selected' : '').'>Cancelada</option>
</select>
                        <button type="submit">Guardar</button>
                      </form>
                    </td>
                  </tr>';
        }

        echo '</tbody></table></div>';
    }

    echo '</section></main>', pageEnd();
    exit;
}


require __DIR__ . '/../cliente.php';
require __DIR__ . '/../agenda_veterinario.php';
require __DIR__ . '/../modulos.php';

if ($page === 'dashboard') {
    requireRole(['administrador','cliente','veterinario']);
    $user = $_SESSION['user'];
    $dbError = '';
    $counts = [];
    $totalPagado = null;
    try {
        $pdo = Database::connection();
        if ($user['rol'] === 'administrador') {
            foreach (['clientes'=>'SELECT COUNT(*) FROM clientes','mascotas'=>'SELECT COUNT(*) FROM mascotas','veterinarios'=>'SELECT COUNT(*) FROM veterinarios','citas'=>'SELECT COUNT(*) FROM citas','pagos'=>'SELECT COUNT(*) FROM pagos'] as $label=>$sql) {
                $counts[$label] = (int)$pdo->query($sql)->fetchColumn();
            }
        } elseif ($user['rol'] === 'cliente') {
            $q = $pdo->prepare('SELECT id FROM clientes WHERE usuario_id = ?');
            $q->execute([$user['id']]); $clientId = $q->fetchColumn();
            if ($clientId) {
                $q = $pdo->prepare('SELECT COUNT(*) FROM mascotas WHERE cliente_id = ?'); $q->execute([$clientId]); $counts['mascotas'] = (int)$q->fetchColumn();
                $q = $pdo->prepare('SELECT COUNT(*) FROM citas c JOIN mascotas m ON m.id=c.mascota_id WHERE m.cliente_id = ?'); $q->execute([$clientId]); $counts['citas'] = (int)$q->fetchColumn();
                $q = $pdo->prepare('SELECT COUNT(*) FROM pagos p JOIN citas c ON c.id=p.cita_id JOIN mascotas m ON m.id=c.mascota_id WHERE m.cliente_id = ?'); $q->execute([$clientId]); $counts['pagos'] = (int)$q->fetchColumn();
                $q = $pdo->prepare('SELECT fn_total_pagado_cliente(?)');
                $q->execute([$clientId]);
                $totalPagado = $q->fetchColumn();
                $q->closeCursor();
            }
        } else {
            $q = $pdo->prepare('SELECT id FROM veterinarios WHERE usuario_id = ?');
            $q->execute([$user['id']]); $vetId = $q->fetchColumn();
            if ($vetId) {
                $q = $pdo->prepare('SELECT COUNT(*) FROM citas WHERE veterinario_id = ?'); $q->execute([$vetId]); $counts['citas asignadas'] = (int)$q->fetchColumn();
                $q = $pdo->prepare("SELECT COUNT(*) FROM citas WHERE veterinario_id = ? AND estado = 'Programada'"); $q->execute([$vetId]); $counts['citas programadas'] = (int)$q->fetchColumn();
                $q = $pdo->prepare('SELECT COUNT(*) FROM consultas co JOIN citas c ON c.id=co.cita_id WHERE c.veterinario_id = ?'); $q->execute([$vetId]); $counts['consultas'] = (int)$q->fetchColumn();
            }
        }
    } catch (Throwable $ex) { $dbError = 'No fue posible cargar los indicadores desde MySQL. Revisa codigo/.env y ejecuta el script SQL.'; }
    echo pageStart('Panel principal');
    echo '<header class="topbar"><div class="brand">🐾 Veterinaria Huellitas</div><div>'.e($user['nombre']).' <span class="role">'.e(ucfirst($user['rol'])).'</span> <a class="logout" href="/?page=logout">Cerrar sesión</a></div></header><main class="container"><section class="welcome"><p class="eyebrow">PANEL PRINCIPAL</p><h1>¡Hola, '.e($user['nombre']).'!</h1><p>Bienvenido al sistema de gestión veterinaria.</p></section>';
    if ($dbError) echo '<p class="alert">'.e($dbError).'</p>';
    echo '<section class="stats">';
    foreach ($counts as $label=>$number) echo '<article class="stat"><span>'.e(ucfirst($label)).'</span><strong>'.(int)$number.'</strong></article>';
    if ($totalPagado !== null) {
    echo '<article class="stat">
        <span>Total pagado (MXN)</span>
        <strong>$' .
        number_format((float)$totalPagado, 2) .
        '</strong></article>';
}
    if (!$counts && !$dbError) echo '<p>Tu perfil está activo. No hay indicadores disponibles para esta cuenta.</p>';
    echo '</section><section class="panel"><h2>'.($user['rol']==='administrador'?'Accesos administrativos':($user['rol']==='cliente'?'Tus servicios':'Área veterinaria')).'</h2><div class="cards">';
    $items = match ($user['rol']) {
        'administrador' => [['Clientes','Gestión de propietarios'],['Mascotas','Expedientes de pacientes'],['Veterinarios','Personal y perfiles'],['Citas','Agenda y asignaciones'],['Atención clínica','Consultas y diagnósticos'],['Catálogos','Servicios y medicamentos'],['Pagos','Cobros registrados'],['Reportes','Citas, atención, consultas e ingresos']],
        'cliente' => [['Mis mascotas','Consulta de tus pacientes'],['Mis citas','Solicitudes y próximas citas'],['Historial médico','Consultas y recetas'],['Mis pagos','Estado de tus pagos']],
        default => [['Mi agenda','Citas asignadas'],['Consultas','Atenciones médicas'],['Diagnósticos','Registro clínico'],['Recetas','Tratamientos indicados']]
    };
    
foreach ($items as [$name, $desc]) {
    $url = '#';
    if ($user['rol'] === 'administrador') {
        $url = match ($name) {
            'Veterinarios' => '/?page=veterinarios',
            'Atención clínica' => '/?page=clinica',
            'Catálogos' => '/?page=catalogos',
            'Pagos' => '/?page=pagos',
            'Reportes' => '/?page=reportes',
            default => '#',
        };
    } elseif ($user['rol'] === 'cliente') {
        $url = match ($name) {
            'Mis mascotas' => '/?page=mis_mascotas',
            'Mis citas' => '/?page=mis_citas',
            'Historial médico' => '/?page=mi_historial',
            'Mis pagos' => '/?page=mis_pagos',
            default => '#',
        };
    } elseif ($user['rol'] === 'veterinario') {
    $url = match ($name) {
        'Mi agenda' => '/?page=mi_agenda',
        'Consultas', 'Diagnósticos', 'Recetas' => '/?page=clinica',
        default => '#',
    };
}

if ($user['rol'] === 'administrador') {
    if ($name === 'Clientes') {
        $url = '/?page=clientes';
    } elseif ($name === 'Mascotas') {
        $url = '/?page=mascotas';
    } elseif ($name === 'Citas') {
        $url = '/?page=citas';
    }
}

    echo '<article class="module"><span class="paw">🐾</span><h3>';

    if ($url !== '#') {
        echo '<a href="' . e($url) . '">' . e($name) . '</a>';
    } else {
        echo e($name);
    }

    echo '</h3><p>' . e($desc) . '</p></article>';
}
    echo '</div><p class="note"></p></section></main>', pageEnd();
    exit;
}
if (!empty($_SESSION['user'])) go('/?page=dashboard');
echo pageStart('Inicio de sesión');
echo '<main class="login-wrap"><section class="login-card"><div class="logo">🐾</div><p class="eyebrow">SISTEMA WEB DE GESTIÓN</p><h1>Veterinaria Huellitas</h1><p class="muted">Inicia sesión para continuar</p>';
if ($error !== '') echo '<div class="alert">'.e($error).'</div>';
echo '<form method="post" action="/"><input type="hidden" name="action" value="login"><label for="correo">Correo electrónico</label><input id="correo" name="correo" type="email" autocomplete="username" required placeholder="usuario@huellitas.test"><label for="password">Contraseña</label><input id="password" name="password" type="password" autocomplete="current-password" required placeholder="Ingresa tu contraseña"><button type="submit">Iniciar sesión</button></form><div class="demo"><strong>Cuentas de demostración</strong><p>admin@huellitas.test · cliente@huellitas.test · veterinario@huellitas.test</p><p>Contraseña para todas: <code>Huellitas123*</code></p></div></section></main>', pageEnd();
