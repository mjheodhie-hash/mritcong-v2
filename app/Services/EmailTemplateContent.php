<?php

namespace App\Services;

use InvalidArgumentException;

/** A versioned document in the existing long-text template field; legacy text stays compatible. */
final class EmailTemplateContent
{
    public const PREFIX = "MRITCONG-EMAIL-V1\n";
    public const VARIABLES = ['recipient_name','congress_title','host_institution','congress_theme','venue','congress_date'];

    public static function variables(string $kind): array
    {
        if(in_array($kind,['registration_email_verification','evaluation_email_verification'],true))return array_values(array_diff(self::VARIABLES,['recipient_name']));
        return array_merge(self::VARIABLES, match ($kind) {
            'committee_invitation' => ['committee_role'],
            'registration_approved', 'registration_rejected' => ['registration_reference'],
            'competition_approved', 'competition_rejected' => ['competition_title','competition_reference'],
            'certificate_issued' => ['registration_reference','certificate_reference'],
            default => [],
        });
    }

    public static function expand(string $text, array $values, string $kind, bool $body=false): string
    {
        $allowed = self::variables($kind);
        if($body)$allowed[]='required_message';
        return preg_replace_callback('/\{\{([^{}]+)\}\}/u', static function ($m) use ($allowed,$values) {
            $key=trim($m[1]);
            if (!in_array($key,$allowed,true)) throw new InvalidArgumentException('Unsupported email variable: '.$key);
            return (string)($values[$key]??$m[0]);
        },$text) ?? throw new InvalidArgumentException('Invalid template text.');
    }

