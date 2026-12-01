<?php
declare(strict_types=1);

/** Cobros locales. No escribe ni interpreta el historial legado como cobros nuevos. */
final class Payments {
    public function __construct(public readonly PDO $db, private readonly int $actor) {}
    private function q(string $sql,array $p=[]): PDOStatement {return Database::query($this->db,$sql,$p);}
    public function ready(): bool {return (int)$this->q("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('ps_config','ps_permiso','ps_folio','ps_saldo_inicial','ps_cobro','usuario_asignacion')")->fetchColumn()===6;}
    public function access(bool $root=false): array {
        $u=$this->q('SELECT u.id_usuario,u.nombre,u.perfil,u.activo,a.id_caja,c.activo AS caja_activa,COALESCE(p.cobrar,0) AS cobrar FROM usuario u LEFT JOIN usuario_asignacion a ON a.id_usuario=u.id_usuario LEFT JOIN caja c ON c.id_caja=a.id_caja LEFT JOIN ps_permiso p ON p.id_usuario=u.id_usuario WHERE u.id_usuario=?',[$this->actor])->fetch();
        if(!$u || !$u['activo'] || ((int)$u['perfil']!==1 && ($root || !$u['cobrar'] || !$u['id_caja'] || !$u['caja_activa']))) throw new DomainException('No tienes permiso de caja o una garza activa asignada. Solicita la asignación a ROOT.');
        return $u;
    }
    public function scope(int $caja): void {
        $u=$this->access();
        if((int)$u['perfil']!==1 && (int)$u['id_caja']!==$caja) throw new DomainException('Este registro pertenece a otra garza.');
    }
    public function settings(bool $lock=false): array {return $this->q('SELECT * FROM ps_config WHERE id=1'.($lock?' FOR UPDATE':''))->fetch();}
    public function saveSettings(array $in): void {
        $this->access(true);
        $mode=Validation::text($in,'tarifa_modo',10);
        if(!in_array($mode,['pendiente','base','total'],true)) throw new DomainException('Tratamiento de tarifa inválido.');
        $rate=Validation::integer($in,'iva_puntos',0,10000);
        $days=Validation::integer($in,'vigencia_dias',1,365);
        $volume=Validation::integer($in,'volumen_m3',1,100);
        Database::transaction($this->db,function()use($mode,$rate,$days,$volume,$in){
            $old=$this->settings(true);
            if((int)($in['version']??0)!==(int)$old['version'])throw new DomainException('La configuración cambió. Recarga antes de guardar.');
            $this->q('UPDATE ps_config SET tarifa_modo=?,iva_puntos=?,vigencia_dias=?,volumen_m3=?,operacion_confirmada=?,cancelacion_confirmada=?,extras_confirmados=?,version=version+1 WHERE id=1',[$mode,$rate,$days,$volume,isset($in['operacion_confirmada'])?1:0,isset($in['cancelacion_confirmada'])?1:0,isset($in['extras_confirmados'])?1:0]);
            $this->audit(null,'Configuración de cobros',['antes'=>$old,'despues'=>$this->settings()]);
        });
    }
    public function permission(int $id,bool $enabled): void {
        $this->access(true);
        Database::transaction($this->db,function()use($id,$enabled){
            $u=$this->q('SELECT id_usuario FROM usuario WHERE id_usuario=? AND activo=1',[$id])->fetch();
            if(!$u)throw new DomainException('Operador no encontrado.');
            $this->q('INSERT INTO ps_permiso(id_usuario,cobrar) VALUES (?,?) ON DUPLICATE KEY UPDATE cobrar=VALUES(cobrar)',[$id,(int)$enabled]);
            $this->audit(null,'Permiso de caja',['usuario'=>$id,'cobrar'=>$enabled]);
        });
    }
    public static function cents(string $value): int {
        if(!preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D',$value))throw new DomainException('Tarifa inválida.');
        $p=explode('.',$value);
        return (int)$p[0]*100+(int)str_pad($p[1]??'',2,'0');
    }
    public static function amounts(string $tarifa,string $mode,int $rate): array {
        if(!in_array($mode,['base','total'],true) || $rate<0 || $rate>10000)throw new DomainException('ROOT debe confirmar si la tarifa incluye IVA antes de cobrar.');
        $c=self::cents($tarifa);
        // Redondeo a centavos, mitad hacia arriba; sin operaciones monetarias de coma flotante.
        $base=$mode==='total'?intdiv($c*10000+intdiv(10000+$rate,2),10000+$rate):$c;
        $iva=$mode==='total'?$c-$base:intdiv($base*$rate+5000,10000);
        return ['base'=>$base,'iva'=>$iva,'total'=>$base+$iva];
    }
    public static function label(array $f): string {return $f['ano'].' / '.$f['serie'].'-'.str_pad((string)$f['numero'],6,'0',STR_PAD_LEFT);}
    public function batch(array $in,bool $commit): array {
        $this->access(true);
        $year=Validation::integer($in,'ano',2020,2100);$start=Validation::integer($in,'inicio',1,999999);$end=Validation::integer($in,'fin',1,999999);
        $caja=Validation::integer($in,'id_caja',1,2147483647);$series=strtoupper(Validation::text($in,'serie',24));
        if(!preg_match('/^[A-Z0-9][A-Z0-9-]{0,23}$/D',$series))throw new DomainException('Usa letras, números y guiones en la serie.');
        if($end<$start || $end-$start>=1000)throw new DomainException('El bloque debe tener de 1 a 1,000 folios consecutivos.');
        if(!$this->q('SELECT id_caja FROM caja WHERE id_caja=? AND activo=1',[$caja])->fetch())throw new DomainException('Garza inválida.');
        $mode=$in['conflicto']??'omitir';
        if(!in_array($mode,['omitir','reasignar'],true))throw new DomainException('Acción para conflictos inválida.');
        $fn=function()use($year,$start,$end,$caja,$series,$mode,$commit) {
            $stats=['nuevos'=>0,'reasignados'=>0,'omitidos'=>0];
            for($n=$start;$n<=$end;$n++) {
                $f=$this->q('SELECT * FROM ps_folio WHERE ano=? AND serie=? AND numero=?'.($commit?' FOR UPDATE':''),[$year,$series,$n])->fetch();
                if(!$f){
                    $stats['nuevos']++;
                    if($commit)$this->q('INSERT INTO ps_folio(ano,serie,numero,id_caja,creado_por) VALUES (?,?,?,?,?)',[$year,$series,$n,$caja,$this->actor]);
                }elseif($f['estado']==='disponible' && (int)$f['id_caja']!==$caja && $mode==='reasignar'){
                    $stats['reasignados']++;
                    if($commit)$this->q('UPDATE ps_folio SET id_caja=? WHERE id=?',[$caja,$f['id']]);
                }else $stats['omitidos']++;
            }
            if($commit)$this->audit(null,'Bloque de folios',['ano'=>$year,'serie'=>$series,'inicio'=>$start,'fin'=>$end,'caja'=>$caja]+$stats);
            return $stats;
        };
        try{return $commit?Database::transaction($this->db,$fn):$fn();}
        catch(PDOException $e){if(in_array((int)($e->errorInfo[1]??0),[1062,1213],true))throw new DomainException('Otro operador modificó los folios. Revisa nuevamente el bloque.');throw $e;}
    }
    public function folio(int $id,bool $lock=false): array {
        $f=$this->q('SELECT f.*,c.nombre AS garza FROM ps_folio f JOIN caja c ON c.id_caja=f.id_caja AND c.activo=1 WHERE f.id=?'.($lock?' FOR UPDATE':''),[$id])->fetch();
        if(!$f)throw new DomainException('No se encontró el folio en una garza activa.');
        $this->scope((int)$f['id_caja']);return $f;
    }
    public function available(int $caja): array {
        $this->scope($caja);
        return $this->q("SELECT * FROM ps_folio WHERE id_caja=? AND estado='disponible' AND ano=? ORDER BY serie,numero LIMIT 200",[$caja,(int)date('Y')])->fetchAll();
    }
    public function balance(int $id): array {
        $this->scope((int)(new Padron($this->db))->get($id)['id_caja']);
        $period=date('Y-m');
        $opening=$this->q('SELECT * FROM ps_saldo_inicial WHERE id_padron=? AND periodo=?',[$id,$period])->fetch();
        $used=(int)$this->q("SELECT COUNT(*) FROM ps_cobro WHERE id_padron=? AND periodo=? AND id_extra IS NULL AND estado='vigente'",[$id,$period])->fetchColumn();
        return ['confirmado'=>(bool)$opening,'inicial'=>(int)($opening['viajes']??0),'nuevos'=>$used,'consumidos'=>$used+(int)($opening['viajes']??0),'periodo'=>$period];
    }
    public function opening(int $id,int $trips,string $reason): void {
        $this->access(true);
        if($trips<0 || $trips>1000 || mb_strlen(trim($reason))<10 || mb_strlen($reason)>500)throw new DomainException('Indica de 0 a 1,000 viajes y una referencia de conciliación de 10 a 500 caracteres.');
        Database::transaction($this->db,function()use($id,$trips,$reason){
            (new Padron($this->db))->get($id,true);
            $old=$this->balance($id);
            $this->q('INSERT INTO ps_saldo_inicial(id_padron,periodo,viajes,motivo,id_usuario) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE viajes=VALUES(viajes),motivo=VALUES(motivo),id_usuario=VALUES(id_usuario),actualizado_en=NOW()',[$id,date('Y-m'),$trips,trim($reason),$this->actor]);
            $this->audit($id,'Conciliación mensual',['antes'=>$old,'viajes'=>$trips,'motivo'=>$reason]);
        });
    }
    public function extras(int $id): array {
        return $this->q("SELECT v.*,a.nombre AS autoridad, v.num_dotacion-(SELECT COUNT(*) FROM ps_cobro c WHERE c.id_extra=v.id_venta_extraordinaria AND c.estado='vigente') AS restantes FROM venta_extraordinaria v JOIN dotacion d ON d.id_dotacion=v.dotacion_id_dotacion JOIN domicilio dom ON dom.id_domicilio=d.domicilio_id_domicilio JOIN autorizo a ON a.id_autorizo=v.autorizo_id_autorizo WHERE dom.padron_id_padron=? AND v.status_venta_extraordinaria='1' ORDER BY v.id_venta_extraordinaria DESC",[$id])->fetchAll();
    }
    public function quote(int $id,int $folio): array {
        $u=$this->access();$p=(new Padron($this->db))->get($id);$this->scope((int)$p['id_caja']);$f=$this->folio($folio);
        if((int)$f['id_caja']!==(int)$p['id_caja'] || $f['estado']!=='disponible' || (int)$f['ano']!==(int)date('Y'))throw new DomainException('El folio debe estar disponible, ser del año actual y corresponder a la garza del beneficiario.');
        $s=$this->settings();$amount=$s['tarifa_modo']==='pendiente'?null:self::amounts($p['tarifa'],$s['tarifa_modo'],(int)$s['iva_puntos']);
        $balance=$this->balance($id);
        // The review token binds the exact data shown to the subsequent POST.
        $revision=hash('sha256',json_encode([$p,$f,$s,$balance],JSON_THROW_ON_ERROR));
        return ['person'=>$p,'folio'=>$f,'settings'=>$s,'amount'=>$amount,'balance'=>$balance,'revision'=>$revision,'extras'=>$this->extras($id),'operator'=>$u];
    }
    public static function receiptData(array $q,string $phone,bool $extra,DateTimeImmutable $now): array {
        $p=$q['person'];$s=$q['settings'];
        return ['version'=>2,'folio'=>self::label($q['folio']),'padron'=>$p['folio'],'nombre'=>$p['nombre_completo'],
            'domicilio'=>trim($p['calle'].' · Ext./Mza. '.$p['num_ext_mza'].($p['num_int_lote']!==''?' · Int./Lote '.$p['num_int_lote']:'')),
            'colonia'=>$p['colonia_nombre'],'cp'=>$p['cp'],'telefono'=>$phone,'garza'=>$p['caja_nombre'],'operador'=>$q['operator']['nombre'],
            'fecha'=>$now->format('Y-m-d H:i:s'),'vence'=>$now->modify('+'.(int)$s['vigencia_dias'].' days')->format('Y-m-d'),
            'volumen_m3'=>(int)$s['volumen_m3'],'vigencia_dias'=>(int)$s['vigencia_dias'],'tarifa_modo'=>$s['tarifa_modo'],
            'iva_puntos'=>(int)$s['iva_puntos'],'tipo'=>$extra?'Extraordinario':'Regular','importes'=>$q['amount']];
    }
    public function preview(int $id,int $folio): array {
        $q=$this->quote($id,$folio);
        return ['id'=>null,'estado'=>'borrador','entregado_en'=>null,'token'=>null,
            'data'=>self::receiptData($q,(string)($q['person']['telefono']??''),false,new DateTimeImmutable())];
    }
    public function pay(array $in): int {
        $this->access();
        $id=Validation::integer($in,'id_padron',1,2147483647);$fid=Validation::integer($in,'id_folio',1,PHP_INT_MAX);
        $key=Validation::text($in,'solicitud',64);$revision=Validation::text($in,'revision',64);
        if(!preg_match('/^[a-f0-9]{64}$/D',$key) || !preg_match('/^[a-f0-9]{64}$/D',$revision))throw new DomainException('Solicitud de cobro inválida.');
        $phone=Validation::text($in,'telefono',10,false);
        if($phone!=='' && !preg_match('/^\d{10}$/D',$phone))throw new DomainException('El teléfono debe tener 10 dígitos.');
        $extra=isset($in['id_extra']) && $in['id_extra']!==''?Validation::integer($in,'id_extra',1,2147483647):null;
        return Database::transaction($this->db,function()use($id,$fid,$key,$revision,$phone,$extra) {
            // All monetary writers serialize on the same parent as Padron::save/operate.
            (new Padron($this->db))->get($id,true);
            $prior=$this->q('SELECT * FROM ps_cobro WHERE solicitud=?',[$key])->fetch();
            if($prior){
                if((int)$prior['id_usuario']!==$this->actor || (int)$prior['id_padron']!==$id || (int)$prior['id_folio']!==$fid)throw new DomainException('La solicitud ya fue utilizada.');
                $this->scope((int)$prior['id_caja']);return (int)$prior['id'];
            }
            $s=$this->settings(true);$this->folio($fid,true);
            $q=$this->quote($id,$fid);$p=$q['person'];
            Operations::assertCashHours($this->db,(int)$p['id_caja']);
            if(!hash_equals($q['revision'],$revision))throw new DomainException('Cambió el expediente, la cuota o la configuración. Revisa el cobro nuevamente.');
            if($p['status_padron']!=='1' || $p['status_domicilio']!=='1')throw new DomainException('El beneficiario y su domicilio deben estar activos.');
            if(!$q['amount'] || !$s['operacion_confirmada'])throw new DomainException('ROOT debe confirmar las reglas de cobro y la tarifa en Configuración.');
            if(!$q['balance']['confirmado'])throw new DomainException('ROOT debe conciliar el consumo anterior de este mes, incluso si es cero.');
            if($extra){
                if(!$s['extras_confirmados'])throw new DomainException('El consumo de extraordinarios está pendiente de confirmar.');
                $found=null;foreach($q['extras'] as $x)if((int)$x['id_venta_extraordinaria']===$extra)$found=$x;
                if(!$found || (int)$found['restantes']<1)throw new DomainException('La autorización extraordinaria no tiene viajes disponibles.');
            }elseif($q['balance']['consumidos']>=(int)$p['dotacion'])throw new DomainException('Se agotó la dotación mensual. Requiere autorización extraordinaria disponible.');
            $now=new DateTimeImmutable();$expires=$now->modify('+'.(int)$s['vigencia_dias'].' days')->format('Y-m-d');
            $snapshot=self::receiptData($q,$phone,$extra!==null,$now);
            $this->q('INSERT INTO ps_cobro(id_folio,id_padron,id_dotacion,id_extra,id_caja,id_usuario,periodo,creado_en,vence_el,base_centavos,iva_centavos,total_centavos,snapshot,token,solicitud) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[$fid,$id,$p['id_dotacion'],$extra,$p['id_caja'],$this->actor,$now->format('Y-m'),$snapshot['fecha'],$expires,$q['amount']['base'],$q['amount']['iva'],$q['amount']['total'],json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),bin2hex(random_bytes(24)),$key]);
            $sale=(int)$this->db->lastInsertId();
            $this->q("UPDATE ps_folio SET estado='utilizado' WHERE id=?",[$fid]);
            $this->q('UPDATE padron SET telefono=?,version=version+1,actualizado_en=NOW() WHERE id_padron=?',[$phone,$id]);
            $this->audit($id,'Cobro de suministro',['cobro'=>$sale,'folio'=>$snapshot['folio'],'centavos'=>$q['amount']['total'],'extra'=>$extra,'telefono_antes'=>$p['telefono'],'telefono'=>$phone]);
            return $sale;
        });
    }
    public function receipt(int $id): array {
        $this->access();
        $r=$this->q('SELECT c.*,f.ano,f.serie,f.numero FROM ps_cobro c JOIN ps_folio f ON f.id=c.id_folio WHERE c.id=?',[$id])->fetch();
        if(!$r)throw new DomainException('Recibo no encontrado.');
        $this->scope((int)$r['id_caja']);$r['data']=json_decode($r['snapshot'],true,512,JSON_THROW_ON_ERROR);return $r;
    }
    public function lookup(string $token): int {
        $this->access();
        if(!preg_match('/^PIPAS1:([a-f0-9]{48})$/D',trim($token),$m))throw new DomainException('Usa un QR emitido por este módulo. Los identificadores del sistema anterior requieren una correspondencia de migración.');
        $id=$this->q('SELECT id FROM ps_cobro WHERE token=?',[$m[1]])->fetchColumn();
        if(!$id)throw new DomainException('Código no encontrado.');
        $this->receipt((int)$id);return (int)$id;
    }
    public function lookupFolio(array $in): int {
        $this->access();
        $year=Validation::integer($in,'ano',2020,2100);$number=Validation::integer($in,'numero',1,999999);$series=strtoupper(Validation::text($in,'serie',24));
        $id=$this->q('SELECT c.id FROM ps_cobro c JOIN ps_folio f ON f.id=c.id_folio WHERE f.ano=? AND f.serie=? AND f.numero=?',[$year,$series,$number])->fetchColumn();
        if(!$id)throw new DomainException('No existe un cobro para ese año, serie y número.');
        $this->receipt((int)$id);return (int)$id;
    }
    public function cancel(int $id,string $reason,bool $undelivered): void {
        $this->access(true);$r=$this->receipt($id);
        if(!$undelivered || mb_strlen(trim($reason))<10 || mb_strlen($reason)>500)throw new DomainException('Confirma que no hubo entrega e indica un motivo de 10 a 500 caracteres.');
        Database::transaction($this->db,function()use($id,$r,$reason){
            (new Padron($this->db))->get((int)$r['id_padron'],true);
            if(!$this->settings(true)['cancelacion_confirmada'])throw new DomainException('La política de cancelación está pendiente de confirmar.');
            $r=$this->receipt($id);
            if($r['estado']!=='vigente' || $r['entregado_en'])throw new DomainException('Solo se puede cancelar un cobro vigente sin entrega registrada.');
            $this->q("UPDATE ps_cobro SET estado='cancelado',cancelado_en=NOW(),cancelado_por=?,motivo_cancelacion=? WHERE id=?",[$this->actor,trim($reason),$id]);
            $this->q("UPDATE ps_folio SET estado='cancelado' WHERE id=?",[$r['id_folio']]);
            $this->audit((int)$r['id_padron'],'Cancelación de cobro',['cobro'=>$id,'motivo'=>$reason,'sin_entrega_confirmado'=>true]);
        });
    }
    public function delivered(int $id): void {
        if((new Operations($this->db,$this->actor))->ready())throw new DomainException('Registra la entrega desde Operación y transporte, incluyendo vehículo, volumen y soporte.');
        $this->access(true);$r=$this->receipt($id);
        Database::transaction($this->db,function()use($id,$r){
            (new Padron($this->db))->get((int)$r['id_padron'],true);$r=$this->receipt($id);
            if($r['estado']!=='vigente' || $r['entregado_en'] || $r['vence_el']<date('Y-m-d'))throw new DomainException('El recibo está cancelado, vencido o ya tiene entrega.');
            $this->q('UPDATE ps_cobro SET entregado_en=NOW(),entregado_por=? WHERE id=?',[$this->actor,$id]);
            $this->audit((int)$r['id_padron'],'Entrega de suministro',['cobro'=>$id]);
        });
    }
    public function report(string $from,string $to,?int $caja=null): array {
        $u=$this->access();
        foreach([$from,$to] as $v){$d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);if(!$d || $d->format('Y-m-d')!==$v)throw new DomainException('Fecha inválida.');}
        if($from>$to || (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days>366)throw new DomainException('Selecciona un intervalo de hasta 366 días.');
        if((int)$u['perfil']!==1)$caja=(int)$u['id_caja'];
        if($caja)$this->scope($caja);
        $p=[$from.' 00:00:00',(new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d').' 00:00:00'];
        $filter='c.creado_en>=? AND c.creado_en<?';
        if($caja){$filter.=' AND c.id_caja=?';$p[]=$caja;}
        $count=(int)$this->q("SELECT COUNT(*) FROM ps_cobro c WHERE $filter",$p)->fetchColumn();
        if($count>10000)throw new DomainException('Hay más de 10,000 recibos. Reduce el intervalo o filtra por garza para exportarlos completos.');
        return $this->q("SELECT c.*,f.ano,f.serie,f.numero FROM ps_cobro c JOIN ps_folio f ON f.id=c.id_folio WHERE $filter ORDER BY c.creado_en DESC,c.id DESC",$p)->fetchAll();
    }
    private function audit(?int $id,string $action,array $data): void {(new Padron($this->db))->audit($this->actor,$id,$action,$data);}
}
