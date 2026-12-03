<?php
namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final class BulkRoster
{
    private static function fail(string $message): never {throw ValidationException::withMessages(['roster'=>$message]);}
    public static function parse(UploadedFile $file,array $c): array {
        $size=$file->getSize();$s=$c['s'];
        if(!$size||$size>min((int)$s->roster_max_bytes,1048576)||strtolower($file->getClientOriginalExtension())!=='csv')self::fail('Upload a UTF-8 CSV file, maximum 1 MB.');
        $bytes=file_get_contents($file->getRealPath());return self::parseBytes($bytes,$c);
    }
    public static function parseBytes(string $bytes,array $c): array {
        if(!mb_check_encoding($bytes,'UTF-8')||str_contains($bytes,"\0"))self::fail('Roster must be UTF-8 text.');
        $bytes=preg_replace('/^\xEF\xBB\xBF/','',$bytes);
        foreach(preg_split('/\r\n|\n|\r/',$bytes) as $i=>$line)if(!preg_match('/\A(?:"(?:[^"]|"")*"|[^",]*)(?:,(?:"(?:[^"]|"")*"|[^",]*))*\z/D',$line))self::fail('Malformed CSV quoting at row '.($i+1).'.');
        $stream=fopen('php://temp','w+');fwrite($stream,$bytes);rewind($stream);
        try {
            $head=fgetcsv($stream,0,',','"','');if(!$head)self::fail('Missing roster header.');
            $head=array_map(fn($v)=>str_replace(' ','_',mb_strtolower(trim((string)$v))),$head);
            if(in_array('name',$head,true))$head=array_map(fn($v)=>$v==='name'?'full_name':$v,$head);
            if(!in_array('full_name',$head,true)||count(array_unique($head))!==count($head)||array_diff($head,['full_name','participant_role','email','contact_number']))self::fail('Use the supplied CSV header: full_name,participant_role,email,contact_number (only full_name required).');
            $rows=[];$seen=[];$line=1;$max=min(500,(int)$c['s']->roster_max_rows,(int)($c['s']->maximum_bulk_size??500));
            while(($row=fgetcsv($stream,0,',','"',''))!==false){$line++;$row=array_map(fn($v)=>trim((string)$v),$row);if(!array_filter($row,fn($v)=>$v!==''))continue;
                if(count($row)!==count($head))self::fail("Row $line: column count does not match the header.");
                $r=array_combine($head,$row);$name=$r['full_name'];$email=$r['email']??'';$phone=$r['contact_number']??'';$role=mb_strtolower($r['participant_role']??'');$role=in_array($role,['','unspecified','unknown'],true)?'unknown':$role;
                if($name===''||mb_strlen($name)>255||preg_match('/^[=+@-]|[\x00-\x1f\x7f]/u',$name))self::fail("Row $line: enter a valid name (no formulas).");
                if($email!==''&&(mb_strlen($email)>255||!filter_var($email,FILTER_VALIDATE_EMAIL)||preg_match('/^[=+@-]/',$email)))self::fail("Row $line: invalid email.");
                if($phone!==''&&(!preg_match('/^[+0-9(). -]{7,40}$/D',$phone)||strlen(preg_replace('/\D/','',$phone))<7))self::fail("Row $line: invalid contact number.");
                if(!in_array($role,['student','faculty','professional','other','unknown'],true))self::fail("Row $line: invalid participant role.");
                $key=IndividualRegistration::normalize($name);if(isset($seen[$key]))self::fail("Row $line: repeated name. Contact the organizer if these are distinct people.");$seen[$key]=true;
                $rows[]=['full_name'=>$name,'email'=>$email?:null,'contact_number'=>$phone?:null,'role'=>$role,'role_detail'=>null];if(count($rows)>$max)self::fail("Roster exceeds $max participants.");
            }
            if(count($rows)<(int)$c['s']->minimum_bulk_size)self::fail('Roster does not meet the minimum group size.');return $rows;
        }finally{fclose($stream);}
    }
    public static function faculty(array $members,mixed $declared): ?int {
        $roles=array_column($members,'role');$identified=count(array_filter($roles,fn($r)=>$r==='faculty'));
        if($declared!==null){$count=(int)$declared;if($count<$identified||$count>$identified+count(array_filter($roles,fn($r)=>$r==='unknown')))self::fail('Faculty count conflicts with the roster roles.');return $count;}
        return in_array('unknown',$roles,true)?null:$identified;
    }
    public static function quote(array $c,int $count): array {
        $s=$c['s'];$fee=(int)$c['fee'];$early=$c['early'];$free=0;
        if($c['kind']==='bulk'&&$s->bulk_promo_enabled){$threshold=(int)$s->promo_paid_slots+($s->promo_basis==='paying_slots'?(int)$s->promo_free_slots:0);$discount=intdiv($count,$threshold)*(int)$s->promo_free_slots;
            if(!$early||$s->early_bird_bulk_promo_stackable)$free=$discount;
            elseif(($count-$discount)*(int)$s->regular_fee_centavos<$count*$fee){$free=$discount;$fee=(int)$s->regular_fee_centavos;$early=false;}}
        return ['fee'=>$fee,'free'=>$free,'due'=>($count-$free)*$fee,'early'=>$early];
    }
}
