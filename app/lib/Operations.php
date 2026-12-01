<?php
declare(strict_types=1);

/** Operación y transporte. La cuota ciudadana permanece en Payments. */
final class Operations {
    public function __construct(public readonly PDO $db, private readonly int $actor) {}
    private function q(string $sql,array $p=[]): PDOStatement {return Database::query($this->db,$sql,$p);}
    public function ready(): bool {return (int)$this->q("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('op_control','op_permiso','op_organizacion','op_zona','op_garza','op_territorio','op_vehiculo','op_tarifa','op_contrato','op_periodo','op_entrega','op_factura','op_factura_entrega','op_horario')")->fetchColumn()===14;}
    public function allowed(string $cap='consulta'): bool {
        $u=$this->q('SELECT u.activo,u.perfil,p.consulta,p.captura,p.finanzas FROM usuario u LEFT JOIN op_permiso p ON p.id_usuario=u.id_usuario WHERE u.id_usuario=?',[$this->actor])->fetch();
        return $u && $u['activo'] && ((int)$u['perfil']===1 || ($cap!=='admin' && !empty($u[$cap])));
    }
    public function access(string $cap='consulta'): void {if(!$this->allowed($cap)){if(PHP_SAPI!=='cli')http_response_code(403);throw new DomainException('No tienes permiso para esta operación. Solicita la asignación a ROOT.');}}
    private function write(string $cap,callable $fn): mixed {
        $this->access($cap);
        return Database::transaction($this->db,function()use($fn,$cap){
            // Mutex de operación: serializa tarifas solapadas, importaciones y presupuesto.
            $this->q('SELECT id FROM op_control WHERE id=1 FOR UPDATE');$this->access($cap);
            return $fn();
        });
    }
    private function audit(string $action,array $data): void {(new Padron($this->db))->audit($this->actor,null,$action,$data);}
    public static function date(array $in,string $key): string {
        $v=Validation::text($in,$key,10);$d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);
        if(!$d || $d->format('Y-m-d')!==$v)throw new DomainException('Fecha inválida: '.$key);return $v;
    }
    public static function money(string $v): int {
        if(!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D',$v))throw new DomainException('Importe inválido; usa hasta dos decimales.');
        $p=explode('.',$v);return (int)$p[0]*100+(int)str_pad($p[1]??'',2,'0');
    }
    public static function volume(string $v): int {
        if(!preg_match('/^\d{1,3}(?:\.\d{1,3})?$/D',$v))throw new DomainException('Volumen inválido; usa m³ con hasta tres decimales.');
        $p=explode('.',$v);$n=(int)$p[0]*1000+(int)str_pad($p[1]??'',3,'0');
        if($n<1 || $n>100000)throw new DomainException('El volumen debe ser mayor a cero y hasta 100 m³.');return $n;
    }
    public const ENTITIES=[
        'organizacion'=>['Organizaciones',['nombre'=>'Nombre','ecos'=>'Clave ECOS']],
        'zona'=>['Zonas',['nombre'=>'Nombre de zona']],
        'garza'=>['Puntos de carga',['nombre'=>'Nombre de garza']],
        'territorio'=>['Cobertura territorial',['id_colonia'=>'Colonia','id_zona'=>'Zona','id_garza'=>'Punto de carga']],
        'vehiculo'=>['Padrón vehicular',['placas'=>'Placas','economico'=>'Número económico','capacidad_litros'=>'Capacidad (litros)','id_organizacion'=>'Organización']],
        'tarifa'=>['Tarifas de transporte',['id_organizacion'=>'Organización','id_zona'=>'Zona','id_garza'=>'Punto de carga','desde'=>'Vigencia desde','hasta'=>'Vigencia hasta','precio'=>'Precio base por m³ (MXN, sin IVA)','iva_puntos'=>'IVA en centésimas de porcentaje (1600 = 16%)','soporte'=>'Documento que autoriza la tarifa']],
        'contrato'=>['Contratos',['numero'=>'Número de contrato','id_organizacion'=>'Organización','desde'=>'Vigencia desde','hasta'=>'Vigencia hasta','presupuesto'=>'Presupuesto total autorizado (MXN, incluye IVA)']],
        'periodo'=>['Periodos',['nombre'=>'Nombre del periodo','desde'=>'Desde','hasta'=>'Hasta','recepcion'=>'Recepción de documentos hasta']]
    ];
    private function entity(string $kind): void {if(!isset(self::ENTITIES[$kind]))throw new DomainException('Catálogo desconocido.');}
    public function rows(string $kind): array {$this->access();$this->entity($kind);return $this->q("SELECT * FROM op_$kind ORDER BY id DESC LIMIT 1001")->fetchAll();}
    public function one(string $kind,int $id): array {$this->entity($kind);$r=$this->q("SELECT * FROM op_$kind WHERE id=?",[$id])->fetch();if(!$r)throw new DomainException('Registro no encontrado.');return $r;}
    private function active(string $kind,int $id): array {$r=$this->one($kind,$id);if(!$r['activo'])throw new DomainException('El registro seleccionado está inactivo.');return $r;}
    public function catalogs(): array {
        $this->access();$r=[];
        foreach(['organizacion','zona','garza','vehiculo','territorio','contrato','periodo'] as $k)$r[$k]=$this->q("SELECT * FROM op_$k ORDER BY id")->fetchAll();
        $r['colonia']=$this->q('SELECT id_colonia AS id,nombre,activo FROM colonia ORDER BY nombre')->fetchAll();return $r;
    }
    public function save(string $kind,array $in): int {
        $this->entity($kind);
        return $this->write('admin',fn()=>$this->saveUnlocked($kind,$in));
    }
    private function saveUnlocked(string $kind,array $in): int {
        $id=isset($in['id']) && $in['id']!==''?Validation::integer($in,'id',1,2147483647):0;
        $old=$id?$this->one($kind,$id):null;
        if($old && (int)$old['version']!==Validation::integer($in,'version',1,2147483647))throw new DomainException('El registro cambió. Recarga antes de guardar.');
        $d=[];
        foreach(self::ENTITIES[$kind][1] as $key=>$label){
            if(str_starts_with($key,'id_')){
                $d[$key]=Validation::integer($in,$key,1,2147483647);$ref=substr($key,3);
                if($ref==='colonia'){if(!$this->q('SELECT 1 FROM colonia WHERE id_colonia=? AND activo=1',[$d[$key]])->fetchColumn())throw new DomainException('Colonia inactiva o inexistente.');}
                else $this->active($ref,$d[$key]);
            }elseif(in_array($key,['desde','hasta','recepcion'],true))$d[$key]=self::date($in,$key);
            elseif($key==='capacidad_litros')$d[$key]=Validation::integer($in,$key,1,100000);
            elseif($key==='iva_puntos')$d[$key]=Validation::integer($in,$key,0,10000);
            elseif(in_array($key,['precio','presupuesto'],true)){
                $value=self::money(Validation::text($in,$key,14));if($value<1)throw new DomainException('El importe debe ser mayor a cero.');
                if($key==='precio' && $value>100000000)throw new DomainException('Precio fuera de rango.');
                $d[$key==='precio'?'centavos_m3':'presupuesto_centavos']=$value;
            }else{
                $max=['nombre'=>$kind==='organizacion'?200:120,'ecos'=>20,'placas'=>20,'economico'=>30,'numero'=>60,'soporte'=>200][$key];
                $d[$key]=Validation::text($in,$key,$max);
                if(in_array($key,['ecos','placas','economico'],true))$d[$key]=mb_strtoupper($d[$key]);
                if($key==='placas')$d[$key]=preg_replace('/[\s-]+/u','',$d[$key]);
                if($key==='placas' && !preg_match('/^[A-Z0-9]{3,20}$/D',$d[$key]))throw new DomainException('Placas inválidas.');
            }
        }
        $d['activo']=Validation::integer($in,'activo',0,1);
        if(isset($d['desde']) && ($d['desde']>$d['hasta'] || (isset($d['recepcion']) && $d['recepcion']<$d['hasta'])))throw new DomainException('Revisa el orden de las fechas.');
        if($kind==='tarifa'){
            if($old && $this->q('SELECT 1 FROM op_entrega WHERE id_tarifa=? LIMIT 1',[$id])->fetchColumn()){
                foreach($d as $k=>$v)if($k!=='activo' && (string)$v!==(string)$old[$k])throw new DomainException('Una tarifa utilizada conserva sus datos. Registra una nueva vigencia.');
            }
            if($d['activo'] && $this->q('SELECT 1 FROM op_tarifa WHERE id<>? AND activo=1 AND id_organizacion=? AND id_zona=? AND id_garza=? AND desde<=? AND hasta>=? LIMIT 1',[$id,$d['id_organizacion'],$d['id_zona'],$d['id_garza'],$d['hasta'],$d['desde']])->fetchColumn())throw new DomainException('Hay otra tarifa vigente para esa organización, zona, garza y fechas.');
        }
        if($kind==='contrato' && $old){
            $used=(int)$this->q("SELECT COALESCE(SUM(total_centavos),0) FROM op_factura WHERE id_contrato=? AND estado='vigente'",[$id])->fetchColumn();
            if($d['presupuesto_centavos']<$used)throw new DomainException('El presupuesto no puede ser menor al monto ejercido.');
            if($this->q('SELECT 1 FROM op_factura WHERE id_contrato=? LIMIT 1',[$id])->fetchColumn())foreach(['numero','id_organizacion','desde','hasta'] as $k)if((string)$d[$k]!== (string)$old[$k])throw new DomainException('Contrato utilizado: solo puedes cambiar presupuesto o estado, conservando el historial.');
        }
        if($kind==='periodo' && $old && $this->q('SELECT 1 FROM op_factura WHERE id_periodo=? LIMIT 1',[$id])->fetchColumn())foreach(['nombre','desde','hasta','recepcion'] as $k)if((string)$d[$k]!== (string)$old[$k])throw new DomainException('El periodo utilizado conserva sus fechas.');
        if($id){$this->q("UPDATE op_$kind SET ".implode(',',array_map(fn($k)=>"$k=?",array_keys($d))).',version=version+1 WHERE id=?',[...array_values($d),$id]);}
        else{$this->q("INSERT INTO op_$kind (".implode(',',array_keys($d)).') VALUES ('.implode(',',array_fill(0,count($d),'?')).')',array_values($d));$id=(int)$this->db->lastInsertId();}
        $this->audit('Catálogo de operación',['tipo'=>$kind,'id'=>$id,'antes'=>$old,'despues'=>$this->one($kind,$id)]);return $id;
    }
    public function permission(array $in): void {
        $this->write('admin',function()use($in){
            $id=Validation::integer($in,'id_usuario',1,2147483647);
            if(!$this->q('SELECT 1 FROM usuario WHERE id_usuario=? AND activo=1',[$id])->fetchColumn())throw new DomainException('Operador no disponible.');
            $c=isset($in['captura'])?1:0;$f=isset($in['finanzas'])?1:0;$r=isset($in['consulta'])||$c||$f?1:0;
            $old=$this->q('SELECT * FROM op_permiso WHERE id_usuario=?',[$id])->fetch();
            $this->q('INSERT INTO op_permiso VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE consulta=VALUES(consulta),captura=VALUES(captura),finanzas=VALUES(finanzas)',[$id,$r,$c,$f]);
            $this->audit('Permisos de operación',['id_usuario'=>$id,'antes'=>$old,'consulta'=>$r,'captura'=>$c,'finanzas'=>$f]);
        });
    }
    public function pendingReceipts(): array {
        $this->access('captura');$params=[];$scope='';
        if(!$this->allowed('admin')){
            $caja=$this->q('SELECT a.id_caja FROM usuario_asignacion a JOIN caja c ON c.id_caja=a.id_caja AND c.activo=1 WHERE a.id_usuario=?',[$this->actor])->fetchColumn();
            if(!$caja)return [];
            $scope=' AND c.id_caja=?';$params[]=$caja;
        }
        return $this->q("SELECT c.id,c.snapshot,c.vence_el FROM ps_cobro c WHERE c.estado='vigente' AND c.entregado_en IS NULL AND c.vence_el>=CURRENT_DATE() $scope ORDER BY c.id DESC LIMIT 100",$params)->fetchAll();
    }
    public function delivery(array $in): int {
        return $this->write('captura',function()use($in){
            $id=Validation::integer($in,'id_cobro',1,PHP_INT_MAX);
            $c=$this->q('SELECT * FROM ps_cobro WHERE id=?',[$id])->fetch();if(!$c)throw new DomainException('Recibo no encontrado.');
            // Orden compartido con cobros/cancelaciones: primero el beneficiario.
            (new Padron($this->db))->get((int)$c['id_padron'],true);
            $c=$this->q('SELECT * FROM ps_cobro WHERE id=? FOR UPDATE',[$id])->fetch();
            if($c['estado']!=='vigente' || $c['entregado_en'])throw new DomainException('El recibo está cancelado o ya tiene una entrega registrada.');
            if(!$this->allowed('admin')){
                $assigned=$this->q('SELECT id_caja FROM usuario_asignacion WHERE id_usuario=?',[$this->actor])->fetchColumn();
                if(!$assigned || (int)$assigned!==(int)$c['id_caja'])throw new DomainException('El recibo pertenece a otra caja.');
            }
            $date=self::date($in,'fecha');
            if($date>date('Y-m-d') || $date<substr($c['creado_en'],0,10) || $date>$c['vence_el'])throw new DomainException('La entrega debe estar entre emisión y vencimiento, sin fecha futura.');
            $v=$this->active('vehiculo',Validation::integer($in,'id_vehiculo',1,2147483647));$o=$this->active('organizacion',(int)$v['id_organizacion']);
            $t=$this->active('territorio',Validation::integer($in,'id_territorio',1,2147483647));
            $z=$this->active('zona',(int)$t['id_zona']);$g=$this->active('garza',(int)$t['id_garza']);
            $person=(new Padron($this->db))->get((int)$c['id_padron']);
            if((int)$person['colonia_id_colonia']!==(int)$t['id_colonia'])throw new DomainException('La cobertura debe corresponder a la colonia del beneficiario.');
            $liters=self::volume(Validation::text($in,'volumen_m3',8));$receipt=json_decode($c['snapshot'],true,512,JSON_THROW_ON_ERROR);
            if($liters>(int)$v['capacidad_litros'] || $liters!==(int)$receipt['volumen_m3']*1000)throw new DomainException('El volumen debe coincidir con el recibo y no exceder la capacidad del vehículo. Las entregas parciales requieren definir su procedimiento.');
            $rates=$this->q('SELECT * FROM op_tarifa WHERE activo=1 AND id_organizacion=? AND id_zona=? AND id_garza=? AND desde<=? AND hasta>=?',[$o['id'],$z['id'],$g['id'],$date,$date])->fetchAll();
            if(count($rates)!==1)throw new DomainException('Necesitas una única tarifa autorizada vigente para esa entrega.');$r=$rates[0];
            $base=intdiv((int)$r['centavos_m3']*$liters+500,1000);$iva=intdiv($base*(int)$r['iva_puntos']+5000,10000);
            $sacmex=mb_strtoupper(Validation::text($in,'folio_sacmex',80));$support=Validation::text($in,'soporte',200);
            if(!isset($in['confirmar']))throw new DomainException('Confirma la entrega física y la recepción de su soporte.');
            $snapshot=['folio'=>$receipt['folio'],'organizacion'=>$o['nombre'],'placas'=>$v['placas'],'economico'=>$v['economico'],'capacidad_litros'=>$v['capacidad_litros'],'zona'=>$z['nombre'],'garza'=>$g['nombre'],'colonia'=>$person['colonia_nombre'],'centavos_m3'=>$r['centavos_m3'],'iva_puntos'=>$r['iva_puntos'],'tarifa_soporte'=>$r['soporte'],'latitud'=>$person['latitud'],'longitud'=>$person['longitud'],'sexo'=>null,'fecha_nacimiento'=>null];
            if(Validation::curp($person['curp'])){$curp=$person['curp'];$snapshot['sexo']=$curp[10];$snapshot['fecha_nacimiento']=sprintf('%04d-%s-%s',(ctype_digit($curp[16])?1900:2000)+(int)substr($curp,4,2),substr($curp,6,2),substr($curp,8,2));}
            $this->q('INSERT INTO op_entrega(id_cobro,id_vehiculo,id_organizacion,id_territorio,id_tarifa,fecha,litros,folio_sacmex,soporte,base_centavos,iva_centavos,total_centavos,snapshot,creado_por) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[$id,$v['id'],$o['id'],$t['id'],$r['id'],$date,$liters,$sacmex,$support,$base,$iva,$base+$iva,json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$this->actor]);
            $saved=(int)$this->db->lastInsertId();
            $this->q('UPDATE ps_cobro SET entregado_en=NOW(),entregado_por=? WHERE id=?',[$this->actor,$id]);
            $this->audit('Entrega operativa',['id'=>$saved,'id_cobro'=>$id,'fecha'=>$date,'litros'=>$liters,'total_centavos'=>$base+$iva]);return $saved;
        });
    }
    public function deliveries(string $from,string $to): array {
        $this->access();$this->range($from,$to);
        $rows=$this->q('SELECT e.*,f.id_factura FROM op_entrega e LEFT JOIN op_factura_entrega f ON f.id_entrega=e.id AND f.activo=1 WHERE e.fecha BETWEEN ? AND ? ORDER BY e.fecha DESC,e.id DESC LIMIT 10001',[$from,$to])->fetchAll();
        if(count($rows)>10000)throw new DomainException('Reduce el periodo: excede 10,000 entregas.');return $rows;
    }
    public function range(string $from,string $to): void {
        self::date(['desde'=>$from],'desde');self::date(['hasta'=>$to],'hasta');
        if($from>$to || (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days>366)throw new DomainException('Selecciona un periodo ordenado de hasta 366 días.');
    }
    public function cancelDelivery(int $id,string $reason): void {
        $this->write('admin',function()use($id,$reason){
            if(mb_strlen(trim($reason))<10 || mb_strlen($reason)>500)throw new DomainException('Indica un motivo de 10 a 500 caracteres.');
            $r=$this->q('SELECT * FROM op_entrega WHERE id=?',[$id])->fetch();
            if(!$r || $r['estado']!=='vigente')throw new DomainException('Entrega no disponible.');
            if($this->q('SELECT 1 FROM op_factura_entrega WHERE id_entrega=? AND activo=1',[$id])->fetchColumn())throw new DomainException('Cancela primero el soporte de facturación asociado.');
            $this->q("UPDATE op_entrega SET estado='cancelada',cancelado_por=?,cancelado_en=NOW(),motivo=? WHERE id=?",[$this->actor,trim($reason),$id]);
            // Anula el registro financiero, no afirma que el agua no se entregó ni libera el recibo.
            $this->audit('Anulación de entrega operativa',['id'=>$id,'motivo'=>$reason,'antes'=>$r]);
        });
    }
    public function correctDelivery(array $in,bool $commit): array {
        $this->access('admin');
        $prepare=function()use($in,$commit):array{
            $id=Validation::integer($in,'id',1,2147483647);$date=self::date($in,'fecha');
            $reason=Validation::text($in,'motivo',500);$support=Validation::text($in,'autorizacion',200);
            if(mb_strlen($reason)<10)throw new DomainException('Explica el motivo de corrección con al menos 10 caracteres.');
            $row=$this->q('SELECT e.*,c.creado_en AS emision,c.vence_el FROM op_entrega e JOIN ps_cobro c ON c.id=e.id_cobro WHERE e.id=?',[$id])->fetch();
            if(!$row || $row['estado']!=='vigente')throw new DomainException('Entrega no disponible para corrección.');
            if($this->q('SELECT 1 FROM op_factura_entrega WHERE id_entrega=? AND activo=1',[$id])->fetchColumn())throw new DomainException('Cancela primero el soporte vigente. Su PDF conservará la fecha original.');
            if($date===$row['fecha'] || $date>date('Y-m-d') || $date<substr($row['emision'],0,10) || $date>$row['vence_el'])throw new DomainException('Indica una fecha distinta, no futura, dentro de la vigencia original del recibo.');
            $oldRate=$this->one('tarifa',(int)$row['id_tarifa']);
            $rates=$this->q('SELECT * FROM op_tarifa WHERE activo=1 AND id_organizacion=? AND id_zona=? AND id_garza=? AND desde<=? AND hasta>=?',[$row['id_organizacion'],$oldRate['id_zona'],$oldRate['id_garza'],$date,$date])->fetchAll();
            if(count($rates)!==1)throw new DomainException('La fecha corregida necesita una única tarifa autorizada vigente.');$rate=$rates[0];
            $base=intdiv((int)$rate['centavos_m3']*(int)$row['litros']+500,1000);$iva=intdiv($base*(int)$rate['iva_puntos']+5000,10000);
            $next=json_decode($row['snapshot'],true,512,JSON_THROW_ON_ERROR);$next['centavos_m3']=$rate['centavos_m3'];$next['iva_puntos']=$rate['iva_puntos'];$next['tarifa_soporte']=$rate['soporte'];
            $plan=['id'=>$id,'antes'=>$row,'fecha'=>$date,'id_tarifa'=>$rate['id'],'base'=>$base,'iva'=>$iva,'total'=>$base+$iva,'motivo'=>$reason,'autorizacion'=>$support];
            $plan['revision']=hash('sha256',json_encode($plan,JSON_THROW_ON_ERROR));
            if($commit){
                if(!isset($in['confirmar']) || !hash_equals($plan['revision'],Validation::text($in,'revision',64)))throw new DomainException('Confirma una vista previa vigente de la corrección.');
                $this->q('UPDATE op_entrega SET fecha=?,id_tarifa=?,base_centavos=?,iva_centavos=?,total_centavos=?,snapshot=? WHERE id=?',[$date,$rate['id'],$base,$iva,$base+$iva,json_encode($next,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$id]);
                $this->audit('Corrección de fecha de entrega',$plan);
            }return $plan;
        };
        return $commit?$this->write('admin',$prepare):$prepare();
    }
    public function quoteInvoice(array $in): array {
        $this->access('finanzas');$contract=$this->active('contrato',Validation::integer($in,'id_contrato',1,2147483647));
        $period=$this->active('periodo',Validation::integer($in,'id_periodo',1,2147483647));$org=$this->active('organizacion',(int)$contract['id_organizacion']);
        if(date('Y-m-d')>$period['recepcion'])throw new DomainException('El periodo de recepción está cerrado.');
        $ids=$in['entregas']??[];if(!is_array($ids)||count($ids)<1||count($ids)>500)throw new DomainException('Selecciona de 1 a 500 entregas.');
        $ids=array_map(fn($v)=>Validation::integer(['id'=>$v],'id',1,2147483647),$ids);sort($ids);
        if(count(array_unique($ids))!==count($ids))throw new DomainException('Hay entregas repetidas.');
        $rows=$this->q('SELECT * FROM op_entrega WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY id',$ids)->fetchAll();
        if(count($rows)!==count($ids))throw new DomainException('Alguna entrega ya no existe.');
        foreach($rows as $r){
            if($r['estado']!=='vigente'||(int)$r['id_organizacion']!==(int)$org['id']||$r['fecha']<$contract['desde']||$r['fecha']>$contract['hasta']||$r['fecha']<$period['desde']||$r['fecha']>$period['hasta'])throw new DomainException('Revisa organización, vigencias y estado de las entregas seleccionadas.');
            if($this->q('SELECT 1 FROM op_factura_entrega WHERE id_entrega=? AND activo=1',[$r['id']])->fetchColumn())throw new DomainException('Una entrega ya pertenece a otro soporte vigente.');
        }
        $amounts=self::invoiceAmounts($rows);$base=$amounts['base'];$iva=$amounts['iva'];
        $used=(int)$this->q("SELECT COALESCE(SUM(total_centavos),0) FROM op_factura WHERE id_contrato=? AND estado='vigente'",[$contract['id']])->fetchColumn();
        if($used+$base+$iva>(int)$contract['presupuesto_centavos'])throw new DomainException('El presupuesto disponible no alcanza para estas entregas.');
        $q=['contrato'=>$contract,'periodo'=>$period,'organizacion'=>$org['nombre'],'entregas'=>$rows,'base'=>$base,'iva'=>$iva,'total'=>$base+$iva,'ejercido'=>$used];
        $q['revision']=hash('sha256',json_encode($q,JSON_THROW_ON_ERROR));return $q;
    }
    public static function invoiceAmounts(array $rows): array {
        $base=0;$iva=0;$groups=[];
        foreach($rows as $r){$b=(int)$r['base_centavos'];$s=json_decode($r['snapshot'],true,512,JSON_THROW_ON_ERROR);$rate=(int)$s['iva_puntos'];if($b<0 || $rate<0 || $rate>10000)throw new DomainException('Importe o IVA inválido.');$base+=$b;$groups[$rate]=($groups[$rate]??0)+$b;}
        foreach($groups as $rate=>$amount)$iva+=intdiv($amount*$rate+5000,10000);
        return ['base'=>$base,'iva'=>$iva,'total'=>$base+$iva];
    }
    public function invoice(array $in): int {
        return $this->write('finanzas',function()use($in){
            $key=Validation::text($in,'solicitud',64);if(!preg_match('/^[a-f0-9]{64}$/D',$key))throw new DomainException('Solicitud inválida.');
            $old=$this->q('SELECT id,creado_por FROM op_factura WHERE solicitud=?',[$key])->fetch();
            if($old){if((int)$old['creado_por']!==$this->actor)throw new DomainException('Solicitud ya utilizada.');return (int)$old['id'];}
            $q=$this->quoteInvoice($in);if(!hash_equals($q['revision'],Validation::text($in,'revision',64)))throw new DomainException('Cambió la selección o el presupuesto. Genera otra vista previa.');
            $folio=mb_strtoupper(Validation::text($in,'folio',60));
            if(!preg_match('/^[A-Z0-9][A-Z0-9._\/-]{2,59}$/D',$folio))throw new DomainException('Usa un folio de 3 a 60 letras, números, guiones, puntos o diagonales.');
            $q['reviso']=Validation::text($in,'reviso',160);$q['autorizo']=Validation::text($in,'autorizo',160);
            if(!isset($in['confirmar']))throw new DomainException('Confirma la emisión del soporte.');
            $this->q('INSERT INTO op_factura(folio,token,solicitud,id_contrato,id_periodo,base_centavos,iva_centavos,total_centavos,snapshot,creado_por) VALUES (?,?,?,?,?,?,?,?,?,?)',[$folio,bin2hex(random_bytes(24)),$key,$q['contrato']['id'],$q['periodo']['id'],$q['base'],$q['iva'],$q['total'],json_encode($q,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$this->actor]);
            $id=(int)$this->db->lastInsertId();foreach($q['entregas'] as $r)$this->q('INSERT INTO op_factura_entrega(id_factura,id_entrega) VALUES (?,?)',[$id,$r['id']]);
            $this->audit('Emisión de soporte',['id'=>$id,'folio'=>$folio,'total_centavos'=>$q['total']]);return $id;
        });
    }
    public function invoiceRecord(int $id): array {$this->access('finanzas');$r=$this->q('SELECT * FROM op_factura WHERE id=?',[$id])->fetch();if(!$r)throw new DomainException('Soporte no encontrado.');$r['data']=json_decode($r['snapshot'],true,512,JSON_THROW_ON_ERROR);return $r;}
    public function cancelInvoice(int $id,string $reason): void {
        $this->write('finanzas',function()use($id,$reason){
            $r=$this->invoiceRecord($id);if($r['estado']!=='vigente')throw new DomainException('El soporte ya está cancelado.');
            if(mb_strlen(trim($reason))<10||mb_strlen($reason)>500)throw new DomainException('Indica un motivo de 10 a 500 caracteres.');
            $this->q("UPDATE op_factura SET estado='cancelada',cancelado_por=?,cancelado_en=NOW(),motivo=? WHERE id=?",[$this->actor,trim($reason),$id]);
            $this->q('UPDATE op_factura_entrega SET activo=0 WHERE id_factura=?',[$id]);
            $this->audit('Cancelación de soporte',['id'=>$id,'folio'=>$r['folio'],'motivo'=>$reason,'total_centavos'=>$r['total_centavos']]);
        });
    }
    public function invoices(): array {$this->access('finanzas');return $this->q('SELECT f.*,c.numero FROM op_factura f JOIN op_contrato c ON c.id=f.id_contrato ORDER BY f.id DESC LIMIT 200')->fetchAll();}
    public function budgets(): array {$this->access();return $this->q("SELECT c.*,o.nombre AS organizacion,COALESCE(f.ejercido,0) AS ejercido FROM op_contrato c JOIN op_organizacion o ON o.id=c.id_organizacion LEFT JOIN (SELECT id_contrato,SUM(total_centavos) AS ejercido FROM op_factura WHERE estado='vigente' GROUP BY id_contrato) f ON f.id_contrato=c.id ORDER BY c.id DESC")->fetchAll();}
    public function importPreview(string $csv,string $unit): array {
        $this->access('admin');if(strlen($csv)>1024*1024)throw new DomainException('El CSV debe pesar como máximo 1 MB.');
        if(!in_array($unit,['litros','m3'],true))throw new DomainException('Selecciona la unidad de capacidad.');
        if(!mb_check_encoding($csv,'UTF-8'))throw new DomainException('Guarda el archivo como CSV UTF-8.');
        $fp=fopen('php://temp','r+');fwrite($fp,$csv);rewind($fp);fgetcsv($fp,0,',','"','');fgetcsv($fp,0,',','"','');$rows=[];$seen=[];$line=2;
        while(($r=fgetcsv($fp,0,',','"',''))!==false){$line++;if($r===[null])continue;
            if(count($r)!==4 || count($rows)>=500)throw new DomainException("Fila $line: requiere cuatro columnas y máximo 500 vehículos.");
            [$ecos,$eco,$plate,$capacity]=array_map('trim',$r);$plate=preg_replace('/[\s-]+/u','',mb_strtoupper($plate));
            if(!preg_match('/^[A-Z0-9]{3,20}$/D',$plate) || isset($seen[$plate]))throw new DomainException("Fila $line: placas inválidas o repetidas.");$seen[$plate]=true;
            $org=$this->q('SELECT id FROM op_organizacion WHERE ecos=? AND activo=1',[mb_strtoupper($ecos)])->fetchColumn();if(!$org)throw new DomainException("Fila $line: ECOS no registrado.");
            $liters=$unit==='m3'?self::volume($capacity):Validation::integer(['capacidad'=>$capacity],'capacidad',1,100000);
            $old=$this->q('SELECT * FROM op_vehiculo WHERE placas=?',[$plate])->fetch();
            $rows[]=['id'=>$old['id']??'','version'=>$old['version']??1,'placas'=>$plate,'economico'=>Validation::text(['economico'=>$eco],'economico',30),'capacidad_litros'=>$liters,'id_organizacion'=>(int)$org,'activo'=>1,'anterior'=>$old];
        }fclose($fp);if(!$rows)throw new DomainException('El archivo no contiene vehículos después de las dos filas institucionales.');return $rows;
    }
    public function importApply(array $rows): int {
        return $this->write('admin',function()use($rows){if(!$rows||count($rows)>500)throw new DomainException('Lote inválido.');foreach($rows as $r)$this->saveUnlocked('vehiculo',$r);return count($rows);});
    }
    public function saveHours(array $in): void {
        $this->write('admin',function()use($in){
            $id=Validation::integer($in,'id_caja',1,2147483647);if(!$this->q('SELECT 1 FROM caja WHERE id_caja=? AND activo=1',[$id])->fetchColumn())throw new DomainException('Caja no disponible.');
            $days=$in['dias']??[];if(!is_array($days)||!$days)throw new DomainException('Selecciona días de operación.');$days=array_unique(array_map(fn($d)=>Validation::integer(['dia'=>$d],'dia',1,7),$days));sort($days);
            $open=Validation::text($in,'apertura',5);$close=Validation::text($in,'cierre',5);
            foreach([$open,$close] as $t)if(!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$t))throw new DomainException('Horario inválido.');
            if($open>=$close)throw new DomainException('El cierre debe ser posterior a la apertura, en el mismo día.');
            $old=$this->q('SELECT * FROM op_horario WHERE id_caja=? FOR UPDATE',[$id])->fetch();
            if((int)($old['version']??0)!==Validation::integer($in,'version',0,2147483647))throw new DomainException('Recarga el horario antes de guardar.');
            $enabled=isset($in['habilitado'])?1:0;
            $this->q('INSERT INTO op_horario(id_caja,dias,apertura,cierre,habilitado) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE dias=VALUES(dias),apertura=VALUES(apertura),cierre=VALUES(cierre),habilitado=VALUES(habilitado),version=version+1',[$id,implode(',',$days),$open,$close,$enabled]);
            $this->audit('Horario de caja',['antes'=>$old,'id_caja'=>$id,'dias'=>$days,'apertura'=>$open,'cierre'=>$close,'habilitado'=>$enabled]);
        });
    }
    public static function assertCashHours(PDO $db,int $caja): void {
        if(!Database::query($db,"SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='op_horario'")->fetchColumn())return;
        $h=Database::query($db,'SELECT * FROM op_horario WHERE id_caja=? FOR UPDATE',[$caja])->fetch();
        if($h && $h['habilitado'] && (!in_array(date('N'),explode(',',$h['dias']),true)||date('H:i:s')<$h['apertura']||date('H:i:s')>=$h['cierre']))throw new DomainException('La caja está fuera de su horario de cobro. Puedes consultar e imprimir los recibos existentes.');
    }
}
