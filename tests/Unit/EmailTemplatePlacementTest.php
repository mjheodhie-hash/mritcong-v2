<?php

use App\Services\EmailTemplateContent;

it('places generated email content inside a message and preserves it for legacy templates', function () {
    $data=['body'=>"Dear {{recipient_name}},\n\n{{required_message}}\n\nSincerely, Organizing Committee",'sender'=>'Congress','color'=>'#032902','header'=>'','footer'=>''];
    $values=['recipient_name'=>'<Sample>'];
    $rendered=EmailTemplateContent::render('certificate_issued','Certificate',$data,$values,'Private reference: TEST ONLY');
    expect($rendered['body'])->toStartWith('Dear <Sample>')->and(substr_count($rendered['body'],'Private reference: TEST ONLY'))->toBe(1)->and($rendered['html'])->toContain('&lt;Sample&gt;')->and(substr_count($rendered['html'],'Private reference: TEST ONLY'))->toBe(1);
    $data['body']='Thank you.';
    expect(EmailTemplateContent::render('certificate_issued','Certificate',$data,$values,'Private reference: TEST ONLY')['body'])->toStartWith('Private reference: TEST ONLY');
});
