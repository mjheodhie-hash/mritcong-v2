<?php
// Exercise the actual Laravel exception handler, without real registrations or mail.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (!app()->environment('local') || config('database.default') !== 'sqlite'
    || config('database.connections.sqlite.database') !== ':memory:'
    || config('mail.default') !== 'array' || config('queue.default') !== 'sync'
    || config('session.driver') !== 'array' || config('cache.default') !== 'array') {
    throw new RuntimeException('This regression requires isolated local memory configuration.');
}
function check(bool $result,string $label): void {
    if (!$result) throw new RuntimeException('FAIL: '.$label);
    echo "PASS: $label\n";
}
$session=app('session.store');
$session->start();
app('redirect')->setSession($session);
function renderError(string $path,string $field,string $message,bool $json=false,?string $destination=null,string $method='POST') {
    $session=app('session.store');
    $session->forget(['errors','_old_input']);
    $session->setPreviousUrl('https://mritcong.example.invalid/brand/current/logo');
    $request=Request::create('https://mritcong.example.invalid'.$path,$method,[],[],[],['HTTP_ACCEPT'=>$json?'application/json':'text/html']);
    $request->setLaravelSession($session);
    app()->instance('request',$request);
    app('url')->setRequest($request);
    $error=ValidationException::withMessages([$field=>$message]);
    if ($destination!==null) $error->redirectTo($destination);
    return app(ExceptionHandler::class)->render($request,$error);
}
foreach (['individual','bulk','competition'] as $kind) {
    $base='/register/'.$kind.'/email';
    foreach ([
        ['request','email','The email field confirmation does not match.'],
        ['request','email','Too many email verification requests. Try again later.'],
        ['request','email','Email verification is currently unavailable for this address. Contact the organizer if you need help.'],
        ['verify','code','Incorrect, expired or already used code. Request another code if needed.'],
    ] as [$action,$field,$message]) {
        $response=renderError($base.'/'.$action,$field,$message);
        check($response->getStatusCode()===302 && parse_url($response->headers->get('Location'),PHP_URL_PATH)===$base,
            "$kind $action stays on the verification form");
        check($session->get('errors')->getBag('default')->first($field)===$message,
            "$kind $action retains the original error");
        $json=renderError($base.'/'.$action,$field,$message,true);
        $body=json_decode($json->getContent(),true,512,JSON_THROW_ON_ERROR);
        check($json->getStatusCode()===422 && ($body['errors'][$field][0]??null)===$message,
            "$kind $action keeps JSON validation");
    }
}
foreach ([
    ['/register/competition','POST'],
    ['/register/other/email/request','POST'],
    ['/register/competition/email/request-extra','POST'],
    ['/register/competition/email/verify','GET'],
    ['/evaluation/email/request','POST'],
    ['/login','POST'],
] as [$path,$method]) {
    $response=renderError($path,'email','Original validation message',false,'/original-error-page',$method);
    check(parse_url($response->headers->get('Location'),PHP_URL_PATH)==='/original-error-page',
        "$method $path is outside the hotfix scope");
}
echo "Registration email redirect regression completed. No provider request or database write.\n";
