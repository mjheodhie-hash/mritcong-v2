<?php
namespace App\Services;

use Illuminate\Validation\ValidationException;

/** Published registration-level questions; original labels and answers are saved together. */
final class RegistrationQuestions
{
    private static function fail(string $message): never {throw ValidationException::withMessages(['additional_answers'=>$message]);}
    public static function normalize(mixed $raw): array {
        if ($raw===null || $raw===[]) return [];
        if (!is_array($raw) || !array_is_list($raw) || count($raw)>15) self::fail('Add up to 15 extra registration questions.');
        $out=[];
        foreach ($raw as $f) {
            if (!is_array($f) || !is_string($f['label']??null) || trim($f['label'])==='' || mb_strlen($f['label'])>150 || !in_array($f['scope']??null,['individual','bulk','competition'],true) || !in_array($f['type']??null,['short_text','long_text','dropdown','radio','checkboxes'],true) || !in_array($f['required']??null,[true,false,0,1,'0','1'],true)) self::fail('Enter a question, registration type and answer type.');
            $placeholder=$f['placeholder']??'';if(!is_string($placeholder)||mb_strlen($placeholder)>150)self::fail('Use an example of up to 150 characters.');
            $options=$f['options']??[];
            if(in_array($f['type'],['dropdown','radio','checkboxes'],true)) {
                if(!is_array($options)||!array_is_list($options)||count($options)<2||count($options)>20)self::fail('Enter 2 to 20 choices.');
                foreach($options as &$option){if(!is_string($option)||trim($option)===''||mb_strlen($option)>150)self::fail('Enter non-empty choices of up to 150 characters.');$option=trim($option);}unset($option);
                if(count(array_unique($options))!==count($options))self::fail('Answer choices must be different.');
            }else $options=[];
            $out[]=['label'=>trim($f['label']),'scope'=>$f['scope'],'type'=>$f['type'],'required'=>(bool)$f['required'],'placeholder'=>trim($placeholder),'options'=>$options];
        }
        return $out;
    }
    public static function forScope(mixed $raw,string $scope): ?array {
        try {if(is_string($raw))$raw=json_decode($raw,true,512,JSON_THROW_ON_ERROR);$all=self::normalize($raw);}
        catch (\JsonException|ValidationException) {return null;}
        return array_values(array_filter($all,fn($f)=>$f['scope']===$scope));
    }
    public static function snapshot(array $questions,mixed $answers): array {
        if($answers===null)$answers=[];
        if(!is_array($answers)||count($answers)>count($questions))self::fail('Review the additional registration questions.');
        $out=[];$keys=[];
        foreach($questions as $i=>$q){
            $key='q'.$i;$keys[]=$key;$a=$answers[$key]??null;
            if($a===''||$a===[])$a=null;
            if($a===null){if($q['required'])self::fail('Answer: '.$q['label']);}
            elseif($q['type']==='checkboxes'){
                if(!is_array($a)||!array_is_list($a)||count($a)>count($q['options']))self::fail('Choose listed answers for: '.$q['label']);
                foreach($a as $choice)if(!is_string($choice)||!in_array($choice,$q['options'],true))self::fail('Choose listed answers for: '.$q['label']);
                if(count(array_unique($a))!==count($a))self::fail('Choose each answer only once.');
            }else{
                if(!is_string($a))self::fail('Enter a valid answer for: '.$q['label']);$a=trim($a);
                if($a===''){if($q['required'])self::fail('Answer: '.$q['label']);$a=null;}
                elseif(in_array($q['type'],['dropdown','radio'],true)){if(!in_array($a,$q['options'],true))self::fail('Choose a listed answer for: '.$q['label']);}
                elseif(mb_strlen($a)>($q['type']==='short_text'?255:2000))self::fail('Answer is too long: '.$q['label']);
            }
            $out[]=['label'=>$q['label'],'type'=>$q['type'],'answer'=>$a];
        }
        if(array_diff(array_keys($answers),$keys))self::fail('The registration questions changed. Reload and try again.');
        return $out;
    }
}
