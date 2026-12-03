<?php

namespace App\Http\Requests\PostSale;

use App\Models\CommitmentNote;
use App\Rules\AttachmentFile;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Anexo do empenho (PDF) ou da NF (PDF ou XML) — A03b. A rota diz o tipo (default "kind"); só existe o campo "file":
 * nada de caminho, nome, tamanho ou empresa vem do cliente. Autoriza antes de validar (403, não 302).
 */
class AttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $note = $this->route('commitmentNote');

        if (! $note instanceof CommitmentNote) {
            return false;
        }

        $record = $this->route('kind') === 'invoice' ? $note->invoice : $note;

        // NF inexistente: segue para o controller (404).
        return $record === null || $this->user()->can('update', $record);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', new AttachmentFile($this->route('kind') === 'invoice' ? ['pdf', 'xml'] : ['pdf'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['file.required' => __('post_sale.attachment.required'), 'file.file' => __('post_sale.attachment.required'), 'file.uploaded' => __('post_sale.attachment.too_big')];
    }
}
