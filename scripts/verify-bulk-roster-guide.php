<?php
// Real roster parser and report-filter regression in isolated memory. No live data, jobs or mail.
use App\Services\BulkRoster;
use App\Services\AttendeeAnalytics;
use Illuminate\Support\Facades\DB;
use App\Services\ParticipantDetails;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (!app()->environment('local') || config('database.default') !== 'sqlite'
    || config('database.connections.sqlite.database') !== ':memory:'
    || config('mail.default') !== 'array' || config('queue.default') !== 'sync') {
    throw new RuntimeException('Guide regression requires isolated local SQLite-memory and array mail configuration.');
}
$data = json_decode(file_get_contents(__DIR__.'/../resources/js/lib/bulk-roster-guide.json'), true, 512, JSON_THROW_ON_ERROR);
function check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    echo "PASS: $label\n";
}
check($data['headers'] === [...BulkRoster::TEMPLATE_COLUMNS, ...BulkRoster::DETAIL_COLUMNS], 'All guide headings match the actual current roster template');
$context = ['s'=>(object)['roster_max_bytes'=>1048576,'roster_max_rows'=>500,'minimum_bulk_size'=>1,'maximum_bulk_size'=>500]];
function parse(array $headers, array $rows, array $context, string $format='csv'): array {
    $out = fopen('php://temp', 'w+');
    $delimiter = $format === 'tsv' ? "\t" : ',';
    foreach ([$headers,...$rows] as $row) fputcsv($out, $row, $delimiter, '"', '');
    rewind($out);
    $bytes = stream_get_contents($out);
    fclose($out);
    return BulkRoster::parseBytes($bytes,$context,null,$format,null,true,true,true);
}
$examples = $data['examples'];
foreach (['csv','tsv'] as $format) {
    $parsed = parse($data['headers'],$examples,$context,$format);
    check(count($parsed) === 4 && array_column($parsed,'role') === ['student','faculty','professional','other'], "All four displayed example rows accepted as $format");
}
$workbook=\App\Services\ReportWorkbook::render([$data['headers'],...$examples],[],true);
$xlsx=BulkRoster::parseBytes($workbook,$context,null,'xlsx',null,true,true,true);
check($xlsx===parse($data['headers'],$examples,$context), 'Excel and CSV preserve the same displayed example rows');
foreach ($data['education'] as $education) {
    $row = $examples[0];
    $row[4] = $education['level']; $row[5] = $education['program']; $row[6] = $education['year'];
    $parsed = parse($data['headers'],[$row],$context);
    check(count($parsed) === 1 && $parsed[0]['education_level'] === ($education['level'] ?: null)
        && $parsed[0]['program'] === ($education['program'] ?: null)
        && $parsed[0]['year_level'] === ($education['year'] ?: null), 'Independent optional example accepted');
}
foreach (['Student','Faculty','Professional','Other'] as $i=>$role) {
    $row = $examples[$i]; $row[4] = 'UnDeRgRaDuAtE'; $row[5] = ''; $row[6] = 'fourth year';
    $parsed = parse($data['headers'],[$row],$context);
    check($parsed[0]['education_level'] === 'UnDeRgRaDuAtE' && $parsed[0]['program'] === null && $parsed[0]['year_level'] === 'fourth year', "$role free text and partial details accepted");
}
foreach (ParticipantDetails::LIMITS as $field=>$max) {
    $normalized = ParticipantDetails::normalize(['role'=>'student',$field=>str_repeat('X',$max)],true);
    check(strlen($normalized[$field]) === $max, "$field maximum length accepted");
    foreach ([str_repeat('X',$max+1), ['not text'], "x\x00y"] as $invalid) {
        try { ParticipantDetails::normalize(['role'=>'student',$field=>$invalid],true); }
        catch (ValidationException $e) { check(isset($e->errors()[$field]), "$field invalid input rejected"); continue; }
        throw new RuntimeException("FAIL: invalid $field accepted");
    }
}
foreach (['student','STUDENT','sTuDeNt'] as $variant) {
    $row = $examples[0]; $row[2] = $variant;
    $parsed = parse($data['headers'],[$row],$context);
    check($parsed[0]['role'] === 'student', "Role $variant is case-insensitive");
}
$row = $examples[0]; $row[4] = 'senior_high'; $row[5] = 'ICT'; $row[6] = 'Grade 11';
$parsed = parse($data['headers'],[$row],$context);
check($parsed[0]['program'] === 'ICT', 'Actual program or strand accepted as free text');
$bad = [];
$row = $examples[3]; $row[7]=''; $bad['Other role missing details']=[$row];
$row = $examples[0]; $row[2]='Teacher'; $bad['unsupported role']=[$row];
$row = $examples[0]; $row[1]='not-an-email'; $bad['invalid email']=[$row];
$row = $examples[1]; $row[1]=$examples[0][1]; $bad['duplicate attendee email']=[$examples[0],$row];
$row = $examples[0]; $row[3]=''; $bad['missing mobile number']=[$row];
$row = $examples[0]; $row[4]=str_repeat('X',33); $bad['overlong education']=[$row];
$row = $examples[0]; $row[6]=str_repeat('X',33); $bad['overlong year']=[$row];
$row = $examples[0]; $row[5]=str_repeat('X',256); $bad['overlong program']=[$row];
foreach ($bad as $label=>$rows) {
    try { parse($data['headers'],$rows,$context); }
    catch (ValidationException $e) {
        check(isset($e->errors()['roster']), "Rejects $label");
        continue;
    }
    throw new RuntimeException("FAIL: accepted $label");
}
// Actual queries over a newly created, memory-only synthetic report table.
if (filled(config('database.connections.sqlite.url')) || DB::connection('sqlite')->getDatabaseName() !== ':memory:') {
    throw new RuntimeException('Refusing non-memory report fixture.');
}
DB::statement('CREATE TABLE optional_education_check (id integer, education_level varchar(32), program varchar(255), year_level varchar(32))');
DB::table('optional_education_check')->insert([
    ['id'=>1,'education_level'=>'College','program'=>'BSIT','year_level'=>'fourth year'],
    ['id'=>2,'education_level'=>null,'program'=>null,'year_level'=>null],
    ['id'=>3,'education_level'=>'not_recorded','program'=>'value:custom','year_level'=>'all'],
    ['id'=>4,'education_level'=>'undergraduate','program'=>'BSIT','year_level'=>'1st Year'],
]);
$base=DB::table('optional_education_check as p');
$options=ParticipantDetails::filterOptions($base,'p.education_level');
check(in_array('College',array_column($options,'value'),true) && in_array('value:not_recorded',array_column($options,'value'),true), 'Dynamic options include free text and distinguish reserved values');
foreach ([
    [['levels'=>['College']],[1]],
    [['levels'=>['not_recorded']],[2]],
    [['levels'=>['value:not_recorded']],[3]],
    [['levels'=>['undergraduate']],[4]],
    [['years'=>['fourth year']],[1]],
    [['years'=>['value:all']],[3]],
    [['programs'=>['value:value:custom']],[3]],
    [['programs'=>['BSIT','not_recorded']],[1,2,4]],
] as [$filters,$ids]) {
    $validator=\Illuminate\Support\Facades\Validator::make($filters,AttendeeAnalytics::rules());
    check(!$validator->fails(),'Valid analytics filter');
    $query=clone $base;
    AttendeeAnalytics::apply($query,AttendeeAnalytics::normalize($validator->validated()));
    check(array_map('intval',$query->orderBy('id')->pluck('id')->all())===$ids,'Exact dynamic analytics/report filter results');
}
check(!ParticipantDetails::validFilter(str_repeat('X',33),32), 'Overlong filter rejected');
echo "All optional education, roster guide and isolated report filter checks passed. No production data or mail used.\n";
