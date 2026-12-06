<?php
// Agenda de solo lectura del veterinario. Se carga desde public/index.php.
if ($page !== 'mi_agenda') {
    return;
}
requireRole(['veterinario']);

$estadosAgenda = ['Programada', 'Confirmada', 'En atención', 'Atendida', 'Cancelada', 'No asistió'];
$desdeAgenda = $_GET['desde'] ?? '';
$hastaAgenda = $_GET['hasta'] ?? '';
$estadoAgenda = $_GET['estado'] ?? '';
$errorAgenda = '';
$citasAgenda = [];
$perfilAgenda = false;

function agendaFechaValida($valor): bool {
    if (!is_string($valor)) return false;
    if ($valor === '') return true;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $valor)) return false;
    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
    return $fecha !== false && $fecha->format('Y-m-d') === $valor;
}

try {
    $dbAgenda = Database::connection();
    $qAgenda = $dbAgenda->prepare("SELECT v.id FROM veterinarios v JOIN usuarios u ON u.id=v.usuario_id WHERE u.id=? AND u.rol='veterinario' AND u.activo=1 AND v.activo=1");
    $qAgenda->execute([(int)$_SESSION['user']['id']]);
    $idAgenda = $qAgenda->fetchColumn();
    $qAgenda->closeCursor();
    if (!$idAgenda) {
        http_response_code(403);
        throw new DomainException('El perfil del veterinario no está disponible.');
    }
    $perfilAgenda = true;
    if (!agendaFechaValida($desdeAgenda) || !agendaFechaValida($hastaAgenda) || ($desdeAgenda !== '' && $hastaAgenda !== '' && $desdeAgenda > $hastaAgenda)) {
        throw new DomainException('Selecciona un rango de fechas válido.');
    }
    if (!is_string($estadoAgenda) || ($estadoAgenda !== '' && !in_array($estadoAgenda, $estadosAgenda, true))) {
        throw new DomainException('Selecciona un estado válido.');
    }
    $sqlAgenda = 'SELECT c.id, c.fecha_hora, c.estado, c.motivo, m.nombre AS mascota, u.nombre AS propietario, s.nombre AS servicio FROM citas c JOIN mascotas m ON m.id=c.mascota_id JOIN clientes cl ON cl.id=m.cliente_id JOIN usuarios u ON u.id=cl.usuario_id JOIN servicios s ON s.id=c.servicio_id WHERE c.veterinario_id=?';
    $paramsAgenda = [(int)$idAgenda];
    if ($desdeAgenda !== '') {
        $sqlAgenda .= ' AND c.fecha_hora >= ?';
        $paramsAgenda[] = $desdeAgenda.' 00:00:00';
    }
    if ($hastaAgenda !== '') {
        $sqlAgenda .= ' AND c.fecha_hora <= ?';
        $paramsAgenda[] = $hastaAgenda.' 23:59:59';
    }
    if ($estadoAgenda !== '') {
        $sqlAgenda .= ' AND c.estado = ?';
        $paramsAgenda[] = $estadoAgenda;
    }
    $sqlAgenda .= ' ORDER BY c.fecha_hora ASC, c.id ASC';
    $qAgenda = $dbAgenda->prepare($sqlAgenda);
    $qAgenda->execute($paramsAgenda);
    $citasAgenda = $qAgenda->fetchAll();
    $qAgenda->closeCursor();
} catch (DomainException $ex) {
    $errorAgenda = $ex->getMessage();
} catch (Throwable $ex) {
    error_log($ex->getMessage());
    $errorAgenda = 'No fue posible cargar la agenda. Intenta nuevamente.';
}

echo pageStart('Mi agenda');
echo '<header class="topbar"><div class="brand">Veterinaria Huellitas</div><div><a class="logout" href="/?page=dashboard">Volver al panel</a></div></header><main class="container"><section class="welcome"><p class="eyebrow">ÁREA VETERINARIA</p><h1>Mi agenda</h1><p>Consulta únicamente tus citas asignadas.</p></section>';
if ($errorAgenda !== '') echo '<p class="alert">'.e($errorAgenda).'</p>';
if ($perfilAgenda) {
    echo '<section class="panel" style="margin-bottom:20px"><h2>Filtros</h2><form method="get"><input type="hidden" name="page" value="mi_agenda"><label for="agenda-desde">Desde</label><input id="agenda-desde" type="date" name="desde" value="'.e(is_string($desdeAgenda)?$desdeAgenda:'').'"><label for="agenda-hasta">Hasta</label><input id="agenda-hasta" type="date" name="hasta" value="'.e(is_string($hastaAgenda)?$hastaAgenda:'').'"><label for="agenda-estado">Estado</label><select id="agenda-estado" name="estado"><option value="">Todos</option>';
    foreach ($estadosAgenda as $opcionAgenda) {
        echo '<option value="'.e($opcionAgenda).'"'.($estadoAgenda===$opcionAgenda?' selected':'').'>'.e($opcionAgenda).'</option>';
    }
    echo '</select><button type="submit">Filtrar citas</button></form><p><a href="/?page=mi_agenda">Limpiar filtros</a></p></section>';
    if ($errorAgenda === '') {
        echo '<section class="panel"><h2>Citas asignadas ('.count($citasAgenda).')</h2><p><a href="/?page=clinica">Ir a atención clínica</a></p>';
        if (!$citasAgenda) {
            echo '<p>No hay citas asignadas para estos filtros.</p>';
        } else {
            $columnasAgenda = ['id'=>'ID','fecha_hora'=>'Fecha y hora','mascota'=>'Mascota','propietario'=>'Propietario','servicio'=>'Servicio','estado'=>'Estado','motivo'=>'Motivo'];
            echo '<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse"><thead><tr>';
            foreach ($columnasAgenda as $tituloAgenda) echo '<th style="padding:10px;text-align:left;border-bottom:1px solid #dce5df">'.e($tituloAgenda).'</th>';
            echo '</tr></thead><tbody>';
            foreach ($citasAgenda as $filaAgenda) {
                echo '<tr>';
                foreach ($columnasAgenda as $claveAgenda=>$tituloAgenda) echo '<td style="padding:10px;border-bottom:1px solid #e6ebe7">'.e((string)($filaAgenda[$claveAgenda]??'—')).'</td>';
                echo '</tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</section>';
    }
}
echo '</main>', pageEnd();
exit;
