<?php

namespace App\Http\Requests\Settings;

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Models\Role;
use App\Support\ActingCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class RoleRequest extends FormRequest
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
        $current = $this->route('role');
        $companyId = ActingCompany::idFor($this->user());

        return [
            'name' => [
                'required', 'string', 'max:80',
                // Nome único por empresa, sem diferenciar maiúsculas (igual em MySQL e SQLite).
                function (string $attribute, mixed $value, \Closure $fail) use ($current, $companyId) {
                    $taken = Role::query()
                        ->where('company_id', $companyId)
                        ->whereRaw('lower(name) = ?', [mb_strtolower(trim((string) $value))])
                        ->when($current instanceof Role, fn ($query) => $query->whereKeyNot($current->getKey()))
                        ->exists();

                    if ($taken) {
                        $fail(__('settings.roles.name_taken'));
                    }
                },
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'matrix' => ['nullable', 'array'],
            'matrix.*' => ['array'],
            'matrix.*.*' => ['string'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            foreach ((array) $this->input('matrix', []) as $module => $actions) {
                $moduleCase = Module::tryFrom((string) $module);

                foreach ((array) $actions as $action) {
                    $actionCase = PermissionAction::tryFrom((string) $action);

                    if ($moduleCase === null || $actionCase === null || ! $moduleCase->supports($actionCase)) {
                        $validator->errors()->add('matrix', __('settings.roles.matrix_invalid'));

                        return;
                    }
                }
            }
        }];
    }

    /**
     * @return array<string, list<string>>
     */
    public function matrix(): array
    {
        return array_map(fn ($actions) => array_values((array) $actions), (array) $this->validated('matrix', []));
    }
}
