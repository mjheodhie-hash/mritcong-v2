<?php

use App\Services\EmailPresentation;

return [
    'plain email escapes title and body' => [static function (): bool {
        $html = EmailPresentation::plain('<img onerror=x>', "<script>x</script>\nLine two & more");
        return str_contains($html, '&lt;img onerror=x&gt;') && str_contains($html, '&lt;script&gt;x&lt;/script&gt;') && !str_contains($html, '<script>') && str_contains($html, "<br") && str_contains($html, 'Line two &amp; more');
    }],
    'plain email includes responsive frame and no remote assets' => [static function (): bool {
        $html=EmailPresentation::plain('Verify your email','TEST ONLY code');
        return str_contains($html, 'max-width:600px') && str_contains($html, 'name="viewport"') && str_contains($html, 'MRITCONG') && !str_contains($html,'<img') && !str_contains($html,'<a ');
    }],
    'configured header and logo remain escaped and color preserved' => [static function (): bool {
        $html=EmailPresentation::frame('Congress & host','#234567','<strong>Test</strong>','https://example.invalid/brand?x=1&y=2');
        return str_contains($html,'Congress &amp; host') && str_contains($html,'#234567') && str_contains($html,'<strong>Test</strong>') && str_contains($html,'x=1&amp;y=2');
    }],
    'invalid color cannot inject markup' => [static function (): bool {
        $html=EmailPresentation::frame('Congress','" onclick="test','Test');
        return !str_contains($html,'onclick') && str_contains($html,'#032902');
    }],
    'empty configured heading and logo stay absent' => [static function (): bool {
        $html=EmailPresentation::frame('','#032902','<p>Message</p>');
        return !str_contains($html,'<h1') && !str_contains($html,'<img') && str_contains($html,'<p>Message</p>');
    }],
    'reset action retains complete fragment and escapes query separators' => [static function (): bool {
        $url='https://staff.example.invalid/reset-password/continue#token='.str_repeat('a',64).'&email=test%40example.invalid';
        $html=EmailPresentation::withResetAction(EmailPresentation::plain('Reset','Use the link below'),$url);
        return str_contains($html,'href="'.str_replace('&','&amp;',$url).'"') && str_contains($html,'Reset password</a>') && substr_count($html,'<a href=')===1 && !str_contains($html,'<!-- MRITCONG_ACTION -->');
    }],
    'reset action belongs inside the message frame' => [static function (): bool {
        $html=EmailPresentation::withResetAction(EmailPresentation::frame('','#032902','<p>Message</p>'),'https://staff.example.invalid/reset#token=test','#234567');
        return strpos($html,'Reset password</a>') < strpos($html,'</body>') && str_contains($html,'background:#234567');
    }],
    'action insertion is idempotent' => [static function (): bool {
        $url='https://staff.example.invalid/reset#token=test';
        $html=EmailPresentation::withResetAction(EmailPresentation::plain('Reset','Message'),$url);
        return EmailPresentation::withResetAction($html,$url)===$html;
    }],
];
