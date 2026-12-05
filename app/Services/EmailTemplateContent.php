<?php

namespace App\Services;

use InvalidArgumentException;

/** A versioned document in the existing long-text template field; legacy text stays compatible. */
final class EmailTemplateContent
{
    public const PREFIX = "MRITCONG-EMAIL-V1\n";
    public const VARIABLES = ['recipient_name','congress_title','host_institution','congress_theme','venue'];

    public static function variables(string $kind): array
    {
        return array_merge(self::VARIABLES, match ($kind) {
            'committee_invitation' => ['committee_role'],
            'registration_approved' => ['registration_reference'],
            'certificate_issued' => ['registration_reference','certificate_reference'],
            default => [],
        });
    }

    public static function expand(string $text, array $values, string $kind): string
    {
        $allowed = self::variables($kind);
        return preg_replace_callback('/\{\{([^{}]+)\}\}/u', static function ($m) use ($allowed,$values) {
            $key=trim($m[1]);
            if (!in_array($key,$allowed,true)) throw new InvalidArgumentException('Unsupported email variable: '.$key);
            return (string)($values[$key]??$m[0]);
        },$text) ?? throw new InvalidArgumentException('Invalid template text.');
    }

    public static function encode(string $kind,string $subject,string $body,string $sender,string $color,string $header,string $footer): string
    {
        foreach ([$sender,$header,$footer] as $line) {
            if (mb_strlen($line)>150 || preg_match('/[\x00-\x1F\x7F]/',$line)) throw new InvalidArgumentException('Use single-line sender, heading and footer text (up to 150 characters).');
        }
        if (trim($sender)==='' || !preg_match('/\A#[a-fA-F0-9]{6}\z/D',$color) || SystemCustomization::contrast($color,'#FFFFFF')<4.5) throw new InvalidArgumentException('Enter a sender name and a color with sufficient white-text contrast.');
        if (trim($subject)==='' || mb_strlen($subject)>150 || preg_match('/[\x00-\x1F\x7F]/',$subject)) throw new InvalidArgumentException('Enter a single-line subject.');
        self::expand($subject,[],$kind);
        $body=PolicyContent::normalizeEmail($body);
        // Validate placeholders in the text, not in attributes. Links must remain literal HTTP(S) URLs.
        self::expand(PolicyContent::plainEmail($body),[],$kind);
        $stored=self::PREFIX.json_encode(['body'=>$body,'sender'=>trim($sender),'color'=>$color,'header'=>trim($header),'footer'=>trim($footer)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        if (strlen($stored)>85000) throw new InvalidArgumentException('Email template is too large.');
        return $stored;
    }

    public static function read(string $kind,string $subject,string $stored): ?array
    {
        if (!str_starts_with($stored,self::PREFIX)) return null;
        if (strlen($stored)>85000) throw new InvalidArgumentException('Email template is too large.');
        $data=json_decode(substr($stored,strlen(self::PREFIX)),true,8,JSON_THROW_ON_ERROR);
        if (!is_array($data) || count($data)!==5) throw new InvalidArgumentException('Invalid email template.');
        foreach (['body','sender','color','header','footer'] as $key) if (!is_string($data[$key]??null)) throw new InvalidArgumentException('Invalid email template.');
        self::encode($kind,$subject,$data['body'],$data['sender'],$data['color'],$data['header'],$data['footer']);
        return $data;
    }

    public static function render(string $kind,string $subject,array $data,array $values,string $mandatory): array
    {
        $replace=fn(string $s)=>self::expand($s,$values,$kind);
        $subject=$replace($subject);
        // Recipient-provided values must never inject header control characters.
        $subject=trim(preg_replace('/[\x00-\x1F\x7F]+/u',' ',$subject)??'');
        if ($subject==='' || mb_strlen($subject)>255) throw new InvalidArgumentException('Expanded subject is too long or empty.');
        $plain=PolicyContent::plainEmail($data['body'],$replace);
        $rich=PolicyContent::emailHtml($data['body'],$replace);
        $escape=fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $header=$data['header']!==''?'<h1 style="margin:0;padding:18px;color:#fff;background:'.$data['color'].'">'.$escape($data['header']).'</h1>':'';
        $footer=$data['footer']!==''?'<p style="border-top:1px solid #ddd;padding-top:16px">'.$escape($data['footer']).'</p>':'';
        return ['subject'=>$subject,'body'=>$mandatory."\n\n".$plain,'html'=>'<!doctype html><html lang="en"><body style="font-family:Arial,sans-serif;color:#222;line-height:1.6">'.$header.'<div style="padding:16px"><p>'.nl2br($escape($mandatory)).'</p>'.$rich.$footer.'</div></body></html>',
            'additional_html'=>$rich,'additional_text'=>$plain,'color'=>$data['color'],'header'=>$data['header'],'footer'=>$data['footer']];
    }
}
