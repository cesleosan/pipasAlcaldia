<?php
declare(strict_types=1);
require_once __DIR__.'/PaymentDocuments.php';
final class OperationPDF extends FPDF {
    public function Footer(): void {$this->SetY(-12);$this->SetFont('Helvetica','',8);$this->SetTextColor(90);$this->Cell(190,5,'PIPAS Tlalpan - '.$this->PageNo().' / {nb}',0,0,'R');}
}
final class OperationDocuments {
    private static function text(string $s): string {return (string)iconv('UTF-8','windows-1252//TRANSLIT',preg_replace('/[\r\n\t]+/u',' ',$s));}
    private static function line(FPDF $pdf,string $s,int $size=9): void {$pdf->SetFont('Helvetica','',$size);$pdf->MultiCell(190,5,self::text($s));}
    public static function pdf(array $r): string {
        $s=$r['data'];$pdf=new OperationPDF('P','mm','A4');$pdf->AliasNbPages();$pdf->SetMargins(10,10);$pdf->SetAutoPageBreak(true,15);$pdf->SetTitle('Soporte '.$r['folio'],true);
        $header=static function()use($pdf,$r,$s){
            $pdf->AddPage();$pdf->Image(__DIR__.'/../../public/logos/alcaldia-tlalpan-guinda.png',10,10,35);$pdf->SetXY(50,10);$pdf->SetFont('Helvetica','B',13);$pdf->Cell(150,7,self::text('RELACIÓN DE SERVICIOS DE PIPAS'));$pdf->SetXY(50,18);$pdf->SetFont('Helvetica','',10);$pdf->Cell(150,6,self::text('Soporte '.$r['folio'].' · '.strtoupper($r['estado'])));$pdf->SetXY(10,34);
            self::line($pdf,$s['organizacion'],11);self::line($pdf,'Contrato: '.$s['contrato']['numero'].' · Periodo '.$s['periodo']['desde'].' al '.$s['periodo']['hasta']);
            self::line($pdf,'Emisión: '.$r['creado_en'].' · Documento administrativo, no CFDI.');
            if(!empty($GLOBALS['config']['demo_mode']))self::line($pdf,'DEMOSTRACIÓN · DATOS FICTICIOS · SIN VALIDEZ',10);
            $pdf->Ln(3);
        };$header();
        $columns=[10,38,25,32,15,22,23,25];$labels=['No.','Recibo','Vehículo','Zona / Garza','m³','Base/m³','Importe base','Fecha'];
        $tableHead=static function()use($pdf,$columns,$labels){$pdf->SetFillColor(119,51,87);$pdf->SetTextColor(255);$pdf->SetFont('Helvetica','B',8);foreach($labels as $i=>$l)$pdf->Cell($columns[$i],7,self::text($l),0,0,'L',true);$pdf->Ln();$pdf->SetTextColor(35);};$tableHead();
        $zones=[];
        foreach($s['entregas'] as $i=>$row){
            if($pdf->GetY()>237){$header();$tableHead();}
            $a=json_decode($row['snapshot'],true,512,JSON_THROW_ON_ERROR);
            $cells=[(string)($i+1),$a['folio'],$a['economico'].' / '.$a['placas'],$a['zona'].' / '.$a['garza'],number_format($row['litros']/1000,3),number_format($a['centavos_m3']/100,2),number_format($row['base_centavos']/100,2),$row['fecha']];
            $y=$pdf->GetY();$x=10;$bottom=$y;$pdf->SetFont('Helvetica','',7);
            foreach($cells as $k=>$value){$pdf->SetXY($x,$y);$pdf->MultiCell($columns[$k],3.5,self::text($value),0);$bottom=max($bottom,$pdf->GetY());$x+=$columns[$k];}
            $x=10;foreach($columns as $width){$pdf->Rect($x,$y,$width,$bottom-$y);$x+=$width;}$pdf->SetY($bottom);
            $zone=$a['zona'];$zones[$zone]??=['n'=>0,'litros'=>0,'base'=>0];$zones[$zone]['n']++;$zones[$zone]['litros']+=(int)$row['litros'];$zones[$zone]['base']+=(int)$row['base_centavos'];
        }
        if($pdf->GetY()>180)$header();$pdf->Ln(5);
        self::line($pdf,'Subtotal: $'.number_format($r['base_centavos']/100,2).'   IVA: $'.number_format($r['iva_centavos']/100,2).'   TOTAL: $'.number_format($r['total_centavos']/100,2).' MXN',11);
        self::line($pdf,'Base por entrega. IVA redondeado sobre la suma de bases por tasa.');
        foreach($zones as $z=>$t)self::line($pdf,$z.': '.$t['n'].' servicios · '.number_format($t['litros']/1000,3).' m³ · Base $'.number_format($t['base']/100,2));
        self::line($pdf,'Revisó: '.$s['reviso']);self::line($pdf,'Autorizó: '.$s['autorizo']);
        if($r['estado']==='cancelada')self::line($pdf,'CANCELADO '.$r['cancelado_en'].' · Motivo: '.$r['motivo']);
        if($pdf->GetY()>240)$header();$qr=new QRCode();$qr->setTypeNumber(4);$qr->setErrorCorrectLevel(QR_ERROR_CORRECT_LEVEL_M);$qr->addData('PIPASF1:'.$r['token'],QR_MODE_8BIT_BYTE);$qr->make();
        $n=$qr->getModuleCount();$scale=30/($n+8);$y=$pdf->GetY()+2;$pdf->SetFillColor(0);
        for($a=0;$a<$n;$a++)for($b=0;$b<$n;$b++)if($qr->isDark($a,$b))$pdf->Rect(10+($b+4)*$scale,$y+($a+4)*$scale,$scale,$scale,'F');
        $pdf->SetXY(45,$y+10);$pdf->SetFont('Helvetica','',8);$pdf->Cell(145,5,self::text('Verificar vigencia en PIPAS / Soportes de facturación.'));
        return $pdf->Output('S');
    }
    public static function backup(array $r): string {return "RESPALDO DE CANCELACIÓN DE SOPORTE PIPAS\n".json_encode(['folio'=>$r['folio'],'id'=>$r['id'],'estado'=>$r['estado'],'cancelado_en'=>$r['cancelado_en'],'cancelado_por'=>$r['cancelado_por'],'motivo'=>$r['motivo'],'datos_originales'=>$r['data']],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";}
    public static function xlsx(array $rows,string $from,string $to): \Shuchkin\SimpleXLSXGen {
        $raw=static fn($v)=>\Shuchkin\SimpleXLSXGen::raw((string)$v);$details=[['Entrega','Fecha','Recibo','Organización','Placas','Económico','Zona','Garza','Colonia','m³','SACMEX','Base MXN','IVA MXN','Total MXN','Estado','Soporte facturación']];$org=[];$territory=[];
        foreach($rows as $r){$s=json_decode($r['snapshot'],true,512,JSON_THROW_ON_ERROR);$details[]=[(int)$r['id'],$raw($r['fecha']),$raw($s['folio']),$raw($s['organizacion']),$raw($s['placas']),$raw($s['economico']),$raw($s['zona']),$raw($s['garza']),$raw($s['colonia']),$r['litros']/1000,$raw($r['folio_sacmex']),$r['base_centavos']/100,$r['iva_centavos']/100,$r['total_centavos']/100,$raw($r['estado']),$r['id_factura']?(int)$r['id_factura']:''];
            if($r['estado']!=='vigente')continue;
            foreach(['org'=>$s['organizacion'],'territory'=>$s['zona'].' / '.$s['garza'].' / '.$s['colonia']] as $bucket=>$key){${$bucket}[$key]??=[0,0,0];${$bucket}[$key][0]++;${$bucket}[$key][1]+=(int)$r['litros'];${$bucket}[$key][2]+=(int)$r['total_centavos'];}
        }
        $book=\Shuchkin\SimpleXLSXGen::fromArray($details,'Entregas');
        foreach(['Organizaciones'=>$org,'Territorio'=>$territory] as $name=>$groups){$data=[[$raw($name),'Servicios','m³','Costo total MXN']];foreach($groups as $nameKey=>$v)$data[]=[$raw($nameKey),$v[0],$v[1]/1000,$v[2]/100];$book->addSheet($data,$name);}
        $monthly=[];$demo=['Sexo: hombres'=>0,'Sexo: mujeres'=>0,'Sexo: sin dato'=>0,'Edad: 60 o más'=>0,'Edad: menor a 60'=>0,'Edad: sin dato'=>0];
        foreach($rows as $r){if($r['estado']!=='vigente')continue;$s=json_decode($r['snapshot'],true);$key=substr($r['fecha'],0,7).' / '.$s['organizacion'];$monthly[$key]??=[0,0,0];$monthly[$key][0]++;$monthly[$key][1]+=(int)$r['litros'];$monthly[$key][2]+=(int)$r['total_centavos'];
            $demo[($s['sexo']??null)==='H'?'Sexo: hombres':(($s['sexo']??null)==='M'?'Sexo: mujeres':'Sexo: sin dato')]++;
            $age=null;if(!empty($s['fecha_nacimiento']) && $s['fecha_nacimiento']<=$r['fecha'])$age=(new DateTimeImmutable($s['fecha_nacimiento']))->diff(new DateTimeImmutable($r['fecha']))->y;
            $demo[$age===null?'Edad: sin dato':($age>=60?'Edad: 60 o más':'Edad: menor a 60')]++;
        }
        ksort($monthly);$monthlyRows=[['Mes / Organización','Servicios','m³','Costo registrado con IVA MXN']];foreach($monthly as $k=>$v)$monthlyRows[]=[$raw($k),$v[0],$v[1]/1000,$v[2]/100];$book->addSheet($monthlyRows,'Mensual');
        $demoRows=[['Clasificación','Servicios entregados']];foreach($demo as $k=>$v)$demoRows[]=[$raw($k),$v];$book->addSheet($demoRows,'Demografia');
        $book->addSheet([['Desde',$raw($from)],['Hasta',$raw($to)],['Criterio','Fecha de entrega. Resúmenes excluyen anuladas. Cada registro es un servicio por recibo, no necesariamente una salida física del vehículo.'],['Datos','Costos y catálogos históricos conservados al registrar la entrega.'],['Importes','El costo registrado incluye IVA por entrega. El soporte redondea IVA por tasa sobre el subtotal y puede diferir en centavos.'],['Demografía','Cuenta servicios, no personas únicas. Sexo y edad son ejes separados: no sumar ambos. Edad al día de la entrega; registros sin datos históricos se muestran sin dato.']],'Criterio');return $book;
    }
}
