<?php

use App\Services\EvaluationMatrix;

it('validates rating grid statements and exact row answers', function () {
    expect(EvaluationMatrix::validRows(['Venue','Speakers']))->toBeTrue();
    expect(EvaluationMatrix::validRows(['Venue',' Venue ']))->toBeFalse();
    expect(EvaluationMatrix::validRows(['Venue','']))->toBeFalse();
    expect(EvaluationMatrix::validRows(['a'=> 'Venue','b'=>'Speakers']))->toBeFalse();
    expect(EvaluationMatrix::normalize(['1','5'],2,5,true))->toBe([1,5]);
    expect(EvaluationMatrix::normalize(['10','1'],2,10,true))->toBe([10,1]);
    expect(EvaluationMatrix::normalize(['1'],2,5,true))->toBeNull();
    expect(EvaluationMatrix::normalize([0=>'1',2=>'5'],2,5,true))->toBeNull();
    expect(EvaluationMatrix::normalize(['1','6'],2,5,true))->toBeNull();
    expect(EvaluationMatrix::normalize(['01','2'],2,5,true))->toBeNull();
    expect(EvaluationMatrix::normalize([['1'],'2'],2,5,true))->toBeNull();
    expect(EvaluationMatrix::normalize(null,2,5,true))->toBeNull();
    expect(EvaluationMatrix::normalize(null,2,5,false))->toBe([]);
    expect(EvaluationMatrix::normalize([null,''],2,5,false))->toBe([]);
    expect(EvaluationMatrix::normalize(['1',null],2,5,false))->toBeNull();
});
