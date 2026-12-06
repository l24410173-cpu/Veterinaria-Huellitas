<?php
// Generador PDF 1.4 sencillo, sin dependencias externas; fuentes estándar WinAnsi.
function huellitasPdf(string $title, string $filters, array $headers, array $rows, string $summary): string {
    $encode = static function(string $s): string {
        $s = preg_replace('/[\x00-\x1f\x7f]/u', ' ', $s) ?? '';
        $v = iconv('UTF-8','Windows-1252//TRANSLIT', $s);
        return $v === false ? '?' : $v;
    };
    $literal = static fn(string $s): string => str_replace(['\\','(',')'], ['\\\\','\\(','\\)'], $s);
    $pages = []; $stream = ''; $y = 0; $page = 0;
    $line = static function(string $s, int $x, int $y, int $size=10, bool $bold=false) use (&$stream,$literal): void {
        $stream .= 'BT /'.($bold?'F2':'F1').' '.$size.' Tf 1 0 0 1 '.$x.' '.$y.' Tm ('.$literal($s).") Tj ET\n";
    };
    $wrap = static function(string $s,int $n): array { return explode("\n",wordwrap($s,$n,"\n",true)); };
    $start = static function() use (&$stream,&$y,&$page,&$pages,$line,$encode,$wrap,$title,$filters,$summary): void {
        if ($page) $pages[]=$stream;
        $page++; $stream='';
        $stream .= "0.12 0.34 0.25 rg\n";
        $line('Veterinaria Huellitas',36,750,18,true);
        $line($encode($title),36,726,15,true);
        $stream .= "0 0 0 rg\n";
        $y=705;
        foreach($wrap($encode($filters),55) as $v){$line($v,36,$y,9);$y-=13;}
        foreach($wrap($encode($summary),55) as $v){$line($v,36,$y,10,true);$y-=14;}
        $y-=10;
        $line('Pagina '.$page,36,25,9);
    };
    // Formato por ficha: conserva los campos largos sin truncarlos ni solaparlos.
    $start();
    if (!$rows) {$line('Sin registros para los filtros seleccionados.',36,$y);}
    foreach ($rows as $i=>$row) {
        if ($y<90) $start();
        $stream .= "0.12 0.34 0.25 rg\n";
        $line('Registro '.($i+1),36,$y,11,true);$y-=16;
        $stream .= "0 0 0 rg\n";
        foreach($headers as $key=>$label){
            $value=$row[$key]??null;
            $txt=$encode($label.': '.($value===null||$value===''?'Sin dato':(string)$value));
            foreach($wrap($txt,55) as $v){
                if ($y<50){$start();$line('Registro '.($i+1).' (continuacion)',36,$y,10,true);$y-=16;}
                $line($v,36,$y);$y-=13;
            }
        }
        $y-=12;
    }
    $pages[]=$stream;
    $objs=[1=>'<< /Type /Catalog /Pages 2 0 R >>',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',4=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'];
    $kids=[];
    foreach($pages as $i=>$content){$p=5+2*$i;$c=$p+1;$kids[]="$p 0 R";$objs[$p]="<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents $c 0 R >>";$objs[$c]='<< /Length '.strlen($content).">>\nstream\n".$content."endstream";}
    $objs[2]='<< /Type /Pages /Kids ['.implode(' ',$kids).'] /Count '.count($kids).' >>';ksort($objs);
    $pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offsets=[0];foreach($objs as $id=>$obj){$offsets[$id]=strlen($pdf);$pdf.="$id 0 obj\n$obj\nendobj\n";}
    $xref=strlen($pdf);$pdf.="xref\n0 ".count($offsets)."\n0000000000 65535 f \n";for($i=1;$i<count($offsets);$i++)$pdf.=sprintf("%010d 00000 n \n",$offsets[$i]);
    return $pdf."trailer\n<< /Size ".count($offsets)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
}
