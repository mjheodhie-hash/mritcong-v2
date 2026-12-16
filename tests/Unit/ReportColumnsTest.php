<?php

use App\Services\ReportColumns;

it('preserves default or explicitly requested report columns and value types', function () {
    $headers=['Reference','Roster size','Due PHP'];
    expect(ReportColumns::indices($headers,null))->toBe([0,1,2])
        ->and(ReportColumns::indices($headers,['Due PHP','Reference']))->toBe([2,0])
        ->and(ReportColumns::project(['TEST-001',4,20.5],[2,0]))->toBe([20.5,'TEST-001']);
});

it('rejects invalid, unknown and repeated report columns', function (mixed $input) {
    expect(fn()=>ReportColumns::indices(['Reference','Roster size'],$input))->toThrow(InvalidArgumentException::class);
})->with([
    'scalar'=>['Reference'],
    'empty'=>[[]],
    'unknown'=>[['contact_email']],
    'repeated'=>[['Reference','Reference']],
    'nested'=>[[['Reference']]],
    'nonlist'=>[['first'=>'Reference']],
    'number'=>[[0]],
    'too many'=>[['Reference','Roster size','Congress']],
]);
