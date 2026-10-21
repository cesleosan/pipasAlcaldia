<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/../app/lib/PaymentDocuments.php';
$name=trim(file_get_contents(__DIR__.'/../tmp/test-db-name.txt'));
if(!preg_match('/^pipas_tlalpan_test_\d+$/D',$name))throw new RuntimeException('Base inválida.');
$admin=json_decode(file_get_contents(__DIR__.'/../storage/dev-db-admin.json'),true);
$db=Database::connect(array_replace($config,['db_name'=>$name,'db_user'=>'root','db_pass'=>$admin['password']]));
$p=new Payments($db,1);$fixture=json_decode(file_get_contents(__DIR__.'/../tmp/payment-fixtures.json'),true);
foreach(['sale','cancelled'] as $kind){
    $r=$p->receipt($fixture[$kind]);
    file_put_contents(__DIR__.'/../tmp/receipt-'.$kind.'.pdf',PaymentDocuments::pdf($r));
}
$rows=$p->report(date('Y-m-d'),date('Y-m-d'));
// Untrusted strings must stay literal in Excel, including markup and formula-looking input.
$s=json_decode($rows[0]['snapshot'],true);$s['nombre']='=HYPERLINK("https://example.invalid","prueba")';$s['domicilio']='<f>1+1</f>';$rows[0]['snapshot']=json_encode($s);
PaymentDocuments::xlsx($rows,date('Y-m-d'),date('Y-m-d'))->saveAs(__DIR__.'/../tmp/payment-report.xlsx');
echo "PDF y Excel de pruebas generados.\n";
