<?php
require __DIR__.'/../app/Services/ReportColumns.php';

use App\Services\ReportColumns;

$headers=['Reference','Roster size','Amount due (PHP)'];
$cases=[
    ['default',null,[0,1,2]],
    ['reference only',['Reference'],[0]],
    ['reordered',['Amount due (PHP)','Reference'],[2,0]],
    ['scalar','Reference',null],
    ['empty',[],null],
    ['unknown',['contact_email'],null],
    ['duplicates',['Reference','Reference'],null],
    ['nested',[['Reference']],null],
    ['nonlist',['first'=>'Reference'],null],
    ['numeric',[0],null],
];
foreach($cases as [$name,$input,$expected]){
    try {$actual=ReportColumns::indices($headers,$input);}
    catch(InvalidArgumentException) {$actual=null;}
    if($actual!==$expected){fwrite(STDERR,"FAIL: $name\n");exit(1);}
    echo "PASS: $name\n";
}
if(ReportColumns::project(['TEST-001',4,50.5],[2,0])!==[50.5,'TEST-001'])exit(1);
echo "PASS: preserve numeric types and chosen order\nReport projection regression: 11 cases passed. No live services used.\n";
