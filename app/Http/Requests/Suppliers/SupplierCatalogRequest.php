<?php

namespace App\Http\Requests\Suppliers;

use App\Rules\CatalogFile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * Item do catálogo: o usuário escolhe arquivo OU link (catalog_kind). Só os campos do tipo escolhido são validados
 * e gravados; o outro é ignorado mesmo que venha preenchido. Campos com prefixo catalog_ para não colidir com o
 * formulário do fornecedor.
 */
class SupplierCatalogRequest extends FormRequest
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
        $maxKb = (int) config('ehda.documents.max_kb', 10240);

        return [
            'catalog_kind' => ['required', Rule::in(['file', 'link'])],
            // exclude_unless: o campo do outro tipo nem é validado.
            'catalog_file' => ['exclude_unless:catalog_kind,file', 'required', 'file', 'max:'.$maxKb, new CatalogFile],
            'catalog_file_consent' => ['exclude_unless:catalog_kind,file', 'required', Rule::in(['1'])],
            'catalog_url' => ['exclude_unless:catalog_kind,link', 'required', 'url:http,https', 'max:2048'],
            // 'in:1' (e não 'accepted', que roda mesmo sem o campo) é o aceite de quem responde pelo link.
            'catalog_link_consent' => ['exclude_unless:catalog_kind,link', 'required', Rule::in(['1'])],
            'catalog_http_consent' => ['exclude_unless:catalog_kind,link', Rule::requiredIf(fn () => $this->isHttpLink()), Rule::in(['1'])],
            'catalog_name' => ['nullable', 'string', 'max:190'],
            'catalog_description' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'catalog_kind.required' => __('suppliers.catalog.errors.kind_required'),
            'catalog_kind.in' => __('suppliers.catalog.errors.kind_required'),
            'catalog_file.required' => __('suppliers.catalog.errors.file_required'),
            'catalog_file_consent.required' => __('suppliers.catalog.errors.file_consent_required'),
            'catalog_file_consent.in' => __('suppliers.catalog.errors.file_consent_required'),
            'catalog_url.required' => __('suppliers.catalog.errors.url_required'),
            'catalog_url.url' => __('suppliers.catalog.errors.url'),
            'catalog_link_consent.required' => __('suppliers.catalog.errors.consent_required'),
            'catalog_link_consent.in' => __('suppliers.catalog.errors.consent_required'),
            'catalog_http_consent.required' => __('suppliers.catalog.errors.http_consent_required'),
            'catalog_http_consent.in' => __('suppliers.catalog.errors.http_consent_required'),
        ];
    }

    public function isHttpLink(): bool
    {
        return str_starts_with(strtolower((string) $this->input('catalog_url')), 'http://');
    }

    /**
     * Arquivo enviado, só quando a escolha é arquivo.
     */
    public function catalogFile(): ?UploadedFile
    {
        return $this->input('catalog_kind') === 'file' ? $this->file('catalog_file') : null;
    }

    /**
     * @return array{name: ?string, description: ?string, url: ?string}
     */
    public function catalogData(): array
    {
        $isLink = $this->input('catalog_kind') === 'link';

        return [
            'name' => $this->validated('catalog_name'),
            'description' => $this->validated('catalog_description'),
            'url' => $isLink ? $this->validated('catalog_url') : null,
        ];
    }
}
