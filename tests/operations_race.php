<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
$name=trim(file_get_contents(__DIR__.'/../tmp/test-db-name.txt'));if(!preg_match('/^pipas_tlalpan_test_\d+$/D',$name))throw new RuntimeException('Solo pruebas.');
$a=json_decode(file_get_contents(__DIR__.'/../storage/dev-db-admin.json'),true);$db=Database::connect(array_replace($config,['db_name'=>$name,'db_user'=>'root','db_pass'=>$a['password']]));$op=new Operations($db,1);
if(($argv[1]??'')==='worker'){$in=json_decode(file_get_contents($argv[2]),true);$until=microtime(true)+10;while(!is_file($argv[3])&&microtime(true)<$until)usleep(10000);try{echo json_encode(['id'=>$op->invoice($in)]);}catch(DomainException $e){echo json_encode(['rejected'=>$e->getMessage()]);}exit;}
function raceOps(array $a,array $b):array{
    $prefix=__DIR__.'/../tmp/op-race-'.bin2hex(random_bytes(5));$barrier=$prefix.'.go';$jobs=[];
    foreach([$a,$b] as $n=>$in){$file=$prefix.'-'.$n.'.json';file_put_contents($file,json_encode($in));$proc=proc_open([PHP_BINARY,__FILE__,'worker',$file,$barrier],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,__DIR__.'/..');fclose($pipes[0]);$jobs[]=[$proc,$pipes,$file];}file_put_contents($barrier,'go');$results=[];
    foreach($jobs as [$proc,$pipes,$file]){$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($proc)!==0)throw new RuntimeException($err);$results[]=json_decode($out,true,512,JSON_THROW_ON_ERROR);unlink($file);}unlink($barrier);return $results;
}
$f=json_decode(file_get_contents(__DIR__.'/../tmp/operations-fixtures.json'),true);$op->cancelInvoice($f['invoice'],'Preparación de prueba concurrente de facturación');
function reqOp(Operations $op,array $f,int $delivery):array{$in=['id_contrato'=>$f['contract'],'id_periodo'=>$f['period'],'entregas'=>[$delivery]];$q=$op->quoteInvoice($in);return $in+['revision'=>$q['revision'],'solicitud'=>bin2hex(random_bytes(32)),'folio'=>'DEMO-RACE-'.bin2hex(random_bytes(4)),'reviso'=>'Revisión DEMO','autorizo'=>'Autorización DEMO','confirmar'=>1];}
$req=reqOp($op,$f,$f['delivery']);$results=raceOps($req,$req);
if(!isset($results[0]['id'],$results[1]['id'])||$results[0]['id']!==$results[1]['id'])throw new RuntimeException('Idempotencia concurrente falló.');echo "PASS Dos procesos con la misma solicitud emiten un soporte.\n";
$op->cancelInvoice($results[0]['id'],'Preparación de prueba de presupuesto concurrente');
$sale=(int)$db->query("SELECT id FROM ps_cobro WHERE estado='vigente' AND entregado_en IS NULL ORDER BY id DESC LIMIT 1")->fetchColumn();
if(!$sale)throw new RuntimeException('Ejecuta antes payment_http.py para preparar un recibo.');
$delivery2=$op->delivery(['id_cobro'=>$sale,'id_vehiculo'=>$f['vehicle'],'id_territorio'=>$f['territory'],'fecha'=>date('Y-m-d'),'volumen_m3'=>'8','folio_sacmex'=>'DEMO-RACE-SACMEX','soporte'=>'Documento ficticio','confirmar'=>1]);
$contract=$op->one('contrato',$f['contract']);$op->save('contrato',array_replace($contract,['presupuesto'=>'847.36']));
$results=raceOps(reqOp($op,$f,$f['delivery']),reqOp($op,$f,$delivery2));$success=array_values(array_filter($results,fn($r)=>isset($r['id'])));
if(count($success)!==1||(int)$op->budgets()[0]['ejercido']!==84736)throw new RuntimeException('El presupuesto se sobreconsumió.');echo "PASS Dos soportes compiten por el último saldo: solo uno se emite.\n";
$f['invoice']=$success[0]['id'];file_put_contents(__DIR__.'/../tmp/operations-fixtures.json',json_encode($f));
