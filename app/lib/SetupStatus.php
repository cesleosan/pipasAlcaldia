<?php
declare(strict_types=1);
final class SetupStatus {
    public const MODULES=[
        'Asignaciones'=>['002_usuario_asignacion.sql',['usuario_asignacion']],
        'Caja y recibos'=>['003_pago_suministro.sql',['ps_config','ps_permiso','ps_folio','ps_saldo_inicial','ps_cobro']],
        'Operación y transporte'=>['004_operacion_integral.sql',['op_control','op_permiso','op_organizacion','op_zona','op_garza','op_territorio','op_vehiculo','op_tarifa','op_contrato','op_periodo','op_entrega','op_factura','op_factura_entrega','op_horario']],
        'Perfiles funcionales'=>['006_perfiles_funcionales.sql',['usuario_acceso']],
    ];
    public static function inspect(PDO $db): array {
        $existing=$db->query('SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchAll(PDO::FETCH_COLUMN);
        $rows=[];
        foreach(self::MODULES as $name=>[$file,$tables])$rows[]=['name'=>$name,'file'=>$file,'missing'=>array_values(array_diff($tables,$existing))];
        return $rows;
    }
}
