<?php

namespace App\Http\Requests\Settings;

use DateTimeZone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompanySettingsRequest extends FormRequest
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
            'document_alert_days' => ['required', 'integer', 'min:1', 'max:365'],
            'timezone' => ['required', 'string', Rule::in(DateTimeZone::listIdentifiers())],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9()+\-\s]+$/'],
            'phone_is_whatsapp' => ['nullable', 'boolean'],
            'input_formatting' => ['nullable', 'boolean'],
        ];
    }
}
