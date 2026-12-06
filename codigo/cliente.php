<?php
// Apartados del cliente. Este archivo se carga desde public/index.php.
if (!in_array($page, ['mis_mascotas', 'mis_citas', 'mi_historial', 'mis_pagos'], true)) {
    return;
}
requireRole(['cliente']);

function clienteConsulta(PDO $db, string $sql, array $params = []): array {
    $q = $db->prepare($sql);
    $q->execute($params);
    $rows = $q->fetchAll();
    $q->closeCursor();
    return $rows;
}

function clienteTabla(array $headers, array $rows): void {
    if (!$rows) {
        echo '<p>No hay registros disponibles.</p>';
        return;
    }
    echo '<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse"><thead><tr>';
    foreach ($headers as $label) {
        echo '<th style="text-align:left;padding:10px;border-bottom:1px solid #dce5df">'.e($label).'</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) {
        echo '<tr>';
        foreach ($headers as $key => $label) {
            echo '<td style="padding:10px;border-bottom:1px solid #e6ebe7;vertical-align:top">'.e((string)($row[$key] ?? '—')).'</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}

function clienteIdValido($value): int {
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]]);
    if ($id === false || $id === null) {
        throw new DomainException('Selecciona un registro válido.');
    }
    return (int)$id;
}

function clienteMascotaPropia(PDO $db, int $mascotaId, int $clienteId, bool $bloquear = false): bool {
    return (bool)clienteConsulta($db,
        'SELECT id FROM mascotas WHERE id = ? AND cliente_id = ?'.($bloquear ? ' FOR SHARE' : ''),
        [$mascotaId, $clienteId]
    );
}

$titulosCliente = [
    'mis_mascotas' => 'Mis mascotas',
    'mis_citas' => 'Mis citas',
    'mi_historial' => 'Historial médico',
    'mis_pagos' => 'Mis pagos',
];
$_SESSION['cliente_csrf'] ??= bin2hex(random_bytes(32));
$clienteError = '';
$datos = [];
$mascotasCliente = [];
$veterinariosCliente = [];
$serviciosCliente = [];
$historialCliente = [];
$recetasCliente = [];
$seleccion = 0;
$totalCliente = null;
$perfilDisponible = false;
$dbCliente = null;

