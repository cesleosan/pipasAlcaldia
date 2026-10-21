<?php
declare(strict_types=1);
require_once __DIR__.'/../vendor/fpdf/fpdf.php';
require_once __DIR__.'/../vendor/qr/qrcode.php';
require_once __DIR__.'/../vendor/xlsx/SimpleXLSXGen.php';

final class PaymentDocuments {
    public static function pdf(array $receipt): string {
        $s=$receipt['data'];$pdf=new FPDF('L','mm',[140,215]);
        $pdf->SetAutoPageBreak(false);$pdf->SetMargins(10,10);$pdf->AddPage();
        $pdf->SetTitle('Comprobante PIPAS '.$s['folio'],true);$pdf->SetAuthor('Alcaldía Tlalpan',true);
        $text=static fn(string $v)=>iconv('UTF-8','windows-1252//TRANSLIT',$v);
        $line=static function(float $x,float $y,float $w,string $v,int $size=10,bool $bold=false)use($pdf,$text){
            $v=$text($v);$pdf->SetFont('Helvetica',$bold?'B':'',$size);
            while($size>6 && $pdf->GetStringWidth($v)>$w){$size--;$pdf->SetFont('Helvetica',$bold?'B':'',$size);}
            $pdf->SetXY($x,$y);$pdf->Cell($w,5,$v);
        };
        $pdf->SetFillColor(119,51,87);$pdf->Rect(0,0,215,3,'F');
        $pdf->Image(__DIR__.'/../../public/logos/alcaldia-tlalpan-guinda.png',10,10,41);
        $pdf->SetTextColor(119,51,87);$line(62,10,142,'COMPROBANTE DE SUMINISTRO',14,true);
        $pdf->SetTextColor(35,42,53);$line(62,18,142,$s['folio'],12,true);
        $line(62,25,142,'Garza: '.$s['garza'],9);
        $pdf->SetDrawColor(220,213,217);$pdf->Line(10,35,205,35);
        $line(10,38,133,$s['nombre'],12,true);$line(150,38,55,'Padrón '.$s['padron'],10,true);
        $line(10,46,195,$s['domicilio'],10);$line(10,52,195,$s['colonia'].' · CP '.($s['cp']?:'Sin dato'),10);
        $line(10,60,125,'Teléfono: '.($s['telefono']?:'Sin dato'),9);$line(138,60,67,$s['fecha'],9);
        $pdf->SetFillColor(249,245,247);$pdf->Rect(10,70,132,32,'F');
        $line(14,73,123,'Un viaje de '.$s['volumen_m3'].' m³ de agua potable · '.$s['tipo'],11,true);
        $line(14,81,123,'Transporte en carro tanque para depósito en cisterna',9);
        $line(14,87,123,'o tanques de almacenamiento.',9);
        $line(14,94,123,'Vigencia: '.$s['vigencia_dias'].' días naturales. Vence: '.$s['vence'],9,true);
        $amount=static fn(int $c)=>'$'.number_format($c/100,2);
        $line(10,108,125,'Atendió: '.$s['operador'],9);
        $line(10,116,125,'Base '.$amount($s['importes']['base']).' + IVA '.number_format($s['iva_puntos']/100,2).'% '.$amount($s['importes']['iva']),9);
        $pdf->SetTextColor(119,51,87);$line(10,123,125,'TOTAL: '.$amount($s['importes']['total']).' MXN',14,true);
        $qr=new QRCode();$qr->setTypeNumber(4);$qr->setErrorCorrectLevel(QR_ERROR_CORRECT_LEVEL_M);
        $qr->addData('PIPAS1:'.$receipt['token'],QR_MODE_8BIT_BYTE);$qr->make();
        $pdf->SetFillColor(0,0,0);$n=$qr->getModuleCount();$scale=35/($n+8);
        for($r=0;$r<$n;$r++)for($c=0;$c<$n;$c++)if($qr->isDark($r,$c))$pdf->Rect(160+($c+4)*$scale,70+($r+4)*$scale,$scale,$scale,'F');
        $pdf->SetTextColor(35,42,53);$line(151,106,54,'Consulta con acceso a PIPAS',8);
        $line(151,113,54,'Recibo #'.$receipt['id'],9,true);
        if($receipt['estado']==='cancelado'){$pdf->SetTextColor(170,25,40);$line(149,122,56,'CANCELADO',14,true);}
        else $line(149,122,56,$receipt['entregado_en']?'ENTREGADO':'PAGO REGISTRADO',10,true);
        $pdf->SetTextColor(85,85,85);$line(10,133,195,'NO ES VÁLIDO COMO COMPROBANTE DE DOMICILIO. Verificar estado vigente en el sistema.',7);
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
