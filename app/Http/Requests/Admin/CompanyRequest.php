<?php

namespace App\Http\Requests\Admin;

use App\Models\Company;
use App\Services\Addons\ModuleActivation;
use App\Services\Platform\CompanyProvisioner;
use App\Support\Cnpj;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Criar/editar empresa (plataforma). Na edição só nome e razão social: o CNPJ não é editável (D9) e,
 * mesmo enviado, é ignorado (o controller só lê name e legal_name).
 */
class CompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('cnpj')) {
            $this->merge(['cnpj' => Cnpj::normalize((string) $this->input('cnpj'))]);
        }

        if ($this->has('admin_email')) {
            $this->merge(['admin_email' => mb_strtolower(trim((string) $this->input('admin_email')))]);
        }
    }

    public function messages(): array
    {
        return ['admin_email.unique' => __('settings.users.email_unavailable')];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = CompanyProvisioner::rules();

        if ($this->route('company') instanceof Company) {
            return ['name' => $rules['name'], 'legal_name' => $rules['legal_name']];
        }

        return $rules + [
            'modules' => ['nullable', 'array'],
            'modules.*' => ['string', Rule::in(array_keys(app(ModuleActivation::class)->catalog()))],
        ];
    }
}
