<?php

namespace App\Http\Requests\Lists;

use App\Enums\Module;
use App\Services\Permissions\PermissionResolver;

class SupplierIndexRequest extends ListRequest
{
    /**
     * SEC1-01: sem "Ver" em Produtos, os filtros por segmento/produto são ignorados
     * (a tela nem os mostra — Y8).
     */
    protected function prepareForValidation(): void
    {
        if (! app(PermissionResolver::class)->allows($this->user(), Module::Products)) {
            $this->query->remove('segment');
            $this->query->remove('product');
        }
    }

    protected function filterRules(): array
    {
        return [
            'segment' => ['nullable', 'uuid'],
            'product' => ['nullable', 'uuid'],
        ];
    }
}
