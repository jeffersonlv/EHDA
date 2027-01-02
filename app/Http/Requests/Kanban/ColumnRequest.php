<?php

namespace App\Http\Requests\Kanban;

use App\Enums\KanbanTone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ColumnRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:60'],
            'tone' => ['required', Rule::enum(KanbanTone::class)],
            'card_limit' => ['nullable', 'integer', 'min:1', 'max:999'],
            'is_done' => ['required', 'boolean'],
        ];
    }
}
