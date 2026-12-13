<?php
use App\Services\BrevoSendBudget;

test('Brevo budget persists across instances and expires reservations after 24 hours',function(){
    $dir=sys_get_temp_dir().'/mrit-budget-'.bin2hex(random_bytes(8));
    try{
        $budget=new BrevoSendBudget($dir,2);$now=200000;
        expect($budget->available($now))->toBeTrue()->and($budget->reserve($now))->toBeTrue();
        expect((new BrevoSendBudget($dir,2))->reserve($now+1))->toBeTrue();
        expect($budget->available($now+2))->toBeFalse()->and($budget->reserve($now+2))->toBeFalse();
        expect($budget->reserve($now+86400))->toBeTrue()->and($budget->available($now+86400))->toBeFalse();
        expect($budget->available($now+86401))->toBeTrue();
        file_put_contents($dir.'/attempts.json','invalid');
        expect(fn()=>$budget->available($now+86401))->toThrow(\JsonException::class);
        expect(fn()=>$budget->reserve($now+86401))->toThrow(\JsonException::class);
        expect(file_get_contents($dir.'/attempts.json'))->toBe('invalid');
    }finally{foreach(glob($dir.'/*')?:[] as $file)@unlink($file);@rmdir($dir);}
});
