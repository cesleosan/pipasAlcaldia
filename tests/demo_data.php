<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
if(!in_array($config['db_host'],['localhost','127.0.0.1']) || (int)$config['db_port']!==3308)throw new RuntimeException('Solo desarrollo local.');
$db=Database::connect($config);$demo=Database::connect(array_replace($config,['db_name'=>$config['db_name'].'_demo']));
function snapshot(PDO $db,array $tables):array{$out=[];foreach($tables as $t){$rows=$db->query("SELECT * FROM `$t`")->fetchAll();$out[$t]=hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR));}return $out;}
$existing=$db->query('SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchAll(PDO::FETCH_COLUMN);
$before=snapshot($db,array_values(array_intersect(['usuario','padron','domicilio','dotacion','ps_cobro','ps_config','op_entrega','op_factura'],$existing)));
$demoTables=['usuario','padron','domicilio','dotacion','ps_cobro','op_entrega','op_factura','ps_folio'];$beforeDemo=snapshot($demo,$demoTables);
$proc=proc_open([PHP_BINARY,__DIR__.'/../scripts/prepare-demo.php','--local'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($proc)!==0)throw new RuntimeException($err);
if($before!==snapshot($db,array_keys($before)))throw new RuntimeException('La base principal cambió');echo "PASS Base principal sin cambios.\n";
if($beforeDemo!==snapshot($demo,$demoTables))throw new RuntimeException('La repetición duplicó o modificó registros');echo "PASS Preparación repetible sin duplicados ni reinicio de cuentas.\n";
foreach(['padron'=>18,'ps_cobro'=>14,'op_entrega'=>11,'op_factura'=>3] as $table=>$minimum){if((int)$demo->query("SELECT COUNT(*) FROM $table")->fetchColumn()<$minimum)throw new RuntimeException('Datos incompletos: '.$table);}echo "PASS Cadena demo completa.\n";
$sum=$demo->query("SELECT SUM(total_centavos) FROM ps_cobro WHERE estado='vigente'")->fetchColumn();if((int)$sum!==126000)throw new RuntimeException('Cuotas demo incorrectas');echo "PASS Cuotas ciudadanas: 14 recibos de 90 con IVA incluido.\n";
$pending=(int)$demo->query("SELECT COUNT(*) FROM ps_cobro WHERE entregado_en IS NULL AND estado='vigente'")->fetchColumn();$unbilled=(int)$demo->query('SELECT COUNT(*) FROM op_entrega e WHERE NOT EXISTS (SELECT 1 FROM op_factura_entrega f WHERE f.id_entrega=e.id AND f.activo=1)')->fetchColumn();if($pending!==3||$unbilled!==5)throw new RuntimeException('Escenarios pendientes incorrectos');echo "PASS Tres recibos por entregar y cinco entregas por facturar.\n";
