<?php

namespace App\Http\Requests\Lists;

use App\Enums\ProductType;
use Illuminate\Validation\Rule;

class ProductIndexRequest extends ListRequest
{
    protected function filterRules(): array
    {
        return [
            'segment' => ['nullable', 'uuid'],
            'type' => ['nullable', Rule::enum(ProductType::class)],
        ];
    }
}
