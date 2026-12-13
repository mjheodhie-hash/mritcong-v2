<?php

use App\Services\EvaluationTextAnswer;

it('validates typed evaluation responses and inclusive limits without changing legacy text', function () {
    expect(EvaluationTextAnswer::valid('ordinary feedback', []))->toBeTrue();
    expect(EvaluationTextAnswer::valid('student@example.invalid', ['answer_format'=>'email']))->toBeTrue();
    expect(EvaluationTextAnswer::valid('not an email', ['answer_format'=>'email']))->toBeFalse();
    $number=['answer_format'=>'number','min_value'=>'0','max_value'=>'10.5'];
    foreach(['0','10.5','5.125'] as $value) expect(EvaluationTextAnswer::valid($value,$number))->toBeTrue();
    foreach(['-1','10.500001','1e1','NaN','Infinity','1.1234567'] as $value) expect(EvaluationTextAnswer::valid($value,$number))->toBeFalse();
    expect(EvaluationTextAnswer::valid('999999999999.000002',['answer_format'=>'number','max_value'=>'999999999999.000001']))->toBeFalse();
    $date=['answer_format'=>'date','min_value'=>'2028-01-01','max_value'=>'2028-12-31'];
    foreach(['2028-01-01','2028-02-29','2028-12-31'] as $value) expect(EvaluationTextAnswer::valid($value,$date))->toBeTrue();
    foreach(['2027-12-31','2028-02-30','2028-2-9','2029-01-01'] as $value) expect(EvaluationTextAnswer::valid($value,$date))->toBeFalse();
    expect(EvaluationTextAnswer::valid('x',['answer_format'=>'unknown']))->toBeFalse();
});
