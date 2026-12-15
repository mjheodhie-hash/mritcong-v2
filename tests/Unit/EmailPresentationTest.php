<?php

$cases=require __DIR__.'/../Support/EmailPresentationCases.php';
it('renders safe email presentation without changing delivery policy', function (string $name): void {
    $cases=require __DIR__.'/../Support/EmailPresentationCases.php';
    expect($cases[$name][0]())->toBeTrue();
})->with(array_combine(array_keys($cases),array_map(static fn ($name)=>[$name],array_keys($cases))));
