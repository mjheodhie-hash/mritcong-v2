<?php

use App\Services\TicketQr;

test('ticket QR matrix is square and deterministic', function () {
    $token=str_repeat('a',64);
    $matrix=TicketQr::matrix($token);
    expect(count($matrix))->toBe(33)->and(array_unique(array_map('count',$matrix)))->toBe([33]);
    expect($matrix)->toBe(TicketQr::matrix($token))->not->toBe(TicketQr::matrix(str_repeat('b',64)));
    foreach($matrix as $row) foreach($row as $cell) expect(is_bool($cell))->toBeTrue();
});

test('QR rejects non-ticket payloads', function (string $payload) {
    expect(fn()=>TicketQr::matrix($payload))->toThrow(InvalidArgumentException::class);
})->with(['',str_repeat('a',63),str_repeat('g',64),'https://example.invalid']);

test('ticket export uses a PNG signature and SVG quiet zone', function () {
    $token=str_repeat('1',64);
    expect(substr(TicketQr::png($token),0,8))->toBe("\x89PNG\r\n\x1a\n")
        ->and(TicketQr::svg($token))->toContain('viewBox="0 0 41 41"');
});