try {
    $dbCliente = Database::connection();
    // El identificador del propietario se obtiene de la sesión, nunca de GET o POST.
    $perfil = clienteConsulta($dbCliente,
        "SELECT cl.id FROM clientes cl JOIN usuarios u ON u.id=cl.usuario_id
         WHERE u.id=? AND u.rol='cliente' AND u.activo=1",
        [(int)$_SESSION['user']['id']]
    );
    if (!$perfil) {
        http_response_code(403);
        throw new DomainException('El perfil del cliente no está disponible.');
    }
    $clienteId = (int)$perfil[0]['id'];
    $mascotasCliente = clienteConsulta($dbCliente,
        'SELECT id,nombre,especie,raza,fecha_nacimiento,peso,sexo,notas FROM mascotas WHERE cliente_id=? ORDER BY nombre,id',
        [$clienteId]
    );
    $perfilDisponible = true;

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($page !== 'mis_citas' || ($_POST['action'] ?? '') !== 'solicitar_cita') {
            throw new DomainException('Operación no permitida.');
        }
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['cliente_csrf'], $_POST['csrf'])) {
            throw new DomainException('La sesión del formulario expiró. Recarga la página.');
        }
        $mascotaId = clienteIdValido($_POST['mascota_id'] ?? null);
        $vetId = clienteIdValido($_POST['veterinario_id'] ?? null);
        $servicioId = clienteIdValido($_POST['servicio_id'] ?? null);
        if (!clienteMascotaPropia($dbCliente, $mascotaId, $clienteId)) {
            http_response_code(403);
            throw new DomainException('No tienes acceso a esa mascota.');
        }
        $fecha = $_POST['fecha_hora'] ?? '';
        $motivo = $_POST['motivo'] ?? '';
        if (!is_string($fecha) || !is_string($motivo) || strlen($motivo) > 4000) {
            throw new DomainException('Revisa la fecha y el motivo de la cita.');
        }
        $fechaObjeto = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $fecha);
        if (!$fechaObjeto || $fechaObjeto->format('Y-m-d\TH:i') !== $fecha) {
            throw new DomainException('Selecciona una fecha y hora válidas.');
        }
        // MySQL valida fecha futura, disponibilidad, servicio activo y empalmes.
        $q = $dbCliente->prepare('CALL sp_registrar_cita(?, ?, ?, ?, ?)');
        $q->execute([$mascotaId, $vetId, $servicioId, $fechaObjeto->format('Y-m-d H:i:s'), trim($motivo) ?: null]);
        $q->fetchColumn();
        $q->closeCursor();
        go('/?page=mis_citas&registrada=1');
    }

    if ($page === 'mis_citas') {
        $datos = clienteConsulta($dbCliente,
            'SELECT c.fecha_hora,m.nombre AS mascota,u.nombre AS veterinario,s.nombre AS servicio,c.estado,c.motivo
             FROM citas c JOIN mascotas m ON m.id=c.mascota_id
             JOIN veterinarios v ON v.id=c.veterinario_id JOIN usuarios u ON u.id=v.usuario_id
             JOIN servicios s ON s.id=c.servicio_id WHERE m.cliente_id=? ORDER BY c.fecha_hora DESC',
            [$clienteId]
        );
        $veterinariosCliente = clienteConsulta($dbCliente,
            'SELECT v.id,u.nombre FROM veterinarios v JOIN usuarios u ON u.id=v.usuario_id WHERE v.activo=1 AND u.activo=1 ORDER BY u.nombre');
        $serviciosCliente = clienteConsulta($dbCliente,
            'SELECT id,nombre,precio FROM servicios WHERE activo=1 ORDER BY nombre');
    } elseif ($page === 'mi_historial') {
        if (isset($_GET['mascota_id']) || $mascotasCliente) {
            $seleccion = isset($_GET['mascota_id']) ? clienteIdValido($_GET['mascota_id']) : (int)$mascotasCliente[0]['id'];
            // Mantiene el bloqueo de propiedad mientras se consulta la rutina de solo lectura.
            $dbCliente->beginTransaction();
            if (!clienteMascotaPropia($dbCliente, $seleccion, $clienteId, true)) {
                http_response_code(403);
                throw new DomainException('No tienes acceso a esa mascota.');
            }
            $filas = clienteConsulta($dbCliente, 'CALL sp_historial_mascota(?)', [$seleccion]);
            foreach ($filas as $fila) {
                if ($fila['consulta_id'] !== null) {
                    $historialCliente[] = $fila;
                }
            }
            $recetasCliente = clienteConsulta($dbCliente,
                'SELECT r.fecha_emision,med.nombre AS medicamento,dr.dosis,dr.frecuencia,dr.duracion,dr.cantidad,
                        r.indicaciones_generales,dr.instrucciones
                 FROM recetas r JOIN detalle_receta dr ON dr.receta_id=r.id
                 JOIN medicamentos med ON med.id=dr.medicamento_id
                 JOIN consultas co ON co.id=r.consulta_id JOIN citas c ON c.id=co.cita_id
                 JOIN mascotas m ON m.id=c.mascota_id
                 WHERE m.id=? AND m.cliente_id=? ORDER BY r.fecha_emision DESC,r.id DESC',
                [$seleccion, $clienteId]
            );
            $dbCliente->commit();
        }
    } elseif ($page === 'mis_pagos') {
        $datos = clienteConsulta($dbCliente,
            'SELECT p.monto,p.metodo_pago,p.estado,p.fecha_pago,p.referencia,m.nombre AS mascota,s.nombre AS servicio
             FROM pagos p JOIN citas c ON c.id=p.cita_id JOIN mascotas m ON m.id=c.mascota_id
             JOIN servicios s ON s.id=c.servicio_id WHERE m.cliente_id=? ORDER BY p.id DESC',
            [$clienteId]
        );
        $q = $dbCliente->prepare('SELECT fn_total_pagado_cliente(?)');
        $q->execute([$clienteId]);
        $totalCliente = $q->fetchColumn();
        $q->closeCursor();
    }
} catch (Throwable $ex) {
    if ($dbCliente instanceof PDO && $dbCliente->inTransaction()) {
        $dbCliente->rollBack();
    }
    $permitidos = [
        'La mascota no existe', 'La fecha de la cita debe ser futura',
        'El veterinario no existe o esta inactivo', 'El servicio no existe o no esta disponible',
        'Existe una cita que se empalma con el horario',
    ];
    if ($ex instanceof DomainException) {
        $clienteError = $ex->getMessage();
    } elseif ($ex instanceof PDOException && ($ex->errorInfo[0] ?? '') === '45000'
        && in_array($ex->errorInfo[2] ?? '', $permitidos, true)) {
        $clienteError = $ex->errorInfo[2];
    } else {
        error_log($ex->getMessage());
        $clienteError = 'No fue posible completar la operación. Intenta nuevamente.';
    }
    // En solicitudes de historial fallidas, nunca mostrar resultados parciales.
    $historialCliente = [];
    $recetasCliente = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $perfilDisponible && $page === 'mis_citas') {
        // Conserva el mensaje y permite volver al formulario sin reenviar el POST.
        $_SESSION['cliente_error_cita'] = $clienteError;
        go('/?page=mis_citas');
    }
}
if ($page === 'mis_citas' && isset($_SESSION['cliente_error_cita'])) {
    $clienteError = (string)$_SESSION['cliente_error_cita'];
    unset($_SESSION['cliente_error_cita']);
}

