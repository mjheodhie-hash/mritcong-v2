<?php

require __DIR__.'/../app/Services/EmailPresentation.php';
$cases=require __DIR__.'/../tests/Support/EmailPresentationCases.php';
foreach($cases as $name=>[$check]) {
    if(!$check()){fwrite(STDERR,"FAIL: $name\n");exit(1);}
    echo "PASS: $name\n";
}
echo 'Email presentation regression: '.count($cases)." cases passed. No live services used.\n";
