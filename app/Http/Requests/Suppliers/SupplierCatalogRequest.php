<?php

namespace App\Http\Requests\Suppliers;

use App\Rules\CatalogFile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Item do catálogo: um arquivo OU um link externo (nunca os dois). Os campos vêm com prefixo catalog_
 * para não colidir com os erros do formulário do fornecedor.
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
        return [
            'catalog_file' => ['required_without:catalog_url', 'prohibits:catalog_url', 'file', 'max:'.(int) config('ehda.documents.max_kb', 10240), new CatalogFile],
            'catalog_url' => ['nullable', 'required_without:catalog_file', 'prohibits:catalog_file', 'url:http,https', 'max:2048'],
            // Quem informa um link responde por ele; se for http (sem criptografia), confirma o risco à parte.
            // 'in:1' (e não 'accepted', que roda mesmo sem o campo) só vale quando o link vem preenchido.
            'catalog_link_consent' => ['required_with:catalog_url', Rule::in(['1'])],
            'catalog_http_consent' => [Rule::requiredIf(fn () => $this->isHttpLink()), Rule::in(['1'])],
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
            'catalog_file.required_without' => __('suppliers.catalog.errors.source_required'),
            'catalog_url.required_without' => __('suppliers.catalog.errors.source_required'),
            'catalog_file.prohibits' => __('suppliers.catalog.errors.one_source'),
            'catalog_url.prohibits' => __('suppliers.catalog.errors.one_source'),
            'catalog_url.url' => __('suppliers.catalog.errors.url'),
            'catalog_link_consent.required_with' => __('suppliers.catalog.errors.consent_required'),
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
     * @return array{name: ?string, description: ?string, url: ?string}
     */
    public function catalogData(): array
    {
        return [
            'name' => $this->validated('catalog_name'),
            'description' => $this->validated('catalog_description'),
            'url' => $this->validated('catalog_url'),
        ];
    }
}
