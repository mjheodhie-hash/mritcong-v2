<?php
namespace App\Services;

/** Decode plain spreadsheet exports without guessing legacy encodings or evaluating formulas. */
final class DelimitedSpreadsheet
{
    public static function text(string $bytes): string
    {
        if(strlen($bytes)>1048576)throw new \InvalidArgumentException('Spreadsheet exceeds 1 MB.');
        if(str_starts_with($bytes,"\xff\xfe\x00\x00")||str_starts_with($bytes,"\x00\x00\xfe\xff"))throw new \InvalidArgumentException('Save the spreadsheet as UTF-8 or UTF-16 text.');
        if(str_starts_with($bytes,"\xff\xfe")||str_starts_with($bytes,"\xfe\xff")){
            $encoding=str_starts_with($bytes,"\xff\xfe")?'UTF-16LE':'UTF-16BE';
            $converted=@iconv($encoding,'UTF-8',substr($bytes,2));
            if($converted===false)throw new \InvalidArgumentException('Spreadsheet has invalid UTF-16 text.');
            $bytes=$converted;
        }elseif(str_starts_with($bytes,"\xef\xbb\xbf"))$bytes=substr($bytes,3);
        if(strlen($bytes)>1048576||!preg_match('//u',$bytes)||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/',$bytes))throw new \InvalidArgumentException('Use plain UTF-8 or UTF-16 spreadsheet text, up to 1 MB.');
        return $bytes;
    }
    public static function delimiter(string $text,string $format): string
    {
        if(in_array($format,['tsv','txt'],true))return "\t";
        // Choose once from the first nonblank row. Quoted delimiters are not counted.
        foreach(preg_split('/\r\n|\n|\r/',$text) as $line){
            if(trim($line)==='')continue;
            $comma=count(str_getcsv($line,',','"',''));$semi=count(str_getcsv($line,';','"',''));
            return $semi>$comma?';':',';
        }
        return ',';
    }
}
