<?php

namespace App\Http\Requests\Suppliers;

use App\Enums\Module;
use App\Http\Requests\Concerns\ForgetsInput;
use App\Models\Supplier;
use App\Rules\Cnpj;
use App\Services\Permissions\PermissionResolver;
use App\Support\Cnpj as CnpjValue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Criar/editar fornecedor com contatos (D1) e produtos.
 *
 * - Contatos reindexados na ordem do envio; primary_contact aponta para o índice já reindexado.
 * - contacts.*.uuid: proibido na criação; na edição, só contatos DESTE fornecedor.
 * - Produtos: só com products_sync=1 e permissão de Ver produtos; senão os vínculos não mudam.
 */
class SupplierRequest extends FormRequest
{
    use ForgetsInput;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];

        if (is_string($this->input('cnpj'))) {
            // CNPJ é opcional: campo vazio vira null (não grava string vazia nem checa duplicidade).
            $cnpj = CnpjValue::normalize($this->input('cnpj'));
            $data['cnpj'] = $cnpj === '' ? null : $cnpj;
        }

        $contacts = $this->input('contacts');

        if (is_array($contacts)) {
            $primaryKey = $this->input('primary_contact');
            $clean = [];
            $primary = null;

            foreach ($contacts as $key => $row) {
                if (! is_array($row)) {
                    $clean[] = $row;

                    continue;
                }

                if ($primaryKey !== null && (string) $key === (string) $primaryKey) {
                    $primary = count($clean);
                }

                foreach (['name', 'phone', 'mobile', 'email', 'uuid'] as $field) {
                    if (isset($row[$field]) && is_string($row[$field])) {
                        $row[$field] = trim($row[$field]) === '' ? null : trim($row[$field]);
                    }
                }

                if (isset($row['email']) && is_string($row['email'])) {
                    $row['email'] = mb_strtolower($row['email']);
                }

                $clean[] = $row;
            }

            $data['contacts'] = $clean;
            $data['primary_contact'] = $primary ?? ($primaryKey === null ? null : $primaryKey);
        } elseif ($this->has('contacts_sync')) {
            // Formulário enviado sem nenhuma linha de contato: remove todos.
            $data['contacts'] = [];
        }

        $canSeeProducts = app(PermissionResolver::class)->allows($this->user(), Module::Products);

        if (! $canSeeProducts || ! $this->boolean('products_sync')) {
            $this->forgetInput('product_uuids');
        } elseif (! $this->has('product_uuids')) {
            $data['product_uuids'] = [];
        }

        // Desativar (P5) só na edição; o formulário manda active=0 + checkbox active=1.
        if (! $this->route('supplier') instanceof Supplier) {
            $this->forgetInput('active');
        }

        $this->merge($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = $this->user()->company_id;
        $current = $this->route('supplier');
        $editing = $current instanceof Supplier;

        return [
            'name' => ['required', 'string', 'max:120'],
            'legal_name' => ['required', 'string', 'max:190'],
            'cnpj' => [
                'nullable', 'string', new Cnpj,
                Rule::unique('suppliers', 'cnpj')->where('company_id', $companyId)->ignore($editing ? $current->getKey() : null),
            ],
            'active' => ['sometimes', 'boolean'],
            'contacts' => ['sometimes', 'array', 'max:20'],
            'contacts.*' => ['array:uuid,name,phone,mobile,mobile_is_whatsapp,email'],
            'contacts.*.uuid' => $editing
                ? ['nullable', 'uuid', 'distinct', Rule::exists('supplier_contacts', 'uuid')->where('supplier_id', $current->getKey())]
                : ['prohibited'],
            'contacts.*.name' => ['required', 'string', 'max:120'],
            'contacts.*.phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9()+\-\s]+$/'],
            'contacts.*.mobile_is_whatsapp' => ['nullable', 'boolean'],
            'contacts.*.mobile' => ['nullable', 'string', 'max:20', 'regex:/^[0-9()+\-\s]+$/'],
            'contacts.*.email' => ['nullable', 'string', 'email:rfc', 'max:190'],
            'primary_contact' => ['nullable', 'integer', 'min:0'],
            'product_uuids' => ['sometimes', 'array', 'max:200'],
            'product_uuids.*' => ['uuid', 'distinct', Rule::exists('products', 'uuid')->where('company_id', $companyId)],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $contacts = $this->input('contacts');

                if (! is_array($contacts)) {
                    return;
                }

                foreach ($contacts as $i => $row) {
                    if (is_array($row) && empty($row['phone']) && empty($row['mobile']) && empty($row['email'])) {
                        $validator->errors()->add("contacts.{$i}.phone", __('suppliers.validation.contact_means'));
                    }
                }

                $primary = $this->input('primary_contact');

                if ($primary !== null && is_numeric($primary) && (int) $primary >= count($contacts)) {
                    $validator->errors()->add('primary_contact', __('suppliers.validation.primary_contact'));
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'contacts.*.name' => __('validation.attributes.contact_name'),
            'contacts.*.phone' => __('validation.attributes.phone'),
            'contacts.*.mobile' => __('validation.attributes.mobile'),
            'contacts.*.email' => __('validation.attributes.email'),
            'contacts.*.uuid' => __('validation.attributes.contacts'),
            'product_uuids.*' => __('validation.attributes.product_uuids'),
        ];
    }
}
