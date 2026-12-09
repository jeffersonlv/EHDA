<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\User;

/**
 * Ferramenta de escrita (A04c §2). Nunca grava na primeira chamada:
 * - prepare() valida e normaliza os argumentos; o resultado vira a prévia mostrada ao usuário;
 * - execute() grava, e só roda pela ferramenta confirm_action com a prévia guardada (uma vez, 10 minutos).
 */
interface McpWriteTool extends McpTool
{
    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed> argumentos normalizados (a prévia)
     */
    public function prepare(array $args, User $user, Company $company): array;

    /**
     * @param  array<string, mixed>  $prepared  o que prepare() devolveu
     * @return array{data: array<string, mixed>, rows: int}
     */
    public function execute(array $prepared, User $user, Company $company): array;
}
