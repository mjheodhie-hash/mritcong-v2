<?php
namespace App\Services;

/** Explicitly selected native image decoder, no shell and no user-supplied paths. */
final class ExtendedRaster
{
    public static function format(string $bytes): ?array
    {
        if (str_starts_with($bytes,"II\x2a\x00") || str_starts_with($bytes,"MM\x00\x2a")) return ['TIFF','image/tiff','tif'];
        // ISO BMFF: only recognize explicit HEVC still-image brands, not arbitrary MP4 or AVIF.
        if (strlen($bytes)>=16 && substr($bytes,4,4)==='ftyp') {
            $size=unpack('N',substr($bytes,0,4))[1];
            if($size>=16 && $size<=min(1024,strlen($bytes)) && $size%4===0) {
                $brands=[substr($bytes,8,4),...str_split(substr($bytes,16,$size-16),4)];
                if(array_intersect($brands,['heic','heix','heim','heis']) && !array_intersect($brands,['avis','avif','msf1','hevc','hevx'])) return ['HEIC','image/heic','heic'];
            }
        }
        return null;
    }

    /** One frame only; original evidence is never replaced by this preview. */
    public static function png(string $bytes,string $binary,string $policy): string
    {
        $format=self::format($bytes);
        if(!$format || strlen($bytes)>8388608 || !is_file($binary) || !is_file($policy.'/policy.xml')) throw new \InvalidArgumentException('This image format is unavailable on this installation. Export it as PNG or JPEG.');
        $dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'mrit-image-'.bin2hex(random_bytes(16));
        if(!mkdir($dir,0700))throw new \InvalidArgumentException('Could not prepare image conversion.');
        $in=$dir.DIRECTORY_SEPARATOR.'source';$out=$dir.DIRECTORY_SEPARATOR.'preview.png';$err=$dir.DIRECTORY_SEPARATOR.'error';
        $proc=null;
        try {
            if(file_put_contents($in,$bytes)!==strlen($bytes))throw new \InvalidArgumentException('Could not read image.');
            // Supply only runtime paths, not the application's database or mail credentials.
            $env=['MAGICK_CONFIGURE_PATH'=>$policy,'MAGICK_TEMPORARY_PATH'=>$dir,'TMPDIR'=>$dir,'TMP'=>$dir,'TEMP'=>$dir,'HOME'=>$dir,'PATH'=>dirname($binary)];
            foreach(['SystemRoot','WINDIR'] as $key)if(($value=getenv($key))!==false)$env[$key]=$value;
            $args=[$binary,'-limit','thread','1','-limit','memory','96MiB','-limit','map','96MiB','-limit','disk','0','-limit','time','10','-limit','width','16000','-limit','height','16000','-limit','area','16MP','-limit','list-length','4',$format[0].':'.$in.'[0]','-auto-orient','-strip','PNG:'.$out];
            $proc=@proc_open($args,[0=>['pipe','r'],1=>['file',$err,'w'],2=>['file',$err,'a']],$pipes,$dir,$env,['bypass_shell'=>true]);
            if(!is_resource($proc))throw new \InvalidArgumentException('Image conversion is unavailable.');
            fclose($pipes[0]);$start=microtime(true);
            do {
                $status=proc_get_status($proc);
                if(!$status['running'])break;
                if(microtime(true)-$start>12 || (is_file($out)&&filesize($out)>33554432) || (is_file($err)&&filesize($err)>65536)) {proc_terminate($proc,9);throw new \InvalidArgumentException('Image exceeds safe conversion limits.');}
                usleep(25000);clearstatcache();
            }while(true);
            $exit=$status['exitcode'];proc_close($proc);$proc=null;
            $png=$exit===0&&is_file($out)&&filesize($out)<=33554432?file_get_contents($out):false;
            $info=is_string($png)?@getimagesizefromstring($png):false;
            if(!$info||$info[2]!==IMAGETYPE_PNG||min($info[0],$info[1])<1||max($info[0],$info[1])>16000||$info[0]*$info[1]>16000000)throw new \InvalidArgumentException('Image could not be safely converted. Export it as PNG or JPEG.');
            return $png;
        }finally{
            if(is_resource($proc)){proc_terminate($proc,9);proc_close($proc);}
            foreach([$in,$out,$err] as $file)if(is_file($file))@unlink($file);
            @rmdir($dir);
        }
    }
}
