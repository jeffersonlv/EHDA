<?php

use App\Support\Pricing\PriceResult;
use Illuminate\Support\Facades\File;

/**
 * A02 (item 2): o frete é sempre total na interface; nada de frete por unidade e todo rótulo diz "Frete total".
 */
it('has no per-unit freight text in lang or views', function () {
    $hits = [];

    foreach ([lang_path('pt_BR'), resource_path('views')] as $dir) {
        foreach (File::allFiles($dir) as $file) {
            foreach (preg_split('/\R/', $file->getContents()) as $number => $line) {
                if (preg_match('/frete[^\n]{0,80}(por unidade|por un\.|\/un\b)|(por unidade|por un\.)[^\n]{0,80}frete/iu', $line)) {
                    $hits[] = $file->getRelativePathname().':'.($number + 1);
                }
            }
        }
    }

    expect($hits)->toBe([]);
});

it('labels every freight field and column as total freight', function () {
    expect(__('quotes.fields.freight'))->toBe('Frete total (R$)')
        ->and(__('quotes.fields.target_freight'))->toBe('Frete total esperado (R$)')
        ->and(__('quotes.columns.freight'))->toBe('Frete total')
        ->and(__('quotes.export.freight'))->toBe('Frete total')
        ->and(__('post_sale.purchase.freight_label'))->toBe('Frete total (R$)')
        ->and(__('post_sale.purchase.freight'))->toBe('Frete total')
        ->and(__('price_simulations.freight'))->toContain('Frete total')
        ->and(__('price_simulations.freight_short'))->toBe('Frete total')
        ->and(__('price_simulations.minus_cost_freight'))->toBe('(−) Custo total + frete total')
        ->and(__('price_simulations.export.freight'))->toBe('Frete total');
});

it('never says freight without "total" in the freight help texts of quotes and purchases', function () {
    foreach ([lang_path('pt_BR/quotes.php'), lang_path('pt_BR/post_sale.php')] as $file) {
        foreach (preg_split('/\R/', File::get($file)) as $number => $line) {
            // Linhas com a palavra "frete" (ignora chaves e nomes técnicos): o texto precisa dizer "frete total" ou ser rótulo curto de coluna.
            if (preg_match("/=> '[^']*\bfrete\b(?! total)/iu", $line) && ! preg_match('/frete total/iu', $line)) {
                $offenders[] = basename($file).':'.($number + 1);
            }
        }
    }

    expect($offenders ?? [])->toBe([]);
});

it('no longer exposes a per-unit freight in the price result', function () {
    expect(method_exists(PriceResult::class, 'freightPerUnitCents'))->toBeFalse();
});