    public static function encode(string $kind,string $subject,string $body,string $sender,string $color,string $header,string $footer, ?string $logo = null): string
    {
        foreach ([$sender,$header,$footer] as $line) {
            if (mb_strlen($line)>150 || preg_match('/[\x00-\x1F\x7F]/',$line)) throw new InvalidArgumentException('Use single-line sender, heading and footer text (up to 150 characters).');
        }
        if (trim($sender)==='' || !preg_match('/\A#[a-fA-F0-9]{6}\z/D',$color) || SystemCustomization::contrast($color,'#FFFFFF')<4.5) throw new InvalidArgumentException('Enter a sender name and a color with sufficient white-text contrast.');
        if (trim($subject)==='' || mb_strlen($subject)>150 || preg_match('/[\x00-\x1F\x7F]/',$subject)) throw new InvalidArgumentException('Enter a single-line subject.');
        self::expand($subject,[],$kind);
        $body=PolicyContent::normalizeEmail($body);
        // Validate placeholders in the text, not in attributes. Links must remain literal HTTP(S) URLs.
        self::expand(PolicyContent::plainEmail($body),[],$kind,true);
        $document=['body'=>$body,'sender'=>trim($sender),'color'=>$color,'header'=>trim($header),'footer'=>trim($footer)];
        if ($logo !== null) { self::logoBytes($logo); $document['logo']=$logo; }
        $stored=self::PREFIX.json_encode($document,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        if (strlen($stored)>220000) throw new InvalidArgumentException('Email template is too large.');
        return $stored;
    }

    public static function read(string $kind,string $subject,string $stored): ?array
    {
        if (!str_starts_with($stored,self::PREFIX)) return null;
        if (strlen($stored)>220000) throw new InvalidArgumentException('Email template is too large.');
        $data=json_decode(substr($stored,strlen(self::PREFIX)),true,8,JSON_THROW_ON_ERROR);
        if (!is_array($data) || !in_array(count($data),[5,6],true) || array_diff(array_keys($data),['body','sender','color','header','footer','logo'])) throw new InvalidArgumentException('Invalid email template.');
        foreach (['body','sender','color','header','footer'] as $key) if (!is_string($data[$key]??null)) throw new InvalidArgumentException('Invalid email template.');
        if (array_key_exists('logo',$data) && !is_string($data['logo'])) throw new InvalidArgumentException('Invalid logo.');
        self::encode($kind,$subject,$data['body'],$data['sender'],$data['color'],$data['header'],$data['footer'],$data['logo']??null);
        return $data;
    }

    /** Decode a small raster upload, strip metadata and re-encode as PNG. */
    public static function normalizeLogo(string $bytes): string
    {
        if(strlen($bytes)>524288)throw new \InvalidArgumentException('Image exceeds the file size limit.');
        try {$bytes=RasterUploads::normalizedInput($bytes,'logo');}catch(\Illuminate\Validation\ValidationException $e){throw new \InvalidArgumentException($e->getMessage());}
        $size=@getimagesizefromstring($bytes);
        if (!$size || !RasterUploads::supports($size[2]) || min($size[0],$size[1])<1 || max($size[0],$size[1])>512) throw new InvalidArgumentException('Use a JPEG, PNG, GIF, BMP, WebP, AVIF, TIFF or HEIC/HEIF, at most 512 by 512 pixels and 512 KB.');
        $image=@imagecreatefromstring($bytes);
        if (!$image) throw new InvalidArgumentException('Invalid image.');
        if (!imageistruecolor($image) && !imagepalettetotruecolor($image)) throw new InvalidArgumentException('Invalid image palette.');
        imagealphablending($image,false); imagesavealpha($image,true);
        ob_start();
        try { $ok=imagepng($image,null,9); $png=ob_get_contents(); }
        finally { ob_end_clean(); }
        if (!$ok || !is_string($png) || strlen($png)>98304) throw new InvalidArgumentException('Use a simpler image (optimized PNG must be at most 96 KB).');
        return base64_encode($png);
    }

    public static function logoBytes(string $logo): string
    {
        if (strlen($logo)>131072) throw new InvalidArgumentException('Logo is too large.');
        $bytes=base64_decode($logo,true);
        $size=$bytes!==false?@getimagesizefromstring($bytes):false;
        if (!$size || $size[2]!==IMAGETYPE_PNG || min($size[0],$size[1])<1 || max($size[0],$size[1])>512 || base64_encode($bytes)!==$logo) throw new InvalidArgumentException('Invalid stored PNG.');
        return $bytes;
    }

    public static function logoUrl(int $id,string $logo): string
    {
        return rtrim(config('app.url'),'/').'/email-logo/'.$id.'/'.hash('sha256',self::logoBytes($logo)).'.png';
    }

    public static function render(string $kind,string $subject,array $data,array $values,string $mandatory, ?string $logoUrl = null): array
    {
        $replace=fn(string $s)=>self::expand($s,$values,$kind);
        $subject=$replace($subject);
        // Recipient-provided values must never inject header control characters.
        $subject=trim(preg_replace('/[\x00-\x1F\x7F]+/u',' ',$subject)??'');
        if ($subject==='' || mb_strlen($subject)>255) throw new InvalidArgumentException('Expanded subject is too long or empty.');
        $values['required_message']=$mandatory;
        $plainCount=0;$richCount=0;
        $plainReplace=function(string $s)use($values,$kind,&$plainCount){$plainCount+=preg_match_all('/\{\{\s*required_message\s*\}\}/u',$s);return self::expand($s,$values,$kind,true);};
        $richReplace=function(string $s)use($values,$kind,&$richCount){$richCount+=preg_match_all('/\{\{\s*required_message\s*\}\}/u',$s);return self::expand($s,$values,$kind,true);};
        $plain=PolicyContent::plainEmail($data['body'],$plainReplace);
        $rich=PolicyContent::emailHtml($data['body'],$richReplace);
        // Older templates, or tokens split across formatting nodes, retain the mandatory message.
        if(!$plainCount || !$richCount){$plain=$mandatory."\n\n".$plain;$mandatoryHtml='<p>'.nl2br(htmlspecialchars($mandatory,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')).'</p>';}else{$mandatoryHtml='';}
        $escape=fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $logo=$logoUrl?'<img src="'.$escape($logoUrl).'" alt="Congress logo" width="96" style="display:block;max-width:96px;height:auto;margin:12px auto">':'';
        $header=$data['header']!==''?'<h1 style="margin:0;padding:18px;color:#fff;background:'.$data['color'].'">'.$escape($data['header']).'</h1>':'';
        $footer=$data['footer']!==''?'<p style="border-top:1px solid #ddd;padding-top:16px">'.$escape($data['footer']).'</p>':'';
        return ['subject'=>$subject,'body'=>$plain,'html'=>'<!doctype html><html lang="en"><body style="font-family:Arial,sans-serif;color:#222;line-height:1.6">'.$logo.$header.'<div style="padding:16px;white-space:pre-line">'.$mandatoryHtml.$rich.$footer.'</div></body></html>',
            'additional_html'=>$rich,'additional_text'=>$plain,'color'=>$data['color'],'header'=>$data['header'],'footer'=>$data['footer'],'logo_url'=>$logoUrl];
    }
}
