<?php
// Módulos adicionales. Se carga desde public/index.php después de los módulos originales.
if (!in_array($page, ['veterinarios','clinica','catalogos','pagos','reportes'], true)) { return; }
requireRole($page === 'clinica' ? ['administrador','veterinario'] : ['administrador']);

function hx($v): string { return e((string)($v ?? '')); }
function hrows(PDO $db, string $sql, array $args=[]): array { $q=$db->prepare($sql); $q->execute($args); return $q->fetchAll(); }
function hrun(PDO $db, string $sql, array $args=[]): void { $q=$db->prepare($sql); $q->execute($args); }
function hone(PDO $db, string $sql, array $args=[]): array { $r=hrows($db,$sql,$args); if (!$r) throw new DomainException('El registro seleccionado no existe o no está disponible.'); return $r[0]; }
function hstr(string $key, int $max=65535, bool $required=true): string { $v=$_POST[$key]??''; if (!is_string($v)) throw new DomainException('Dato inválido.'); $v=trim($v); if (($required && $v==='') || (function_exists('mb_strlen')?mb_strlen($v):strlen($v))>$max) throw new DomainException('Revisa el campo '.$key.'.'); return $v; }
function hid(string $key): int { $v=filter_var($_POST[$key]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]); if ($v===false || $v===null) throw new DomainException('Selecciona un registro válido.'); return $v; }
function henum(string $key,array $options): string { $v=hstr($key,100); if(!in_array($v,$options,true)) throw new DomainException('Opción inválida.'); return $v; }
function hmoney(string $key,bool $zero=false): string { $v=hstr($key,16); if(!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$v) || (!$zero && (float)$v<=0)) throw new DomainException('Ingresa un importe válido.'); return $v; }
function hdate(string $v): bool { $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v); return $d && $d->format('Y-m-d')===$v; }
function hfieldid(string $key): string { return 'h_'.($GLOBALS['hform_number']??0).'_'.$key; }
function hinput(string $key,string $label,string $type='text',$value='',bool $required=true,string $extra=''): void { echo '<label for="'.hx(hfieldid($key)).'">'.hx($label).'</label><input id="'.hx(hfieldid($key)).'" name="'.hx($key).'" type="'.hx($type).'" value="'.hx($value).'" '.($required?'required ':'').$extra.'>'; }
function harea(string $key,string $label,$value=''): void { echo '<label for="'.hx(hfieldid($key)).'">'.hx($label).'</label><textarea id="'.hx(hfieldid($key)).'" name="'.hx($key).'" rows="3">'.hx($value).'</textarea>'; }
function hselect(string $key,string $label,array $options,$selected=''): void { echo '<label for="'.hx(hfieldid($key)).'">'.hx($label).'</label><select id="'.hx(hfieldid($key)).'" name="'.hx($key).'" required><option value="">Selecciona...</option>'; foreach($options as $k=>$v) echo '<option value="'.hx($k).'"'.((string)$k===(string)$selected?' selected':'').'>'.hx($v).'</option>'; echo '</select>'; }
function hopts(array $rows,string $label='nombre'): array { $a=[]; foreach($rows as $r) $a[$r['id']]=$r[$label]; return $a; }
function hform(string $action, ?int $id=null): void { $GLOBALS['hform_number']=($GLOBALS['hform_number']??0)+1; echo '<form method="post"><input type="hidden" name="action" value="'.hx($action).'"><input type="hidden" name="csrf" value="'.hx($_SESSION['huellitas_csrf']).'">'; if($id!==null) echo '<input type="hidden" name="id" value="'.$id.'">'; }
function hbutton(string $label='Guardar'): void { echo '<button type="submit">'.hx($label).'</button></form>'; }
function hpanel(string $title): void { echo '<section class="panel" style="margin-bottom:20px"><h2>'.hx($title).'</h2>'; }
function htable(array $headers,array $rows,?callable $actions=null): void { if(!$rows){ echo '<p>No hay registros.</p>'; return; } echo '<div style="overflow-x:auto"><table><thead><tr>'; foreach($headers as $label) echo '<th>'.hx($label).'</th>'; if($actions) echo '<th>Acciones</th>'; echo '</tr></thead><tbody>'; foreach($rows as $r){echo '<tr>'; foreach($headers as $key=>$label) echo '<td>'.hx($r[$key]??'').'</td>'; if($actions){echo '<td>'; $actions($r); echo '</td>';} echo '</tr>';} echo '</tbody></table></div>'; }
function hedit(string $page,int $id,string $key='editar'): void { echo '<a href="/?page='.hx($page).'&amp;'.hx($key).'='.$id.'">Editar</a>'; }
function hget(string $key): int { return max(0,(int)($_GET[$key]??0)); }
function hvetScope(PDO $db): int { if($_SESSION['user']['rol']==='administrador') return 0; $r=hone($db,'SELECT id FROM veterinarios WHERE usuario_id=? AND activo=1',[(int)$_SESSION['user']['id']]); return (int)$r['id']; }
function happointment(PDO $db,int $id,int $vet): array { return hone($db,'SELECT id,estado,veterinario_id FROM citas WHERE id=?'.($vet?' AND veterinario_id=?':'' ).' FOR UPDATE',$vet?[$id,$vet]:[$id]); }
function hconsult(PDO $db,int $id,int $vet): array { return hone($db,'SELECT co.id,c.estado FROM consultas co JOIN citas c ON c.id=co.cita_id WHERE co.id=?'.($vet?' AND c.veterinario_id=?':'').' FOR SHARE',$vet?[$id,$vet]:[$id]); }

