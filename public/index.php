<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
$route=is_string($_GET['route']??null)?$_GET['route']:'dashboard';
$error=null;$duplicateId=null;
try {$db=Database::connect($config);$model=new Padron($db);}catch(Throwable $e){http_response_code(503);view('setup',['title'=>'Preparar PIPAS']);exit;}
$method=$_SERVER['REQUEST_METHOD'];
if($method==='POST' && (!is_string($_POST['csrf']??null) || !hash_equals($_SESSION['csrf'],$_POST['csrf']))) {http_response_code(419);view('error',['title'=>'Sesión de formulario vencida','message'=>'Actualiza la página e intenta de nuevo.']);exit;}
if(isset($_SESSION['user'])){
    if(time()-($_SESSION['last_activity']??0)>3600){unset($_SESSION['user']);flash('Tu sesión expiró. Inicia sesión otra vez.','info');}
    else {$fresh=Database::query($db,'SELECT id_usuario,nombre,usuario,perfil FROM usuario WHERE id_usuario=? AND activo=1',[$_SESSION['user']['id_usuario']])->fetch();if(!$fresh)unset($_SESSION['user']);else $_SESSION['user']=$fresh;}
}
if($route==='captcha'){
    header('Content-Type: application/json; charset=utf-8');
    if($method!=='POST'){http_response_code(405);header('Allow: POST');echo json_encode(['error'=>'Método no permitido.']);exit;}
    if(isset($_SESSION['user'])){http_response_code(403);echo json_encode(['error'=>'Ya tienes una sesión activa.']);exit;}
    echo json_encode(Captcha::issue($_SESSION,$_POST['captcha_id']??null),JSON_THROW_ON_ERROR);exit;
}
if($route==='login'){
    if($method==='POST'){
        $name=trim(is_string($_POST['usuario']??null)?$_POST['usuario']:'');
        $password=is_string($_POST['password']??null)?$_POST['password']:'';
        $captchaValid=Captcha::verify($_SESSION,$_POST['captcha_id']??null,$_POST['captcha_input']??null);
        $key=hash('sha256',($_SERVER['REMOTE_ADDR']??'').'|'.mb_strtolower($name));
        Database::query($db,"INSERT INTO login_intento(clave,intentos,ventana) VALUES (?,1,NOW()) ON DUPLICATE KEY UPDATE intentos=IF(ventana<DATE_SUB(NOW(),INTERVAL 15 MINUTE),1,intentos+1),ventana=IF(ventana<DATE_SUB(NOW(),INTERVAL 15 MINUTE),NOW(),ventana)",[$key]);
        $attempt=(int)Database::query($db,'SELECT intentos FROM login_intento WHERE clave=?',[$key])->fetchColumn();
        $u=Database::query($db,'SELECT * FROM usuario WHERE usuario=? AND activo=1',[$name])->fetch();
        if($attempt>8){http_response_code(429);$error='Demasiados intentos. Espera 15 minutos antes de intentar de nuevo.';}
        elseif(!$captchaValid){http_response_code(422);$error='El código de seguridad es incorrecto o venció. Captura el nuevo código.';}
        elseif($u && password_verify($password,$u['password_hash'])){session_regenerate_id(true);unset($u['password_hash'],$_SESSION['login_captchas']);$_SESSION['user']=$u;$_SESSION['last_activity']=time();$_SESSION['csrf']=bin2hex(random_bytes(32));Database::query($db,'DELETE FROM login_intento WHERE clave=?',[$key]);redirect('dashboard');}
        else {$error='Usuario o contraseña incorrectos.';http_response_code(422);}
    }
    if(isset($_SESSION['user']))redirect('dashboard');view('login',['title'=>'Bienvenido','error'=>$error,'captcha'=>Captcha::issue($_SESSION)]);exit;
}
if(!isset($_SESSION['user']))redirect('login');
$_SESSION['last_activity']=time();$userId=(int)$_SESSION['user']['id_usuario'];
$_SESSION['functional_access']=UserAccess::current($db,$userId);
try {
    if($route==='preparacion'){
        authorize('manage');$installation=SetupStatus::inspect($db);$paymentsReady=!(bool)$installation[1]['missing'];$operationsReady=!(bool)$installation[2]['missing'];
        view('preparation',['title'=>'Centro de operación','installation'=>$installation,'databaseName'=>$db->query('SELECT DATABASE()')->fetchColumn(),'paymentsReady'=>$paymentsReady,'operationsReady'=>$operationsReady,'cashSettings'=>$paymentsReady?(new Payments($db,$userId))->settings():null]);exit;
    }
    if($route==='dashboard' && !can('read')){
        if(canPayments())redirect('ps-inicio');
        if(canOperations())redirect('op-inicio');
        http_response_code(403);throw new DomainException('Tu usuario no tiene módulos habilitados. Solicita la asignación a ROOT.');
    }
    if(!str_starts_with($route,'op-') && !str_starts_with($route,'ps-') && !in_array($route,['cuenta','logout','map-js','map-css'],true))authorize('read');
    if(str_starts_with($route,'op-')){require __DIR__.'/../app/controllers/operations.php';exit;}
    if($route==='padron-excel'){
        authorize('read');$rows=$model->search($_GET,true)['rows'];
        require_once __DIR__.'/../app/vendor/xlsx/SimpleXLSXGen.php';
        $raw=static fn($v)=>\Shuchkin\SimpleXLSXGen::raw((string)($v??''));
        $data=[['Folio','Nombre','CURP','Fecha alta','Garza de registro','Colonia','Calle','Exterior / Manzana','Interior / Lote','Estado','Viajes autorizados','Tarifa por viaje']];
        foreach($rows as $r)$data[]=[...array_map($raw,[$r['folio'],$r['nombre_completo'],$r['curp'],$r['fecha_alta'],$r['caja_nombre'],$r['colonia_nombre'],$r['calle'],$r['num_ext_mza'],$r['num_int_lote'],statusLabel($r['status_padron'])]),(int)$r['dotacion'],(float)$r['tarifa']];
        \Shuchkin\SimpleXLSXGen::fromArray($data,'Padron')->downloadAs('padron-beneficiarios.xlsx');exit;
    }
    if(str_starts_with($route,'ps-')){require __DIR__.'/../app/controllers/payments.php';exit;}
    if(in_array($route,['map-js','map-css'],true)){
        $js=$route==='map-js';header('Content-Type: '.($js?'application/javascript':'text/css').'; charset=utf-8');
        readfile(__DIR__.'/../app/assets/leaflet.'.($js?'js':'css'));exit;
    }
    if($route==='logout'){
        if($method!=='POST'){http_response_code(405);throw new DomainException('Usa el botón Cerrar sesión.');}
        $_SESSION=[];session_destroy();redirect('login');
    }
    if($route==='geocode'){
        authorize('edit');header('Content-Type: application/json; charset=utf-8');
        if($method!=='POST'){http_response_code(405);echo json_encode(['error'=>'Método no permitido.']);exit;}
        if(!$config['google_maps_key']){http_response_code(503);echo json_encode(['error'=>'Geocodificación pendiente de configurar. Puedes capturar las coordenadas manualmente.']);exit;}
        $address=Validation::text($_POST,'address',350);
        $ch=curl_init('https://maps.googleapis.com/maps/api/geocode/json?'.http_build_query(['address'=>$address.', Tlalpan, Ciudad de México, México','key'=>$config['google_maps_key'],'region'=>'mx','language'=>'es']));
        curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>12]);$response=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
        $json=$response?json_decode($response,true):null;
        if($status!==200 || ($json['status']??'')!=='OK'){http_response_code(422);echo json_encode(['error'=>'No se pudo ubicar la dirección. Revisa los datos o captura las coordenadas.']);exit;}
        echo json_encode(['location'=>$json['results'][0]['geometry']['location'],'address'=>$json['results'][0]['formatted_address'],'partial_match'=>$json['results'][0]['partial_match']??false]);exit;
    }
    if($route==='dashboard'){
        $recent=Database::query($db,'SELECT a.accion,a.creado_en,p.folio,u.nombre AS operador,a.padron_id_padron FROM auditoria a LEFT JOIN padron p ON p.id_padron=a.padron_id_padron JOIN usuario u ON u.id_usuario=a.id_usuario ORDER BY id_auditoria DESC LIMIT 6')->fetchAll();
        view('dashboard',['title'=>'Resumen del padrón','stats'=>$model->stats(),'recent'=>$recent,'latest'=>$model->search([])['rows'],'catalogs'=>$model->catalogs()]);exit;
    }
    if(in_array($route,['padron','bloqueos','dotaciones'],true)){
        if($route!=='padron')authorize('manage');
        view('listing',['title'=>['padron'=>'Padrón de beneficiarios','bloqueos'=>'Bloqueo y reactivación','dotaciones'=>'Dotación y viajes extraordinarios'][$route],'result'=>$model->search($_GET),'catalogs'=>$model->catalogs()]);exit;
    }
    if(in_array($route,['nuevo','editar'],true)){
        authorize($route==='nuevo'?'create':'edit');$id=$route==='editar'?Validation::integer($_GET,'id',1,2147483647):null;
        $record=$id?$model->get($id):[];
        if($method==='POST'){
            try {$saved=$model->save($_POST,$userId,$id);flash($id?'Datos actualizados correctamente.':'Beneficiario registrado correctamente.');redirect('detalle',['id'=>$saved]);}
            catch(DuplicateBeneficiary $e){$error=$e->getMessage();$duplicateId=$e->beneficiaryId;http_response_code(422);}
            catch(DomainException $e){$error=$e->getMessage();http_response_code(422);}
            $record=array_replace($record,array_intersect_key($_POST,array_flip(['nombre','paterno','materno','cotitular','num_exp','curp','telefono','email','cp','calle','num_ext_mza','num_int_lote','observacion','croquis','tiempo_residencia','tipo_padron_id_tipo_padron','id_caja','colonia_id_colonia','num_familias','num_habitantes','tamano_cisterna','tarifa','dotacion','latitud','longitud','version'])));
        }
        view('form',['title'=>$id?'Editar beneficiario':'Alta de beneficiario','record'=>$record,'id'=>$id,'catalogs'=>$model->catalogs(),'error'=>$error,'duplicateId'=>$duplicateId]);exit;
    }
    if($route==='detalle'){
        $id=Validation::integer($_GET,'id',1,2147483647);$record=$model->get($id);
        view('detail',['title'=>'Ficha del beneficiario','record'=>$record,'history'=>$model->history($id),'catalogs'=>$model->catalogs()]);exit;
    }
    if($route==='operacion'){
        authorize('manage');$id=Validation::integer($_GET,'id',1,2147483647);$action=Validation::text($_GET,'action',25);
        $titles=['bloquear'=>'Bloquear beneficiario','reactivar'=>'Reactivar beneficiario','dotacion'=>'Cambiar dotación','extraordinaria'=>'Autorizar viaje extraordinario'];
        if(!isset($titles[$action]))throw new DomainException('Operación desconocida.');
        if($method==='POST')try{$model->operate($id,$action,$_POST,$userId);flash('Operación registrada correctamente.');redirect('detalle',['id'=>$id]);}catch(DomainException $e){$error=$e->getMessage();http_response_code(422);}
        view('operation',['title'=>$titles[$action],'record'=>$model->get($id),'history'=>$model->history($id),'action'=>$action,'catalogs'=>$model->catalogs(),'error'=>$error]);exit;
    }
    if($route==='catalogos'){
        authorize('manage');
        if($method==='POST')try{
            $type=Validation::text($_POST,'catalogo',20);if(!isset(Padron::CATALOGS[$type]))throw new DomainException('Catálogo inválido.');
            $name=Validation::text($_POST,'nombre',120);
            Database::transaction($db,function()use($db,$type,$name,$model,$userId){Database::query($db,"INSERT INTO $type (nombre) VALUES (?)",[$name]);$model->audit($userId,null,'Alta de catálogo',['catalogo'=>$type,'nombre'=>$name]);});
            flash('Elemento agregado al catálogo.');redirect('catalogos');
        }catch(DomainException $e){$error=$e->getMessage();}catch(PDOException $e){if(($e->errorInfo[1]??0)!==1062)throw $e;$error='Ese elemento ya existe en el catálogo.';}
        view('catalogs',['title'=>'Catálogos operativos','catalogs'=>$model->catalogs(),'error'=>$error]);exit;
    }
    if($route==='usuarios'){
        authorize('manage');
        $editing=null;
        if(isset($_GET['editar'])){
            $editing=Database::query($db,'SELECT u.id_usuario,u.nombre,u.usuario,u.perfil,a.id_caja,a.dias,a.hora_inicio,a.hora_fin FROM usuario u LEFT JOIN usuario_asignacion a ON a.id_usuario=u.id_usuario WHERE u.id_usuario=?',[Validation::integer($_GET,'editar',1,2147483647)])->fetch();
            if(!$editing)throw new DomainException('El operador no existe.');
        }
        if($method==='POST')try{
            $assignment=UserAssignment::validate($db,$_POST);
            if($editing){
                Database::transaction($db,function()use($db,$editing,$assignment,$model,$userId){
                    UserAssignment::save($db,(int)$editing['id_usuario'],$assignment);
                    $model->audit($userId,null,'Asignación de operador',['id_usuario'=>$editing['id_usuario']]+$assignment);
                });
                flash('Garza y turno actualizados.');redirect('usuarios');
            }
            $name=Validation::text($_POST,'nombre',100);$login=Validation::text($_POST,'usuario',60);$password=Validation::text($_POST,'password',200);
            $template=null;
            if(isset($_POST['plantilla'])){
                $template=Validation::text($_POST,'plantilla',30);
                if(!isset(UserAccess::PROFILES[$template]))throw new DomainException('Perfil funcional inválido.');
                $role=UserAccess::PROFILES[$template][1];
            }else{$role=Validation::integer($_POST,'perfil',1,11);if(!in_array($role,[1,11],true))throw new DomainException('Perfil inválido.');}
            if(mb_strlen($password)<12 || strlen($password)>72)throw new DomainException('La contraseña debe tener al menos 12 caracteres y máximo 72 bytes.');
            if(!preg_match('/^[a-zA-Z0-9._-]{3,60}$/D',$login))throw new DomainException('El usuario debe tener 3 a 60 letras, números, puntos o guiones.');
            Database::transaction($db,function()use($db,$name,$login,$password,$role,$assignment,$model,$userId,$template){
                Database::query($db,'INSERT INTO usuario(nombre,usuario,password_hash,perfil) VALUES (?,?,?,?)',[$name,$login,password_hash($password,PASSWORD_DEFAULT),$role]);
                $id=(int)$db->lastInsertId();UserAssignment::save($db,$id,$assignment);
                if($template!==null)UserAccess::assign($db,$id,$template);
                $model->audit($userId,null,'Alta de operador',['id_usuario'=>$id,'usuario'=>$login,'perfil'=>$role,'plantilla'=>$template]+$assignment);
            });
            flash('Operador creado con su asignación.');redirect('usuarios');
        }catch(DomainException $e){$error=$e->getMessage();http_response_code(422);}catch(PDOException $e){if(($e->errorInfo[1]??0)!==1062)throw $e;$error='El nombre de usuario ya está ocupado.';http_response_code(422);}
        view('users',['title'=>'Usuarios del sistema','editing'=>$editing,'catalogs'=>$model->catalogs(),'users'=>Database::query($db,'SELECT u.id_usuario,u.nombre,u.usuario,u.perfil,u.activo,a.dias,a.hora_inicio,a.hora_fin,c.nombre AS garza FROM usuario u LEFT JOIN usuario_asignacion a ON a.id_usuario=u.id_usuario LEFT JOIN caja c ON c.id_caja=a.id_caja ORDER BY u.nombre')->fetchAll(),'error'=>$error]);exit;
    }
    if($route==='cuenta'){
        if($method==='POST')try{
            $current=Validation::text($_POST,'actual',200);$new=Validation::text($_POST,'nueva',200);$confirm=Validation::text($_POST,'confirmacion',200);
            $hash=Database::query($db,'SELECT password_hash FROM usuario WHERE id_usuario=?',[$userId])->fetchColumn();
            if(!password_verify($current,$hash))throw new DomainException('La contraseña actual no es correcta.');
            if(mb_strlen($new)<12 || strlen($new)>72 || $new!==$confirm)throw new DomainException('Usa al menos 12 caracteres, máximo 72 bytes y confirma la misma contraseña.');
            Database::query($db,'UPDATE usuario SET password_hash=? WHERE id_usuario=?',[password_hash($new,PASSWORD_DEFAULT),$userId]);session_regenerate_id(true);flash('Contraseña actualizada.');redirect('cuenta');
        }catch(DomainException $e){$error=$e->getMessage();}
        view('account',['title'=>'Mi cuenta','error'=>$error]);exit;
    }
    http_response_code(404);view('error',['title'=>'Página no encontrada','message'=>'La dirección solicitada no existe. Vuelve al resumen del padrón.']);
}catch(DomainException $e){if(http_response_code()===200)http_response_code(422);view('error',['title'=>'No se pudo completar la operación','message'=>$e->getMessage()]);}
catch(Throwable $e){error_log('PIPAS: '.$e->getMessage());http_response_code(500);view('error',['title'=>'No se pudo completar la operación','message'=>'Ocurrió un error interno. Los cambios pendientes se cancelaron; intenta nuevamente.']);}
