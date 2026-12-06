<?php
// Administración de pacientes; incluido por public/index.php.
requireRole(['administrador']);

function amRows(PDO $db, string $sql, array $params=[]): array {
    $q=$db->prepare($sql); $q->execute($params); $rows=$q->fetchAll(); $q->closeCursor(); return $rows;
}
function amId($value): int {
    $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>4294967295]]);
    if ($id===false || $id===null) throw new DomainException('Selecciona un registro válido.');
    return (int)$id;
}
function amText($value,int $max,bool $required=false): string {
    if (!is_string($value)) throw new DomainException('Dato inválido.');
    $v=trim($value);
    if (($required && $v==='') || (function_exists('mb_strlen')?mb_strlen($v,'UTF-8'):strlen($v))>$max) throw new DomainException('Completa los campos obligatorios y revisa su longitud.');
    return $v;
}
function amEscape($value): string { return e((string)($value??'')); }
function amTable(array $headers,array $rows): void {
    if (!$rows) { echo '<p>No hay registros disponibles.</p>'; return; }
    echo '<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse"><thead><tr>';
    foreach ($headers as $label) echo '<th style="text-align:left;padding:8px">'.e($label).'</th>';
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) {
        echo '<tr>';
        foreach ($headers as $key=>$label) echo '<td style="padding:8px;vertical-align:top;border-bottom:1px solid #e2e8e4">'.amEscape($row[$key]??'—').'</td>';
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}
$_SESSION['am_csrf'] ??= bin2hex(random_bytes(32));
$amError=''; $amReady=false; $amDb=null; $amEdit=[]; $amPets=[]; $amOwners=[]; $amHistory=[]; $amRecipes=[]; $amPatient=[]; $amSearch='';
$amSex=['Macho','Hembra','No especificado'];
$amToday=(new DateTimeImmutable('now',new DateTimeZone('America/Chihuahua')))->format('Y-m-d');
try {
    $amDb=Database::connection();
    if (!amRows($amDb,"SELECT id FROM usuarios WHERE id=? AND rol='administrador' AND activo=1",[(int)$_SESSION['user']['id']])) {
        http_response_code(403); throw new DomainException('Tu cuenta no tiene permisos activos.');
    }
    $amReady=true;
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        if (!is_string($_POST['csrf']??null) || !hash_equals($_SESSION['am_csrf'],$_POST['csrf'])) throw new DomainException('Formulario expirado. Recarga la página.');
        $action=$_POST['action']??'';
        if (!in_array($action,['crear_mascota','editar_mascota'],true)) throw new DomainException('Operación no permitida.');
        $nombre=amText($_POST['nombre']??'',100,true);
        $especie=amText($_POST['especie']??'',50,true);
        $raza=amText($_POST['raza']??'',100);
        $fecha=amText($_POST['fecha_nacimiento']??'',10);
        $peso=amText($_POST['peso']??'',7);
        $sexo=$_POST['sexo']??'';
        $notas=amText($_POST['notas']??'',10000);
        if (!in_array($sexo,$amSex,true)) throw new DomainException('Selecciona un sexo válido.');
        if ($fecha!=='') {
            $d=DateTimeImmutable::createFromFormat('!Y-m-d',$fecha);
            if (!$d || $d->format('Y-m-d')!==$fecha || $fecha<'1000-01-01' || $fecha>$amToday) throw new DomainException('La fecha de nacimiento debe ser válida y no futura.');
        }
        if ($peso!=='' && !preg_match('/^\d{1,4}(?:\.\d{1,2})?$/D',$peso)) throw new DomainException('El peso debe estar entre 0 y 9999.99 kg, con hasta dos decimales.');
        $values=[$nombre,$especie,$raza===''?null:$raza,$fecha===''?null:$fecha,$peso===''?null:$peso,$sexo,$notas===''?null:$notas];
        $amDb->beginTransaction();
        if ($action==='crear_mascota') {
            $owner=amId($_POST['cliente_id']??null);
            if (!amRows($amDb,"SELECT c.id FROM clientes c JOIN usuarios u ON u.id=c.usuario_id WHERE c.id=? AND u.rol='cliente' AND u.activo=1 FOR SHARE",[$owner])) throw new DomainException('El propietario no existe o su cuenta está inactiva.');
            $q=$amDb->prepare('INSERT INTO mascotas(cliente_id,nombre,especie,raza,fecha_nacimiento,peso,sexo,notas) VALUES(?,?,?,?,?,?,?,?)');
            $q->execute(array_merge([$owner],$values));
        } else {
            $id=amId($_POST['mascota_id']??null);
            if (!amRows($amDb,'SELECT id FROM mascotas WHERE id=? FOR SHARE',[$id])) throw new DomainException('La mascota no existe.');
            // No se reasigna el propietario: se preserva el acceso al expediente histórico.
            $q=$amDb->prepare('UPDATE mascotas SET nombre=?,especie=?,raza=?,fecha_nacimiento=?,peso=?,sexo=?,notas=? WHERE id=?');
            $q->execute(array_merge($values,[$id]));
        }
        $amDb->commit(); go('/?page=mascotas&guardada=1');
    }
} catch(Throwable $ex) {
    if ($amDb instanceof PDO && $amDb->inTransaction()) $amDb->rollBack();
    if ($ex instanceof DomainException) $amError=$ex->getMessage();
    else { error_log($ex->getMessage()); $amError='No fue posible completar la operación.'; }
}
if ($amReady) {
    try {
        $amOwners=amRows($amDb,"SELECT c.id,u.nombre,u.correo FROM clientes c JOIN usuarios u ON u.id=c.usuario_id WHERE u.rol='cliente' AND u.activo=1 ORDER BY u.nombre,c.id");
        $base='SELECT m.*,u.nombre AS propietario,u.correo FROM mascotas m JOIN clientes cl ON cl.id=m.cliente_id JOIN usuarios u ON u.id=cl.usuario_id';
        $amSearch=amText($_GET['buscar']??'',190);
        $amPets=amRows($amDb,$base.($amSearch!==''?' WHERE LOCATE(?,m.nombre)>0 OR LOCATE(?,u.nombre)>0 OR LOCATE(?,u.correo)>0':'').' ORDER BY m.nombre,m.id',$amSearch!==''?[$amSearch,$amSearch,$amSearch]:[]);
        if (isset($_GET['editar'])) {
            $amEdit=amRows($amDb,$base.' WHERE m.id=?',[amId($_GET['editar'])])[0]??[];
            if (!$amEdit) throw new DomainException('La mascota no existe.');
        }
        if (isset($_GET['historial'])) {
            $id=amId($_GET['historial']);
            $amPatient=amRows($amDb,$base.' WHERE m.id=?',[$id])[0]??[];
            if (!$amPatient) throw new DomainException('La mascota no existe.');
            $q=$amDb->prepare('CALL sp_historial_mascota(?)'); $q->execute([$id]);
            $amHistory=array_values(array_filter($q->fetchAll(),static fn($r)=>$r['consulta_id']!==null)); $q->closeCursor();
            $amRecipes=amRows($amDb,'SELECT r.fecha_emision,r.indicaciones_generales,med.nombre AS medicamento,dr.dosis,dr.frecuencia,dr.duracion,dr.cantidad,dr.instrucciones FROM recetas r JOIN detalle_receta dr ON dr.receta_id=r.id JOIN medicamentos med ON med.id=dr.medicamento_id JOIN consultas co ON co.id=r.consulta_id JOIN citas c ON c.id=co.cita_id WHERE c.mascota_id=? ORDER BY r.fecha_emision DESC,r.id,dr.id',[$id]);
        }
    } catch(Throwable $ex) {
        if ($ex instanceof DomainException) $amError=$ex->getMessage();
        else { error_log($ex->getMessage()); $amError='No fue posible cargar toda la información.'; }
    }
}
echo pageStart('Mascotas');
echo '<header class="topbar"><div class="brand">Veterinaria Huellitas</div><a class="logout" href="/?page=dashboard">Volver al panel</a></header><main class="container"><section class="welcome"><p class="eyebrow">ADMINISTRACIÓN</p><h1>Mascotas</h1><p>Registra, actualiza y consulta los expedientes de los pacientes.</p></section>';
if ($amError!=='') echo '<p class="alert">'.e($amError).'</p>';
if ($amReady && $amError==='' && isset($_GET['guardada'])) echo '<p class="note">Mascota guardada correctamente.</p>';
if ($amReady) {
    if ($amPatient) {
        echo '<section class="panel" style="margin-bottom:20px"><h2>Expediente de '.amEscape($amPatient['nombre']).'</h2><p>Propietario: '.amEscape($amPatient['propietario']).'</p><h3>Consultas médicas</h3>';
        amTable(['fecha_consulta'=>'Fecha','sintomas'=>'Síntomas','observaciones'=>'Observaciones','diagnosticos'=>'Diagnósticos','tratamiento'=>'Tratamiento'],$amHistory);
        echo '<h3>Recetas</h3>';
        amTable(['fecha_emision'=>'Fecha','medicamento'=>'Medicamento','dosis'=>'Dosis','frecuencia'=>'Frecuencia','duracion'=>'Duración','cantidad'=>'Cantidad','indicaciones_generales'=>'Indicaciones','instrucciones'=>'Instrucciones'],$amRecipes);
        echo '<p><a href="/?page=mascotas">Cerrar expediente</a></p></section>';
    }
    echo '<section class="panel" style="margin-bottom:20px"><h2>'.($amEdit?'Editar mascota':'Registrar mascota').'</h2>';
    if (!$amEdit && !$amOwners) echo '<p>Primero registra o activa un cliente.</p>';
    else {
        echo '<form method="post" action="/?page=mascotas'.($amEdit?'&amp;editar='.(int)$amEdit['id']:'').'"><input type="hidden" name="csrf" value="'.e($_SESSION['am_csrf']).'"><input type="hidden" name="action" value="'.($amEdit?'editar_mascota':'crear_mascota').'">';
        if ($amEdit) echo '<input type="hidden" name="mascota_id" value="'.(int)$amEdit['id'].'"><p>Propietario: '.amEscape($amEdit['propietario']).'</p>';
        else {
            echo '<label for="am_cliente">Propietario</label><select id="am_cliente" name="cliente_id" required><option value="">Selecciona un propietario</option>';
            foreach ($amOwners as $owner) echo '<option value="'.(int)$owner['id'].'">'.amEscape($owner['nombre'].' — '.$owner['correo']).'</option>';
            echo '</select>';
        }
        foreach (['nombre'=>['Nombre',100,true],'especie'=>['Especie',50,true],'raza'=>['Raza',100,false]] as $key=>[$label,$max,$required]) echo '<label for="am_'.$key.'">'.$label.'</label><input id="am_'.$key.'" name="'.$key.'" type="text" maxlength="'.$max.'" value="'.amEscape($amEdit[$key]??'').'"'.($required?' required':'').'>';
        echo '<label for="am_fecha">Fecha de nacimiento</label><input id="am_fecha" name="fecha_nacimiento" type="date" min="1000-01-01" max="'.e($amToday).'" value="'.amEscape($amEdit['fecha_nacimiento']??'').'"><label for="am_peso">Peso (kg)</label><input id="am_peso" name="peso" type="number" min="0" max="9999.99" step="0.01" value="'.amEscape($amEdit['peso']??'').'"><label for="am_sexo">Sexo</label><select id="am_sexo" name="sexo">';
        foreach ($amSex as $sex) echo '<option value="'.e($sex).'"'.(($amEdit['sexo']??'No especificado')===$sex?' selected':'').'>'.e($sex).'</option>';
        echo '</select><label for="am_notas">Notas</label><textarea id="am_notas" name="notas" rows="3" maxlength="10000">'.amEscape($amEdit['notas']??'').'</textarea><button type="submit">'.($amEdit?'Guardar cambios':'Registrar mascota').'</button></form>';
        if ($amEdit) echo '<p><a href="/?page=mascotas">Cancelar edición</a></p>';
    }
    echo '</section><section class="panel"><h2>Mascotas registradas</h2><form method="get" action="/"><input type="hidden" name="page" value="mascotas"><label for="am_buscar">Buscar mascota o propietario</label><input id="am_buscar" name="buscar" type="search" maxlength="190" value="'.e($amSearch).'" placeholder="Nombre o correo"><button type="submit">Buscar</button></form><p><a href="/?page=mascotas">Ver todas</a></p>';
    if (!$amPets) echo '<p>No hay mascotas que coincidan.</p>';
    else {
        echo '<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse"><thead><tr>';
        foreach (['Nombre','Especie','Raza','Propietario','Peso (kg)','Sexo','Acciones'] as $label) echo '<th style="padding:8px;text-align:left">'.e($label).'</th>';
        echo '</tr></thead><tbody>';
        foreach ($amPets as $pet) {
            echo '<tr>';
            foreach (['nombre','especie','raza','propietario','peso','sexo'] as $key) echo '<td style="padding:8px;border-bottom:1px solid #e2e8e4">'.amEscape($pet[$key]??'—').'</td>';
            echo '<td style="padding:8px"><a href="/?page=mascotas&amp;editar='.(int)$pet['id'].'">Editar</a> · <a href="/?page=mascotas&amp;historial='.(int)$pet['id'].'">Expediente</a></td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</section>';
}
echo '</main>',pageEnd();
exit;
