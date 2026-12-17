<?php

namespace App\Http\Requests\Lists;

use App\Models\PublicBody;
use Illuminate\Validation\Rule;

class PublicBodyIndexRequest extends ListRequest
{
    protected function filterRules(): array
    {
        return [
            'sphere' => ['nullable', 'string', Rule::in(PublicBody::SPHERES)],
            'state' => ['nullable', 'string', Rule::in(PublicBody::STATES)],
        ];
    }
}
