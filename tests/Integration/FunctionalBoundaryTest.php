<?php

namespace Tests\Integration;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

final class FunctionalBoundaryTest extends IntegrationTestCase
{
    use DatabaseTransactions;

    public function test_guest_cannot_access_personnel_workspaces_or_mutations(): void
    {
        $this->withoutVite();
        foreach (['/dashboard','/manage/registrations','/manage/competitions','/manage/attendance','/manage/evaluation','/manage/certificates','/manage/reports','/admin/audit-logs','/manage/audit-logs','/admin/system-customization','/settings/profile'] as $url) {
            $this->getJson($url)->assertUnauthorized();
        }
        foreach (['/manage/registrations/1/review','/manage/competitions/1/review','/manage/competitions/1/roster-correction','/manage/attendance/scan','/manage/evaluation/publish','/manage/certificates/1/issue','/admin/system-customization'] as $url) {
            $this->postJson($url,[])->assertUnauthorized();
        }
        foreach (['registrations','competition_registrations','attendance_records','evaluation_submissions','certificates','email_messages'] as $table) {
            self::assertSame(0,DB::table($table)->count());
        }
    }

    public function test_session_mutations_use_bounded_session_locks(): void
    {
        $routes=Route::getRoutes();
        foreach (['/register/individual','/register/individual/acknowledge','/register/individual/restart','/register/bulk','/register/bulk/preview','/register/bulk/restart','/register/competition','/register/competition/restart','/register/individual/email/request','/register/bulk/email/verify','/register/competition/email/verify','/manage/registrations/internal-individual','/manage/registrations/internal-bulk/preview','/manage/competitions/internal','/evaluation/email/request','/evaluation/email/verify','/evaluation/exit','/evaluation/submit','/evaluation/delivery/correct','/track-registration/request','/track-registration/payment'] as $url) {
            $route=$routes->match(Request::create($url,'POST'));
            self::assertSame(60,$route->locksFor(),$url);
            self::assertSame(10,$route->waitsFor(),$url);
        }
        $route=$routes->match(Request::create('/track-registration','GET'));
        self::assertSame(60,$route->locksFor());
        $request=Request::create('/register/individual','POST',[],[],[],['HTTP_ACCEPT'=>'application/json']);
        $response=app(\Illuminate\Contracts\Debug\ExceptionHandler::class)->render($request,new \Illuminate\Contracts\Cache\LockTimeoutException());
        self::assertSame(409,$response->getStatusCode());
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertStringContainsString('Another request is still being processed',$response->getContent());
    }
}
