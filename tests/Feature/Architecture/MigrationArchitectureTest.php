<?php

use Illuminate\Support\Facades\Schema;

it('keeps every table, column and index name within the 64 characters that MySQL accepts', function () {
    $tooLong = collect(Schema::getTables())
        ->pluck('name')
        ->flatMap(fn (string $table) => [
            $table,
            ...Schema::getColumnListing($table),
            ...array_column(Schema::getIndexes($table), 'name'),
        ])
        ->filter(fn (string $name) => strlen($name) > 64)
        ->values();

    expect($tooLong->all())->toBe([]);
});

it('never lets the same user be listed twice in a public notice favorite', function () {
    expect(Schema::hasIndex('public_notice_favorite_users', ['public_notice_favorite_id', 'user_id'], 'unique'))->toBeTrue();
});
