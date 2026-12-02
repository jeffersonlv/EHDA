<?php

namespace App\Http\Requests\Quotes;

use App\Models\Quote;
use App\Rules\PdfFile;
use App\Support\BrazilianNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * Devolutiva do fornecedor (plano 3.3). status, response_days, answered_by e datasheet_* nunca
 * vêm do corpo. Arquivo maior que o limite volta com o tamanho na mensagem e os campos preservados.
 */
class AnswerQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];

        foreach (['price', 'freight', 'tax_pct'] as $field) {
            if (is_string($this->input($field))) {
                $data[$field] = trim($this->input($field)) === '' ? null : BrazilianNumber::parse($this->input($field));
            }
        }

        foreach (['valid_until'] as $field) {
            if (is_string($this->input($field)) && trim($this->input($field)) === '') {
                $data[$field] = null;
            }
        }

        $this->merge($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $quote = $this->route('quote');
        $today = $this->user()->company->today()->toDateString();
        $since = $quote instanceof Quote ? $quote->requested_at->toDateString() : '2000-01-01';
        $maxKb = (int) config('ehda.documents.max_kb', 10240);

        return [
            'price' => ['required', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'],
            'lead_time_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'freight' => ['nullable', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'tax_pct' => ['nullable', 'numeric', 'min:0', 'max:99.99', 'decimal:0,2'],
            'answered_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$since, 'before_or_equal:'.$today],
            'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:answered_at', 'before:2100-01-01'],
            'file' => [
                'nullable',
                'bail',
                function (string $attribute, mixed $value, \Closure $fail) use ($maxKb) {
                    if (! $value instanceof UploadedFile) {
                        return;
                    }

                    $limit = intdiv($maxKb, 1024);

                    if (in_array($value->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                        $fail(__('quotes.validation.file_too_big_unknown', ['limit' => $limit]));
                    } elseif ($value->isValid() && (int) $value->getSize() > $maxKb * 1024) {
                        $fail(__('quotes.validation.file_too_big', ['size' => number_format($value->getSize() / 1048576, 1, ',', '.'), 'limit' => $limit]));
                    }
                },
                'file',
                'extensions:pdf',
                'mimetypes:application/pdf',
                new PdfFile,
            ],
            'remove_attachment' => ['nullable', 'boolean', 'prohibits:file'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'answered_at.after_or_equal' => __('quotes.validation.answered_before_request'),
            'answered_at.before_or_equal' => __('quotes.validation.answered_future'),
            'valid_until.after_or_equal' => __('quotes.validation.valid_before_answer'),
            'price.gt' => __('quotes.validation.price_positive'),
            'remove_attachment.prohibits' => __('quotes.validation.remove_with_file'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'price' => __('quotes.fields.price'),
            'lead_time_days' => __('quotes.fields.lead_time'),
            'freight' => __('quotes.fields.freight'),
            'tax_pct' => __('quotes.fields.tax'),
            'answered_at' => __('quotes.fields.answered_at'),
            'valid_until' => __('quotes.fields.valid_until'),
            'file' => __('quotes.fields.datasheet'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function answerData(): array
    {
        return $this->safe()->only(['price', 'lead_time_days', 'freight', 'tax_pct', 'answered_at', 'valid_until']);
    }
}
