<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\User;

/**
 * Ferramenta do servidor MCP (A04c). Regras fixas:
 * - nenhuma ferramenta recebe company_id: a empresa vem do token (teste de arquitetura);
 * - a permissão é checada a cada chamada, com a matriz atual do usuário;
 * - listagens respeitam mcp.page_max; nada de exportação em massa.
 */
interface McpTool
{
    public function name(): string;

    public function description(): string;

    /** @return array<string, mixed> JSON Schema dos argumentos */
    public function inputSchema(): array;

    /** Permissões "modulo.acao" exigidas, todas (ex.: ["post_sale.view", "financials.view"]). Vazio = sem exigência própria. */
    public function permissions(): array;

    /**
     * @param  array<string, mixed>  $args
     * @return array{data: array<string, mixed>, rows: int}
     */
    public function run(array $args, User $user, Company $company): array;
}
