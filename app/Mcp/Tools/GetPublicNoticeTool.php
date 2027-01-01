<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\Pncp\PublicNotice;
use App\Models\User;
use App\Services\Addons\ModuleActivation;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class GetPublicNoticeTool extends BaseTool
{
    public function name(): string
    {
        return 'get_public_notice';
    }

    public function description(): string
    {
        return 'Ficha de uma licitação aberta do PNCP pelo uuid (de search_public_notices): órgão, objeto, modalidade, datas de proposta, valor estimado (vazio quando sigiloso) e links de origem. Precisa do módulo Licitações abertas ativo.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'notice' => ['type' => 'string', 'description' => 'uuid da licitação, como vem em search_public_notices.'],
            ],
            'required' => ['notice'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['public_notices.view'];
    }

    public function run(array $args, User $user, Company $company): array
    {
        if (! app(ModuleActivation::class)->isActive($company, 'public_notices')) {
            throw ValidationException::withMessages(['module' => 'Licitações abertas não estão ativas para esta empresa.']);
        }

        $uuid = Validator::make($args, ['notice' => ['required', 'string', 'uuid']])->validate()['notice'];
        $notice = PublicNotice::query()->where('uuid', $uuid)->first()
            ?? throw ValidationException::withMessages(['notice' => 'Licitação não encontrada.']);

        return ['data' => [
            'uuid' => $notice->uuid,
            'pncp_control_number' => $notice->pncp_control_number,
            'object' => $notice->object,
            'org_name' => $notice->org_name,
            'org_cnpj' => $notice->org_cnpj,
            'org_sphere' => $notice->org_sphere,
            'uf' => $notice->uf,
            'municipality' => $notice->municipality,
            'modality' => $notice->modality_name,
            'dispute_mode' => $notice->dispute_mode_name,
            'estimated_value' => $notice->budget_secret || $notice->estimated_value === null ? null : number_format((float) $notice->estimated_value, 2, '.', ''),
            'proposals_open_at' => $this->iso($notice->proposals_open_at, $company),
            'proposals_close_at' => $this->iso($notice->proposals_close_at, $company),
            'situation' => $notice->situation,
            'source_url' => $notice->source_url,
            'pncp_url' => $notice->pncp_url,
        ], 'rows' => 1];
    }
}
