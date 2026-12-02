<?php

namespace App\Http\Requests\Settings;

use App\Enums\Module;
use App\Enums\PermissionAction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UserPermissionsRequest extends FormRequest
{
    public const VALUES = ['inherit', 'allow', 'deny'];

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
            'overrides' => ['required', 'array'],
            'overrides.*' => ['array'],
            'overrides.*.*' => ['string', 'in:'.implode(',', self::VALUES)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            foreach ((array) $this->input('overrides', []) as $module => $actions) {
                $moduleCase = Module::tryFrom((string) $module);

                foreach (array_keys((array) $actions) as $action) {
                    $actionCase = PermissionAction::tryFrom((string) $action);

                    if ($moduleCase === null || $actionCase === null || ! $moduleCase->supports($actionCase)) {
                        $validator->errors()->add('overrides', __('settings.permissions.invalid'));

                        return;
                    }
                }
            }
        }];
    }
}
