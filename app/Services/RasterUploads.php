<?php
namespace App\Services;

use Illuminate\Validation\ValidationException;

/** Content-based raster validation. No SVG or execution of uploads; optional bounded TIFF/HEIC conversion. */
final class RasterUploads
{
    public const FORMATS = [IMAGETYPE_JPEG=>['image/jpeg','jpg'], IMAGETYPE_PNG=>['image/png','png'], IMAGETYPE_GIF=>['image/gif','gif'], IMAGETYPE_BMP=>['image/bmp','bmp'], IMAGETYPE_WEBP=>['image/webp','webp'], IMAGETYPE_AVIF=>['image/avif','avif']];
    public const LABEL = 'JPEG, PNG, GIF, BMP, WebP, AVIF, TIFF or HEIC/HEIF';

    public static function supports(int $type): bool {return isset(self::FORMATS[$type]);}
    public static function normalizedInput(string $bytes,string $field='receipt'): string
    {
        if(!ExtendedRaster::format($bytes))return $bytes;
        try {return ExtendedRaster::png($bytes,(string)config('mritcong-uploads.magick_binary'),base_path('deploy/image-policy'));}
        catch(\InvalidArgumentException $e){throw ValidationException::withMessages([$field=>$e->getMessage()]);}
    }
    public static function decode(string $bytes, string $field='receipt'): \GdImage
    {
        $bytes=self::normalizedInput($bytes,$field);
        $info=@getimagesizefromstring($bytes);
        if (!$info || !self::supports($info[2]) || min($info[0],$info[1])<1 || max($info[0],$info[1])>16000 || $info[0]*$info[1]>16000000 || !function_exists('imagecreatefromstring'))
            throw ValidationException::withMessages([$field=>'Upload a valid '.self::LABEL.' image (up to 16 megapixels).']);
        // Decoder must actually succeed on this installation; never trust a filename or MIME claim.
        try {$image=@imagecreatefromstring($bytes);}catch(\Throwable){$image=false;}
        if (!$image) throw ValidationException::withMessages([$field=>'This image could not be opened. Try exporting it as PNG or JPEG.']);
        return $image;
    }
    public static function identify(string $bytes,string $field='receipt'): array
    {
        $image=self::decode($bytes,$field);unset($image);
        $extended=ExtendedRaster::format($bytes);
        return $extended?array_slice($extended,1):self::FORMATS[getimagesizefromstring($bytes)[2]];
    }
    public static function preview(string $bytes,string $field='receipt'): string
    {
        $image=self::decode($bytes,$field);
        ob_start();
        try { $ok=imagepng($image);$png=ob_get_contents(); }
        finally {ob_end_clean();unset($image);}
        if (!$ok || !is_string($png) || strlen($png)>32*1024*1024) throw ValidationException::withMessages([$field=>'Image preview unavailable. Download the original file.']);
        return $png;
    }
}
