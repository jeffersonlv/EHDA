<?php

namespace App\Http\Requests\Products;

use App\Enums\Module;
use App\Enums\ProductType;
use App\Http\Requests\Concerns\ForgetsInput;
use App\Models\Product;
use App\Services\Permissions\PermissionResolver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Criar/editar produto/serviço. Segmento e fornecedores só da empresa do usuário.
 *
 * Vínculo com fornecedores: só quando o formulário envia suppliers_sync=1 (o seletor
 * apareceu) e o usuário pode Ver fornecedores; senão os vínculos não mudam.
 */
class ProductRequest extends FormRequest
{
    use ForgetsInput;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $canSeeSuppliers = app(PermissionResolver::class)->allows($this->user(), Module::Suppliers);

        if (! $canSeeSuppliers || ! $this->boolean('suppliers_sync')) {
            $this->forgetInput('supplier_uuids');
        } elseif (! $this->has('supplier_uuids')) {
            $this->merge(['supplier_uuids' => []]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = $this->user()->company_id;
        $current = $this->route('product');

        return [
            'name' => [
                'required', 'string', 'max:190',
                Rule::unique('products', 'name')->where('company_id', $companyId)->ignore($current instanceof Product ? $current->getKey() : null),
            ],
            'type' => ['required', Rule::enum(ProductType::class)],
            'segment' => ['required', 'uuid', Rule::exists('segments', 'uuid')->where('company_id', $companyId)],
            'unit' => ['nullable', 'string', 'max:30'],
            'description' => ['nullable', 'string', 'max:5000'],
            'specification' => ['nullable', 'string', 'max:20000'],
            'supplier_uuids' => ['sometimes', 'array', 'max:100'],
            'supplier_uuids.*' => ['uuid', 'distinct', Rule::exists('suppliers', 'uuid')->where('company_id', $companyId)],
        ];
    }
}