$_SESSION['huellitas_csrf'] ??= bin2hex(random_bytes(32));
$titles=['veterinarios'=>'Veterinarios','clinica'=>'Atención clínica','catalogos'=>'Catálogos','pagos'=>'Pagos','reportes'=>'Reportes'];
$methods=['Efectivo','Tarjeta de crédito','Tarjeta de débito','Transferencia','Otro'];
$err=''; $db=null; $vet=0; $scopeReady=false;
try {
    $db=Database::connection();
    if($page==='clinica') $vet=hvetScope($db);
    $scopeReady=true;
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!is_string($_POST['csrf']??null) || !hash_equals($_SESSION['huellitas_csrf'],$_POST['csrf'])) throw new DomainException('La sesión del formulario expiró. Intenta nuevamente.');
        $action=hstr('action',50);
        $transaccionEnMySQL =
    $page === 'clinica' && $action === 'consulta';

if (!$transaccionEnMySQL) {
    $db->beginTransaction();
}
        switch($page){
        case 'veterinarios':
            if($action==='vet_save'){
                $id=(int)($_POST['id']??0); $nombre=hstr('nombre',120); $correo=hstr('correo',190); $cedula=hstr('cedula',60); $especialidad=hstr('especialidad',120,false); $telefono=hstr('telefono',25,false); $pass=hstr('password',72,false);
                if(!filter_var($correo,FILTER_VALIDATE_EMAIL)) throw new DomainException('Correo inválido.');
                if(trim($nombre)==='') {
    throw new DomainException('El nombre del veterinario es obligatorio.');
}

if(trim($cedula)==='') {
    throw new DomainException('La cédula profesional es obligatoria.');
}

if($telefono!=='' && !preg_match('/^\+?[0-9\s-]{10,20}$/',$telefono)) {
    throw new DomainException('El teléfono debe tener un formato válido.');
}

if($telefono!=='' && strlen(preg_replace('/\D/','',$telefono))<10) {
    throw new DomainException('El teléfono debe contener al menos 10 dígitos.');
}
                if(($id===0 || $pass!=='') && (strlen($pass)<8 || strlen($pass)>72)) throw new DomainException('La contraseña debe tener entre 8 y 72 bytes.');
                if($id){ $r=hone($db,'SELECT usuario_id FROM veterinarios WHERE id=? FOR UPDATE',[$id]); $uid=$r['usuario_id']; hrun($db,'UPDATE usuarios SET nombre=?,correo=? WHERE id=? AND rol=\'veterinario\'',[$nombre,$correo,$uid]); if($pass!=='') hrun($db,'UPDATE usuarios SET password_hash=? WHERE id=?',[password_hash($pass,PASSWORD_DEFAULT),$uid]); hrun($db,'UPDATE veterinarios SET cedula_profesional=?,especialidad=?,telefono=? WHERE id=?',[$cedula,$especialidad,$telefono,$id]); }
                else { hrun($db,"INSERT INTO usuarios(nombre,correo,password_hash,rol,activo) VALUES(?,?,?,'veterinario',1)",[$nombre,$correo,password_hash($pass,PASSWORD_DEFAULT)]); $uid=$db->lastInsertId(); hrun($db,'INSERT INTO veterinarios(usuario_id,cedula_profesional,especialidad,telefono,activo) VALUES(?,?,?,?,1)',[$uid,$cedula,$especialidad,$telefono]); }
            } elseif($action==='vet_toggle'){
                $id=hid('id'); $r=hone($db,'SELECT usuario_id,activo FROM veterinarios WHERE id=? FOR UPDATE',[$id]); $active=1-(int)$r['activo']; hrun($db,'UPDATE veterinarios SET activo=? WHERE id=?',[$active,$id]); hrun($db,'UPDATE usuarios SET activo=? WHERE id=? AND rol=\'veterinario\'',[$active,$r['usuario_id']]);
            } else throw new DomainException('Acción inválida.');
            break;
        case 'catalogos':
            $kind=henum('kind',['servicios','medicamentos','diagnosticos']);
            if($action==='cat_save'){
                $id=(int)($_POST['id']??0); $nombre=hstr('nombre',$kind==='servicios'?120:150); $desc=hstr('descripcion',65535,false);
                if($id) hone($db,"SELECT id FROM $kind WHERE id=? FOR UPDATE",[$id]);
                if($kind==='servicios'){ $precio=hmoney('precio',true); $dur=hid('duracion'); if($dur>65535) throw new DomainException('Duración fuera de rango.'); if($id) hrun($db,'UPDATE servicios SET nombre=?,descripcion=?,precio=?,duracion_minutos=? WHERE id=?',[$nombre,$desc,$precio,$dur,$id]); else hrun($db,'INSERT INTO servicios(nombre,descripcion,precio,duracion_minutos) VALUES(?,?,?,?)',[$nombre,$desc,$precio,$dur]); }
                elseif($kind==='medicamentos'){ $pres=hstr('presentacion',100,false); if($id) hrun($db,'UPDATE medicamentos SET nombre=?,presentacion=?,descripcion=? WHERE id=?',[$nombre,$pres,$desc,$id]); else hrun($db,'INSERT INTO medicamentos(nombre,presentacion,descripcion) VALUES(?,?,?)',[$nombre,$pres,$desc]); }
                else { if($id) hrun($db,'UPDATE diagnosticos SET nombre=?,descripcion=? WHERE id=?',[$nombre,$desc,$id]); else hrun($db,'INSERT INTO diagnosticos(nombre,descripcion) VALUES(?,?)',[$nombre,$desc]); }
            } elseif($action==='cat_toggle' && $kind!=='diagnosticos'){ $id=hid('id'); hone($db,"SELECT id FROM $kind WHERE id=? FOR UPDATE",[$id]); hrun($db,"UPDATE $kind SET activo=1-activo WHERE id=?",[$id]); }
            else throw new DomainException('Acción inválida.');
            break;
        case 'clinica':
            if($action==='consulta'){
    $cid = hid('cita_id');

    $s = hstr('sintomas', 65535, false);
    $o = hstr('observaciones', 65535, false);
    $t = hstr('tratamiento', 65535, false);

    $q = $db->prepare(
        'CALL sp_registrar_consulta(?, ?, ?, ?, ?)'
    );

    $q->execute([$cid, $vet, $s, $o, $t]);
    $q->fetchColumn();
    $q->closeCursor();} elseif($action==='diagnostico'){
                $co=hid('consulta_id'); hconsult($db,$co,$vet); $diag=hid('diagnostico_id'); hone($db,'SELECT id FROM diagnosticos WHERE id=?',[$diag]); hrun($db,'INSERT INTO consulta_diagnostico(consulta_id,diagnostico_id,notas) VALUES(?,?,?)',[$co,$diag,hstr('notas',65535,false)]);
            } elseif($action==='receta'){
                $co=hid('consulta_id'); hconsult($db,$co,$vet); $med=hid('medicamento_id'); hone($db,'SELECT id FROM medicamentos WHERE id=? AND activo=1',[$med]); $dosis=hstr('dosis',100); $frecuencia=hstr('frecuencia',100); $duracion=hstr('duracion',100); $cantidad=hid('cantidad'); if($cantidad>4294967295) throw new DomainException('Cantidad fuera de rango.');
                hrun($db,'INSERT INTO recetas(consulta_id,indicaciones_generales) VALUES(?,?)',[$co,hstr('indicaciones',65535,false)]); $rid=$db->lastInsertId(); hrun($db,'INSERT INTO detalle_receta(receta_id,medicamento_id,dosis,frecuencia,duracion,cantidad,instrucciones) VALUES(?,?,?,?,?,?,?)',[$rid,$med,$dosis,$frecuencia,$duracion,$cantidad,hstr('instrucciones',65535,false)]);
            } else throw new DomainException('Acción inválida.');
            break;
        case 'pagos':
            if($action==='pago_create'){
                $cid=hid('cita_id'); $c=happointment($db,$cid,0); if(in_array($c['estado'],['Cancelada','No asistió'],true)) throw new DomainException('Selecciona una cita válida para cobrar.'); $m=hmoney('monto'); $met=henum('metodo',$methods); $st=henum('estado',['Pendiente','Pagado']); $ref=hstr('referencia',120,false);
                hrun($db,"INSERT INTO pagos(cita_id,monto,metodo_pago,estado,fecha_pago,referencia) VALUES(?,?,?,?,IF(?='Pagado',NOW(),NULL),?)",[$cid,$m,$met,$st,$st,$ref]);
            } elseif($action==='pago_estado'){
                $id=hid('id'); $r=hone($db,'SELECT estado FROM pagos WHERE id=? FOR UPDATE',[$id]); $st=henum('estado',['Pendiente','Pagado','Cancelado','Reembolsado']); $allowed=['Pendiente'=>['Pagado','Cancelado'],'Pagado'=>['Reembolsado'],'Cancelado'=>[],'Reembolsado'=>[]]; if(!in_array($st,$allowed[$r['estado']]??[],true)) throw new DomainException('Cambio de estado no permitido.');
                hrun($db,"UPDATE pagos SET estado=?,fecha_pago=IF(?='Pagado',NOW(),fecha_pago) WHERE id=?",[$st,$st,$id]);
            } else throw new DomainException('Acción inválida.');
            break;
        default: throw new DomainException('Acción inválida.');
        }
        if (!$transaccionEnMySQL) {
    $db->commit();
}

