<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/bootstrap.php';
// Nunca carga registros ficticios en la base operativa. El nombre destino es fijo y derivado.
if(!in_array($config['db_host'],['localhost','127.0.0.1'],true) || !preg_match('/^[a-zA-Z0-9_]{1,54}$/D',$config['db_name']) || str_ends_with($config['db_name'],'_demo'))throw new RuntimeException('Se requiere la conexión local original de PIPAS.');
if(in_array('--local',$argv,true)){
    if((int)$config['db_port']!==3308)throw new RuntimeException('--local solo admite el MariaDB de desarrollo en 3308.');
    $admin=json_decode(file_get_contents(__DIR__.'/../storage/dev-db-admin.json'),true,512,JSON_THROW_ON_ERROR)['password'];
}else{$admin=getenv('PIPAS_DEMO_ADMIN_PASSWORD');if($admin===false)throw new RuntimeException('Usa bash scripts/prepare-demo.sh.');}
$name=$config['db_name'].'_demo';
$appDb=Database::connect($config);$account=(string)$appDb->query('SELECT CURRENT_USER()')->fetchColumn();
$c=array_replace($config,['db_name'=>$name,'db_user'=>'root','db_pass'=>$admin]);unset($admin);
$db=Database::connect($c,false);unset($c['db_pass']);
if((int)Database::query($db,'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=?',[$name])->fetchColumn()>0 && !(int)Database::query($db,"SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=? AND table_name='demo_seed'",[$name])->fetchColumn())throw new RuntimeException('La base destino ya tiene datos ajenos al preparador. No se modificó.');
$db->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");$db->exec("USE `$name`");
if((int)Database::query($db,'SELECT GET_LOCK(?,0)',['seed_'.$name])->fetchColumn()!==1)throw new RuntimeException('Ya hay una preparación de demostración en curso.');
$db->exec('CREATE TABLE IF NOT EXISTS demo_seed (clave VARCHAR(120) PRIMARY KEY, dato LONGTEXT NOT NULL) ENGINE=InnoDB');
foreach(['001_padron','002_usuario_asignacion','003_pago_suministro','004_operacion_integral','005_tarifa_iva_incluido','006_perfiles_funcionales'] as $file)$db->exec(file_get_contents(__DIR__.'/../sql/'.$file.'.sql'));
function memo(string $key,callable $fn): mixed {global $db;$v=Database::query($db,'SELECT dato FROM demo_seed WHERE clave=?',[$key])->fetchColumn();if($v!==false)return json_decode($v,true,512,JSON_THROW_ON_ERROR);$v=$fn();Database::query($db,'INSERT INTO demo_seed VALUES (?,?)',[$key,json_encode($v,JSON_THROW_ON_ERROR)]);return $v;}
function catalog(string $table,string $pk,string $label): int {global $db;Database::query($db,"INSERT IGNORE INTO $table(nombre) VALUES (?)",[$label]);return (int)Database::query($db,"SELECT $pk FROM $table WHERE nombre=?",[$label])->fetchColumn();}
function curpDemo(int $i): string {$prefix='DEMO9001'.str_pad((string)$i,2,'0',STR_PAD_LEFT).($i%2?'H':'M').'DFMST0';$dict='0123456789ABCDEFGHIJKLMNÑOPQRSTUVWXYZ';$sum=0;for($k=0;$k<17;$k++)$sum+=(int)mb_strpos($dict,$prefix[$k])*(18-$k);return $prefix.((10-$sum%10)%10);}
$store=__DIR__.'/../storage/demo-access.json';$saved=is_file($store)?json_decode(file_get_contents($store),true,512,JSON_THROW_ON_ERROR):['database'=>$name,'accounts'=>[]];
if($saved['database']!==$name)throw new RuntimeException('El archivo de accesos corresponde a otra base.');
$cajas=[];$colonias=[];
foreach(['Centro','Bosque','Montaña'] as $i=>$zone){$cajas[$i]=catalog('caja','id_caja','DEMO · Caja '.$zone);$colonias[$i]=catalog('colonia','id_colonia','DEMO · Colonia '.$zone);}
$type=catalog('tipo_padron','id_tipo_padron','DEMO · Doméstico');catalog('autorizo','id_autorizo','DEMO · Responsable de pruebas');
foreach(UserAccess::PROFILES as $key=>$definition){
    $login='demo_'.$key;
    if(!isset($saved['accounts'][$key])){$saved['accounts'][$key]=['user'=>$login,'password'=>'Demo-'.bin2hex(random_bytes(8)).'!','label'=>$definition[0]];file_put_contents($store,json_encode($saved,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));chmod($store,0600);}
    $a=$saved['accounts'][$key];
    $existing=Database::query($db,'SELECT * FROM usuario WHERE usuario=?',[$login])->fetch();
    if(!$existing){Database::transaction($db,function()use($db,$a,$key,$definition,$cajas){Database::query($db,'INSERT INTO usuario(nombre,usuario,password_hash,perfil) VALUES (?,?,?,?)',['DEMO · '.$definition[0],$a['user'],password_hash($a['password'],PASSWORD_DEFAULT),$definition[1]]);$id=(int)$db->lastInsertId();UserAssignment::save($db,$id,['id_caja'=>in_array($key,['caja','entregas'])?$cajas[0]:null,'dias'=>'1,2,3,4,5','hora_inicio'=>'09:00','hora_fin'=>'18:00']);UserAccess::assign($db,$id,$key);});}
    $saved['accounts'][$key]['id']=(int)Database::query($db,'SELECT id_usuario FROM usuario WHERE usuario=?',[$login])->fetchColumn();
}
file_put_contents($store,json_encode($saved,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));chmod($store,0600);
$root=$saved['accounts']['root']['id'];$model=new Padron($db);$op=new Operations($db,$root);$pay=new Payments($db,$root);
memo('cash_rules',function()use($pay){$s=$pay->settings();$pay->saveSettings(['version'=>$s['version'],'tarifa_modo'=>'total','iva_puntos'=>1600,'vigencia_dias'=>60,'volumen_m3'=>8,'operacion_confirmada'=>1,'cancelacion_confirmada'=>1,'extras_confirmados'=>1]);return true;});
$orgs=[];$zones=[];$garzas=[];$territories=[];$vehicles=[];$contracts=[];$year=date('Y');$month=date('Ym');
foreach(['Centro','Bosque','Montaña'] as $i=>$label){
    $orgs[$i]=memo('org_'.$i,fn()=>$op->save('organizacion',['nombre'=>'DEMO · Transporte '.$label,'ecos'=>'DEMO'.($i+1),'activo'=>1]));
    $zones[$i]=memo('zone_'.$i,fn()=>$op->save('zona',['nombre'=>'DEMO · Zona '.$label,'activo'=>1]));
    $garzas[$i]=memo('garza_'.$i,fn()=>$op->save('garza',['nombre'=>'DEMO · Carga '.$label,'activo'=>1]));
    $territories[$i]=memo('territory_'.$i,fn()=>$op->save('territorio',['id_colonia'=>$colonias[$i],'id_zona'=>$zones[$i],'id_garza'=>$garzas[$i],'activo'=>1]));
    $vehicles[$i]=memo('vehicle_'.$i,fn()=>$op->save('vehiculo',['placas'=>'DEMO00'.($i+1),'economico'=>'DEMO-'.($i+1),'capacidad_litros'=>16000,'id_organizacion'=>$orgs[$i],'activo'=>1]));
    memo('rate_'.$year.'_'.$i,fn()=>$op->save('tarifa',['id_organizacion'=>$orgs[$i],'id_zona'=>$zones[$i],'id_garza'=>$garzas[$i],'desde'=>$year.'-01-01','hasta'=>$year.'-12-31','precio'=>['91.31','107.18','133.07'][$i],'iva_puntos'=>1600,'soporte'=>'DEMO · Ejemplo ficticio, sin autorización operativa','activo'=>1]));
    $contracts[$i]=memo('contract_'.$year.'_'.$i,fn()=>$op->save('contrato',['numero'=>'DEMO-'.$year.'-'.($i+1),'id_organizacion'=>$orgs[$i],'desde'=>$year.'-01-01','hasta'=>$year.'-12-31','presupuesto'=>['5000.00','18000.00','35000.00'][$i],'activo'=>1]));
    memo('folios_'.$month.'_'.$i,fn()=>$pay->batch(['ano'=>(int)$year,'serie'=>'DEMO-'.$month.'-'.($i+1),'inicio'=>1,'fin'=>100,'id_caja'=>$cajas[$i],'conflicto'=>'omitir'],true));
}
$period=memo('period_'.$month,fn()=>$op->save('periodo',['nombre'=>'DEMO · Periodo '.date('m/Y'),'desde'=>date('Y-m-01'),'hasta'=>date('Y-m-t'),'recepcion'=>date('Y-m-d',strtotime(date('Y-m-t').' +15 days')),'activo'=>1]));
$people=[];$sales=[];$deliveries=[];$byOrg=[[],[],[]];
for($i=1;$i<=18;$i++){
    $group=($i-1)%3;$person=memo('person_'.$i,function()use($model,$root,$i,$group,$colonias,$cajas,$type){return $model->save(['nombre'=>'PERSONA '.str_pad((string)$i,2,'0',STR_PAD_LEFT),'paterno'=>'DEMOSTRACIÓN','materno'=>'FICTICIA','curp'=>curpDemo($i),'calle'=>'DEMO · Calle de muestra','num_ext_mza'=>(string)$i,'colonia_id_colonia'=>$colonias[$group],'tipo_padron_id_tipo_padron'=>$type,'id_caja'=>$cajas[$group],'num_familias'=>2,'num_habitantes'=>4+($i%4),'tamano_cisterna'=>10000,'tarifa'=>'90.00','dotacion'=>5,'cp'=>'14000','observacion'=>'Registro ficticio para demostración','latitud'=>19.27+($i%6)*0.004,'longitud'=>-99.18-($i%5)*0.004],$root);});$people[]=$person;
    memo('opening_'.$month.'_'.$i,function()use($pay,$person){$pay->opening($person,0,'DEMO · Inicio del periodo sin consumo previo');return true;});
    if($i>14)continue;
    $sale=memo('sale_'.$month.'_'.$i,function()use($pay,$person,$cajas,$group){$folio=$pay->available($cajas[$group])[0]['id'];$quote=$pay->quote($person,(int)$folio);return $pay->pay(['id_padron'=>$person,'id_folio'=>$folio,'solicitud'=>bin2hex(random_bytes(32)),'revision'=>$quote['revision'],'telefono'=>'']);});$sales[]=$sale;
    if($i>11)continue;
    $delivery=memo('delivery_'.$month.'_'.$i,fn()=>$op->delivery(['id_cobro'=>$sale,'id_vehiculo'=>$vehicles[$group],'id_territorio'=>$territories[$group],'fecha'=>date('Y-m-d'),'volumen_m3'=>'8','folio_sacmex'=>'DEMO-'.$month.'-'.$i,'soporte'=>'DEMO · Constancia de servicio ficticio','confirmar'=>1]));$deliveries[]=$delivery;
    if($i<=6)$byOrg[$group][]=$delivery;
}
$invoices=[];foreach($byOrg as $g=>$ids)$invoices[]=memo('invoice_'.$month.'_'.$g,function()use($op,$contracts,$period,$g,$ids,$month){$input=['id_contrato'=>$contracts[$g],'id_periodo'=>$period,'entregas'=>$ids];$q=$op->quoteInvoice($input);return $op->invoice($input+['revision'=>$q['revision'],'solicitud'=>bin2hex(random_bytes(32)),'folio'=>'DEMO-SOP-'.$month.'-'.($g+1),'reviso'=>'DEMO · Revisor ficticio','autorizo'=>'DEMO · Autorización de muestra','confirmar'=>1]);});
$at=strrpos($account,'@');if($at===false)throw new RuntimeException('No se pudo identificar la cuenta de aplicación.');
$db->exec("GRANT SELECT,INSERT,UPDATE,DELETE ON `$name`.* TO ".$db->quote(substr($account,0,$at)).'@'.$db->quote(substr($account,$at+1)));
$appDemo=Database::connect(array_replace($config,['db_name'=>$name]));$appDemo->query('SELECT COUNT(*) FROM op_entrega');
file_put_contents(__DIR__.'/../storage/demo.json',json_encode(['db_name'=>$name,'created'=>date(DATE_ATOM)],JSON_THROW_ON_ERROR));chmod(__DIR__.'/../storage/demo.json',0644);
$text="DEMOSTRACIÓN PIPAS — DATOS FICTICIOS\nAbrir: ".$config['base_path']."/index.php?entorno=demo\nBase: $name\n\n";
foreach($saved['accounts'] as $a)$text.=$a['label']."\nUsuario: ".$a['user']."\nContraseña: ".$a['password']."\n\n";
file_put_contents(__DIR__.'/../storage/accesos-demo.txt',$text);chmod(__DIR__.'/../storage/accesos-demo.txt',0600);
echo "Demostración lista en $name: 18 beneficiarios, 14 cobros, 11 entregas y 3 soportes por lote mensual.\n";
echo "Accesos: storage/accesos-demo.txt. Entrar a index.php?entorno=demo. La base operativa conserva sus datos.\n";
