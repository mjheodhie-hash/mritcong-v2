<?php
namespace App\Services;

/** Narrow QR encoder: byte mode, version 4-L, mask 0, 64 hexadecimal characters only. */
final class TicketQr
{
    private static function mul(int $x,int $y): int {
        $z=0; while($y){if($y&1)$z^=$x;$y>>=1;$x=($x<<1)^(($x&128)?285:0);} return $z;
    }
    public static function matrix(string $token): array {
        if(!preg_match('/\A[a-f0-9]{64}\z/D',$token)) throw new \InvalidArgumentException('Invalid ticket payload.');
        $bits='0100'.sprintf('%08b',strlen($token));
        foreach(str_split($token) as $c)$bits.=sprintf('%08b',ord($c));
        $bits.='0000';while(strlen($bits)%8)$bits.='0';
        $data=array_map('bindec',str_split($bits,8));$pad=0;while(count($data)<80)$data[]=($pad++%2)?17:236;
        $gen=[1];$root=1;
        for($i=0;$i<20;$i++){$next=array_fill(0,count($gen)+1,0);foreach($gen as $j=>$v){$next[$j]^=$v;$next[$j+1]^=self::mul($v,$root);} $gen=$next;$root=self::mul($root,2);}
        $rem=array_merge($data,array_fill(0,20,0));for($i=0;$i<80;$i++){$coef=$rem[$i];foreach($gen as $j=>$v)$rem[$i+$j]^=self::mul($coef,$v);}
        $bits='';foreach(array_merge($data,array_slice($rem,80)) as $v)$bits.=sprintf('%08b',$v);
        $n=33;$m=array_fill(0,$n,array_fill(0,$n,null));
        $put=function(int $x,int $y,bool $v)use(&$m,$n){if($x>=0&&$y>=0&&$x<$n&&$y<$n)$m[$y][$x]=$v;};
        foreach([[3,3],[29,3],[3,29]] as [$cx,$cy])for($dy=-4;$dy<=4;$dy++)for($dx=-4;$dx<=4;$dx++){ $d=max(abs($dx),abs($dy));$put($cx+$dx,$cy+$dy,$d!==2&&$d!==4); }
        for($i=8;$i<25;$i++){$put($i,6,$i%2===0);$put(6,$i,$i%2===0);}
        for($dy=-2;$dy<=2;$dy++)for($dx=-2;$dx<=2;$dx++)$put(26+$dx,26+$dy,max(abs($dx),abs($dy))!==1);
        $f=0x77c4; // Error correction L and mask 0, including BCH and XOR mask.
        for($i=0;$i<=5;$i++)$put(8,$i,(bool)(($f>>$i)&1));
        $put(8,7,(bool)(($f>>6)&1));$put(8,8,(bool)(($f>>7)&1));$put(7,8,(bool)(($f>>8)&1));
        for($i=9;$i<15;$i++)$put(14-$i,8,(bool)(($f>>$i)&1));
        for($i=0;$i<8;$i++)$put($n-1-$i,8,(bool)(($f>>$i)&1));
        for($i=8;$i<15;$i++)$put(8,$n-15+$i,(bool)(($f>>$i)&1));$put(8,$n-8,true);
        $k=0;$up=true;for($right=$n-1;$right>=1;$right-=2){if($right===6)$right=5;for($v=0;$v<$n;$v++){ $y=$up?$n-1-$v:$v;for($j=0;$j<2;$j++){ $x=$right-$j;if($m[$y][$x]!==null)continue;$b=($bits[$k++]??'0')==='1';$put($x,$y,$b!== (($x+$y)%2===0));}}$up=!$up;}
        if($k!==807)throw new \LogicException('Unexpected QR layout.');return $m;
    }
    public static function png(string $token): string {
        $matrix=self::matrix($token);$scale=10;$size=410;$pixels='';
        for($y=0;$y<$size;$y++){$row="\0";for($x=0;$x<$size;$x++){$my=intdiv($y,$scale)-4;$mx=intdiv($x,$scale)-4;$row.=($matrix[$my][$mx]??false)?"\0":"\xff";}$pixels.=$row;}
        $chunk=static fn($type,$data)=>pack('N',strlen($data)).$type.$data.pack('N',crc32($type.$data));
        return "\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',$size,$size,8,0,0,0,0)).$chunk('IDAT',gzcompress($pixels,9)).$chunk('IEND','');
    }
    public static function svg(string $token): string {
        $path='';foreach(self::matrix($token) as $y=>$row)foreach($row as $x=>$dark)if($dark)$path.='M'.($x+4).' '.($y+4).'h1v1h-1z';
        return '<svg xmlns="http://www.w3.org/2000/svg" width="410" height="410" viewBox="0 0 41 41" shape-rendering="crispEdges"><rect width="41" height="41" fill="white"/><path fill="black" d="'.$path.'"/></svg>';
    }
}
