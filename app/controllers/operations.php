<?php
declare(strict_types=1);
$op=new Operations($db,$userId);
if(!$op->ready()){http_response_code(503);view('module-pending',['title'=>'Preparar operación y transporte']);return;}
try{$op->access();}catch(DomainException $e){http_response_code(403);throw $e;}
$routes=['op-inicio','op-catalogos','op-importar','op-entregas','op-corregir','op-facturas','op-factura','op-pdf','op-respaldo','op-reportes','op-excel','op-config','op-pendientes','op-verificar'];
if(!in_array($route,$routes,true)){http_response_code(404);throw new DomainException('Pantalla de operación no encontrada.');}
$finance=in_array($route,['op-facturas','op-factura','op-pdf','op-respaldo','op-verificar'],true);
if($finance)$op->access('finanzas');
if(in_array($route,['op-config','op-importar','op-corregir'],true))$op->access('admin');
$kind=Validation::text($_GET+['tipo'=>'vehiculo'],'tipo',20);
if(!isset(Operations::ENTITIES[$kind]))throw new DomainException('Catálogo desconocido.');
$id=isset($_GET['id'])?Validation::integer($_GET,'id',1,2147483647):0;
$from=Validation::text($_GET+['desde'=>date('Y-m-01')],'desde',10);$to=Validation::text($_GET+['hasta'=>date('Y-m-d')],'hasta',10);$op->range($from,$to);
$error=null;$preview=null;
if($method==='POST'){
    try{
        $action=Validation::text($_POST,'accion',30);
        $allowed=['op-catalogos'=>['guardar'],'op-entregas'=>['entregar','anular'],'op-corregir'=>['preview-fecha','corregir'],'op-facturas'=>['previsualizar','emitir'],'op-factura'=>['cancelar'],'op-importar'=>['preview-csv','importar'],'op-config'=>['permiso','horario']];
        if(!in_array($action,$allowed[$route]??[],true))throw new DomainException('Acción inválida para esta pantalla.');
        if($action==='guardar'){$input=$_POST;if($kind==='tarifa' && isset($input['iva_porcentaje']))$input['iva_puntos']=Operations::money(Validation::text($input,'iva_porcentaje',6));$op->save($kind,$input);flash('Registro guardado con historial de cambios.');redirect('op-catalogos',['tipo'=>$kind]);}
        if($action==='entregar'){$saved=$op->delivery($_POST);flash('Entrega #'.$saved.' registrada con su costo histórico.');redirect('op-entregas');}
        if($action==='anular'){if(!isset($_POST['confirmar']))throw new DomainException('Confirma la anulación del registro.');$op->cancelDelivery(Validation::integer($_POST,'id',1,2147483647),Validation::text($_POST,'motivo',500));flash('Registro de entrega anulado. El recibo conserva su marca de entrega física.');redirect('op-entregas');}
        if($action==='previsualizar')$preview=$op->quoteInvoice($_POST);
        if($action==='preview-fecha')$preview=$op->correctDelivery($_POST,false);
        if($action==='corregir'){$op->correctDelivery($_POST,true);flash('Fecha corregida. Se conservaron valores anteriores y autorización en la bitácora.');redirect('op-entregas');}
        if($action==='emitir'){$saved=$op->invoice($_POST);flash('Soporte emitido. Las entregas quedaron vinculadas al contrato.');redirect('op-factura',['id'=>$saved]);}
        if($action==='cancelar'){if(!isset($_POST['confirmar']))throw new DomainException('Confirma la cancelación del soporte.');$op->cancelInvoice($id,Validation::text($_POST,'motivo',500));flash('Soporte cancelado. Se liberó su presupuesto y sus entregas para refacturar; se conserva el historial.');redirect('op-factura',['id'=>$id]);}
        if($action==='permiso'){$op->permission($_POST);flash('Permisos actualizados.');redirect('op-config');}
        if($action==='horario'){$op->saveHours($_POST);flash('Horario de caja guardado. Los turnos personales no restringen el acceso.');redirect('op-config');}
        if($action==='preview-csv'){
            $file=$_FILES['archivo']??[];
            if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']??'') || ($file['size']??0)>1048576)throw new DomainException('Selecciona un CSV de hasta 1 MB.');
            $rows=$op->importPreview(file_get_contents($file['tmp_name']),Validation::text($_POST,'unidad',10));
            $_SESSION['op_import']=['rows'=>$rows,'token'=>bin2hex(random_bytes(32)),'expires'=>time()+900];
        }
        if($action==='importar'){
            $batch=$_SESSION['op_import']??null;
            if(!$batch || $batch['expires']<time() || !hash_equals($batch['token'],Validation::text($_POST,'token',64)))throw new DomainException('La vista previa venció. Vuelve a cargar el archivo.');
            $n=$op->importApply($batch['rows']);unset($_SESSION['op_import']);flash("Se procesaron $n vehículos. Los ausentes en el archivo conservan su estado.");redirect('op-catalogos',['tipo'=>'vehiculo']);
        }
    }catch(DomainException $e){$error=$e->getMessage();if(http_response_code()!==403)http_response_code(422);}
    catch(PDOException $e){if(($e->errorInfo[1]??0)!==1062)throw $e;$error='Ya existe ese folio, placa, económico o combinación. Revisa los datos antes de repetir.';http_response_code(422);}
}
if($route==='op-verificar' && isset($_GET['codigo'])){
    $code=Validation::text($_GET,'codigo',100);
    if(!preg_match('/^PIPASF1:([a-f0-9]{48})$/D',$code,$match))throw new DomainException('Este lector acepta los soportes emitidos por el módulo nuevo.');
    $found=Database::query($db,'SELECT id FROM op_factura WHERE token=?',[$match[1]])->fetchColumn();
    if(!$found)throw new DomainException('Soporte no encontrado.');redirect('op-factura',['id'=>$found]);
}
if(in_array($route,['op-pdf','op-respaldo'],true)){
    $receipt=$op->invoiceRecord($id);require_once __DIR__.'/../lib/OperationDocuments.php';
    if($route==='op-pdf'){header('Content-Type: application/pdf');header('Content-Disposition: inline; filename="soporte-pipas-'.$id.'.pdf"');echo OperationDocuments::pdf($receipt);}
    else{if($receipt['estado']!=='cancelada')throw new DomainException('El respaldo de cancelación corresponde a un soporte cancelado.');header('Content-Type: text/plain; charset=utf-8');header('Content-Disposition: attachment; filename="soporte-'.$id.'-cancelado.txt"');echo OperationDocuments::backup($receipt);}
    return;
}
$data=['title'=>'Operación y transporte','op'=>$op,'error'=>$error,'preview'=>$preview,'route'=>$route,'kind'=>$kind,'id'=>$id,'from'=>$from,'to'=>$to,'catalogs'=>$op->catalogs()];
if(in_array($route,['op-inicio','op-entregas','op-facturas','op-reportes','op-excel'],true))$data['deliveries']=$op->deliveries($from,$to);
if($route==='op-excel'){require_once __DIR__.'/../lib/OperationDocuments.php';OperationDocuments::xlsx($data['deliveries'],$from,$to)->downloadAs('operacion-pipas.xlsx');return;}
if($route==='op-catalogos'){$data['rows']=$op->rows($kind);$data['editing']=$id?$op->one($kind,$id):null;}
if($route==='op-entregas' && $op->allowed('captura'))$data['pendingReceipts']=$op->pendingReceipts();
if($route==='op-factura')$data['receipt']=$op->invoiceRecord($id);
if($route==='op-facturas')$data['invoices']=$op->invoices();
if($route==='op-inicio')$data['budgets']=$op->budgets();
if($route==='op-config'){
    $data['users']=Database::query($db,'SELECT u.id_usuario,u.nombre,u.perfil,p.consulta,p.captura,p.finanzas FROM usuario u LEFT JOIN op_permiso p ON p.id_usuario=u.id_usuario WHERE u.activo=1 ORDER BY u.nombre')->fetchAll();
    $data['hours']=Database::query($db,'SELECT c.id_caja,c.nombre,h.dias,h.apertura,h.cierre,h.habilitado,COALESCE(h.version,0) AS version FROM caja c LEFT JOIN op_horario h ON h.id_caja=c.id_caja WHERE c.activo=1 ORDER BY c.nombre')->fetchAll();
}
view('operations/main',$data);