echo pageStart($titulosCliente[$page]);
echo '<header class="topbar"><div class="brand">Veterinaria Huellitas</div><div>'.e($_SESSION['user']['nombre']).' <a class="logout" href="/?page=logout">Cerrar sesión</a></div></header>';
echo '<main class="container"><section class="welcome"><p class="eyebrow">ÁREA DEL CLIENTE</p><h1>'.e($titulosCliente[$page]).'</h1><a href="/?page=dashboard">← Volver al panel principal</a></section>';
if ($clienteError !== '') echo '<p class="alert">'.e($clienteError).'</p>';
if ($perfilDisponible) {
    if ($page === 'mis_mascotas') {
        echo '<section class="panel"><h2>Mascotas registradas</h2>';
        clienteTabla(['nombre'=>'Nombre','especie'=>'Especie','raza'=>'Raza','fecha_nacimiento'=>'Nacimiento','peso'=>'Peso (kg)','sexo'=>'Sexo'], $mascotasCliente);
        echo '</section>';
        if ($mascotasCliente) {
            echo '<section class="panel" style="margin-top:20px"><h2>Consultar historial</h2>';
            foreach ($mascotasCliente as $m) {
                echo '<p><a href="/?page=mi_historial&amp;mascota_id='.(int)$m['id'].'">Historial de '.e($m['nombre']).'</a></p>';
            }
            echo '</section>';
        }
    } elseif ($page === 'mis_citas') {
        if (isset($_GET['registrada']) && !$clienteError) echo '<p class="alert" style="background:#e8f5ec;color:#246044">Cita solicitada correctamente.</p>';
        echo '<section class="panel"><h2>Solicitar cita</h2>';
        if ($mascotasCliente && $veterinariosCliente && $serviciosCliente) {
            echo '<form method="post" action="/?page=mis_citas"><input type="hidden" name="action" value="solicitar_cita"><input type="hidden" name="csrf" value="'.e($_SESSION['cliente_csrf']).'">';
            echo '<label for="cl_mascota">Mascota</label><select id="cl_mascota" name="mascota_id" required><option value="">Selecciona...</option>';
            foreach ($mascotasCliente as $m) echo '<option value="'.(int)$m['id'].'">'.e($m['nombre']).'</option>';
            echo '</select><label for="cl_vet">Veterinario</label><select id="cl_vet" name="veterinario_id" required><option value="">Selecciona...</option>';
            foreach ($veterinariosCliente as $v) echo '<option value="'.(int)$v['id'].'">'.e($v['nombre']).'</option>';
            echo '</select><label for="cl_servicio">Servicio</label><select id="cl_servicio" name="servicio_id" required><option value="">Selecciona...</option>';
            foreach ($serviciosCliente as $s) echo '<option value="'.(int)$s['id'].'">'.e($s['nombre'].' - $'.number_format((float)$s['precio'],2)).'</option>';
            echo '</select><label for="cl_fecha">Fecha y hora</label><input id="cl_fecha" name="fecha_hora" type="datetime-local" required>';
            echo '<label for="cl_motivo">Motivo (opcional)</label><textarea id="cl_motivo" name="motivo" maxlength="1000" rows="3"></textarea><button type="submit">Solicitar cita</button></form>';
        } else echo '<p>No hay mascotas, veterinarios o servicios disponibles para solicitar citas.</p>';
        echo '</section><section class="panel" style="margin-top:20px"><h2>Mis citas registradas</h2>';
        clienteTabla(['fecha_hora'=>'Fecha','mascota'=>'Mascota','veterinario'=>'Veterinario','servicio'=>'Servicio','estado'=>'Estado','motivo'=>'Motivo'], $datos);
        echo '</section>';
    } elseif ($page === 'mi_historial') {
        echo '<section class="panel"><h2>Seleccionar mascota</h2>';
        if ($mascotasCliente) {
            echo '<form method="get"><input type="hidden" name="page" value="mi_historial"><label for="cl_historial">Mascota</label><select id="cl_historial" name="mascota_id" required>';
            foreach ($mascotasCliente as $m) echo '<option value="'.(int)$m['id'].'"'.((int)$m['id']===$seleccion?' selected':'').'>'.e($m['nombre']).'</option>';
            echo '</select><button type="submit">Consultar historial</button></form>';
        } else echo '<p>No tienes mascotas registradas.</p>';
        echo '</section>';
        if ($seleccion && !$clienteError) {
            echo '<section class="panel" style="margin-top:20px"><h2>Consultas médicas</h2>';
            clienteTabla(['fecha_consulta'=>'Fecha','sintomas'=>'Síntomas','observaciones'=>'Observaciones','tratamiento'=>'Tratamiento','diagnosticos'=>'Diagnósticos'], $historialCliente);
            echo '</section><section class="panel" style="margin-top:20px"><h2>Recetas</h2>';
            clienteTabla(['fecha_emision'=>'Fecha','medicamento'=>'Medicamento','dosis'=>'Dosis','frecuencia'=>'Frecuencia','duracion'=>'Duración','cantidad'=>'Cantidad','indicaciones_generales'=>'Indicaciones','instrucciones'=>'Instrucciones'], $recetasCliente);
            echo '</section>';
        }
    } elseif ($page === 'mis_pagos' && !$clienteError) {
        echo '<section class="stats"><article class="stat"><span>Total pagado (MXN)</span><strong>$'.number_format((float)$totalCliente,2).'</strong></article></section>';
        echo '<section class="panel"><h2>Pagos registrados</h2>';
        clienteTabla(['mascota'=>'Mascota','servicio'=>'Servicio','monto'=>'Monto (MXN)','metodo_pago'=>'Método','estado'=>'Estado','fecha_pago'=>'Fecha de pago','referencia'=>'Referencia'], $datos);
        echo '</section>';
    }
}
echo '</main>', pageEnd();
exit;
