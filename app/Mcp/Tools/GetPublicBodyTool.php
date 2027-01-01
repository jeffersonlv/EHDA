<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\PublicBody;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class GetPublicBodyTool extends BaseTool
{
    public function name(): string
    {
        return 'get_public_body';
    }

    public function description(): string
    {
        return 'Ficha completa de um órgão público pelo uuid (de list_public_bodies): dados de contato, responsável, portal e observações.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'public_body' => ['type' => 'string', 'description' => 'uuid do órgão, como vem em list_public_bodies.'],
            ],
            'required' => ['public_body'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['public_bodies.view'];
    }

    public function run(array $args, User $user, Company $company): array
    {
        $uuid = Validator::make($args, ['public_body' => ['required', 'string', 'uuid']])->validate()['public_body'];

        $body = PublicBody::query()->where('uuid', $uuid)->first()
            ?? throw ValidationException::withMessages(['public_body' => 'Órgão não encontrado.']);

        return ['data' => [
            'uuid' => $body->uuid,
            'name' => $body->name,
            'cnpj' => $body->cnpj,
            'sphere' => $body->sphere,
            'power' => $body->power,
            'state' => $body->state,
            'city' => $body->city,
            'address' => $body->address,
            'phone' => $body->phone,
            'email' => $body->email,
            'responsible_name' => $body->responsible_name,
            'responsible_contact' => $body->responsible_contact,
            'purchase_portal' => $body->purchase_portal,
            'notes' => $body->notes,
        ], 'rows' => 1];
    }
}
