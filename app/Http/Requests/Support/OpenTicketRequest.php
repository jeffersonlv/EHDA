<?php

namespace App\Http\Requests\Support;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class OpenTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'min:10', 'max:5000'],
            'page' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'subject' => __('support_tickets.fields.subject'),
            'body' => __('support_tickets.fields.body'),
            'page' => __('support_tickets.fields.page'),
        ];
    }

    /** O assunto vai no título do e-mail: uma linha só. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('subject'))) {
            $this->merge(['subject' => Str::squish($this->input('subject'))]);
        }
    }
}
