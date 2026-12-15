<?php

use App\Services\BrevoSenderCheck;
use Illuminate\Http\Client\Factory;

it('checks only the configured sender with one read-only request', function (int $status, array $body, string $expected): void {
    $http = new Factory;
    $http->preventStrayRequests();
    $http->fake(['https://api.brevo.com/v3/senders' => Factory::response($body, $status)]);
    expect(BrevoSenderCheck::verify($http,'TEST-ONLY-KEY','sender@example.invalid'))->toBe($expected);
    expect(count($http->recorded()))->toBe(1);
    $request = $http->recorded()[0][0];
    expect($request->method())->toBe('GET')->and($request->url())->toBe('https://api.brevo.com/v3/senders');
    expect($request->hasHeader('api-key','TEST-ONLY-KEY'))->toBeTrue();
})->with([
    'active sender' => [200,['senders'=>[['email'=>'SENDER@example.invalid','active'=>true]]],'active_sender'],
    'inactive sender' => [200,['senders'=>[['email'=>'sender@example.invalid','active'=>false]]],'sender_not_active'],
    'other sender' => [200,['senders'=>[['email'=>'other@example.invalid','active'=>true]]],'sender_not_active'],
    'empty list' => [200,['senders'=>[]],'sender_not_active'],
    'malformed list' => [200,['senders'=>[['email'=>'sender@example.invalid','active'=>'true']]],'invalid_response'],
    'missing list' => [200,[],'invalid_response'],
    'unauthorized' => [401,[],'authorization_failed'],
    'forbidden' => [403,[],'authorization_failed'],
    'rate limit' => [429,[],'rate_limited'],
    'server failure' => [500,[],'provider_unavailable'],
    'redirect' => [302,[],'provider_unavailable'],
]);

it('never contacts Brevo with invalid diagnostic credentials', function (): void {
    $http = new Factory;
    $http->preventStrayRequests();
    $http->fake();
    expect(BrevoSenderCheck::verify($http,'','sender@example.invalid'))->toBe('invalid_configuration');
    expect(BrevoSenderCheck::verify($http,'TEST-ONLY-KEY','invalid'))->toBe('invalid_configuration');
    expect(count($http->recorded()))->toBe(0);
});
