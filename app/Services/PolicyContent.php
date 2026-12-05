<?php

namespace App\Services;

use InvalidArgumentException;

/** Versioned, bounded rich-text tree; never stores executable HTML. */
final class PolicyContent
{
    public const PREFIX = "MRITCONG-RICH-V1\n";
    private const TAGS = ['p','h2','h3','strong','em','u','ul','ol','li','a','br','div'];

    public static function normalize(string $content): string
    {
        if (!str_starts_with($content,self::PREFIX)) return $content;
        [$nodes,$text] = self::decode($content);
        if (mb_strlen(trim($text)) < 100) throw new InvalidArgumentException('Enter at least 100 characters of policy text.');
        if (preg_match('/\[(?:CONFIRM|INSERT|TODO|TBD)[^\]]*\]/i',$text)) throw new InvalidArgumentException('Remove unresolved placeholders.');
        return self::PREFIX.json_encode($nodes, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    }

    public static function normalizeDraft(string $content): string
    {
        if (str_contains($content,"\0")) throw new InvalidArgumentException('Invalid policy text.');
        if (!str_starts_with($content,self::PREFIX)) return $content;
        [$nodes]=self::decode($content);
        return self::PREFIX.json_encode($nodes, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    }

    public static function normalizeEmail(string $content): string
    {
        if (!str_starts_with($content,self::PREFIX)) {
            if (mb_strlen($content)>5000 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$content)) throw new InvalidArgumentException('Invalid email instructions.');
            return $content;
        }
        [$nodes,$text]=self::decode($content);
        if (mb_strlen($text)>5000 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$text)) throw new InvalidArgumentException('Invalid email instructions.');
        return self::PREFIX.json_encode($nodes,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    }

    public static function plainEmail(string $content, ?callable $replace=null): string
    {
        $replace ??= static fn(string $s)=>$s;
        if (!str_starts_with($content,self::PREFIX)) return $replace($content);
        [$nodes]=self::decode($content);
        $walk=static function(array $nodes) use (&$walk,$replace): string {
            $out='';
            foreach ($nodes as $node) {
                if (is_string($node)) { $out.=$replace($node); continue; }
                $out.=$walk($node['children']);
                if ($node['tag']==='a') $out.=' ('.$node['href'].')';
                if (in_array($node['tag'],['p','h2','h3','li','br','div'],true)) $out.="\n";
            }
            return $out;
        };
        return $walk($nodes);
    }

    public static function emailHtml(string $content, callable $replace): string
    {
        if (!str_starts_with($content,self::PREFIX)) return nl2br(htmlspecialchars($replace($content),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'));
        [$nodes]=self::decode($content);
        return self::render($nodes,$replace);
    }

    private static function decode(string $content): array
    {
        if (strlen($content)>80000) throw new InvalidArgumentException('Policy is too large.');
        $nodes=json_decode(substr($content,strlen(self::PREFIX)),true,24,JSON_THROW_ON_ERROR);
        $count=0; $text='';
        $nodes=self::validateNodes($nodes,0,$count,$text);
        return [$nodes,$text];
    }

    private static function validateNodes(mixed $nodes,int $depth,int &$count,string &$text): array
    {
        if (!is_array($nodes)||!array_is_list($nodes)||$depth>12) throw new InvalidArgumentException('Invalid policy formatting.');
        $result=[];
        foreach($nodes as $node){
            if(++$count>2000) throw new InvalidArgumentException('Too many formatting elements.');
            if(is_string($node)){
                if(str_contains($node,"\0")) throw new InvalidArgumentException('Invalid policy text.');
                $text.=$node; $result[]=$node; continue;
            }
            if(!is_array($node)||!is_string($node['tag']??null)||!in_array($node['tag'],self::TAGS,true)) throw new InvalidArgumentException('Unsupported policy formatting.');
            $tag=$node['tag'];
            if(array_diff(array_keys($node),$tag==='a'?['tag','children','href']:(in_array($tag,['p','h2','h3','div','li'],true)?['tag','children','align']:['tag','children']))) throw new InvalidArgumentException('Unsupported formatting attributes.');
            $out=['tag'=>$tag,'children'=>self::validateNodes($node['children']??null,$depth+1,$count,$text)];
            if(array_key_exists('align',$node)){
                if(!in_array($node['align'],['left','center','right','justify'],true)) throw new InvalidArgumentException('Invalid text alignment.');
                $out['align']=$node['align'];
            }
            if($tag==='br'&&$out['children']) throw new InvalidArgumentException('Invalid line break.');
            if($tag==='a'){
                $href=$node['href']??null;
                if(!is_string($href)||strlen($href)>2048||!preg_match('~\Ahttps?://[^\s\\\\]+\z~iD',$href)||!filter_var($href,FILTER_VALIDATE_URL)||!parse_url($href,PHP_URL_HOST)||parse_url($href,PHP_URL_USER)!==null||parse_url($href,PHP_URL_PASS)!==null) throw new InvalidArgumentException('Only valid HTTP or HTTPS links are allowed.');
                $out['href']=$href;
            }
            $result[]=$out;
        }
        return $result;
    }

    public static function html(string $content): string
    {
        // Legacy content is always escaped, exactly as before.
        if(!str_starts_with($content,self::PREFIX)) return htmlspecialchars($content, ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        try { [$nodes]=self::decode($content); return self::render($nodes); }
        catch (\Throwable) { return htmlspecialchars($content,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
    }

    private static function render(array $nodes, ?callable $replace=null): string
    {
        $out='';
        foreach($nodes as $node){
            if(is_string($node)){ $out.=htmlspecialchars($replace ? $replace($node) : $node,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); continue; }
            $tag=$node['tag'];
            if($tag==='br'){ $out.='<br>'; continue; }
            $attr=$tag==='a'?' href="'.htmlspecialchars($node['href'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'" rel="noopener noreferrer"':'';
            if(isset($node['align'])) $attr.=' style="text-align:'.$node['align'].'"';
            $out.='<'.$tag.$attr.'>'.self::render($node['children'],$replace).'</'.$tag.'>';
        }
        return $out;
    }
}
