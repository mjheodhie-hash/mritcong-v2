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

test('previous education values remain unchanged', function () {
    expect(ParticipantDetails::normalize(['role'=>'student','education_level'=>'undergraduate','program'=>' BSIT ','year_level'=>'3rd Year'],true))
        ->toBe(['education_level'=>'undergraduate','program'=>'BSIT','year_level'=>'3rd Year']);
});

test('academic details can be missing for every role', function () {
    expect(ParticipantDetails::normalize(['role'=>'faculty'],true))->toBe(['education_level'=>null,'program'=>null,'year_level'=>null]);
});

test('optional academic fields are independent free text', function () {
    expect(ParticipantDetails::normalize(['role'=>'student'],true))->toBe(['education_level'=>null,'program'=>null,'year_level'=>null])
        ->and(ParticipantDetails::normalize(['role'=>'faculty','education_level'=>'College','year_level'=>'fourth year'],true))->toBe(['education_level'=>'College','program'=>null,'year_level'=>'fourth year']);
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

test('TSV imports the same roster columns and preserves leading zero in phone number', function () {
    $context=['s'=>(object)['roster_max_bytes'=>1048576,'roster_max_rows'=>500,'minimum_bulk_size'=>1,'maximum_bulk_size'=>500]];
    $tsv="FULL NAME\tACTIVE EMAIL ADDRESS\tROLE\tACTIVE MOBILE NUMBER\nSample Attendee\tattendee@example.invalid\tfaculty\t09123456789\n";
    $rows=BulkRoster::parseBytes($tsv,$context,null,'tsv');
    expect($rows)->toHaveCount(1)->and($rows[0]['contact_number'])->toBe('09123456789')->and($rows[0]['email'])->toBe('attendee@example.invalid');
});

test('plain ODS imports the same roster columns with text values', function () {
    $context=['s'=>(object)['roster_max_bytes'=>1048576,'roster_max_rows'=>500,'minimum_bulk_size'=>1,'maximum_bulk_size'=>500]];
    $tmp=tempnam(sys_get_temp_dir(),'mrit-unit-ods-');
    try {
        $zip=new ZipArchive();expect($zip->open($tmp,ZipArchive::CREATE|ZipArchive::OVERWRITE))->toBeTrue();
        $zip->addFromString('mimetype','application/vnd.oasis.opendocument.spreadsheet');
        $zip->addFromString('META-INF/manifest.xml','<manifest:manifest xmlns:manifest="urn:oasis:names:tc:opendocument:xmlns:manifest:1.0"/>');
        $rows='';foreach([BulkRoster::TEMPLATE_COLUMNS,['Sample Attendee','attendee@example.invalid','faculty','09123456789']] as $row){$rows.='<t:table-row>';foreach($row as $value)$rows.='<t:table-cell o:value-type="string"><text:p>'.htmlspecialchars($value,ENT_XML1).'</text:p></t:table-cell>';$rows.='</t:table-row>';}
        $zip->addFromString('content.xml','<o:document-content xmlns:o="urn:oasis:names:tc:opendocument:xmlns:office:1.0" xmlns:t="urn:oasis:names:tc:opendocument:xmlns:table:1.0" xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0"><o:body><o:spreadsheet><t:table t:name="Participants">'.$rows.'</t:table></o:spreadsheet></o:body></o:document-content>');
        $zip->close();$members=BulkRoster::parseBytes(file_get_contents($tmp),$context,null,'ods');
        expect($members)->toHaveCount(1)->and($members[0]['contact_number'])->toBe('09123456789');
    }finally{@unlink($tmp);}
});

test('raster upload types are identified from actual decoded bytes', function () {
    $image=imagecreatetruecolor(64,64);
    try {
        $formats=[['imagepng','image/png','png'],['imagejpeg','image/jpeg','jpg'],['imagegif','image/gif','gif'],['imagebmp','image/bmp','bmp']];
        if(gd_info()['WebP Support']??false)$formats[]=['imagewebp','image/webp','webp'];
        if(gd_info()['AVIF Support']??false)$formats[]=['imageavif','image/avif','avif'];
        foreach($formats as [$encoder,$mime,$ext]){
            ob_start();try{$ok=$encoder($image);$bytes=ob_get_contents();}finally{ob_end_clean();}
            expect($ok)->toBeTrue()->and(\App\Services\RasterUploads::identify($bytes))->toBe([$mime,$ext]);
            expect(str_starts_with(\App\Services\RasterUploads::preview($bytes),"\x89PNG\r\n\x1a\n"))->toBeTrue();
        }
    }finally{unset($image);}
});


test('combined early bird and bulk discount uses the reduced fee for every paid slot', function () {
    expect(BulkRoster::quote(unitPricing(fee:45000,early:true,stack:true),30))->toBe(['fee'=>45000,'free'=>1,'due'=>1305000,'early'=>true]);
});

test('without stacking the lower eligible bulk total wins over a small early-bird reduction', function () {
    expect(BulkRoster::quote(unitPricing(fee:49900,early:true),30))->toBe(['fee'=>50000,'free'=>1,'due'=>1450000,'early'=>false]);
});

test('regional CSV and Unicode tab exports preserve roster values', function () {
    $context=['s'=>(object)['roster_max_bytes'=>1048576,'roster_max_rows'=>500,'minimum_bulk_size'=>1,'maximum_bulk_size'=>500]];
    $header=BulkRoster::TEMPLATE_COLUMNS;$data=['Sample Attendee','attendee@example.invalid','faculty','09123456789'];
    $csv=implode(';',$header)."\n".implode(';',$data)."\n";
    $tab=implode("\t",$header)."\n".implode("\t",$data)."\n";
    foreach([[$csv,'csv'],["\xff\xfe".iconv('UTF-8','UTF-16LE',$tab),'txt'],["\xfe\xff".iconv('UTF-8','UTF-16BE',$tab),'tsv']] as [$bytes,$format]){
        $rows=BulkRoster::parseBytes($bytes,$context,null,$format);
        expect($rows)->toHaveCount(1)->and($rows[0]['contact_number'])->toBe('09123456789');
    }
});

test('extended image detection rejects arbitrary SVG and video brands', function () {
    expect(\App\Services\ExtendedRaster::format("II\x2a\x00"))->toBe(['TIFF','image/tiff','tif'])
        ->and(\App\Services\ExtendedRaster::format(pack('N',20).'ftypheic'.pack('N',0).'mif1'))->toBe(['HEIC','image/heic','heic'])
        ->and(\App\Services\ExtendedRaster::format(pack('N',20).'ftypmp42'.pack('N',0).'mp42'))->toBeNull()
        ->and(\App\Services\ExtendedRaster::format('<svg/>'))->toBeNull();
});
