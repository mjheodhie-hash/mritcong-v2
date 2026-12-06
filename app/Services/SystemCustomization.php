<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SystemCustomization
{
    public const COLORS = ['primary_color'=>'#032902', 'secondary_color'=>'#1C8C02', 'accent_color'=>'#A4D140', 'muted_accent_color'=>'#D4E78E', 'background_color'=>'#EDF1FD', 'surface_color'=>'#FFFFFF', 'text_color'=>'#032902'];
    public const TEMPLATES = ['committee_invitation'=>'MRITCONG personnel invitation', 'registration_approved'=>'MRITCONG registration approved', 'certificate_issued'=>'MRITCONG certificate of participation', 'registration_rejected'=>'MRITCONG registration not approved', 'competition_approved'=>'MRITCONG competition registration approved', 'competition_rejected'=>'MRITCONG competition registration not approved'];

    public function currentEdition(): ?int
    {
        $id = DB::table('congress_editions')->where('is_current', true)->where('status', 'published')->value('id');
        return $id === null ? null : (int) $id;
    }

    public function scope(string $table, ?int $edition)
    {
        $q = DB::table($table);
        return $edition === null ? $q->whereNull('congress_edition_id') : $q->where('congress_edition_id', $edition);
    }

    public function branding(?int $edition): ?object
    {
        $global = fn () => $this->scope('branding_versions', null)->where('status', 'published')->first();
        return $edition === null ? $global() : ($this->scope('branding_versions', $edition)->where('status', 'published')->first() ?? $global());
    }

    public static function contrast(string $a, string $b): float
    {
        $luminance = static function (string $hex): float {
            $rgb = array_map(fn ($c) => hexdec($c)/255, str_split(substr($hex, 1), 2));
            $rgb = array_map(fn ($c) => $c <= .04045 ? $c/12.92 : (($c+.055)/1.055)**2.4, $rgb);
            return .2126*$rgb[0] + .7152*$rgb[1] + .0722*$rgb[2];
        };
        $x = $luminance($a); $y = $luminance($b);
        return (max($x,$y)+.05)/(min($x,$y)+.05);
    }

    public static function palette(array $colors): array
    {
        foreach (self::COLORS as $key => $default) {
            if (!isset($colors[$key]) || !is_string($colors[$key]) || !preg_match('/\A#[0-9a-fA-F]{6}\z/D', $colors[$key])) {
                throw ValidationException::withMessages([$key=>'Use a six-digit hexadecimal color.']);
            }
        }
        $c = array_intersect_key($colors, self::COLORS);
        // Preserve readable light surfaces and the fixed muted/status text tokens.
        $surfaces = ['surface_color','background_color','accent_color','muted_accent_color'];
        foreach ($surfaces as $key) {
            if (self::contrast($c[$key], $c['primary_color']) < 4.5 || self::contrast($c[$key], $c['text_color']) < 4.5 || ($key !== 'accent_color' && self::contrast($c[$key], '#4B5D4D') < 4.5)) {
                throw ValidationException::withMessages([$key=>'This light surface must contrast with headings, body and muted text at 4.5:1 or more.']);
            }
        }
        if (self::contrast($c['primary_color'],'#FFFFFF') < 7 || self::contrast($c['primary_color'],'#D4E6CF') < 4.5) {
            throw ValidationException::withMessages(['primary_color'=>'Use a dark heading and footer color.']);
        }
        $action = $c['secondary_color'];
        $rgb = array_map('hexdec', str_split(substr($action,1),2));
        for ($i=0; $i<30; $i++) {
            $good = self::contrast($action,'#FFFFFF') >= 4.5;
            foreach ($surfaces as $key) $good = $good && self::contrast($action,$c[$key]) >= 4.5;
            if ($good) break;
            $rgb = array_map(fn ($v) => (int)floor($v*.88),$rgb);
            $action = sprintf('#%02X%02X%02X',...$rgb);
        }
        return $c+['action'=>$action];
    }

    public function css(): string
    {
        $row = $this->branding($this->currentEdition());
        if (!$row) return '';
        try { $c = self::palette((array)$row); } catch (ValidationException) { return ''; }
        $map = ['brand-deep'=>'primary_color','brand-primary'=>'secondary_color','brand-lime'=>'accent_color','brand-tint'=>'muted_accent_color','brand-ice'=>'background_color','background'=>'background_color','foreground'=>'text_color','card'=>'surface_color','popover'=>'surface_color','sidebar'=>'surface_color','primary'=>'action','ring'=>'action','chart-1'=>'action','accent'=>'muted_accent_color'];
        $css = '';
        foreach ($map as $token=>$key) $css .= '--'.$token.':'.$c[$key].';';
        return $css;
    }

    public function templateId(string $kind, int $edition): ?int
    {
        if (!isset(self::TEMPLATES[$kind])) return null;
        $id = $this->scope('email_template_versions',$edition)->where('template_key',$kind)->where('status','published')->value('id')
            ?? $this->scope('email_template_versions',null)->where('template_key',$kind)->where('status','published')->value('id');
        return $id === null ? null : (int)$id;
    }

    public function templateFor(object $message): ?object
    {
        if (!$message->email_template_version_id) return null;
        return DB::table('email_template_versions')->where('id',$message->email_template_version_id)->where('template_key',$message->kind)
            ->whereIn('status',['published','retired'])->where(fn($q)=>$q->whereNull('congress_edition_id')->orWhere('congress_edition_id',$message->congress_edition_id))->first();
    }

    public function senderName(string $kind,int $edition,?int $templateId): string
    {
        $template=$this->templateFor((object)['kind'=>$kind,'congress_edition_id'=>$edition,'email_template_version_id'=>$templateId]);
        if ($templateId && !$template) throw new \RuntimeException('Email template not found.');
        $data=$template?EmailTemplateContent::read($kind,$template->subject_template,$template->body_template):null;
        return $data['sender']??config('mail.from.name');
    }

    public function renderMail(object $message, array $content, array $values=[]): ?array
    {
        if (!$message->email_template_version_id) return $content;
        $template=$this->templateFor($message);
        if (!$template) return null;
        try {
            $data=EmailTemplateContent::read($message->kind,$template->subject_template,$template->body_template);
            if ($data) {
                if (($message->sender_name??$data['sender'])!==$data['sender']) return null;
                return array_replace($content,EmailTemplateContent::render($message->kind,$template->subject_template,$data,$values,$content['body'],isset($data['logo'])?EmailTemplateContent::logoUrl((int)$template->id,$data['logo']):null));
            }
        } catch (\Throwable) { return null; }
        if (!self::validMail($template->subject_template,$template->body_template)) return null;
        $content['subject']=$template->subject_template;
        $content['body'].="\n\n".$template->body_template;
        return $content;
    }

    public static function mailValues(object $edition,string $recipient): array
    {
        return ['recipient_name'=>$recipient,'congress_title'=>$edition->title,'host_institution'=>$edition->host_institution??'',
            'congress_theme'=>$edition->theme??'','venue'=>$edition->venue??''];
    }

    public static function validMail(string $subject, string $body): bool
    {
        return trim($subject)!=='' && mb_strlen($subject)<=150 && !preg_match('/[\x00-\x1F\x7F]/',$subject)
            && trim($body)!=='' && mb_strlen($body)<=5000 && !preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$body);
    }
}
