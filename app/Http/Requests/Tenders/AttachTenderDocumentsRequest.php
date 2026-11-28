<?php

namespace App\Http\Requests\Tenders;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Anexar documentos gerais ao edital. A empresa e o "geral" são conferidos no serviço.
 */
class AttachTenderDocumentsRequest extends FormRequest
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
            'document_uuids' => ['required', 'array', 'min:1', 'max:50'],
            'document_uuids.*' => ['uuid', 'distinct'],
        ];
    }

    /**
     * @return list<string>
     */
    public function uuids(): array
    {
        return array_values($this->validated('document_uuids'));
    }
}
