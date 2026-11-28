<?php

namespace App\Http\Requests\Documents;

use App\Enums\DocumentType;
use App\Models\Document;
use App\Rules\PdfFile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Criar/editar documento geral. path, size, original_name, tender_id e company_id
 * nunca vêm do request (fora das regras e do $fillable).
 */
class DocumentRequest extends FormRequest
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
        $editing = $this->route('document') instanceof Document;
        $maxKb = (int) config('ehda.documents.max_kb', 10240);

        return [
            'name' => ['required', 'string', 'max:190'],
            'type' => ['required', Rule::enum(DocumentType::class)->only(DocumentType::general())],
            'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'file' => [
                $editing ? 'nullable' : 'required',
                'file',
                'extensions:pdf',
                'mimetypes:application/pdf',
                'max:'.$maxKb,
                new PdfFile,
            ],
        ];
    }

    /**
     * @return array{type: string, name: string, valid_until: ?string}
     */
    public function documentData(): array
    {
        return [
            'name' => (string) $this->validated('name'),
            'type' => (string) $this->validated('type'),
            'valid_until' => $this->validated('valid_until'),
        ];
    }
}
