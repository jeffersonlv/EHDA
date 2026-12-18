<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\PublicBody;
use App\Models\User;
use App\Services\Trash\TrashService;
use App\Support\Cnpj;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Regras compartilhadas de cadastro e edição de órgão público via MCP (espelho do PublicBodyRequest da tela).
 * Nome obrigatório (quando informado); dados complementares opcionais. O CNPJ nunca bloqueia: dígito inválido
 * ou repetido na empresa vira aviso na prévia, como na tela.
 */
abstract class BasePublicBodyWriteTool extends BaseTool implements McpWriteTool
{
    /** Campos gravados, com o limite de tamanho de cada um (mesmo teto da tela). */
    protected const FIELD_MAX = [
        'name' => 190,
        'cnpj' => 20,
        'city' => 120,
        'address' => 255,
        'phone' => 30,
        'email' => 190,
        'responsible_name' => 120,
        'responsible_contact' => 120,
        'purchase_portal' => 255,
        'notes' => 2000,
    ];

    /** Campos com lista fechada de valores. */
    protected const FIELD_ENUM = [
        'sphere' => PublicBody::SPHERES,
        'power' => PublicBody::POWERS,
        'state' => PublicBody::STATES,
    ];

    /** @return array<string, mixed> propriedades JSON Schema de todos os campos gravados */
    protected function fieldProperties(): array
    {
        $properties = [];

        foreach (self::FIELD_MAX as $field => $max) {
            $properties[$field] = ['type' => 'string', 'maxLength' => $max];
        }

        $properties['cnpj']['description'] = 'CNPJ com ou sem máscara. Opcional.';
        $properties['email']['description'] = 'E-mail de contato do órgão. Opcional.';
        $properties['purchase_portal']['description'] = 'Endereço (http/https) do portal de compras. Opcional.';

        foreach (self::FIELD_ENUM as $field => $values) {
            $properties[$field] = ['type' => 'string', 'enum' => $values];
        }

        return $properties;
    }

    /**
     * Normaliza só os campos presentes em $args: texto aparado, vazio vira null e o CNPJ sem máscara.
     *
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    protected function normalizeFields(array $args): array
    {
        $fields = [];

        foreach (array_merge(array_keys(self::FIELD_MAX), array_keys(self::FIELD_ENUM)) as $field) {
            if (! array_key_exists($field, $args)) {
                continue;
            }

            $value = is_string($args[$field]) ? trim($args[$field]) : null;
            $fields[$field] = $value === '' ? null : $value;
        }

        if (isset($fields['cnpj'])) {
            $fields['cnpj'] = Cnpj::normalize($fields['cnpj']);
        }

        return $fields;
    }

    /**
     * Valida os campos presentes. Nome repetido entre órgãos ativos da empresa é recusado; $ignoreId
     * deixa a edição manter o próprio nome.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    protected function validateFields(array $fields, Company $company, ?int $ignoreId = null): array
    {
        $rules = [
            'name' => [
                'sometimes', 'required', 'string', 'max:'.self::FIELD_MAX['name'],
                Rule::unique('public_bodies', 'name')
                    ->where('company_id', $company->getKey())
                    ->whereNull('deleted_at')
                    ->ignore($ignoreId),
            ],
            'cnpj' => ['sometimes', 'nullable', 'string', 'max:'.self::FIELD_MAX['cnpj']],
            'email' => ['sometimes', 'nullable', 'email:rfc', 'max:'.self::FIELD_MAX['email']],
            'purchase_portal' => ['sometimes', 'nullable', 'url:http,https', 'max:'.self::FIELD_MAX['purchase_portal']],
        ];

        foreach (array_keys(self::FIELD_MAX) as $field) {
            $rules[$field] ??= ['sometimes', 'nullable', 'string', 'max:'.self::FIELD_MAX[$field]];
        }

        foreach (self::FIELD_ENUM as $field => $values) {
            $rules[$field] = ['sometimes', 'nullable', 'string', Rule::in($values)];
        }

        return Validator::make($fields, $rules)->validate();
    }

    /**
     * Avisos de CNPJ que não bloqueiam a gravação (mesmos textos da tela).
     *
     * @return list<string>
     */
    protected function cnpjWarnings(?string $cnpj, Company $company, ?int $ignoreId = null): array
    {
        if ($cnpj === null || $cnpj === '') {
            return [];
        }

        $warnings = [];

        if (! Cnpj::isValid($cnpj)) {
            $warnings[] = __('public_bodies.warnings.cnpj_invalid');
        }

        $other = PublicBody::query()
            ->where('cnpj', $cnpj)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->value('name');

        if ($other !== null) {
            $warnings[] = __('public_bodies.warnings.cnpj_duplicate', ['name' => $other]);
        }

        return $warnings;
    }

    /** Apaga órgãos da lixeira com o mesmo nome (como a tela faz ao gravar). Só roda na confirmação. */
    protected function purgeTrashedTwin(?string $name, ?int $exceptId = null): void
    {
        if ($name === null) {
            return;
        }

        app(TrashService::class)->purgeTwins(PublicBody::class, 'name', $name, $exceptId);
    }

    /** Órgão da empresa do token pelo uuid. Outra empresa ou uuid inexistente: mesma resposta. */
    protected function findBody(string $uuid): PublicBody
    {
        return PublicBody::query()->where('uuid', $uuid)->first()
            ?? throw ValidationException::withMessages(['public_body' => 'Órgão não encontrado nesta empresa.']);
    }

    public function permissions(): array
    {
        return [];
    }

    public function run(array $args, User $user, Company $company): array
    {
        throw new \LogicException('Ferramenta de escrita: use prepare() e confirm_action.');
    }
}
