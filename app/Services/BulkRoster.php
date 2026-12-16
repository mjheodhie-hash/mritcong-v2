<?php
namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final class BulkRoster
{
    private static function fail(string $message): never {throw ValidationException::withMessages(['roster'=>$message]);}
    private const FIELDS = ['full_name','first_name','middle_initial','last_name','suffix','participant_role','year_level_or_role','email','contact_number'];
    private static function bytes(UploadedFile $file,array $c): string {
        $size=$file->getSize();
        if(!$size||$size>min((int)$c['s']->roster_max_bytes,1048576)||!in_array(strtolower($file->getClientOriginalExtension()),['csv','tsv','txt','xlsx','ods'],true))self::fail('Upload a CSV, TSV, tab-delimited TXT, XLSX or ODS file, maximum 1 MB.');
        $bytes=file_get_contents($file->getRealPath());if($bytes===false)self::fail('Roster could not be read.');return $bytes;
    }
    public static function parse(UploadedFile $file,array $c,?array $mapping=null,?int $worksheet=null): array {
        return self::parseBytes(self::bytes($file,$c),$c,$mapping,strtolower($file->getClientOriginalExtension()),$worksheet,true,true,true);
    }
    private static function rows(string $bytes,array $c,bool $strict=false, int $strictWidth=4,string $delimiter=','): array {
        if(strlen($bytes)>min((int)$c['s']->roster_max_bytes,1048576)||!mb_check_encoding($bytes,'UTF-8')||str_contains($bytes,"\0"))self::fail('Roster must be UTF-8 text, maximum 1 MB.');
        $bytes=preg_replace('/^\xEF\xBB\xBF/','',$bytes);$rows=[];$width=null;
        foreach(preg_split('/\r\n|\n|\r/',$bytes) as $i=>$line){
            if(trim($line)==='')continue;
            if(!preg_match('/\A(?:"(?:[^"]|"")*"|[^"'.preg_quote($delimiter,'/').']*)(?:'.preg_quote($delimiter,'/').'(?:"(?:[^"]|"")*"|[^"'.preg_quote($delimiter,'/').']*))*\z/D',$line))self::fail('Malformed CSV quoting at row '.($i+1).'.');
            $row=array_map(fn($v)=>trim((string)$v),str_getcsv($line,$delimiter,'"',''));
            if(!array_filter($row,fn($v)=>$v!==''))continue;
            if ($strict && $strictWidth===8 && $width===null) {
                if (!array_filter(array_slice($row,0,4),fn($v)=>$v!=='')) continue;
                $strictWidth=array_slice(array_pad($row,8,''),4,4)===self::DETAIL_COLUMNS ? 8 : 4;
            }
            $row=$strict?array_slice(array_pad($row,$strictWidth,''),0,$strictWidth):$row;
            if(!array_filter($row,fn($v)=>$v!==''))continue;
            $width??=count($row);
            if($width>30||count($row)!==$width)self::fail('Row '.($i+1).': inconsistent column count (maximum 30 columns).');
            foreach($row as $cell)if(mb_strlen($cell)>255||preg_match('/[\x00-\x1f\x7f]/u',$cell)||preg_match('/^[=@-]|^\+(?![0-9(). -]+$)/u',$cell))self::fail('Row '.($i+1).': unsafe or overlong cell.');
            $rows[]=['line'=>$i+1,'cells'=>$row];if(count($rows)>501)self::fail('Roster exceeds 500 participants plus one header.');
        }
        if(!$rows)self::fail('Roster is empty.');return $rows;
    }
    private static function document(string $bytes,array $c,string $format,?int $worksheet,bool $inspect,bool $strict=false, int $strictWidth=4): array {
        if(strlen($bytes)>min((int)$c['s']->roster_max_bytes,1048576))self::fail('Roster exceeds the file size limit.');
        if(in_array($format,['csv','tsv','txt'],true)&&$worksheet===null){
            try {$bytes=DelimitedSpreadsheet::text($bytes);}catch(\InvalidArgumentException $e){self::fail($e->getMessage());}
            return ['rows'=>self::rows($bytes,$c,$strict,$strictWidth,DelimitedSpreadsheet::delimiter($bytes,$format)),'worksheets'=>[],'worksheet'=>null];
        }
        if(!in_array($format,['xlsx','ods'],true))self::fail('Invalid roster format or worksheet selection.');
        $document=$format==='ods'?OdsRoster::read($bytes,$worksheet,$inspect,$strict,$strictWidth):XlsxRoster::read($bytes,$worksheet,$inspect,$strict,$strictWidth);
        foreach($document['rows'] as $row)foreach($row['cells'] as $cell)if(mb_strlen($cell)>255||preg_match('/[\x00-\x1f\x7f]/u',$cell)||preg_match('/^[=@-]|^\+(?![0-9(). -]+$)/u',$cell))self::fail('Row '.$row['line'].': unsafe or overlong cell.');
        return $document;
    }
    public static function inspect(UploadedFile $file,array $c,?int $worksheet=null): array {
        $document=self::document(self::bytes($file,$c),$c,strtolower($file->getClientOriginalExtension()),$worksheet,true);$rows=$document['rows'];
        return ['sample'=>array_slice(array_column($rows,'cells'),0,4),'width'=>count($rows[0]['cells']??[]),'worksheets'=>$document['worksheets'],'worksheet'=>$document['worksheet']];
    }
    public const TEMPLATE_COLUMNS = ['FULL NAME','ACTIVE EMAIL ADDRESS','ROLE','ACTIVE MOBILE NUMBER'];
    private const HEADER_ALIASES = [['full_name'],['email','active_email_address'],['participant_role','role'],['contact_number','active_mobile_number']];
    public const DETAIL_COLUMNS = ['EDUCATION LEVEL','PROGRAM / STRAND','YEAR LEVEL','OTHER ROLE DETAILS'];
    private static function strictMembers(string $bytes,array $c,?array $mapping,string $format,?int $worksheet,bool $structured,bool $requireExtended=false): array {
        if($mapping!==null)self::fail('Use the standard roster template with its original header row. Column mapping is no longer needed.');
        $rows=self::document($bytes,$c,$format,$worksheet,false,true,$structured?8:4)['rows'];
        $extended=$structured && array_slice(array_pad($rows[0]['cells']??[],8,''),4,4)===self::DETAIL_COLUMNS;
        $head=array_pad($rows[0]['cells']??[],4,'');
        foreach(self::TEMPLATE_COLUMNS as $i=>$field){
            if(!in_array(str_replace(' ','_',mb_strtolower(trim($head[$i]))),self::HEADER_ALIASES[$i],true))self::fail('Column '.chr(65+$i).': '.$field.' is required. Keep the template headers in their original order.');
        }
        if ($requireExtended && !$extended) self::fail('Download the current eight-column roster template. Keep all eight headers, including the education and role details columns.');
        array_shift($rows);$members=[];$emails=[];$max=min(500,(int)$c['s']->roster_max_rows,(int)($c['s']->maximum_bulk_size??500));
        foreach($rows as $row){
            [$name,$email,$role,$phone]=array_pad($row['cells'],4,'');$line=$row['line'];
            if($name===''&&$email===''&&$role===''&&$phone===''&&(!$extended||!array_filter(array_slice($row['cells'],4,4),fn($v)=>$v!=='')))continue;
            if($name==='')self::fail("Row $line: Full name is required when any attendee detail is filled.");
            if(mb_strlen($name)>255||preg_match('/^[=+@-]|[\x00-\x1f\x7f]/u',$name))self::fail("Row $line: enter a valid full name.");
            if($email==='')self::fail("Row $line: {$name}'s email must be filled.");
            if(mb_strlen($email)>254||!filter_var($email,FILTER_VALIDATE_EMAIL)||preg_match('/^[=+@-]/',$email))self::fail("Row $line: {$name}'s email is invalid.");
            $email=RegistrationEmailVerification::normalize($email);
            if(isset($emails[$email]))self::fail("Row $line: {$name}'s email is already used on row ".$emails[$email].'. Use a unique personal email.');$emails[$email]=$line;
            if($role==='')self::fail("Row $line: {$name}'s role must be filled.");
            $role=mb_strtolower($role);if(!in_array($role,['student','faculty','professional','other'],true))self::fail("Row $line: {$name}'s role must be Student, Faculty, Professional or Other.");
            if($phone==='')self::fail("Row $line: {$name}'s contact number must be filled.");
            if(!WorkflowInput::contactNumber($phone))self::fail("Row $line: {$name}'s contact number is invalid.");
            $detail=$extended?($row['cells'][7]??''):'';
            $fields=$extended?ParticipantDetails::normalize(['role'=>$role,'role_detail'=>$detail,'education_level'=>$row['cells'][4]??'','program'=>$row['cells'][5]??'','year_level'=>$row['cells'][6]??''],true,'roster',"Row $line: "):[];
            $members[]=['full_name'=>$name,'email'=>$email,'contact_number'=>$phone,'role'=>$role,'role_detail'=>$detail?:null]+$fields;
            if(count($members)>$max)self::fail("Roster exceeds $max participants.");
        }
        if(count($members)===0)self::fail('The roster has no attendees. Add the attendee details and upload again.');
        if(count($members)===1 && (int)$c['s']->minimum_bulk_size>=2)self::fail('Only one attendee was found. Please use Individual Registration instead.');
        if(count($members)<(int)$c['s']->minimum_bulk_size)self::fail('Roster does not meet the minimum group size.');return $members;
    }
    public static function parseBytes(string $bytes,array $c,?array $mapping=null,string $format='csv',?int $worksheet=null,bool $requireEmails=true,bool $structured=true,bool $requireExtended=false): array {
        if($requireEmails)return self::strictMembers($bytes,$c,$mapping,$format,$worksheet,$structured,$requireExtended);
        $rows=self::document($bytes,$c,$format,$worksheet,false)['rows'];$width=count($rows[0]['cells']);
        if($mapping===null){
            $head=array_map(fn($v)=>str_replace(' ','_',mb_strtolower($v)),$rows[0]['cells']);
            $head=array_map(fn($v)=>match($v){'name'=>'full_name','active_email_address'=>'email','role'=>'participant_role','active_mobile_number'=>'contact_number',default=>$v},$head);
            if(count(array_unique($head))!==count($head)||array_diff($head,self::FIELDS))self::fail('Unrecognized columns. Use Map columns to confirm the roster layout.');
            $mapping=['header'=>true,'columns'=>array_flip($head)];
        }
        $columns=$mapping['columns']??null;$header=$mapping['header']??null;
        if(!is_bool($header)||!is_array($columns)||array_diff(array_keys($columns),self::FIELDS))self::fail('Invalid column mapping.');
        foreach($columns as $index)if(!is_int($index)||$index<0||$index>=$width)self::fail('Choose valid column numbers.');
        if(count(array_unique($columns))!==count($columns)|| (isset($columns['full_name']) ? (isset($columns['first_name'])||isset($columns['middle_initial'])||isset($columns['last_name'])||isset($columns['suffix'])) : (!isset($columns['first_name'],$columns['last_name']))) || (isset($columns['participant_role'])&&isset($columns['year_level_or_role'])))self::fail('Map either full name or first and last names, and use each column only once.');
        if($requireEmails&&!isset($columns['email']))self::fail('Map the email column. Each attendee needs their own email address.');
        if($header)array_shift($rows);
        $members=[];$emails=[];$max=min(500,(int)$c['s']->roster_max_rows,(int)($c['s']->maximum_bulk_size??500));
        foreach($rows as $row){$line=$row['line'];$cells=$row['cells'];$r=[];foreach($columns as $field=>$index)$r[$field]=$cells[$index];
            if(!isset($columns['full_name'])&&(($r['first_name']??'')===''||($r['last_name']??'')===''))self::fail("Row $line: first and last names are required.");
            $name=$r['full_name']??implode(' ',array_filter([$r['first_name']??'',$r['middle_initial']??'',$r['last_name']??'',$r['suffix']??''],fn($v)=>$v!==''));
            $email=$r['email']??'';$phone=$r['contact_number']??'';$detail=null;$role=mb_strtolower($r['participant_role']??$r['year_level_or_role']??'');$role=in_array($role,['','unspecified','unknown'],true)?'unknown':$role;
            if($name===''||mb_strlen($name)>255||preg_match('/^[=+@-]|[\x00-\x1f\x7f]/u',$name))self::fail("Row $line: enter a valid name (no formulas).");
            if($requireEmails&&$email==='')self::fail("Row $line: enter the attendee's email address.");
            if($email!==''&&(mb_strlen($email)>($requireEmails?254:255)||!filter_var($email,FILTER_VALIDATE_EMAIL)||preg_match('/^[=+@-]/',$email)))self::fail("Row $line: invalid email.");
            if($requireEmails){$email=RegistrationEmailVerification::normalize($email);if(isset($emails[$email]))self::fail("Row $line: email is already used by another attendee in this roster.");$emails[$email]=true;}
            if($phone!==''&&(!WorkflowInput::contactNumber($phone)))self::fail("Row $line: invalid contact number.");
            if(!in_array($role,['student','faculty','professional','other','unknown'],true)) {if(isset($columns['year_level_or_role'])){$detail=$r['year_level_or_role'];$role='unknown';}else self::fail("Row $line: invalid participant role.");}
            $members[]=['full_name'=>$name,'email'=>$email?:null,'contact_number'=>$phone?:null,'role'=>$role,'role_detail'=>$detail];if(count($members)>$max)self::fail("Roster exceeds $max participants.");
        }
        if(count($members)===0)self::fail('The roster has no attendees. Add the attendee details and upload again.');
        if(count($members)===1 && (int)$c['s']->minimum_bulk_size>=2)self::fail('Only one attendee was found. Please use Individual Registration instead.');
        if(count($members)<(int)$c['s']->minimum_bulk_size)self::fail('Roster does not meet the minimum group size.');return $members;
    }
    public static function assertAvailableEmails(array $members,int $edition): void {
        $emails=array_map(fn($m)=>RegistrationEmailVerification::normalize($m['email']),$members);
        $existing=\Illuminate\Support\Facades\DB::table('participants as p')
            ->join('registrations as r','r.id','=','p.registration_id')
            ->where('r.congress_edition_id',$edition)->whereIn('r.status',['pending','on_hold','approved'])
            ->where('p.status','active')->whereIn(\Illuminate\Support\Facades\DB::raw('lower(btrim(p.email))'),$emails)
            ->selectRaw('lower(btrim(p.email)) AS normalized_email')->pluck('normalized_email')->all();
        $conflicts=array_values(array_filter($members,fn($m)=>in_array(RegistrationEmailVerification::normalize($m['email']),$existing,true)));
        if($conflicts) self::fail('The following roster email addresses cannot be registered again: '.implode(', ',array_column($conflicts,'full_name')).'. Ask those participants to check their registration or contact the organizer.');
    }
    public static function duplicateNames(iterable $members): array {
        $groups=[];
        foreach($members as $member){$name=is_array($member)?$member['full_name']:$member->full_name;$groups[IndividualRegistration::normalize($name)][]=$name;}
        return array_values(array_map(fn($names)=>['name'=>$names[0],'count'=>count($names)],array_filter($groups,fn($names)=>count($names)>1)));
    }
    public static function faculty(array $members,mixed $declared): ?int {
        $roles=array_column($members,'role');$identified=count(array_filter($roles,fn($r)=>$r==='faculty'));
        if($declared!==null){$count=(int)$declared;if($count<$identified||$count>$identified+count(array_filter($roles,fn($r)=>$r==='unknown')))self::fail('Faculty count conflicts with the roster roles.');return $count;}
        return in_array('unknown',$roles,true)?null:$identified;
    }
    public static function quote(array $c,int $count): array {
        $s=$c['s'];$fee=(int)$c['fee'];$early=$c['early'];$free=0;
        if ($fee===0) return ['fee'=>0,'free'=>$count,'due'=>0,'early'=>$early];
        if($c['kind']==='bulk'&&$s->bulk_promo_enabled){$threshold=(int)$s->promo_paid_slots+($s->promo_basis==='paying_slots'?(int)$s->promo_free_slots:0);$discount=intdiv($count,$threshold)*(int)$s->promo_free_slots;
            if(!$early||$s->early_bird_bulk_promo_stackable)$free=$discount;
            elseif(($count-$discount)*(int)$s->regular_fee_centavos<$count*$fee){$free=$discount;$fee=(int)$s->regular_fee_centavos;$early=false;}}
        return ['fee'=>$fee,'free'=>$free,'due'=>($count-$free)*$fee,'early'=>$early];
    }
}
