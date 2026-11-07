<?php
declare(strict_types=1);
$payments=new Payments($db,$userId);
if(!$payments->ready()){http_response_code(503);view('error',['title'=>'Preparar Pago Suministro','message'=>'Falta aplicar la migración 003_pago_suministro.sql en esta base. El Padrón continúa disponible.']);return;}
try{$operator=$payments->access(in_array($route,['ps-config','ps-folios'],true));}catch(DomainException $e){http_response_code(403);throw $e;}
$isRoot=(int)$operator['perfil']===1;
$settings=$payments->settings();
$error=null;$preview=null;
$id=isset($_GET['id'])?Validation::integer($_GET,'id',1,2147483647):0;
$caja=$isRoot?(int)($_GET['caja']??$_SESSION['ps_caja']??0):(int)$operator['id_caja'];
$catalogs=$model->catalogs();
$selected=$caja?array_filter($catalogs['caja'],fn($c)=>(int)$c['id']===$caja):[];
if(!$selected)$caja=$isRoot?0:(int)$operator['id_caja'];
$from=is_string($_GET['desde']??null)?$_GET['desde']:date('Y-m-d');
$to=is_string($_GET['hasta']??null)?$_GET['hasta']:date('Y-m-d');
if($method==='POST'){
    try {
        $action=Validation::text($_POST,'accion',30);
        // Each mutation belongs to one explicit endpoint, on top of global CSRF.
        $allowed=[
            'ps-config'=>['config','permiso'],'ps-folios'=>['preview','bloque'],
            'ps-cobrar'=>['cobrar','saldo'],'ps-recibo'=>['cancelar','entrega']
        ];
        if(!in_array($action,$allowed[$route]??[],true))throw new DomainException('Acción inválida para esta pantalla.');
        if($action==='config'){$payments->saveSettings($_POST);flash('Reglas de operación actualizadas.');redirect('ps-config');}
        if($action==='permiso'){$payments->permission(Validation::integer($_POST,'operador',1,2147483647),($_POST['habilitar']??'')==='1');flash('Permiso de caja actualizado.');redirect('ps-config');}
        if($action==='preview')$preview=$payments->batch($_POST,false);
        if($action==='bloque'){
            // Revalidate on commit; the earlier preview is informational, never a reservation.
            $r=$payments->batch($_POST,true);flash("Bloque procesado: {$r['nuevos']} nuevos, {$r['reasignados']} reasignados, {$r['omitidos']} omitidos.");redirect('ps-folios');
        }
        if($action==='saldo'){$payments->opening($id,Validation::integer($_POST,'viajes',0,1000),Validation::text($_POST,'motivo',500));flash('Consumo anterior conciliado. Revisa el importe antes de cobrar.');redirect('ps-cobrar',['id'=>$id,'folio'=>(int)($_GET['folio']??0)]);}
        if($action==='cobrar'){
            if((int)($_POST['id_padron']??0)!==$id)throw new DomainException('Beneficiario inválido.');
            $sale=$payments->pay($_POST);flash('Cobro registrado. El recibo está disponible para imprimir.');redirect('ps-recibo',['id'=>$sale]);
        }
        if($action==='cancelar'){$payments->cancel($id,Validation::text($_POST,'motivo',500),isset($_POST['sin_entrega']));flash('Cobro cancelado. El folio quedó anulado y no se reutiliza.');redirect('ps-recibo',['id'=>$id]);}
        if($action==='entrega'){
            if(!isset($_POST['confirmar_entrega']))throw new DomainException('Confirma la entrega física.');
            $payments->delivered($id);flash('Entrega registrada.');redirect('ps-recibo',['id'=>$id]);
        }
    }catch(DomainException $e){$error=$e->getMessage();http_response_code(422);}
}
if(in_array($route,['ps-pdf','ps-preview'],true)){
    $draft=$route==='ps-preview';
    $copies=isset($_GET['copias'])?Validation::integer($_GET,'copias',1,3):1;
    $receipt=$draft?$payments->preview($id,Validation::integer($_GET,'folio',1,PHP_INT_MAX)):$payments->receipt($id);
    require_once __DIR__.'/../lib/PaymentDocuments.php';
    $bytes=PaymentDocuments::pdf($receipt,$copies);
    header('Content-Type: application/pdf');header('Content-Disposition: inline; filename="'.($draft?'vista-previa':'recibo').'-pipas-'.$id.'.pdf"');
    echo $bytes;return;
}
if($route==='ps-verificar' && isset($_GET['codigo'])){
    try{redirect('ps-recibo',['id'=>$payments->lookup(Validation::text($_GET,'codigo',100))]);}
    catch(DomainException $e){$error=$e->getMessage();http_response_code(422);}
}
if($route==='ps-verificar' && isset($_GET['serie'])){
    try{redirect('ps-recibo',['id'=>$payments->lookupFolio($_GET)]);}
    catch(DomainException $e){$error=$e->getMessage();http_response_code(422);}
}
$data=['payments'=>$payments,'operator'=>$operator,'isRoot'=>$isRoot,'settings'=>$settings,'error'=>$error,'catalogs'=>$catalogs,'caja'=>$caja,'preview'=>$preview,'from'=>$from,'to'=>$to];
switch($route){
    case 'ps-inicio':
    case 'ps-reportes':
    case 'ps-excel':
        $rows=$payments->report($from,$to,$caja?:null);
        $totals=['vigentes'=>0,'cancelados'=>0,'base'=>0,'iva'=>0,'total'=>0,'anulado'=>0];
        foreach($rows as $r){if($r['estado']==='cancelado'){$totals['cancelados']++;$totals['anulado']+=(int)$r['total_centavos'];}else{$totals['vigentes']++;foreach(['base','iva','total'] as $k)$totals[$k]+=(int)$r[$k.'_centavos'];}}
        if($route==='ps-excel'){
            require_once __DIR__.'/../lib/PaymentDocuments.php';
            PaymentDocuments::xlsx($rows,$from,$to)->downloadAs('pipas-'.$from.'-'.$to.'.xlsx');return;
        }
        view('payments/report',$data+['title'=>$route==='ps-inicio'?'Pago Suministro':'Reportes de caja','rows'=>$rows,'totals'=>$totals]);return;
    case 'ps-config':
        $payments->access(true);
        $users=Database::query($db,'SELECT u.id_usuario,u.nombre,u.perfil,a.id_caja,c.nombre AS garza,COALESCE(p.cobrar,0) AS cobrar FROM usuario u LEFT JOIN usuario_asignacion a ON a.id_usuario=u.id_usuario LEFT JOIN caja c ON c.id_caja=a.id_caja LEFT JOIN ps_permiso p ON p.id_usuario=u.id_usuario WHERE u.activo=1 ORDER BY u.nombre')->fetchAll();
        view('payments/config',$data+['title'=>'Reglas y permisos de caja','users'=>$users]);return;
    case 'ps-folios':
        $payments->access(true);
        $folios=Database::query($db,'SELECT f.ano,f.serie,c.nombre AS garza,f.estado,COUNT(*) AS cantidad,MIN(f.numero) AS primero,MAX(f.numero) AS ultimo FROM ps_folio f JOIN caja c ON c.id_caja=f.id_caja GROUP BY f.ano,f.serie,c.nombre,f.estado ORDER BY f.ano DESC,f.serie,c.nombre')->fetchAll();
        view('payments/folios',$data+['title'=>'Administración de folios','folios'=>$folios]);return;
    case 'ps-buscar':
        if($caja){$payments->scope($caja);$_SESSION['ps_caja']=$caja;}
        $term=isset($_GET['q'])?Validation::text($_GET,'q',100,false):'';
        $people=[];
        if($caja && $term!==''){
            $like='%'.str_replace(['!','%','_'],['!!','!%','!_'],$term).'%';
            $people=Database::query($db,"SELECT id_padron,folio,nombre_completo,status_padron FROM padron WHERE id_caja=? AND (folio=? OR id_padron=? OR nombre_completo LIKE ? ESCAPE '!') ORDER BY nombre_completo LIMIT 50",[$caja,$term,ctype_digit($term)?(int)$term:0,$like])->fetchAll();
        }
        view('payments/search',$data+['title'=>'Nuevo cobro','term'=>$term,'people'=>$people,'available'=>$caja?$payments->available($caja):[]]);return;
    case 'ps-cobrar':
        $folio=Validation::integer($_GET,'folio',1,PHP_INT_MAX);
        $quote=$payments->quote($id,$folio);
        view('payments/checkout',$data+['title'=>'Revisar cobro','quote'=>$quote,'id'=>$id,'folioId'=>$folio]);return;
    case 'ps-recibo':
        $receipt=$payments->receipt($id);
        view('payments/receipt',$data+['title'=>'Comprobante de suministro','receipt'=>$receipt]);return;
    case 'ps-verificar':
        view('payments/verify',$data+['title'=>'Consultar código QR']);return;
    default:http_response_code(404);view('error',['title'=>'Página no encontrada','message'=>'La pantalla de Pago Suministro no existe.']);
}
