<?php

namespace App\Http\Controllers;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\ValidationException;

abstract class Controller
{
    use AuthorizesRequests;

    /**
     * Criação em que o nome é único por empresa: se duas requisições passam juntas pela validação, a unique do
     * banco vira o mesmo erro 422 de "nome já em uso" (e não um 500).
     *
     * @template T
     *
     * @param  callable(): T  $create
     * @return T
     */
    protected function createOrFail(callable $create): mixed
    {
        try {
            return $create();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => __('validation.unique', ['attribute' => __('validation.attributes.name')])]);
        }
    }
}
