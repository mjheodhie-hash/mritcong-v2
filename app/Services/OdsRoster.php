<?php
namespace App\Services;

use DOMDocument;
use DOMXPath;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/** Plain OpenDocument spreadsheets only. Bounded ZIP/XML, no formulas or external references. */
final class OdsRoster
{
    private const OFFICE='urn:oasis:names:tc:opendocument:xmlns:office:1.0';
    private const TABLE='urn:oasis:names:tc:opendocument:xmlns:table:1.0';
    private static function fail(string $message): never {throw ValidationException::withMessages(['roster'=>$message]);}
    private static function repeat(string $n,int $limit): int {
        if($n==='')return 1;
        if(!preg_match('/\A[1-9][0-9]{0,6}\z/D',$n)||(int)$n>$limit)self::fail('Invalid ODS row or column repeat count.');
        return (int)$n;
    }
    public static function read(string $bytes,?int $selected,bool $inspect,bool $strict=false,int $strictWidth=4): array
    {
        if(!class_exists(ZipArchive::class)||!class_exists(DOMDocument::class)||!str_starts_with($bytes,"PK\x03\x04")||strlen($bytes)>1048576)self::fail('Upload a genuine plain ODS spreadsheet, up to 1 MB.');
        $tmp=tempnam(sys_get_temp_dir(),'mrit-ods-');if($tmp===false)self::fail('Could not read spreadsheet.');
        $zip=new ZipArchive();$opened=false;$parts=[];$seen=[];$total=0;
        try {
            if(file_put_contents($tmp,$bytes)!==strlen($bytes)||$zip->open($tmp,ZipArchive::CHECKCONS|ZipArchive::RDONLY)!==true)self::fail('Malformed or encrypted ODS spreadsheet.');
            $opened=true;if($zip->numFiles>100)self::fail('Spreadsheet contains too many archive entries.');
            for($i=0;$i<$zip->numFiles;$i++){
                $e=$zip->statIndex($i);if(!$e)self::fail('Invalid archive entry.');$name=$e['name'];$key=strtolower($name);
                if(isset($seen[$key])||!preg_match('~\A(?:mimetype|content\.xml|styles\.xml|meta\.xml|settings\.xml|manifest\.rdf|META-INF/(?:manifest\.xml)?|Thumbnails/(?:thumbnail\.png)?|Configurations2/(?:[A-Za-z0-9_-]+/)?)\z~D',$name)||($e['encryption_method']??0)!==0||!in_array($e['comp_method'],[0,8],true))self::fail('ODS contains unsupported, encrypted or active content. Use a plain spreadsheet.');
                $seen[$key]=true;$total+=$e['size'];
                if($e['size']>4*1024*1024||$total>12*1024*1024||($e['size']>65536&&$e['size']>max(1,$e['comp_size'])*200))self::fail('Spreadsheet exceeds safe decompression limits.');
                if(str_ends_with($name,'/'))continue;
                $data=$zip->getFromIndex($i,$e['size']+1);if($data===false||strlen($data)!==$e['size'])self::fail('Unreadable spreadsheet archive entry.');
                if($name==='mimetype'||str_ends_with($name,'.xml')||str_ends_with($name,'.rdf')){
                    if(!mb_check_encoding($data,'UTF-8')||str_contains($data,"\0")||preg_match('/<!\s*(?:DOCTYPE|ENTITY)/i',$data))self::fail('Unsafe ODS XML.');
                    $parts[$name]=$data;
                }
            }
        }finally{if($opened)$zip->close();@unlink($tmp);}
        if(($parts['mimetype']??'')!=='application/vnd.oasis.opendocument.spreadsheet'||!isset($parts['content.xml'],$parts['META-INF/manifest.xml']))self::fail('Not a standard ODS spreadsheet.');
        $doc=new DOMDocument();$doc->resolveExternals=false;$doc->substituteEntities=false;
        if(!@$doc->loadXML($parts['content.xml'],LIBXML_NONET|LIBXML_COMPACT)||$doc->doctype||$doc->documentElement?->namespaceURI!==self::OFFICE||$doc->documentElement?->localName!=='document-content')self::fail('Malformed ODS spreadsheet XML.');
        $xp=new DOMXPath($doc);$xp->registerNamespace('o',self::OFFICE);$xp->registerNamespace('t',self::TABLE);$xp->registerNamespace('x','http://www.w3.org/1999/xlink');$xp->registerNamespace('text','urn:oasis:names:tc:opendocument:xmlns:text:1.0');
        if($xp->query('//@t:formula | //@x:href | //o:scripts | //o:script | //t:table-source | //t:covered-table-cell | //@t:number-columns-spanned | //@t:number-rows-spanned | //*[local-name()="event-listener" or local-name()="object" or local-name()="object-ole" or local-name()="image"]')->length)self::fail('Formulas, links, merged cells and embedded content are not permitted. Paste values into a plain spreadsheet.');
        $tables=$xp->query('/o:document-content/o:body/o:spreadsheet/t:table');$sheets=[];$paths=[];
        if(!$tables->length||$tables->length>20)self::fail('Use 1–20 worksheets.');
        foreach($tables as $id=>$table){$name=$table->getAttributeNS(self::TABLE,'name');if($name===''||mb_strlen($name)>100||preg_match('/[\x00-\x1f\x7f]/u',$name))self::fail('Invalid worksheet name.');$sheets[]=['id'=>$id,'name'=>$name];$paths[$id]=$table;}
        if($selected===null){$selected=0;$found=false;foreach($sheets as $sheet)if(strcasecmp($sheet['name'],'Participants')===0){$selected=$sheet['id'];$found=true;break;}if(!$inspect&&count($sheets)>1&&(!$strict||!$found))self::fail('Use the Participants worksheet in the provided template.');}
        if(!isset($paths[$selected]))self::fail('Choose a valid roster worksheet.');
        $rows=[];$width=0;$line=0;$cellCount=0;
        foreach($xp->query('./t:table-row | ./t:table-header-rows/t:table-row | ./t:table-rows/t:table-row',$paths[$selected]) as $row){
            $repeats=self::repeat($row->getAttributeNS(self::TABLE,'number-rows-repeated'),1048576);$cells=[];$col=0;
            foreach($xp->query('./t:table-cell',$row) as $cell){
                if(++$cellCount>30000)self::fail('Selected worksheet is too large.');
                $count=self::repeat($cell->getAttributeNS(self::TABLE,'number-columns-repeated'),16384);
                $type=$cell->getAttributeNS(self::OFFICE,'value-type');$value='';
                if($type==='float'){$value=$cell->getAttributeNS(self::OFFICE,'value');if(!preg_match('/\A[0-9]+(?:\.[0-9]+)?\z/D',$value)&&(!$strict||$col<$strictWidth))self::fail('Format roster values as text.');}
                elseif(in_array($type,['','string'],true)){$paragraphs=$xp->query('./text:p',$cell);$texts=[];foreach($paragraphs as $p){if($xp->query('.//text:s | .//text:tab | .//text:line-break',$p)->length)self::fail('Use plain text cells without special spacing.');$texts[]=$p->textContent;}$value=$paragraphs->length?implode("\n",$texts):$cell->getAttributeNS(self::OFFICE,'string-value');}
                elseif(!$strict||$col<$strictWidth)self::fail('Row '.($line+1).': use text or ordinary numbers for roster values.');
                $value=trim($value);
                if($value!==''&&(!$strict||$col<$strictWidth)){
                    if(mb_strlen($value)>255||preg_match('/[\x00-\x1f\x7f]/u',$value)||preg_match('/^[=@-]|^\+(?![0-9(). -]+$)/u',$value))self::fail('Row '.($line+1).': unsafe or overlong cell.');
                    $end=$strict?min($col+$count,$strictWidth):$col+$count;if($end>30)self::fail('Roster exceeds 30 columns.');
                    for($j=$col;$j<$end;$j++)$cells[$j]=$value;
                }
                $col+=$count;if($col>16384)self::fail('Too many worksheet columns.');
            }
            if($strict&&$strictWidth===8&&!$rows&&$cells){if(!array_intersect_key($cells,array_fill(0,4,true))){$cells=[];}else{$headers=array_map(fn($i)=>$cells[$i]??'',range(4,7));if($headers!==BulkRoster::DETAIL_COLUMNS){$strictWidth=4;$cells=array_intersect_key($cells,array_fill(0,4,true));}}}
            if($cells){if(count($rows)+$repeats>501)self::fail('Roster exceeds 500 participants plus one header.');$width=max($width,max(array_keys($cells))+1);for($i=1;$i<=$repeats;$i++)$rows[]=['line'=>$line+$i,'cells'=>$cells];}
            $line+=$repeats;if($line>1048576)self::fail('Too many worksheet rows.');
        }
        if(!$rows&&!$inspect)self::fail('Selected roster worksheet is empty.');
        foreach($rows as &$r){$cells=array_fill(0,$width,'');foreach($r['cells'] as $col=>$value)$cells[$col]=$value;$r['cells']=$cells;}unset($r);
        return ['rows'=>$rows,'worksheets'=>$sheets,'worksheet'=>$selected];
    }
}
