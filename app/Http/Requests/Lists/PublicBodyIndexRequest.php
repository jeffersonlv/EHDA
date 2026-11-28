<?php

namespace App\Http\Requests\Lists;

class PublicBodyIndexRequest extends ListRequest
{
    protected function filterRules(): array
    {
        return [];
    }
}
