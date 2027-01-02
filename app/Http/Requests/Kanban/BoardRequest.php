<?php

namespace App\Http\Requests\Kanban;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BoardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_private' => ['required', 'boolean'],
            'members' => ['array', 'max:200'],
            'members.*' => ['uuid', Rule::exists('users', 'uuid')->where('company_id', $this->user()->company_id)->where('active', true)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function boardData(): array
    {
        return $this->safe()->only(['name', 'description', 'is_private']);
    }
}
