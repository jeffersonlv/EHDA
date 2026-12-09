<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\User;
use App\Services\Plans\PlanService;

class PingTool extends BaseTool
{
    public function name(): string
    {
        return 'ping';
    }

    public function description(): string
    {
        return 'Confere a conexão. Devolve o nome da empresa e o plano. Use para testar antes de outras perguntas.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass, 'additionalProperties' => false];
    }

    public function permission(): ?string
    {
        return null;
    }

    public function run(array $args, User $user, Company $company): array
    {
        return [
            'data' => [
                'company' => $company->name,
                'plan' => app(PlanService::class)->features($company)->label(),
            ],
            'rows' => 0,
        ];
    }
}
