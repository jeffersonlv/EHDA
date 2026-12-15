<?php

namespace App\Http\Requests\Suppliers;

use App\Rules\CatalogFile;
use Illuminate\Foundation\Http\FormRequest;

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
        ];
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