go('/?page='.$page.'&guardado=1');
    }
} catch (Throwable $ex) {
    if ($db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }

    $mensajesPermitidos = [
    'La cita no existe',
    'La cita no pertenece al veterinario',
    'La cita no puede ser atendida',
    'La cita ya tiene una consulta registrada',
    'Registra al menos un dato clinico',
    'El monto del pago debe ser mayor a cero',
    'Estado inicial del pago no permitido',
    'Un pago marcado como Pagado debe tener fecha de pago',
    'Un pago pendiente no debe tener fecha de pago',
    'Cambio de estado del pago no permitido',
    'El pago debe conservar su fecha de pago',
    'El pago no debe tener fecha de pago'
];

    if ($ex instanceof DomainException) {
        $err = $ex->getMessage();

    } elseif (
        $ex instanceof PDOException
        && ($ex->errorInfo[0] ?? '') === '45000'
        && in_array(
            $ex->errorInfo[2] ?? '',
            $mensajesPermitidos,
            true
        )
    ) {
        $err = $ex->errorInfo[2];

        } elseif (
        $ex instanceof PDOException
        && ($ex->errorInfo[0] ?? '') === '23000'
        && (int)($ex->errorInfo[1] ?? 0) === 1062
    ) {
        $detalle = $ex->errorInfo[2] ?? '';

        if (str_contains($detalle, 'correo')) {
            $err = 'Ese correo electrónico ya está registrado.';
        } elseif (str_contains($detalle, 'cedula_profesional')) {
            $err = 'Esa cédula profesional ya está registrada.';
        } else {
            $err = 'Ya existe un registro con alguno de los datos proporcionados.';
        }

    } elseif (
        $ex instanceof PDOException
        && ($ex->errorInfo[0] ?? '') === '23000'
    ) {
        $err = 'No se puede completar la operación porque existe una relación con otros registros.';

    } else {
        error_log($ex->getMessage());
        $err = 'No se pudo completar la operación. Revisa los datos o la conexión.';
    }
}

