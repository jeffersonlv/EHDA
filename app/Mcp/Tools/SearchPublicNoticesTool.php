<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\User;
use App\Services\Addons\ModuleActivation;
use App\Services\PublicNotices\PublicNoticeSearch;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SearchPublicNoticesTool extends BaseTool
{
    public function name(): string
    {
        return 'search_public_notices';
    }

    public function description(): string
    {
        return 'Busca licitações abertas do PNCP com propostas ainda abertas. Filtros: palavras no objeto ou nos itens, UF, faixa de valor estimado. Precisa do módulo Licitações abertas ativo na empresa. Devolve 20 por página.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'q' => ['type' => 'string', 'maxLength' => 200],
                'uf' => ['type' => 'array', 'maxItems' => 27, 'items' => ['type' => 'string', 'pattern' => '^[A-Z]{2}$']],
                'min_value' => ['type' => 'number', 'minimum' => 0],
                'max_value' => ['type' => 'number', 'minimum' => 0],
                'page' => ['type' => 'integer', 'minimum' => 1],
            ],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['public_notices.view'];
    }

    public function run(array $args, User $user, Company $company): array
    {
        $this->ensureActive($company);

        $data = Validator::make($args, [
            'q' => 'nullable|string|max:200',
            'uf' => 'nullable|array|max:27',
            'uf.*' => 'string|size:2|regex:/^[A-Z]{2}$/',
            'min_value' => 'nullable|numeric|min:0|max:999999999999',
            'max_value' => 'nullable|numeric|min:0|max:999999999999',
            'page' => 'nullable|integer|min:1',
        ])->validate();

        $page = $this->page($args);
        $filters = array_filter([
            'q' => $this->text($data['q'] ?? null, 200),
            'uf' => $data['uf'] ?? null,
            'min_value' => $data['min_value'] ?? null,
            'max_value' => $data['max_value'] ?? null,
        ], fn ($value) => $value !== null && $value !== []);

        // O serviço de busca lê a página da requisição HTTP; aqui ela vem dos argumentos da ferramenta.
        Paginator::currentPageResolver(fn () => $page);
        try {
            $result = app(PublicNoticeSearch::class)->search($filters, CarbonImmutable::now(), $company->timezone());
        } finally {
            Paginator::currentPageResolver(fn ($pageName = 'page') => (int) (request()->query($pageName) ?: 1));
        }

        $items = collect($result->items())->map(fn ($notice) => [
            'uuid' => $notice->uuid,
            'pncp_control_number' => $notice->pncp_control_number,
            'object' => $notice->object,
            'org_name' => $notice->org_name,
            'uf' => $notice->uf,
            'municipality' => $notice->municipality,
            'modality' => $notice->modality_name,
            'estimated_value' => $notice->budget_secret ? null : ($notice->estimated_value !== null ? number_format((float) $notice->estimated_value, 2, '.', '') : null),
            'proposals_close_at' => $this->iso($notice->proposals_close_at, $company),
        ])->values()->all();

        return ['data' => [
            'items' => $items,
            'page' => $result->currentPage(),
            'per_page' => $result->perPage(),
            'next_page' => $result->hasMorePages() ? $result->currentPage() + 1 : null,
        ], 'rows' => count($items)];
    }

    private function ensureActive(Company $company): void
    {
        if (! app(ModuleActivation::class)->isActive($company, 'public_notices')) {
            throw ValidationException::withMessages(['module' => 'Licitações abertas não estão ativas para esta empresa.']);
        }
    }
}
