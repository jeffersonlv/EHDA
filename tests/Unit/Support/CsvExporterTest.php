<?php

use App\Support\CsvExporter;
use App\Support\CsvNumber;
use App\Support\Search;

it('prefixes formula-looking cells with an apostrophe', function (string $value, string $expected) {
    expect(CsvExporter::cell($value))->toBe($expected);
})->with([
    ['=1+1', "'=1+1"],
    ['+5', "'+5"],
    ['-2', "'-2"],
    ['@SUM(A1)', "'@SUM(A1)"],
    ["\t=1", "'\t=1"],
    ["\r=1", "'\r=1"],
    ['   =1', "'   =1"],
    ['Detergente', 'Detergente'],
    ['11.222.333/0001-81', '11.222.333/0001-81'],
    ['', ''],
]);

it('writes ; separated lines with quoting', function () {
    expect(CsvExporter::line(['a;b', 'c"d', "e\nf", null]))->toBe("\"a;b\";\"c\"\"d\";\"e\nf\";\n");
});

it('escapes LIKE wildcards with !', function () {
    expect(Search::like('50%_off!'))->toBe('%50!%!_off!!%')
        ->and(Search::like('papel'))->toBe('%papel%');
});

it('passes system-formatted numbers through and still neutralizes user text (REV4-01)', function () {
    expect(CsvExporter::cell(new CsvNumber('-5,50')))->toBe('-5,50')
        ->and(CsvExporter::cell('-5,50'))->toBe("'-5,50");
});
