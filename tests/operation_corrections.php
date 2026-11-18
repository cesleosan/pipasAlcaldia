<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';require __DIR__.'/../app/lib/OperationDocuments.php';
$name=trim(file_get_contents(__DIR__.'/../tmp/test-db-name.txt'));if(!preg_match('/^pipas_tlalpan_test_\d+$/D',$name))throw new RuntimeException('Solo pruebas.');
$a=json_decode(file_get_contents(__DIR__.'/../storage/dev-db-admin.json'),true);$db=Database::connect(array_replace($config,['db_name'=>$name,'db_user'=>'root','db_pass'=>$a['password']]));$op=new Operations($db,1);$f=json_decode(file_get_contents(__DIR__.'/../tmp/operations-fixtures.json'),true);$count=0;
function ok(bool $v,string $s):void{global $count;if(!$v)throw new RuntimeException($s);$count++;echo "PASS $s\n";}
function no(callable $f,string $s):void{try{$f();}catch(DomainException|PDOException $e){ok(true,$s);return;}throw new RuntimeException('No rechazó '.$s);}
$sql=file_get_contents(__DIR__.'/../sql/005_tarifa_iva_incluido.sql');$db->exec($sql);$version=$db->query('SELECT version FROM ps_config')->fetchColumn();$db->exec($sql);ok($db->query('SELECT tarifa_modo FROM ps_config')->fetchColumn()==='total' && $db->query('SELECT version FROM ps_config')->fetchColumn()===$version,'IVA incluido y migración 005 idempotente');
$yesterday=date('Y-m-d',strtotime('-1 day'));$in=['id'=>$f['delivery'],'fecha'=>$yesterday,'motivo'=>'Corrección documental ficticia de prueba','autorizacion'=>'Oficio DEMO'];
no(fn()=>$op->correctDelivery($in,false),'No corrige fecha de entrega facturada');
$op->cancelInvoice($f['invoice'],'Cancelación de prueba para corregir fecha');
$delivery=Database::query($db,'SELECT * FROM op_entrega WHERE id=?',[$f['delivery']])->fetch();
Database::query($db,'UPDATE ps_cobro SET creado_en=? WHERE id=?',[date('Y-m-d',strtotime('-3 days')).' 10:00:00',$delivery['id_cobro']]);
$preview=$op->correctDelivery($in,false);ok(Database::query($db,'SELECT fecha FROM op_entrega WHERE id=?',[$f['delivery']])->fetchColumn()===date('Y-m-d'),'Vista previa de fecha no escribe');
no(fn()=>$op->correctDelivery($in+['revision'=>str_repeat('f',64),'confirmar'=>1],true),'Corrección exige revisión vigente');
$db->exec("CREATE TRIGGER op_test_fail BEFORE INSERT ON auditoria FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fallo ficticio'");
no(fn()=>$op->correctDelivery($in+['revision'=>$preview['revision'],'confirmar'=>1],true),'Fallo de auditoría revierte corrección');$db->exec('DROP TRIGGER op_test_fail');
ok(Database::query($db,'SELECT fecha FROM op_entrega WHERE id=?',[$f['delivery']])->fetchColumn()===date('Y-m-d'),'No deja corrección parcial');
$op->correctDelivery($in+['revision'=>$preview['revision'],'confirmar'=>1],true);
ok(Database::query($db,'SELECT fecha FROM op_entrega WHERE id=?',[$f['delivery']])->fetchColumn()===$yesterday,'Fecha corregida persistida');
no(fn()=>$op->correctDelivery(array_replace($in,['fecha'=>date('Y-m-d',strtotime('+1 day'))]),false),'No admite fecha futura');
$request=['id_contrato'=>$f['contract'],'id_periodo'=>$f['period'],'entregas'=>[$f['delivery']]];$q=$op->quoteInvoice($request);
$invoice=$op->invoice($request+['revision'=>$q['revision'],'solicitud'=>bin2hex(random_bytes(32)),'folio'=>'DEMO-CORREGIDO','reviso'=>'Revisión DEMO','autorizo'=>'Autorización DEMO','confirmar'=>1]);
$old=$op->invoiceRecord($f['invoice']);$new=$op->invoiceRecord($invoice);ok($old['data']['entregas'][0]['fecha']===date('Y-m-d') && $new['data']['entregas'][0]['fecha']===$yesterday,'Soporte anterior conserva fecha; nuevo refleja corrección');
file_put_contents(__DIR__.'/../tmp/op-support.pdf',OperationDocuments::pdf($new));file_put_contents(__DIR__.'/../tmp/op-cancelled.pdf',OperationDocuments::pdf($old));
$long=$new;$long['data']['organizacion']=str_repeat('Organización de prueba ',8);$long['data']['entregas']=array_fill(0,96,$new['data']['entregas'][0]);$amounts=Operations::invoiceAmounts($long['data']['entregas']);$long['base_centavos']=$amounts['base'];$long['iva_centavos']=$amounts['iva'];$long['total_centavos']=$amounts['base']+$amounts['iva'];file_put_contents(__DIR__.'/../tmp/op-long.pdf',OperationDocuments::pdf($long));
$f['invoice']=$invoice;file_put_contents(__DIR__.'/../tmp/operations-fixtures.json',json_encode($f));
echo "TOTAL $count verificaciones de corrección e IVA.\n";
