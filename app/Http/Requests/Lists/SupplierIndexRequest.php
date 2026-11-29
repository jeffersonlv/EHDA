<?php

namespace App\Http\Requests\Lists;

use App\Enums\Module;
use App\Http\Requests\Concerns\ForgetsInput;
use App\Services\Permissions\PermissionResolver;

class SupplierIndexRequest extends ListRequest
{
    use ForgetsInput;

    private const PRODUCT_FILTERS = ['segment', 'product'];

    /**
     * SEC1-01: sem "Ver" em Produtos, os filtros por segmento/produto são ignorados
     * (a tela nem os mostra — Y8). Vale para query string, formulário e JSON (R-01).
     */
    protected function prepareForValidation(): void
    {
        if (! $this->canSeeProducts()) {
            $this->forgetInput(...self::PRODUCT_FILTERS);
        }
    }

    /**
     * Defesa extra: mesmo que a chave escape da limpeza, não vira filtro sem a permissão.
     */
    public function filters(): array
    {
        $filters = parent::filters();

        return $this->canSeeProducts() ? $filters : array_diff_key($filters, array_flip(self::PRODUCT_FILTERS));
    }

    private function canSeeProducts(): bool
    {
        return app(PermissionResolver::class)->allows($this->user(), Module::Products);
    }

    protected function filterRules(): array
    {
        return [
            'segment' => ['nullable', 'uuid'],
            'product' => ['nullable', 'uuid'],
        ];
    }
}
