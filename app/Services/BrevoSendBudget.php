<?php
namespace App\Services;

/** Conservative single-volume rolling budget. No recipient, subject or credentials are stored. */
final class BrevoSendBudget
{
    public const WINDOW = 86400;

    public function __construct(private readonly string $directory, private readonly int $limit = 300)
    {
        if ($limit < 1 || $limit > 300) throw new \InvalidArgumentException('Invalid daily send limit.');
    }

    public static function operational(): self
    {
        $raw = (string)config('mail.operational.daily_attempt_limit',300);
        if (!preg_match('/\A[1-9][0-9]{0,2}\z/D',$raw)) throw new \RuntimeException('Invalid email send limit.');
        return new self(storage_path('app/private/.mail-budget'),(int)$raw);
    }

    public function available(int $now): bool {return $this->check($now,false);}
    public function reserve(int $now): bool {return $this->check($now,true);}

    private function check(int $now,bool $reserve): bool
    {
        if ($now < 1) throw new \RuntimeException('Invalid email budget clock.');
        if (!is_dir($this->directory) && !@mkdir($this->directory,0700,true) && !is_dir($this->directory)) throw new \RuntimeException('Email budget unavailable.');
        $lock=@fopen($this->directory.'/budget.lock','c+b');
        if (!$lock) throw new \RuntimeException('Email budget unavailable.');
        $tmp=null;
        try {
            if (!flock($lock,LOCK_EX)) throw new \RuntimeException('Email budget unavailable.');
            $file=$this->directory.'/attempts.json';
            $timestamps=[];
            if (file_exists($file)) {
                $raw=@file_get_contents($file,false,null,0,32769);
                if (!is_string($raw) || strlen($raw)>32768) throw new \RuntimeException('Email budget unavailable.');
                $timestamps=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
                if (!is_array($timestamps) || !array_is_list($timestamps) || count($timestamps)>300) throw new \RuntimeException('Email budget unavailable.');
                foreach($timestamps as $timestamp) if(!is_int($timestamp)||$timestamp<1||$timestamp>$now) throw new \RuntimeException('Email budget unavailable.');
            }
            $timestamps=array_values(array_filter($timestamps,fn($timestamp)=>$timestamp>$now-self::WINDOW));
            if(count($timestamps)>=$this->limit)return false;
            if(!$reserve)return true;
            $timestamps[]=$now;
            // Commit before contacting Brevo. Ambiguous requests consume a slot; no automatic refund.
            $tmp=@tempnam($this->directory,'attempts-');
            if(!$tmp || realpath(dirname($tmp))!==realpath($this->directory))throw new \RuntimeException('Email budget unavailable.');
            $data=json_encode($timestamps,JSON_THROW_ON_ERROR);
            if(@file_put_contents($tmp,$data)!==strlen($data)||!@chmod($tmp,0600)||!@rename($tmp,$file))throw new \RuntimeException('Email budget unavailable.');
            $tmp=null;
            return true;
        } finally {
            if($tmp!==null&&is_file($tmp))@unlink($tmp);
            flock($lock,LOCK_UN);fclose($lock);
        }
    }
}
