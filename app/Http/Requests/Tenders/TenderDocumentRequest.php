<?php

namespace App\Http\Requests\Tenders;

use App\Enums\DocumentType;
use App\Rules\PdfFile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Envio de documento específico do edital (ADR-0006). Mesmas regras de arquivo do M1;
 * todos os tipos (inclusive Edital e Proposta). tender_id/path/size nunca vêm do request.
 */
class TenderDocumentRequest extends FormRequest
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
            'file' => ['required', 'file', 'extensions:pdf', 'mimetypes:application/pdf', 'max:'.(int) config('ehda.documents.max_kb', 10240), new PdfFile],
            'type' => ['required', Rule::enum(DocumentType::class)],
            'name' => ['nullable', 'string', 'max:190'],
            'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
        ];
    }

    /**
     * @return array{type: string, name: ?string, valid_until: ?string}
     */
    public function documentData(): array
    {
        return [
            'type' => (string) $this->validated('type'),
            'name' => $this->validated('name'),
            'valid_until' => $this->validated('valid_until'),
        ];
    }
}
