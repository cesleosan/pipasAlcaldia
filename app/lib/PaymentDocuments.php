<?php
declare(strict_types=1);
require_once __DIR__.'/../vendor/fpdf/fpdf.php';
require_once __DIR__.'/../vendor/qr/qrcode.php';
require_once __DIR__.'/../vendor/xlsx/SimpleXLSXGen.php';

final class PaymentDocuments {
    private static function encoded(string $value): string {
        return (string)iconv('UTF-8','windows-1252//TRANSLIT',preg_replace('/[\r\n\t]+/u',' ',$value));
    }
    /** Fit complete text in a fixed box; never truncate beneficiary data. */
    private static function block(FPDF $pdf,float $x,float $y,float $w,float $h,string $value,float $size=10,bool $bold=false): void {
        $text=self::encoded($value);$lines=[];
        do {
            $pdf->SetFont('Helvetica',$bold?'B':'',$size);$lines=[];$line='';
            foreach(explode(' ',$text) as $word){
                $candidate=$line===''?$word:$line.' '.$word;
                if($pdf->GetStringWidth($candidate)<=$w-2){$line=$candidate;continue;}
                if($line!==''){$lines[]=$line;$line='';}
                foreach(str_split($word) as $char){
                    if($line!=='' && $pdf->GetStringWidth($line.$char)>$w-2){$lines[]=$line;$line='';}
                    $line.=$char;
                }
            }
            if($line!=='')$lines[]=$line;
            $leading=$size*0.352778*1.22;
            if(count($lines)*$leading<=$h)break;
            $size-=0.5;
        }while($size>=6);
        if($size<6)throw new DomainException('El texto del recibo excede el espacio de impresión. Revisa el domicilio o nombre antes de imprimir.');
        foreach($lines as $i=>$line){$pdf->SetXY($x,$y+$i*$leading);$pdf->Cell($w,$leading,$line);}
    }
    public static function pdf(array $receipt,int $copies=1): string {
        if($copies<1 || $copies>3)throw new DomainException('Selecciona de uno a tres ejemplares.');
        $s=$receipt['data'];$draft=$receipt['estado']==='borrador';
        $pdf=new FPDF('L','mm',[140,215]);$pdf->SetAutoPageBreak(false);$pdf->SetMargins(8,8);
        $pdf->SetTitle(($draft?'Vista previa':'Comprobante PIPAS').' '.$s['folio'],true);$pdf->SetAuthor('Alcaldía Tlalpan',true);
        $status=$draft?'BORRADOR - SIN VALIDEZ':($receipt['estado']==='cancelado'?'CANCELADO - NO AUTORIZA SUMINISTRO':($receipt['entregado_en']?'ENTREGA REGISTRADA':($s['vence']<date('Y-m-d')?'VENCIDO - CONSULTAR EN CAJA':'PAGO REGISTRADO')));
        if($receipt['demo']??false)$status='MUESTRA - DATOS FICTICIOS - SIN VALIDEZ';
        $qr=null;
        if(!$draft){
            $qr=new QRCode();$qr->setTypeNumber(4);$qr->setErrorCorrectLevel(QR_ERROR_CORRECT_LEVEL_M);
            $qr->addData('PIPAS1:'.$receipt['token'],QR_MODE_8BIT_BYTE);$qr->make();
        }
        $amount=static fn(int $c)=>'$'.number_format($c/100,2);
        for($copy=1;$copy<=$copies;$copy++){
            $pdf->AddPage();$pdf->SetFillColor(119,51,87);$pdf->Rect(0,0,215,3,'F');
            $pdf->Image(__DIR__.'/../../public/logos/alcaldia-tlalpan-guinda.png',8,8,39);
            $pdf->SetTextColor(119,51,87);
            self::block($pdf,54,8,153,6,'COMPROBANTE DE SUMINISTRO',14,true);
            $pdf->SetTextColor(35,42,53);
            self::block($pdf,54,16,153,6,($draft?'Folio propuesto: ':'').$s['folio'],12,true);
            self::block($pdf,54,23,153,4,'Padrón: '.$s['padron'].'  |  Alcaldía Tlalpan',9);
            $pdf->SetTextColor($receipt['estado']==='cancelado'?170:119,35,65);
            self::block($pdf,54,28,153,4,$status,9,true);
            $pdf->SetTextColor(35,42,53);
            self::block($pdf,8,36,129,9,'Garza: '.$s['garza'],10,true);
            self::block($pdf,145,36,62,9,($draft?'Vista previa: ':'Emisión: ').$s['fecha'],9);
            $pdf->SetDrawColor(220,213,217);$pdf->Line(8,46,207,46);
            self::block($pdf,8,49,135,13,$s['nombre'],12,true);
            self::block($pdf,8,64,135,17,$s['domicilio'],10);
            self::block($pdf,8,83,135,11,$s['colonia'].' · CP '.($s['cp']?:'Sin dato'),9);
            self::block($pdf,8,96,135,4,'Teléfono: '.($s['telefono']?:'Sin dato'),9);
            self::block($pdf,8,102,135,9,($draft?'Operador de vista previa: ':'Atendió: ').$s['operador'],9);
            $pdf->SetFillColor(249,245,247);$pdf->Rect(8,113,135,17,'F');
            self::block($pdf,11,115,129,4,'Un viaje de '.$s['volumen_m3'].' m³ · '.$s['tipo'],10,true);
            self::block($pdf,11,120,129,4,'Agua potable en carro tanque para cisterna o almacenamiento.',8);
            self::block($pdf,11,125,129,4,($draft?'Vigencia estimada: ':'Vigencia: ').$s['vigencia_dias'].' días naturales · Hasta '.$s['vence'],8,true);
            $pdf->SetFillColor(249,245,247);$pdf->Rect(149,49,58,32,'F');
            $a=$s['importes'];
            self::block($pdf,152,52,52,5,'Base: '.($a?$amount($a['base']):'Por confirmar'),10);
            self::block($pdf,152,59,52,5,'IVA '.number_format($s['iva_puntos']/100,2).'%: '.($a?$amount($a['iva']):'Pendiente'),9);
            $pdf->SetTextColor(119,51,87);
            self::block($pdf,152,68,52,10,$a?'TOTAL '.$amount($a['total']).' MXN':'TOTAL POR CONFIRMAR',13,true);
            $pdf->SetTextColor(35,42,53);
            if($qr){
                $pdf->SetFillColor(0,0,0);$n=$qr->getModuleCount();$scale=35/($n+8);
                for($r=0;$r<$n;$r++)for($c=0;$c<$n;$c++)if($qr->isDark($r,$c))$pdf->Rect(160+($c+4)*$scale,84+($r+4)*$scale,$scale,$scale,'F');
                self::block($pdf,149,120,58,4,'Recibo #'.$receipt['id'].' · Consulta en PIPAS',8);
            }else{
                self::block($pdf,154,90,48,24,'SIN COBRO REGISTRADO. Sin reserva de folio ni descuento de viajes. Sin QR válido.',10,true);
            }
            self::block($pdf,149,126,58,4,'Ejemplar '.$copy.' de '.$copies.' · Mismo folio',8);
            $pdf->SetTextColor(85,85,85);
            self::block($pdf,8,133,199,4,$draft?'BORRADOR SIN VALIDEZ. Verifica tarifa, datos y disponibilidad antes de confirmar el cobro.':'NO ES VÁLIDO COMO COMPROBANTE DE DOMICILIO. Verificar estado vigente en el sistema.',8);
        }
        return $pdf->Output('S');
    }
    public static function xlsx(array $rows,string $from,string $to): \Shuchkin\SimpleXLSXGen {
        $data=[['Recibo','Fecha','Padrón','Titular','Garza','Colonia','Domicilio','Base MXN','IVA MXN','Total MXN','Estado','Cancelado el','Motivo','Atendió','Tipo','Entrega']];
        $raw=static fn($v)=>\Shuchkin\SimpleXLSXGen::raw((string)($v??''));
        $base=0;$iva=0;$total=0;$cancelled=0;
        foreach($rows as $r){
            $s=json_decode($r['snapshot'],true,512,JSON_THROW_ON_ERROR);
            $data[]=[...array_map($raw,[$s['folio'],$r['creado_en'],$s['padron'],$s['nombre'],$s['garza'],$s['colonia'],$s['domicilio']]),$r['base_centavos']/100,$r['iva_centavos']/100,$r['total_centavos']/100,...array_map($raw,[$r['estado'],$r['cancelado_en'],$r['motivo_cancelacion'],$s['operador'],$s['tipo'],$r['entregado_en']])];
            if($r['estado']==='vigente'){$base+=(int)$r['base_centavos'];$iva+=(int)$r['iva_centavos'];$total+=(int)$r['total_centavos'];}
            else $cancelled+=(int)$r['total_centavos'];
        }
        $book=\Shuchkin\SimpleXLSXGen::fromArray($data,'Recibos');
        $book->addSheet([['Pago Suministro','Resumen'],['Desde',$raw($from)],['Hasta',$raw($to)],['Base vigente MXN',$base/100],['IVA vigente MXN',$iva/100],['Total vigente MXN',$total/100],['Importe anulado MXN',$cancelled/100],['Criterio','Fecha de emisión; estado actual del recibo. No es arqueo ni devolución de efectivo.']],'Resumen');
        return $book;
    }
}
