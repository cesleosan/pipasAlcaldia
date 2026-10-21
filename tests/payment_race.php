<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
$name=trim(file_get_contents(__DIR__.'/../tmp/test-db-name.txt'));
if(!preg_match('/^pipas_tlalpan_test_\d+$/D',$name))throw new RuntimeException('Base inválida.');
$admin=json_decode(file_get_contents(__DIR__.'/../storage/dev-db-admin.json'),true);
$db=Database::connect(array_replace($config,['db_name'=>$name,'db_user'=>'root','db_pass'=>$admin['password']]));
$p=new Payments($db,1);
if(($argv[1]??'')==='worker'){
    $in=json_decode(file_get_contents($argv[2]),true,512,JSON_THROW_ON_ERROR);
    $deadline=microtime(true)+10;
    while(!is_file($argv[3]) && microtime(true)<$deadline)usleep(10000);
    try{echo json_encode(['id'=>$p->pay($in)]);}
    catch(DomainException $e){echo json_encode(['rejected'=>$e->getMessage()]);}
    exit;
}
function race(array $a,array $b): array {
    $prefix=__DIR__.'/../tmp/race-'.bin2hex(random_bytes(6));$barrier=$prefix.'.go';
    $jobs=[];
    foreach([$a,$b] as $i=>$in){
        $file=$prefix."-$i.json";file_put_contents($file,json_encode($in));
        $process=proc_open([PHP_BINARY,__FILE__,'worker',$file,$barrier],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,__DIR__.'/..');
        fclose($pipes[0]);$jobs[]=[$process,$pipes,$file];
    }
    file_put_contents($barrier,'go');$results=[];
    foreach($jobs as [$process,$pipes,$file]){
        $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        if(proc_close($process)!==0)throw new RuntimeException($err);
        $results[]=json_decode($out,true,512,JSON_THROW_ON_ERROR);unlink($file);
    }
    unlink($barrier);return $results;
}
function req(Payments $p,int $fid):array{$q=$p->quote(1,$fid);return ['id_padron'=>1,'id_folio'=>$fid,'telefono'=>'5512345678','revision'=>$q['revision'],'solicitud'=>bin2hex(random_bytes(32))];}
$p->opening(1,0,'Fixture de concurrencia, sin consumo previo.');
$f=$p->available(1);$request=req($p,(int)$f[0]['id']);
$r=race($request,$request);
if(!isset($r[0]['id'],$r[1]['id']) || $r[0]['id']!==$r[1]['id'])throw new RuntimeException('Idempotencia concurrente falló');
echo "PASS Dos procesos con la misma solicitud producen un solo cobro.\n";
$used=$p->balance(1)['nuevos'];$p->opening(1,4-$used,'Fixture: queda un solo viaje mensual disponible.');
$f=$p->available(1);$r=race(req($p,(int)$f[0]['id']),req($p,(int)$f[1]['id']));
if(count(array_filter($r,fn($x)=>isset($x['id'])))!==1 || $p->balance(1)['consumidos']!==5)throw new RuntimeException('Concurrencia de cuota falló');
echo "PASS Dos procesos por el último viaje: un cobro y un rechazo.\n";
$p->opening(1,0,'Fixture de concurrencia finalizada, saldo inicial cero.');
