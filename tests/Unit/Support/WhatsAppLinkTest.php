<?php

use App\Support\WhatsAppLink;

it('builds the wa.me link from normalized digits (A05 fixture)', function (string $phone, ?string $expected) {
    expect(WhatsAppLink::url($phone, true))->toBe($expected);
})->with([
    'brazilian masked' => ['(11) 91234-5678', 'https://wa.me/5511912345678'],
    'with plus and DDI' => ['+55 11 91234-5678', 'https://wa.me/5511912345678'],
    'with 00 prefix' => ['0055 11 91234-5678', 'https://wa.me/5511912345678'],
    'irish number' => ['+353 87 123 4567', 'https://wa.me/353871234567'],
    'empty' => ['', null],
    'short' => ['1234-5', null],
    'letters' => ['11 9123x-5678', null],
    'plus not at start' => ['11 +55 91234-5678', null],
]);

it('gives no link when the phone is not marked as WhatsApp', function () {
    expect(WhatsAppLink::url('(11) 91234-5678', false))->toBeNull();
});

it('gives no link and no exception for null', function () {
    expect(WhatsAppLink::url(null, true))->toBeNull();
});
