<?php

namespace App\Http\Requests\PublicBodies;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Criar/editar órgão público: só o nome (A01; a UASG é do edital).
 */
class PublicBodyRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:190'],
        ];
    }
}
