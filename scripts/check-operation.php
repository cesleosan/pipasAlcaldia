<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../app/bootstrap.php';
try {
    $db = Database::connect($config);
    echo 'Base: '.$db->query('SELECT DATABASE()')->fetchColumn().PHP_EOL;
    $tables=['usuario_asignacion','ps_config','ps_permiso','ps_folio','ps_saldo_inicial','ps_cobro','usuario_acceso','op_control','op_permiso','op_organizacion','op_zona','op_garza','op_territorio','op_vehiculo','op_tarifa','op_contrato','op_periodo','op_entrega','op_factura','op_factura_entrega','op_horario'];
    $ok=true;
    foreach($tables as $table) {
        try { $db->query("SELECT 1 FROM `$table` LIMIT 0"); echo "$table: OK\n"; }
        catch(PDOException $e) { $ok=false; echo "$table: FALTA O SIN ACCESO (SQLSTATE ".$e->getCode().")\n"; }
    }
    try{$mode=$db->query('SELECT tarifa_modo FROM ps_config WHERE id=1')->fetchColumn();}catch(PDOException $e){$mode=false;$ok=false;}
    echo 'Tarifa ciudadana: '.($mode==='total'?'IVA incluido: OK':'PENDIENTE: aplicar migración 005').PHP_EOL;
    if($ok)foreach(['organizacion','zona','garza','territorio','vehiculo','tarifa','contrato','periodo'] as $kind){
        echo "$kind activos: ".$db->query("SELECT COUNT(*) FROM op_$kind WHERE activo=1")->fetchColumn().PHP_EOL;
    }
    echo "Comprobación de solo lectura. No acredita catálogos oficiales ni habilita cobros.\n";
    exit($ok && $mode==='total'?0:1);
} catch(Throwable $e) {
    fwrite(STDERR,'Comprobación fallida: '.get_class($e).' (código '.$e->getCode()."). No se imprimen credenciales.\n");
    exit(1);
}
