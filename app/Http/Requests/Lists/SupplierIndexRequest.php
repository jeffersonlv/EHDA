<?php

namespace App\Http\Requests\Lists;

class SupplierIndexRequest extends ListRequest
{
    protected function filterRules(): array
    {
        return [
            'segment' => ['nullable', 'uuid'],
            'product' => ['nullable', 'uuid'],
        ];
    }
}