echo pageStart($titles[$page]);
echo '<header class="topbar"><div class="brand">🐾 Veterinaria Huellitas</div><div>'.hx($_SESSION['user']['nombre']).' <a class="logout" href="/?page=logout">Cerrar sesión</a></div></header><main class="container"><section class="welcome"><p class="eyebrow">GESTIÓN VETERINARIA</p><h1>'.hx($titles[$page]).'</h1><a href="/?page=dashboard">← Volver al panel principal</a></section>';
if($err) echo '<p class="alert">'.hx($err).'</p>'; elseif(isset($_GET['guardado'])) echo '<p class="alert" style="background:#e8f5ec;color:#246044">Cambios guardados correctamente.</p>';
try {
if(!$db instanceof PDO || !$scopeReady) throw new DomainException('No hay conexión o el perfil no está disponible.');
if($page==='veterinarios'){
    $rows=hrows($db,'SELECT v.id,u.nombre,u.correo,v.cedula_profesional,v.especialidad,v.telefono,v.activo FROM veterinarios v JOIN usuarios u ON u.id=v.usuario_id ORDER BY u.nombre');
    $edit=hget('editar'); $r=$edit?hone($db,'SELECT v.id,u.nombre,u.correo,v.cedula_profesional,v.especialidad,v.telefono FROM veterinarios v JOIN usuarios u ON u.id=v.usuario_id WHERE v.id=?',[$edit]):[];
    hpanel($edit?'Editar veterinario':'Registrar veterinario'); hform('vet_save',$edit); hinput('nombre','Nombre completo','text',$r['nombre']??'',true,'maxlength="120"'); hinput('correo','Correo','email',$r['correo']??'',true,'maxlength="190"'); hinput('cedula','Cédula profesional','text',$r['cedula_profesional']??'',true,'maxlength="60"'); hinput('especialidad','Especialidad','text',$r['especialidad']??'',false,'maxlength="120"'); hinput('telefono','Teléfono','tel',$r['telefono']??'',false,'maxlength="25"'); hinput('password',$edit?'Nueva contraseña (opcional)':'Contraseña inicial','password','',!$edit,'minlength="8" maxlength="72" autocomplete="new-password"'); hbutton($edit?'Guardar cambios':'Registrar'); echo '</section>';
    hpanel('Veterinarios registrados'); foreach($rows as &$v) $v['estado']=$v['activo']?'Activo':'Inactivo'; unset($v); htable(['nombre'=>'Nombre','correo'=>'Correo','cedula_profesional'=>'Cédula','especialidad'=>'Especialidad','telefono'=>'Teléfono','estado'=>'Estado'],$rows,function($v){hedit('veterinarios',(int)$v['id']); hform('vet_toggle',(int)$v['id']); hbutton($v['activo']?'Desactivar':'Activar');}); echo '</section>';
} elseif($page==='catalogos'){
    foreach(['servicios'=>'Servicios','medicamentos'=>'Medicamentos','diagnosticos'=>'Diagnósticos'] as $kind=>$title){
        $edit=($_GET['tipo']??'')===$kind?hget('editar'):0; $r=$edit?hone($db,"SELECT * FROM $kind WHERE id=?",[$edit]):[]; $rows=hrows($db,"SELECT * FROM $kind ORDER BY nombre"); hpanel($title); echo '<h3>'.($edit?'Editar registro':'Nuevo registro').'</h3>'; hform('cat_save',$edit); echo '<input type="hidden" name="kind" value="'.hx($kind).'">'; hinput('nombre','Nombre','text',$r['nombre']??'',true,'maxlength="'.($kind==='servicios'?120:150).'"'); harea('descripcion','Descripción',$r['descripcion']??'');
        if($kind==='servicios'){hinput('precio','Precio (MXN)','number',$r['precio']??'0',true,'min="0" max="99999999.99" step="0.01"'); hinput('duracion','Duración (minutos)','number',$r['duracion_minutos']??30,true,'min="1" max="65535" step="1"');}
        if($kind==='medicamentos') hinput('presentacion','Presentación','text',$r['presentacion']??'',false,'maxlength="100"'); hbutton();
        $headers=['nombre'=>'Nombre','descripcion'=>'Descripción']; if($kind==='servicios') $headers+=['precio'=>'Precio (MXN)','duracion_minutos'=>'Minutos']; if($kind==='medicamentos') $headers+=['presentacion'=>'Presentación']; if($kind!=='diagnosticos'){ $headers+=['estado'=>'Estado']; foreach($rows as &$v) $v['estado']=$v['activo']?'Activo':'Inactivo'; unset($v); }
        htable($headers,$rows,function($v)use($kind){echo '<a href="/?page=catalogos&amp;tipo='.hx($kind).'&amp;editar='.(int)$v['id'].'">Editar</a>'; if($kind!=='diagnosticos'){hform('cat_toggle',(int)$v['id']); echo '<input type="hidden" name="kind" value="'.hx($kind).'">'; hbutton($v['activo']?'Desactivar':'Activar');}}); echo '</section>';
    }
} elseif($page==='clinica'){
    $scope=$vet?' AND c.veterinario_id=?':''; $args=$vet?[$vet]:[];
    $appointments=hrows($db,"SELECT c.id,CONCAT(m.nombre,' · ',c.fecha_hora,' · ',u.nombre) nombre FROM citas c JOIN mascotas m ON m.id=c.mascota_id JOIN veterinarios v ON v.id=c.veterinario_id JOIN usuarios u ON u.id=v.usuario_id LEFT JOIN consultas co ON co.cita_id=c.id WHERE co.id IS NULL AND c.estado NOT IN ('Cancelada','No asistió')".$scope.' ORDER BY c.fecha_hora DESC',$args);
    $consults=hrows($db,"SELECT co.id,CONCAT(m.nombre,' · ',co.fecha_consulta) nombre, m.nombre mascota,u.nombre veterinario,co.fecha_consulta,co.sintomas,co.observaciones,co.tratamiento,(SELECT GROUP_CONCAT(d.nombre SEPARATOR ', ') FROM consulta_diagnostico cd JOIN diagnosticos d ON d.id=cd.diagnostico_id WHERE cd.consulta_id=co.id) diagnosticos FROM consultas co JOIN citas c ON c.id=co.cita_id JOIN mascotas m ON m.id=c.mascota_id JOIN veterinarios v ON v.id=c.veterinario_id JOIN usuarios u ON u.id=v.usuario_id WHERE 1=1".$scope.' ORDER BY co.fecha_consulta DESC',$args);
    $diags=hrows($db,'SELECT id,nombre FROM diagnosticos ORDER BY nombre'); $meds=hrows($db,'SELECT id,nombre FROM medicamentos WHERE activo=1 ORDER BY nombre');
    hpanel('Registrar consulta'); if($appointments){hform('consulta'); hselect('cita_id','Cita',hopts($appointments)); harea('sintomas','Síntomas'); harea('observaciones','Observaciones'); harea('tratamiento','Tratamiento'); hbutton('Registrar consulta');}else echo '<p>No hay citas disponibles sin consulta.</p>'; echo '</section>';
    hpanel('Asignar diagnóstico'); if($consults&&$diags){hform('diagnostico'); hselect('consulta_id','Consulta',hopts($consults)); hselect('diagnostico_id','Diagnóstico',hopts($diags)); harea('notas','Notas clínicas'); hbutton('Asignar diagnóstico');}else echo '<p>Se requiere una consulta y un diagnóstico en el catálogo.</p>'; echo '</section>';
    hpanel('Registrar receta'); if($consults&&$meds){hform('receta'); hselect('consulta_id','Consulta',hopts($consults)); hselect('medicamento_id','Medicamento',hopts($meds)); hinput('dosis','Dosis'); hinput('frecuencia','Frecuencia'); hinput('duracion','Duración'); hinput('cantidad','Cantidad','number',1,true,'min="1" step="1"'); harea('indicaciones','Indicaciones generales'); harea('instrucciones','Instrucciones del medicamento'); hbutton('Registrar receta'); echo '<p class="muted">Para otro medicamento, registra una receta adicional.</p>';}else echo '<p>Se requiere una consulta y un medicamento activo.</p>'; echo '</section>';
    hpanel('Historial de consultas'); htable(['mascota'=>'Mascota','veterinario'=>'Veterinario','fecha_consulta'=>'Fecha','sintomas'=>'Síntomas','observaciones'=>'Observaciones','tratamiento'=>'Tratamiento','diagnosticos'=>'Diagnósticos'],$consults); echo '</section>';
    hpanel('Recetas registradas'); $rx=hrows($db,'SELECT m.nombre mascota,r.fecha_emision,med.nombre medicamento,dr.dosis,dr.frecuencia,dr.duracion,dr.cantidad,r.indicaciones_generales,dr.instrucciones FROM recetas r JOIN detalle_receta dr ON dr.receta_id=r.id JOIN medicamentos med ON med.id=dr.medicamento_id JOIN consultas co ON co.id=r.consulta_id JOIN citas c ON c.id=co.cita_id JOIN mascotas m ON m.id=c.mascota_id WHERE 1=1'.$scope.' ORDER BY r.fecha_emision DESC',$args); htable(['mascota'=>'Mascota','fecha_emision'=>'Fecha','medicamento'=>'Medicamento','dosis'=>'Dosis','frecuencia'=>'Frecuencia','duracion'=>'Duración','cantidad'=>'Cantidad','indicaciones_generales'=>'Indicaciones','instrucciones'=>'Instrucciones'],$rx); echo '</section>';
} elseif($page==='pagos'){
    $appointments=hrows($db,"SELECT c.id,CONCAT(m.nombre,' · ',s.nombre,' · ',c.fecha_hora) nombre FROM citas c JOIN mascotas m ON m.id=c.mascota_id JOIN servicios s ON s.id=c.servicio_id WHERE c.estado NOT IN ('Cancelada','No asistió') ORDER BY c.fecha_hora DESC");
    hpanel('Registrar pago'); if($appointments){hform('pago_create'); hselect('cita_id','Cita',hopts($appointments)); hinput('monto','Monto (MXN)','number','',true,'min="0.01" max="99999999.99" step="0.01"'); hselect('metodo','Método de pago',array_combine($methods,$methods)); hselect('estado','Estado',['Pendiente'=>'Pendiente','Pagado'=>'Pagado'],'Pendiente'); hinput('referencia','Referencia','text','',false,'maxlength="120"'); hbutton('Registrar pago');} else echo '<p>No hay citas disponibles.</p>'; echo '</section>';
    $rows=hrows($db,'SELECT p.id,m.nombre mascota,s.nombre servicio,p.monto,p.metodo_pago,p.estado,p.fecha_pago,p.referencia FROM pagos p JOIN citas c ON c.id=p.cita_id JOIN mascotas m ON m.id=c.mascota_id JOIN servicios s ON s.id=c.servicio_id ORDER BY p.id DESC'); hpanel('Pagos registrados'); htable(['mascota'=>'Mascota','servicio'=>'Servicio','monto'=>'Monto (MXN)','metodo_pago'=>'Método','estado'=>'Estado','fecha_pago'=>'Fecha de pago','referencia'=>'Referencia'],$rows,function($r){$opts=match($r['estado']){'Pendiente'=>['Pagado'=>'Pagado','Cancelado'=>'Cancelado'],'Pagado'=>['Reembolsado'=>'Reembolsado'],default=>[]}; if($opts){hform('pago_estado',(int)$r['id']); hselect('estado','Nuevo estado',$opts); hbutton();}else echo 'Sin cambios disponibles';}); echo '</section>';
} elseif($page==='reportes'){
    $from=(string)($_GET['desde']??date('Y-m-01')); $to=(string)($_GET['hasta']??date('Y-m-d')); hpanel('Periodo del reporte'); echo '<form method="get"><input type="hidden" name="page" value="reportes">'; hinput('desde','Desde','date',$from); hinput('hasta','Hasta','date',$to); hbutton('Generar reporte'); echo '</section>';
    if(!hdate($from)||!hdate($to)||$from>$to) throw new DomainException('Selecciona un rango de fechas válido.'); $end=(new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d'); $args=[$from,$end];
    $c=hone($db,"SELECT COUNT(*) citas, COALESCE(SUM(estado='Atendida'),0) atendidas, COUNT(DISTINCT CASE WHEN estado='Atendida' THEN mascota_id END) mascotas FROM citas WHERE fecha_hora>=? AND fecha_hora<?",$args); $co=hone($db,'SELECT COUNT(*) consultas FROM consultas WHERE fecha_consulta>=? AND fecha_consulta<?',$args); $p=hone($db,"SELECT COUNT(*) pagos,COALESCE(SUM(monto),0) ingresos FROM pagos WHERE estado='Pagado' AND fecha_pago>=? AND fecha_pago<?",$args);
    echo '<section class="stats">'; foreach(['Citas'=>$c['citas'],'Citas atendidas'=>$c['atendidas'],'Mascotas atendidas (únicas)'=>$c['mascotas'],'Consultas'=>$co['consultas'],'Pagos recibidos'=>$p['pagos'],'Ingresos MXN'=>'$'.number_format((float)$p['ingresos'],2)] as $label=>$n) echo '<article class="stat"><span>'.hx($label).'</span><strong>'.hx($n).'</strong></article>'; echo '</section>';
    hpanel('Detalle de citas');
htable(
    [
        'fecha_hora'=>'Fecha',
        'mascota'=>'Mascota',
        'veterinario'=>'Veterinario',
        'servicio'=>'Servicio',
        'estado'=>'Estado'
    ],
    hrows(
        $db,
        'SELECT fecha_hora, mascota, veterinario,
                servicio, estado
         FROM v_citas_detalle
         WHERE fecha_hora >= ? AND fecha_hora < ?
         ORDER BY fecha_hora',
        $args
    )
);
echo '</section>';
    hpanel('Detalle de consultas');
htable(
    [
        'fecha_consulta'=>'Fecha',
        'mascota'=>'Mascota',
        'veterinario'=>'Veterinario',
        'observaciones'=>'Observaciones',
        'diagnosticos'=>'Diagnósticos'
    ],
    hrows(
        $db,
        'SELECT fecha_consulta, mascota, veterinario,
                observaciones, diagnosticos
         FROM v_consultas_detalle
         WHERE fecha_consulta >= ? AND fecha_consulta < ?
         ORDER BY fecha_consulta',
        $args
    )
);
echo '</section>';
    hpanel('Detalle de ingresos (solo pagos en estado Pagado)');
htable(
    [
        'fecha_pago'=>'Fecha',
        'mascota'=>'Mascota',
        'monto'=>'Monto (MXN)',
        'metodo_pago'=>'Método',
        'referencia'=>'Referencia'
    ],
    hrows(
        $db,
        "SELECT fecha_pago, mascota, monto,
                metodo_pago, referencia
         FROM v_pagos_detalle
         WHERE estado_pago = 'Pagado'
         AND fecha_pago >= ? AND fecha_pago < ?
         ORDER BY fecha_pago",
        $args
    )
);
echo '<p class="muted">Los pagos reembolsados se excluyen del total.</p></section>';
}
} catch(Throwable $ex){error_log($ex->getMessage()); echo '<p class="alert">'.hx($ex instanceof DomainException?$ex->getMessage():'No se pudo cargar la información. Revisa los datos e intenta nuevamente.').'</p>';}
echo '</main>',pageEnd(); exit;
