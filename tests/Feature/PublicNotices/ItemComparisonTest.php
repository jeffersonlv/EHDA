<?php

use App\Models\Pncp\PublicNoticeItem;
use App\Services\PublicNotices\PublicNoticeItemComparison;

/*
| Comparação dos itens guardados com os itens lidos agora do PNCP (sem gravar nada).
*/

function storedItem(int $number, string $description, string $quantity, string $unit, ?string $price = null): PublicNoticeItem
{
    return new PublicNoticeItem(['number' => $number, 'description' => $description, 'quantity' => $quantity, 'unit' => $unit, 'estimated_unit_price' => $price]);
}

function liveItem(int $number, string $description, ?float $quantity, string $unit, ?float $price = null): array
{
    return ['number' => $number, 'description' => $description, 'quantity' => $quantity, 'unit' => $unit, 'estimated_unit_price' => $price];
}

it('says up to date when the stored items match the PNCP', function () {
    $stored = collect([storedItem(1, 'Papel A4', '10.000', 'RESMA', '25.5000')]);

    $result = app(PublicNoticeItemComparison::class)->compare($stored, [liveItem(1, 'Papel A4', 10.0, 'RESMA', 25.5)]);

    expect($result['upToDate'])->toBeTrue()
        ->and($result['added'])->toBe([])
        ->and($result['removed'])->toBe([])
        ->and($result['changed'])->toBe([]);
});

it('ignores spaces around the text and the way decimals are written', function () {
    $stored = collect([storedItem(1, 'Papel A4 ', '5.000', 'CX', null)]);

    $result = app(PublicNoticeItemComparison::class)->compare($stored, [liveItem(1, 'Papel A4', 5.0, 'CX', null)]);

    expect($result['upToDate'])->toBeTrue();
});

it('lists the items that were added, removed or changed on the PNCP', function () {
    $stored = collect([
        storedItem(1, 'Papel A4', '10.000', 'RESMA', '25.5000'),
        storedItem(2, 'Caneta', '5.000', 'CX', null),
    ]);
    $live = [
        liveItem(1, 'Papel A4', 12.0, 'RESMA', 26.0),
        liveItem(3, 'Grampeador', 2.0, 'UN', 40.0),
    ];

    $result = app(PublicNoticeItemComparison::class)->compare($stored, $live);

    expect($result['upToDate'])->toBeFalse()
        ->and(array_column($result['added'], 'number'))->toBe([3])
        ->and(array_column($result['removed'], 'number'))->toBe([2])
        ->and($result['changed'])->toHaveCount(1)
        ->and($result['changed'][0]['number'])->toBe(1)
        ->and($result['changed'][0]['fields'])->toBe(['quantity', 'estimated_unit_price']);
});

it('treats a reference price that appears on the PNCP as a change', function () {
    $stored = collect([storedItem(1, 'Papel A4', '10.000', 'RESMA', null)]);

    $result = app(PublicNoticeItemComparison::class)->compare($stored, [liveItem(1, 'Papel A4', 10.0, 'RESMA', 25.0)]);

    expect($result['upToDate'])->toBeFalse()
        ->and($result['changed'][0]['fields'])->toBe(['estimated_unit_price']);
});
