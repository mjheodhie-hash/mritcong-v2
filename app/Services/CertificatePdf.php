<?php
namespace App\Services;

/** Single-page PDF, 16:9 artwork at native raster resolution, vector name and QR. */
final class CertificatePdf
{
    private static function text(string $s): string {
        $encoded=@iconv('UTF-8','Windows-1252',$s);
        if($encoded===false || preg_match('/[\x00-\x1f\x7f]/',$encoded)) throw new \InvalidArgumentException('Certificate text contains unsupported characters.');
        return '<'.bin2hex($encoded).'>';
    }
    /** Coordinates are PDF points, with the origin at the bottom left. Keep the name clear of the fixed verification area. */
    public static function layout(array $values = []): array {
        $defaults=['name_center_x'=>483,'name_baseline_y'=>184,'name_max_width'=>385,'name_font_size'=>29,'name_color'=>'#0F1F14'];
        $v=array_intersect_key($values,$defaults)+$defaults;
        foreach (['name_center_x'=>[50,670],'name_baseline_y'=>[90,355],'name_max_width'=>[80,680],'name_font_size'=>[12,48]] as $key=>[$min,$max]) {
            $n=filter_var($v[$key],FILTER_VALIDATE_INT);
            if ($n===false || $n<$min || $n>$max) throw new \InvalidArgumentException('Invalid certificate name position or size.');
            $v[$key]=$n;
        }
        if ($v['name_center_x']-$v['name_max_width']/2<10 || $v['name_center_x']+$v['name_max_width']/2>710) throw new \InvalidArgumentException('Name area must stay inside the artwork.');
        if (!is_string($v['name_color']) || !preg_match('/\A#[a-fA-F0-9]{6}\z/D',$v['name_color'])) throw new \InvalidArgumentException('Use a six-digit name color.');
        return ['renderer'=>'jpeg-overlay-v1']+$v;
    }
    public static function render(string $art,string $name,string $ref,string $token,array $layout=[]): string {
        $layout=self::layout($layout);
        $size=@getimagesizefromstring($art);
        if(!$size || $size[2]!==IMAGETYPE_JPEG || ($size['channels']??0)!==3 || abs($size[0]/$size[1]-16/9)>0.005) throw new \InvalidArgumentException('Use a 16:9 RGB JPEG artwork.');
        $hex=self::text($name);
        // PDF text is centered using actual WinAnsi Helvetica-Bold advance widths.
        $widths=[761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 761.0, 278.0, 333.0, 474.00000000000006, 556.0, 556.0, 889.0, 722.0, 238.00000000000003, 333.0, 333.0, 389.0, 584.0, 278.0, 333.0, 278.0, 278.0, 556.0, 556.0, 556.0, 556.0, 556.0, 556.0, 556.0, 556.0, 556.0, 556.0, 333.0, 333.0, 584.0, 584.0, 584.0, 611.0, 975.0, 722.0, 722.0, 722.0, 722.0, 667.0, 611.0, 778.0, 722.0, 278.0, 556.0, 722.0, 611.0, 833.0, 722.0, 778.0, 667.0, 778.0, 722.0, 667.0, 611.0, 722.0, 667.0, 944.0000000000001, 667.0, 667.0, 611.0, 333.0, 278.0, 333.0, 584.0, 556.0, 333.0, 556.0, 611.0, 556.0, 611.0, 556.0, 333.0, 611.0, 611.0, 278.0, 278.0, 556.0, 278.0, 889.0, 611.0, 611.0, 611.0, 611.0, 389.0, 556.0, 333.0, 611.0, 556.0, 778.0, 556.0, 556.0, 500.0, 389.0, 280.0, 389.0, 584.0, 761.0, 556.0, 761.0, 278.0, 556.0, 500.0, 1000.0, 556.0, 556.0, 333.0, 1000.0, 667.0, 333.0, 1000.0, 761.0, 611.0, 761.0, 761.0, 278.0, 278.0, 500.0, 500.0, 350.00000000000006, 556.0, 1000.0, 333.0, 1000.0, 556.0, 333.0, 944.0000000000001, 761.0, 500.0, 667.0, 278.0, 333.0, 556.0, 556.0, 556.0, 556.0, 280.0, 556.0, 333.0, 737.0, 370.0, 556.0, 584.0, 333.0, 737.0, 333.0, 400.0, 584.0, 333.0, 333.0, 333.0, 611.0, 556.0, 278.0, 333.0, 333.0, 365.0, 556.0, 834.0, 834.0, 834.0, 611.0, 722.0, 722.0, 722.0, 722.0, 722.0, 722.0, 1000.0, 722.0, 667.0, 667.0, 667.0, 667.0, 278.0, 278.0, 278.0, 278.0, 722.0, 722.0, 778.0, 778.0, 778.0, 778.0, 778.0, 584.0, 778.0, 722.0, 722.0, 722.0, 722.0, 667.0, 667.0, 611.0, 556.0, 556.0, 556.0, 556.0, 556.0, 556.0, 889.0, 556.0, 556.0, 556.0, 556.0, 556.0, 278.0, 278.0, 278.0, 278.0, 611.0, 611.0, 611.0, 611.0, 611.0, 611.0, 611.0, 584.0, 611.0, 611.0, 611.0, 611.0, 611.0, 556.0, 611.0, 556.0];
        $advance=0;foreach(str_split(hex2bin(substr($hex,1,-1))) as $ch)$advance+=($widths[ord($ch)]??1000);
        $font=min($layout['name_font_size'],$layout['name_max_width']*1000/max(1,$advance));if($font<6)throw new \InvalidArgumentException('Name too long for this certificate.');$x=$layout['name_center_x']-$advance*$font/2000;
        $rgb=array_map(fn($c)=>hexdec($c)/255,str_split(substr($layout['name_color'],1),2));
        $content="q 720 0 0 405 0 0 cm /Im0 Do Q\n".sprintf('%.5F %.5F %.5F rg BT /F1 %.5F Tf 1 0 0 1 %.5F %d Tm %s Tj ET',...array_merge($rgb,[$font,$x,$layout['name_baseline_y'],$hex]))."\n";
        $content.="1 1 1 rg 651 6 62 62 re f\n0 0 0 rg\n";
        $unit=62/41;foreach(TicketQr::matrix($token) as $y=>$row)foreach($row as $x=>$dark)if($dark){$xx=651+($x+4)*$unit;$yy=6+(36-$y)*$unit;$content.=sprintf('%.4F %.4F %.4F %.4F re f' ,$xx,$yy,$unit,$unit)."\n";}
        $content.='BT /F1 6 Tf 1 0 0 1 265 9 Tm '.self::text($ref).' Tj ET';
        $objects=[
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 720 405] /Resources << /XObject << /Im0 4 0 R >> /Font << /F1 5 0 R >> >> /Contents 6 0 R >>',
            '<< /Type /XObject /Subtype /Image /Width '.$size[0].' /Height '.$size[1].' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($art)." >>\nstream\n".$art."\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            '<< /Length '.strlen($content)." >>\nstream\n".$content."\nendstream",
        ];
        $pdf="%PDF-1.4\n%\xe2\xe3\xcf\xd3\n";$offsets=[];foreach($objects as $i=>$obj){$offsets[]=strlen($pdf);$pdf.=($i+1)." 0 obj\n$obj\nendobj\n";}
        $xref=strlen($pdf);$pdf.="xref\n0 7\n0000000000 65535 f \n";foreach($offsets as $o)$pdf.=sprintf('%010d 00000 n ',$o)."\n";
        return $pdf."trailer\n<< /Size 7 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }
}
