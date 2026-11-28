<?php

namespace App\Http\Requests\Lists;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use Illuminate\Validation\Rule;

class DocumentIndexRequest extends ListRequest
{
    protected function filterRules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(DocumentStatus::class)],
            'type' => ['nullable', Rule::enum(DocumentType::class)],
            // M2: aba "Específicas de editais".
            'tab' => ['nullable', Rule::in(['general', 'specific'])],
        ];
    }
}
