<?php
// Reportes parametrizados de uso exclusivo del administrador.
if ($page !== 'reportes_pdf') return;
requireRole(['administrador']);
require_once __DIR__.'/pdf_huellitas.php';
$catalogos = [
    'mascota_id'=>['Mascota','SELECT id,CONCAT(nombre," (#",id,")") AS nombre FROM mascotas ORDER BY nombre,id'],
    'veterinario_id'=>['Veterinario','SELECT v.id,u.nombre FROM veterinarios v JOIN usuarios u ON u.id=v.usuario_id ORDER BY u.nombre'],
    'servicio_id'=>['Servicio','SELECT id,nombre FROM servicios ORDER BY nombre'],
    'cliente_id'=>['Cliente','SELECT cl.id,u.nombre FROM clientes cl JOIN usuarios u ON u.id=cl.usuario_id ORDER BY u.nombre'],
    'diagnostico_id'=>['Diagnóstico','SELECT id,nombre FROM diagnosticos ORDER BY nombre'],
];
$enums = [
    'estado'=>['Estado de cita',['Programada','Confirmada','En atención','Atendida','Cancelada','No asistió']],
    'estado_pago'=>['Estado de pago',['Pendiente','Pagado','Cancelado','Reembolsado']],
    'metodo_pago'=>['Método de pago',['Efectivo','Tarjeta de crédito','Tarjeta de débito','Transferencia','Otro']],
];
$reportes = [
    'citas'=>['Citas','v_citas_detalle','fecha_hora',['veterinario_id','servicio_id','estado'],['cita_id'=>'Cita','fecha_hora'=>'Fecha y hora','mascota'=>'Mascota','propietario'=>'Propietario','veterinario'=>'Veterinario','servicio'=>'Servicio','estado'=>'Estado']],
    'atendidas'=>['Mascotas atendidas','v_mascotas_atendidas','fecha_consulta',['mascota_id','veterinario_id','servicio_id'],['consulta_id'=>'Consulta','fecha_consulta'=>'Fecha de atención','mascota_id'=>'ID mascota','mascota'=>'Mascota','especie'=>'Especie','propietario'=>'Propietario','veterinario'=>'Veterinario','servicio'=>'Servicio']],
    'consultas'=>['Consultas médicas','v_consultas_detalle','fecha_consulta',['mascota_id','veterinario_id','diagnostico_id'],['consulta_id'=>'Consulta','fecha_consulta'=>'Fecha','mascota'=>'Mascota','veterinario'=>'Veterinario','diagnosticos'=>'Diagnósticos','sintomas'=>'Síntomas','observaciones'=>'Observaciones','tratamiento'=>'Tratamiento']],
    'ingresos'=>['Ingresos','v_pagos_detalle','fecha_pago',['cliente_id','estado_pago','servicio_id','metodo_pago'],['pago_id'=>'Pago','fecha_pago'=>'Fecha efectiva','propietario'=>'Cliente','mascota'=>'Mascota','servicio'=>'Servicio','estado_pago'=>'Estado','metodo_pago'=>'Método','monto'=>'Importe (MXN)','referencia'=>'Referencia']],
];
function repGet(string $key,string $default=''): string {
    $v=$_GET[$key]??$default;
    if (!is_string($v) || strlen($v)>200) throw new DomainException('Parámetro inválido.');
    return trim($v);
}
function repDate(string $v): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v)) return false;
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);
    return $d!==false && $d->format('Y-m-d')===$v && $v>='1000-01-01' && $v<'9999-12-31';
}
$tipo='citas';$desde=date('Y-m-01');$hasta=date('Y-m-t');$seleccion=[];$opciones=[];$rows=[];$err='';$resumen='';$desc='';$cfg=$reportes[$tipo];
try {
    $tipo=repGet('tipo','citas');
    if (!isset($reportes[$tipo])) throw new DomainException('Selecciona un reporte válido.');
    $cfg=$reportes[$tipo];
    [$titulo,$vista,$campoFecha,$filtros,$headers]=$cfg;
    $desde=repGet('desde',date('Y-m-01'));$hasta=repGet('hasta',date('Y-m-t'));
    if (($desde!==''&&!repDate($desde))||($hasta!==''&&!repDate($hasta))||($desde!==''&&$hasta!==''&&$desde>$hasta)) throw new DomainException('Revisa el intervalo de fechas.');
    $db=Database::connection();$where=[];$args=[];
    $desc='Desde: '.($desde?:'Sin límite').' | Hasta: '.($hasta?:'Sin límite');
    if ($desde!==''){$where[]="$campoFecha >= ?";$args[]=$desde.' 00:00:00';}
    if ($hasta!==''){$where[]="$campoFecha < ?";$args[]=(new DateTimeImmutable($hasta))->modify('+1 day')->format('Y-m-d').' 00:00:00';}
    foreach($filtros as $key){
        $v=repGet($key);$seleccion[$key]=$v;
        if(isset($catalogos[$key])){
            [$label,$sql]=$catalogos[$key];$opts=[];
            foreach($db->query($sql)->fetchAll() as $r)$opts[(string)$r['id']]=$r['nombre'];
        }else{[$label,$values]=$enums[$key];$opts=array_combine($values,$values);}
        $opciones[$key]=[$label,$opts];
        if($v==='')continue;
        if(!array_key_exists($v,$opts))throw new DomainException('Filtro inválido: '.$label.'.');
        if($key==='diagnostico_id'){$where[]='EXISTS (SELECT 1 FROM consulta_diagnostico cd WHERE cd.consulta_id=v.consulta_id AND cd.diagnostico_id=?)';}
        else{$where[]="v.$key = ?";}
        $args[]=$v;$desc.=' | '.$label.': '.$opts[$v];
    }
    // Identificadores SQL provienen exclusivamente del catálogo fijo, no de la petición.
    $sql="SELECT v.* FROM $vista v".($where?' WHERE '.implode(' AND ',$where):'')." ORDER BY v.$campoFecha DESC";
    $q=$db->prepare($sql);$q->execute($args);$rows=$q->fetchAll();$q->closeCursor();
    $resumen='Registros: '.count($rows);
    if($tipo==='atendidas')$resumen.=' | Mascotas distintas: '.count(array_unique(array_column($rows,'mascota_id')));
    if($tipo==='ingresos'){
        $centavos=0;
        foreach($rows as $r){if($r['estado_pago']==='Pagado'){$p=explode('.',(string)$r['monto'],2);$centavos+=(int)$p[0]*100+(int)str_pad($p[1]??'',2,'0');}}
        $resumen.=' | Total pagado: $'.number_format($centavos/100,2).' MXN (solo estado Pagado)';
        if($desde!==''||$hasta!=='')$desc.=' | Sin fecha efectiva: excluidos';
    }
    if(repGet('formato')==='pdf'){
        $pdf=huellitasPdf($titulo,$desc,$headers,$rows,$resumen);
        header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="huellitas-'.$tipo.'.pdf"');header('Cache-Control: no-store');header('Content-Length: '.strlen($pdf));echo $pdf;exit;
    }
}catch(DomainException $ex){$err=$ex->getMessage();http_response_code(400);}
catch(Throwable $ex){error_log('Reportes: '.$ex->getMessage());$err='No fue posible generar el reporte. Revisa la conexión y las vistas.';http_response_code(500);}
[$titulo,$vista,$campoFecha,$filtros,$headers]=$cfg;
echo pageStart('Reportes PDF');
echo '<header class="topbar"><div class="brand">Veterinaria Huellitas</div><div><a class="logout" href="/?page=dashboard">Volver al panel</a></div></header><main class="container"><section class="welcome"><p class="eyebrow">ADMINISTRACIÓN</p><h1>Reportes PDF</h1><p>Consulta y descarga los reportes con los filtros seleccionados.</p><p><a href="/?page=reportes">Ver resumen general anterior</a></p></section><section class="panel"><h2>Seleccionar reporte</h2><p>';
foreach($reportes as $key=>$r)echo '<a style="display:inline-block;margin:5px 14px 5px 0" href="/?page=reportes_pdf&amp;tipo='.e($key).'">'.e($r[0]).'</a>';
echo '</p><h2>'.e($titulo).'</h2>';
if($err!=='')echo '<p class="alert">'.e($err).'</p>';
echo '<form method="get" action="/"><input type="hidden" name="page" value="reportes_pdf"><input type="hidden" name="tipo" value="'.e(isset($reportes[$tipo])?$tipo:'citas').'"><label for="desde">Desde</label><input id="desde" type="date" name="desde" value="'.e($desde).'"><label for="hasta">Hasta</label><input id="hasta" type="date" name="hasta" value="'.e($hasta).'">';
foreach($opciones as $key=>[$label,$opts]){echo '<label for="'.e($key).'">'.e($label).'</label><select id="'.e($key).'" name="'.e($key).'"><option value="">Todos</option>';foreach($opts as $k=>$v)echo '<option value="'.e((string)$k).'"'.((string)$k===($seleccion[$key]??'')?' selected':'').'>'.e($v).'</option>';echo '</select>';}
if($tipo==='ingresos')echo '<p>Las fechas se aplican a la fecha efectiva de pago. Deja ambas vacías para incluir pendientes o cancelados sin fecha. El total suma únicamente pagos con estado Pagado.</p>';
echo '<button type="submit">Consultar</button> <button type="submit" name="formato" value="pdf">Descargar PDF</button></form></section><section class="panel"><h2>Resultados</h2>';
if($err===''){
    echo '<p>'.e($resumen).'</p>';
    if(!$rows)echo '<p>No hay registros para los filtros seleccionados.</p>';
    else{echo '<div style="overflow-x:auto"><table><thead><tr>';foreach($headers as $label)echo '<th>'.e($label).'</th>';echo '</tr></thead><tbody>';foreach($rows as $row){echo '<tr>';foreach($headers as $key=>$label)echo '<td>'.e((string)($row[$key]??'—')).'</td>';echo '</tr>';}echo '</tbody></table></div>';}
}
echo '</section></main>',pageEnd();exit;
