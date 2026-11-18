<?php
require __DIR__.'/../app/bootstrap.php';
$rows=[];foreach([[22,73048],[11,85744],[63,106456]] as [$count,$base])for($i=0;$i<$count;$i++)$rows[]=['base_centavos'=>$base,'snapshot'=>json_encode(['iva_puntos'=>1600])];
$a=Operations::invoiceAmounts($rows);
if($a!==['base'=>9256968,'iva'=>1481115,'total'=>10738083])throw new RuntimeException('No coincide con el soporte documental de 96 servicios.');
echo "PASS Los 96 servicios reproducen base 92,569.68, IVA 14,811.15 y total 107,380.83.\n";
$a=Operations::invoiceAmounts([['base_centavos'=>100,'snapshot'=>'{"iva_puntos":1600}'],['base_centavos'=>100,'snapshot'=>'{"iva_puntos":0}']]);
if($a!==['base'=>200,'iva'=>16,'total'=>216])throw new RuntimeException('Mezcla de tasas incorrecta.');echo "PASS IVA agrupado por tasa.\n";
