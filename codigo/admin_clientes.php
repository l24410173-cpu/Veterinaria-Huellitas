<?php
// Gestión administrativa de clientes. Se incluye únicamente desde index.php.
requireRole(['administrador']);
function acText(string $key, int $max, bool $required=false): string {
    $v = $_POST[$key] ?? '';
    if (!is_string($v)) throw new DomainException('Dato inválido.');
    $v = trim($v);
    if (($required && $v === '') || (function_exists('mb_strlen') ? mb_strlen($v, 'UTF-8') : strlen($v)) > $max) {
        throw new DomainException('Revisa el campo '.$key.'.');
    }
    return $v;
}
function acId($value): int {
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>4294967295]]);
    if ($id === false || $id === null) throw new DomainException('Selecciona un cliente válido.');
    return (int)$id;
}
function acRows(PDO $db, string $sql, array $params=[]): array {
    $q=$db->prepare($sql); $q->execute($params); return $q->fetchAll();
}
function acRun(PDO $db, string $sql, array $params): void {
    $q=$db->prepare($sql); $q->execute($params);
}
function acField(string $key,string $label,string $type,int $max,string $value='',bool $required=false): void {
    echo '<label for="ac_'.e($key).'">'.e($label).'</label><input id="ac_'.e($key).'" name="'.e($key).'" type="'.e($type).'" maxlength="'.$max.'" value="'.e($value).'"'.($required?' required':'').($type==='password'?' autocomplete="new-password" minlength="8"':'').'>';
}
$_SESSION['ac_csrf'] ??= bin2hex(random_bytes(32));
$acError=''; $acRows=[]; $acEdit=[]; $acDb=null; $acReady=false;
try {
    $acDb=Database::connection();
    if (!acRows($acDb,"SELECT id FROM usuarios WHERE id=? AND rol='administrador' AND activo=1",[(int)$_SESSION['user']['id']])) {
        http_response_code(403); throw new DomainException('Tu cuenta no tiene permisos activos.');
    }
    $acReady=true;
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        if (!is_string($_POST['csrf']??null) || !hash_equals($_SESSION['ac_csrf'],$_POST['csrf'])) throw new DomainException('Formulario expirado. Recarga la página.');
        $action=$_POST['action']??'';
        if (!in_array($action,['crear_cliente','editar_cliente','estado_cliente'],true)) throw new DomainException('Acción no permitida.');
        $acDb->beginTransaction();
        if ($action!=='crear_cliente') {
            $id=acId($_POST['cliente_id']??null);
            $rows=acRows($acDb,"SELECT c.usuario_id,u.activo FROM clientes c JOIN usuarios u ON u.id=c.usuario_id WHERE c.id=? AND u.rol='cliente' FOR UPDATE",[$id]);
            if (!$rows) throw new DomainException('El cliente no existe.');
            $uid=(int)$rows[0]['usuario_id'];
        }
        if ($action==='estado_cliente') {
            $activo=$_POST['activo']??null;
            if (!in_array($activo,['0','1'],true)) throw new DomainException('Estado inválido.');
            acRun($acDb,"UPDATE usuarios SET activo=? WHERE id=? AND rol='cliente'",[(int)$activo,$uid]);
        } else {
            $nombre=acText('nombre',120,true); $correo=acText('correo',190,true);
            if (!filter_var($correo,FILTER_VALIDATE_EMAIL)) throw new DomainException('Escribe un correo válido.');
            $telefono=acText('telefono',25); $direccion=acText('direccion',180); $ciudad=acText('ciudad',100);
            if ($telefono!=='' && (!preg_match('/^\+?[0-9\s-]+$/D',$telefono) || strlen(preg_replace('/\D/','',$telefono))<10)) throw new DomainException('El teléfono debe contener al menos 10 dígitos.');
            $password=$_POST['password']??'';
            if (!is_string($password) || (($action==='crear_cliente'||$password!=='') && (strlen($password)<8||strlen($password)>72))) throw new DomainException('La contraseña debe tener entre 8 y 72 bytes.');
            if ($action==='crear_cliente') {
                acRun($acDb,"INSERT INTO usuarios(nombre,correo,password_hash,rol,activo) VALUES(?,?,?,'cliente',1)",[$nombre,$correo,password_hash($password,PASSWORD_DEFAULT)]);
                $uid=(int)$acDb->lastInsertId();
                acRun($acDb,'INSERT INTO clientes(usuario_id,telefono,direccion,ciudad) VALUES(?,?,?,?)',[$uid,$telefono?:null,$direccion?:null,$ciudad?:null]);
            } else {
                acRun($acDb,"UPDATE usuarios SET nombre=?,correo=? WHERE id=? AND rol='cliente'",[$nombre,$correo,$uid]);
                if ($password!=='') acRun($acDb,"UPDATE usuarios SET password_hash=? WHERE id=? AND rol='cliente'",[password_hash($password,PASSWORD_DEFAULT),$uid]);
                acRun($acDb,'UPDATE clientes SET telefono=?,direccion=?,ciudad=? WHERE id=?',[$telefono?:null,$direccion?:null,$ciudad?:null,$id]);
            }
        }
        $acDb->commit();
        go('/?page=clientes&guardado=1');
    }
} catch(Throwable $ex) {
    if ($acDb instanceof PDO && $acDb->inTransaction()) $acDb->rollBack();
    if ($ex instanceof DomainException) $acError=$ex->getMessage();
    elseif ($ex instanceof PDOException && (int)($ex->errorInfo[1]??0)===1062) $acError='El correo electrónico ya está registrado.';
    else { error_log($ex->getMessage()); $acError='No se pudo completar la operación. Intenta nuevamente.'; }
}
if ($acReady) {
    try {
        $sql="SELECT c.id,u.nombre,u.correo,u.activo,c.telefono,c.direccion,c.ciudad FROM clientes c JOIN usuarios u ON u.id=c.usuario_id WHERE u.rol='cliente'";
        $acRows=acRows($acDb,$sql.' ORDER BY u.nombre,c.id');
        if (isset($_GET['editar'])) {
            $acEdit=acRows($acDb,$sql.' AND c.id=?',[acId($_GET['editar'])])[0]??[];
            if (!$acEdit) throw new DomainException('El cliente no existe.');
        }
    } catch(Throwable $ex) { if ($ex instanceof DomainException) $acError=$ex->getMessage(); else {error_log($ex->getMessage()); $acError='No se pudo cargar la información.';} }
}
echo pageStart('Clientes');
echo '<header class="topbar"><div class="brand">Veterinaria Huellitas</div><a class="logout" href="/?page=dashboard">Volver al panel</a></header><main class="container"><section class="welcome"><p class="eyebrow">ADMINISTRACIÓN</p><h1>Clientes</h1><p>Gestiona los propietarios y sus cuentas de acceso.</p></section>';
if ($acError!=='') echo '<p class="alert">'.e($acError).'</p>';
if ($acReady && isset($_GET['guardado']) && $acError==='') echo '<p class="note">Cambios guardados correctamente.</p>';
if ($acReady) {
    echo '<section class="panel" style="margin-bottom:20px"><h2>'.($acEdit?'Editar cliente':'Registrar cliente').'</h2><form method="post" action="/?page=clientes'.($acEdit?'&amp;editar='.(int)$acEdit['id']:'').'"><input type="hidden" name="csrf" value="'.e($_SESSION['ac_csrf']).'"><input type="hidden" name="action" value="'.($acEdit?'editar_cliente':'crear_cliente').'">';
    if ($acEdit) echo '<input type="hidden" name="cliente_id" value="'.(int)$acEdit['id'].'">';
    acField('nombre','Nombre completo','text',120,(string)($acEdit['nombre']??''),true);
    acField('correo','Correo electrónico','email',190,(string)($acEdit['correo']??''),true);
    acField('telefono','Teléfono','tel',25,(string)($acEdit['telefono']??''));
    acField('direccion','Dirección','text',180,(string)($acEdit['direccion']??''));
    acField('ciudad','Ciudad','text',100,(string)($acEdit['ciudad']??''));
    acField('password',$acEdit?'Nueva contraseña (opcional)':'Contraseña inicial','password',72,'',!$acEdit);
    echo '<button type="submit">'.($acEdit?'Guardar cambios':'Registrar cliente').'</button></form>';
    if ($acEdit) echo '<p><a href="/?page=clientes">Cancelar edición</a></p>';
    echo '</section><section class="panel"><h2>Clientes registrados</h2>';
    if (!$acRows) echo '<p>No hay clientes registrados.</p>';
    else {
        echo '<div style="overflow-x:auto"><table><thead><tr><th>Nombre</th><th>Correo</th><th>Teléfono</th><th>Ciudad</th><th>Dirección</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>';
        foreach ($acRows as $r) {
            echo '<tr>';
            foreach (['nombre','correo','telefono','ciudad','direccion'] as $key) echo '<td>'.e((string)($r[$key]??'')).'</td>';
            $active=(int)$r['activo']===1;
            echo '<td>'.($active?'Activo':'Inactivo').'</td><td><a href="/?page=clientes&amp;editar='.(int)$r['id'].'">Editar</a><form method="post" action="/?page=clientes"><input type="hidden" name="csrf" value="'.e($_SESSION['ac_csrf']).'"><input type="hidden" name="action" value="estado_cliente"><input type="hidden" name="cliente_id" value="'.(int)$r['id'].'"><input type="hidden" name="activo" value="'.($active?'0':'1').'"><button type="submit">'.($active?'Desactivar':'Activar').'</button></form></td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</section>';
}
echo '</main>', pageEnd();
exit;
