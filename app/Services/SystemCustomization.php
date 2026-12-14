<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SystemCustomization
{
    public const COLORS = ['primary_color'=>'#032902', 'secondary_color'=>'#1C8C02', 'accent_color'=>'#A4D140', 'muted_accent_color'=>'#D4E78E', 'background_color'=>'#EDF1FD', 'surface_color'=>'#FFFFFF', 'text_color'=>'#032902'];
    public const ORGANIZER_CONTACT = ['organization'=>'DWCC School of Information and Technology','person'=>'Chenee A. Naluz','phone'=>'0915-545-8832','email'=>'schoolofit@dwcc.edu.ph','website'=>'https://www.facebook.com/sit.dwcc.edu.ph'];
    public static function organizerContact(?object $row): array {
        $stored=self::publicContent($row)['organizer_contact']??null;
        return is_array($stored)?array_replace(self::ORGANIZER_CONTACT,array_filter(array_intersect_key($stored,self::ORGANIZER_CONTACT),'is_string')):self::ORGANIZER_CONTACT;
    }
    public const TEMPLATES = ['committee_invitation'=>'MRITCONG personnel invitation', 'registration_approved'=>'MRITCONG registration approved', 'certificate_issued'=>'MRITCONG certificate of participation', 'registration_rejected'=>'MRITCONG registration not approved', 'competition_approved'=>'MRITCONG competition registration approved', 'competition_rejected'=>'MRITCONG competition registration not approved', 'password_reset'=>'Reset your MRITCONG password','registration_email_verification'=>'Verify your MRITCONG registration email','evaluation_email_verification'=>'Verify your MRITCONG evaluation email'];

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

    public function branding(?int $edition, array $columns = ['*']): ?object
    {
        $global = fn () => $this->scope('branding_versions', null)->where('status', 'published')->first($columns);
        return $edition === null ? $global() : ($this->scope('branding_versions', $edition)->where('status', 'published')->first($columns) ?? $global());
    }

    /** Images are normalized raster data in the existing versioned public-content field. */
    public static function publicContent(?object $row): array
    {
        $data = $row && is_string($row->public_content ?? null) ? json_decode($row->public_content, true) : [];
        return is_array($data) ? $data : [];
    }

    public static function normalizeBanner(string $bytes): string
    {
        if(strlen($bytes)>2097152)throw new \InvalidArgumentException('Image exceeds the file size limit.');
        try {$bytes=RasterUploads::normalizedInput($bytes,'banner');}catch(\Illuminate\Validation\ValidationException $e){throw new \InvalidArgumentException($e->getMessage());}
        $size = @getimagesizefromstring($bytes);
        if (!$size || !RasterUploads::supports($size[2])
            || $size[0] < 320 || $size[1] < 100 || $size[0] > 1600 || $size[1] > 900) {
            throw new \InvalidArgumentException('Use a JPEG, PNG, GIF, BMP, WebP, AVIF, TIFF or HEIC/HEIF banner, 320–1600 pixels wide and 100–900 pixels high, up to 2 MB.');
        }
        $source = @imagecreatefromstring($bytes);
        if (!$source) throw new \InvalidArgumentException('Invalid banner image.');
        $image = imagecreatetruecolor($size[0], $size[1]);
        if (!$image) throw new \InvalidArgumentException('Could not prepare banner.');
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagecopy($image, $source, 0, 0, 0, 0, $size[0], $size[1]);
        ob_start();
        try { $ok = imagejpeg($image, null, 82); $jpeg = ob_get_contents(); }
        finally { ob_end_clean(); }
        if (!$ok || !is_string($jpeg) || strlen($jpeg) > 307200) throw new \InvalidArgumentException('Use a simpler banner (optimized JPEG must be at most 300 KB).');
        return base64_encode($jpeg);
    }

    public static function mediaBytes(object $row, string $kind): ?string
    {
        $value = self::publicContent($row)[$kind] ?? null;
        if (!is_string($value)) return null;
        try {
            if ($kind === 'logo') return EmailTemplateContent::logoBytes($value);
            if ($kind !== 'banner' || strlen($value) > 409600) return null;
            $bytes = base64_decode($value, true);
            $size = $bytes !== false ? @getimagesizefromstring($bytes) : false;
            return $size && $size[2] === IMAGETYPE_JPEG && $size[0] >= 320 && $size[1] >= 100
                && $size[0] <= 1600 && $size[1] <= 900 && base64_encode($bytes) === $value ? $bytes : null;
        } catch (\Throwable) { return null; }
    }

    public static function mediaUrl(?object $row, string $kind): ?string
    {
        $bytes = $row ? self::mediaBytes($row, $kind) : null;
        return $bytes === null ? null : '/brand/image/'.$row->id.'/'.$kind.'/'.hash('sha256', $bytes);
    }

    public static function organizers(?object $row): array
    {
        $values = self::publicContent($row)['organizers'] ?? [];
        if (!is_array($values)) return [];
        return array_values(array_filter(array_slice($values, 0, 12), fn($value) => is_string($value) && trim($value) !== '' && mb_strlen($value) <= 150));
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
        $row = $this->branding($this->currentEdition(), array_keys(self::COLORS));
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
            'congress_theme'=>$edition->theme??'','venue'=>$edition->venue??'','congress_date'=>empty($edition->congress_date)?'the official congress date':\Carbon\CarbonImmutable::parse($edition->congress_date)->format('F j, Y')];
    }

    public static function validMail(string $subject, string $body): bool
    {
        return trim($subject)!=='' && mb_strlen($subject)<=150 && !preg_match('/[\x00-\x1F\x7F]/',$subject)
            && trim($body)!=='' && mb_strlen($body)<=5000 && !preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$body);
    }
}
