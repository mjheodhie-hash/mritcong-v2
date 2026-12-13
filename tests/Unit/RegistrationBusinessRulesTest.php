<?php

use App\Services\BulkRoster;
use App\Services\IndividualRegistration;
use App\Services\ParticipantDetails;
use App\Services\PaymentMethods;
use App\Services\RegistrationEmailVerification;
use App\Services\RegistrationQuestions;

// No database, HTTP, queue or real mail is needed by these success-path tests.
function unitPricing(int $fee=50000, bool $early=false, bool $bulkDiscount=true, bool $stack=false, string $basis='total_slots', string $kind='bulk'): array
{
    return ['fee'=>$fee,'early'=>$early,'kind'=>$kind,'s'=>(object)[
        'bulk_promo_enabled'=>$bulkDiscount,'promo_paid_slots'=>30,'promo_free_slots'=>1,
        'promo_basis'=>$basis,'early_bird_bulk_promo_stackable'=>$stack,'regular_fee_centavos'=>50000,
    ]];
}

test('fee strings convert to integer centavos', function (string $input, int $expected) {
    expect(IndividualRegistration::centavos($input))->toBe($expected);
})->with([['0',0],['450.00',45000],['500.5',50050],['12.09',1209]]);

test('names and references normalize consistently', function () {
    expect(IndividualRegistration::normalize('  Juan   DELA Cruz '))->toBe('juan dela cruz')
        ->and(IndividualRegistration::reference('  ab 123 c '))->toBe('AB123C')
        ->and(RegistrationEmailVerification::normalize('  USER@EXAMPLE.COM '))->toBe('user@example.com');
});

test('payment fingerprint ignores case and spacing differences', function () {
    expect(PaymentMethods::fingerprint((object)['provider_name'=>' GCash ','account_number'=>'09 123']))
        ->toBe(PaymentMethods::fingerprint((object)['provider_name'=>'gcash','account_number'=>'09123']))
        ->not->toBe(PaymentMethods::fingerprint((object)['provider_name'=>'gcash','account_number'=>'09124']));
});

test('bulk discount respects the total-slot boundary', function (int $count, int $free, int $due) {
    expect(BulkRoster::quote(unitPricing(),$count))->toBe(['fee'=>50000,'free'=>$free,'due'=>$due,'early'=>false]);
})->with([[29,0,1450000],[30,1,1450000],[60,2,2900000]]);

test('paying slots require an additional attendee before applying the free slot', function () {
    expect(BulkRoster::quote(unitPricing(basis:'paying_slots'),30)['free'])->toBe(0)
        ->and(BulkRoster::quote(unitPricing(basis:'paying_slots'),31)['free'])->toBe(1);
});

test('early bird stays cheaper when stacking is disabled', function () {
    expect(BulkRoster::quote(unitPricing(fee:45000,early:true),30))->toBe(['fee'=>45000,'free'=>0,'due'=>1350000,'early'=>true]);
});

test('free registration has no amount due', function () {
    expect(BulkRoster::quote(unitPricing(fee:0),30))->toBe(['fee'=>0,'free'=>30,'due'=>0,'early'=>false]);
});

test('individual registration does not apply a bulk discount', function () {
    expect(BulkRoster::quote(unitPricing(kind:'individual'),1))->toBe(['fee'=>50000,'free'=>0,'due'=>50000,'early'=>false]);
});

test('student education data remains structured', function () {
    expect(ParticipantDetails::normalize(['role'=>'student','education_level'=>'undergraduate','program'=>' BSIT ','year_level'=>'3rd Year'],true))
        ->toBe(['education_level'=>'undergraduate','program'=>'BSIT','year_level'=>'3rd Year']);
});

test('non-students have no academic year or program', function () {
    expect(ParticipantDetails::normalize(['role'=>'faculty'],true))->toBe(['education_level'=>null,'program'=>null,'year_level'=>null]);
});

test('registration questions are separated by registration type and retain order', function () {
    $question=fn($label,$scope)=>['label'=>$label,'scope'=>$scope,'type'=>'short_text','required'=>true];
    $all=[$question('First','individual'),$question('Bulk','bulk'),$question('Second','individual'),$question('Contest','competition')];
    expect(array_column(RegistrationQuestions::forScope($all,'individual'),'label'))->toBe(['First','Second'])
        ->and(array_column(RegistrationQuestions::forScope($all,'competition'),'label'))->toBe(['Contest']);
});

test('question snapshots retain the original label and normalized answer', function () {
    $questions=RegistrationQuestions::normalize([['label'=>'  Program interest ','scope'=>'individual','type'=>'short_text','required'=>true]]);
    expect(RegistrationQuestions::snapshot($questions,['q0'=>'  Robotics ']))->toBe([['label'=>'Program interest','type'=>'short_text','answer'=>'Robotics']]);
});
