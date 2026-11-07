<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/../app/lib/PaymentDocuments.php';
$name=trim(file_get_contents(__DIR__.'/../tmp/test-db-name.txt'));
if(!preg_match('/^pipas_tlalpan_test_\d+$/D',$name))throw new RuntimeException('Base inválida.');
$admin=json_decode(file_get_contents(__DIR__.'/../storage/dev-db-admin.json'),true);
$db=Database::connect(array_replace($config,['db_name'=>$name,'db_user'=>'root','db_pass'=>$admin['password']]));
$p=new Payments($db,1);$fixture=json_decode(file_get_contents(__DIR__.'/../tmp/payment-fixtures.json'),true);
$r=$p->receipt($fixture['sale']);
$demo=$r;$demo['demo']=true;
$output=__DIR__.'/../output/pdf';if(!is_dir($output))mkdir($output,0775,true);
file_put_contents($output.'/recibo-pipas-demostracion.pdf',PaymentDocuments::pdf($demo));
file_put_contents(__DIR__.'/../tmp/receipt-copies.pdf',PaymentDocuments::pdf($r,3));
$expired=$r;$expired['data']['vence']='2000-01-01';
file_put_contents(__DIR__.'/../tmp/receipt-expired.pdf',PaymentDocuments::pdf($expired));
$long=$r;$long['data']['nombre']=str_repeat('W',135);$long['data']['domicilio']=str_repeat('W',230);$long['data']['colonia']=str_repeat('W',120);$long['data']['garza']=str_repeat('W',120);$long['data']['operador']=str_repeat('W',100);
file_put_contents(__DIR__.'/../tmp/receipt-long.pdf',PaymentDocuments::pdf($long));
$draft=$p->preview(1,(int)$p->available(1)[0]['id']);$draft['data']['importes']=null;
file_put_contents(__DIR__.'/../tmp/receipt-draft.pdf',PaymentDocuments::pdf($draft));
foreach([0,4] as $count){try{PaymentDocuments::pdf($r,$count);throw new RuntimeException('Aceptó cantidad inválida.');}catch(DomainException $e){echo "PASS cantidad de ejemplares inválida rechazada.\n";}}
foreach(['sale','cancelled'] as $kind){
    $r=$p->receipt($fixture[$kind]);
    file_put_contents(__DIR__.'/../tmp/receipt-'.$kind.'.pdf',PaymentDocuments::pdf($r));
}
$rows=$p->report(date('Y-m-d'),date('Y-m-d'));
// Untrusted strings must stay literal in Excel, including markup and formula-looking input.
$s=json_decode($rows[0]['snapshot'],true);$s['nombre']='=HYPERLINK("https://example.invalid","prueba")';$s['domicilio']='<f>1+1</f>';$rows[0]['snapshot']=json_encode($s);
PaymentDocuments::xlsx($rows,date('Y-m-d'),date('Y-m-d'))->saveAs(__DIR__.'/../tmp/payment-report.xlsx');
echo "PDF y Excel de pruebas generados.\n";
