<?php

namespace App\Http\Requests\Lists;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Filtros de lista (busca + paginação). A mesma validação serve à lista e ao export.
 * Filtro com UUID de outra empresa não dá erro nem vaza: só não encontra nada.
 */
abstract class ListRequest extends FormRequest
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
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            ...$this->filterRules(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    abstract protected function filterRules(): array;

    /**
     * Filtros validados, sem a página.
     *
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        return array_filter(
            array_diff_key($this->validated(), ['page' => true]),
            fn ($value) => $value !== null && $value !== '',
        );
    }
}
