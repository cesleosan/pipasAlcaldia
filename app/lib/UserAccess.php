<?php
declare(strict_types=1);
final class UserAccess {
    // Nombre, perfil base, consulta padrón, edición padrón, caja, consulta operación, captura, finanzas.
    public const PROFILES=[
        'root'=>['ROOT · Administración',1,1,1,1,1,1,1],
        'altas'=>['ALTAS · Consulta y edición de padrón',11,1,1,0,0,0,0],
        'consulta_padron'=>['Consulta de padrón · Solo lectura',11,1,0,0,0,0,0],
        'caja'=>['Caja · Cobro en garza asignada',11,0,0,1,0,0,0],
        'entregas'=>['Entregas · Captura operativa',11,0,0,0,1,1,0],
        'finanzas'=>['Finanzas · Soportes y presupuesto',11,0,0,0,1,0,1],
        'consulta_operacion'=>['Consulta operativa · Reportes',11,0,0,0,1,0,0],
    ];
    public static function ready(PDO $db): bool {
        return (bool)$db->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='usuario_acceso'")->fetchColumn();
    }
    public static function current(PDO $db,int $id): ?array {
        if(!self::ready($db))return null;
        return Database::query($db,'SELECT * FROM usuario_acceso WHERE id_usuario=?',[$id])->fetch()?:null;
    }
    /** Invocar dentro de la transacción de alta, desde administración o el preparador QA. */
    public static function assign(PDO $db,int $id,string $key): void {
        if(!isset(self::PROFILES[$key]))throw new DomainException('Perfil funcional inválido.');
        if(!self::ready($db))throw new DomainException('Aplica la migración 006 para usar perfiles funcionales.');
        [$label,$base,$read,$edit,$cash,$query,$capture,$finance]=self::PROFILES[$key];
        if(in_array($key,['caja','entregas'],true) && !Database::query($db,'SELECT 1 FROM usuario_asignacion a JOIN caja c ON c.id_caja=a.id_caja WHERE a.id_usuario=? AND c.activo=1',[$id])->fetchColumn())throw new DomainException('Caja y Entregas necesitan una garza activa asignada.');
        Database::query($db,'UPDATE usuario SET perfil=? WHERE id_usuario=?',[$base,$id]);
        Database::query($db,'INSERT INTO usuario_acceso VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE plantilla=VALUES(plantilla),padron_consulta=VALUES(padron_consulta),padron_edicion=VALUES(padron_edicion)',[$id,$key,$read,$edit]);
        Database::query($db,'INSERT INTO ps_permiso(id_usuario,cobrar) VALUES (?,?) ON DUPLICATE KEY UPDATE cobrar=VALUES(cobrar)',[$id,$cash]);
        Database::query($db,'INSERT INTO op_permiso(id_usuario,consulta,captura,finanzas) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE consulta=VALUES(consulta),captura=VALUES(captura),finanzas=VALUES(finanzas)',[$id,$query,$capture,$finance]);
    }
}
