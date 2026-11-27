<?php

namespace App\Rules;

use App\Support\Cnpj as CnpjValue;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Valida CNPJ com ou sem máscara, numérico ou alfanumérico (P8). Reutilizada no M1 (fornecedores).
 */
class Cnpj implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! CnpjValue::isValid($value)) {
            $fail('validation.cnpj')->translate();
        }
    }
}
