<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/bootstrap.php';
$name=trim(file_get_contents(__DIR__.'/../tmp/test-db-name.txt'));
if(!preg_match('/^pipas_tlalpan_test_[0-9]+$/D',$name) || !in_array($config['db_host'],['localhost','127.0.0.1'],true))throw new RuntimeException('Solo base local de pruebas.');
$admin=json_decode(file_get_contents(__DIR__.'/../storage/dev-db-admin.json'),true,512,JSON_THROW_ON_ERROR);
$db=Database::connect(array_replace($config,['db_name'=>$name,'db_user'=>'root','db_pass'=>$admin['password']]));
if(!(new Operations($db,1))->ready())throw new RuntimeException('Prepara antes los módulos 001 a 005 en la base QA.');
$db->exec(file_get_contents(__DIR__.'/../sql/006_perfiles_funcionales.sql'));
$caja=(int)$db->query('SELECT id_caja FROM caja WHERE activo=1 ORDER BY id_caja LIMIT 1')->fetchColumn();
if(!$caja)throw new RuntimeException('QA necesita una garza ficticia activa.');
$path=__DIR__.'/../storage/qa-accounts.json';
$old=is_file($path)?json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR):[];
$accounts=Database::transaction($db,function()use($db,$caja,$name,$old){
    $rows=[];
    foreach(UserAccess::PROFILES as $key=>$profile){
        $login='qa_'.$key;$u=Database::query($db,'SELECT * FROM usuario WHERE usuario=? FOR UPDATE',[$login])->fetch();
        $saved=($old['database']??null)===$name?($old['accounts'][$key]??null):null;
        if($u){
            if(!$saved || !password_verify($saved['password'],$u['password_hash']))throw new RuntimeException('Cuenta QA existente sin credencial local coincidente: '.$login.'. No se modificó.');
            $password=$saved['password'];$id=(int)$u['id_usuario'];
        }else{
            $password='QA-'.bin2hex(random_bytes(9)).'!';
            Database::query($db,'INSERT INTO usuario(nombre,usuario,password_hash,perfil) VALUES (?,?,?,?)',['QA · '.$profile[0],$login,password_hash($password,PASSWORD_DEFAULT),$profile[1]]);
            $id=(int)$db->lastInsertId();
            UserAssignment::save($db,$id,['id_caja'=>in_array($key,['caja','entregas'],true)?$caja:null,'dias'=>'1,2,3,4,5','hora_inicio'=>'09:00','hora_fin'=>'18:00']);
            UserAccess::assign($db,$id,$key);
            (new Padron($db))->audit($id,null,'Cuenta ficticia para QA',['usuario'=>$login,'plantilla'=>$key]);
        }
        $rows[$key]=['user'=>$login,'password'=>$password,'id'=>$id,'label'=>$profile[0]];
    }
    return $rows;
});
file_put_contents($path,json_encode(['database'=>$name,'accounts'=>$accounts],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
$text="ACCESOS LOCALES QA — DATOS FICTICIOS\nhttp://127.0.0.1:8089\nBase: $name\nNo subir este archivo a Git ni reutilizar estas cuentas en producción.\n\n";
foreach($accounts as $a)$text.=$a['label']."\nUsuario: ".$a['user']."\nContraseña: ".$a['password']."\n\n";
file_put_contents(__DIR__.'/../storage/accesos-qa.txt',$text);
echo count($accounts)." cuentas QA disponibles. Credenciales: storage/accesos-qa.txt (ignorado por Git).\n";
