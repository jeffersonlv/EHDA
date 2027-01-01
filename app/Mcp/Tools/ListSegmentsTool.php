<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\Segment;
use App\Models\User;

class ListSegmentsTool extends BaseTool
{
    public function name(): string
    {
        return 'list_segments';
    }

    public function description(): string
    {
        return 'Lista os segmentos da empresa com uuid e nome. Use o uuid do segmento ao criar ou alterar um produto.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass, 'additionalProperties' => false];
    }

    public function permissions(): array
    {
        return ['products.view'];
    }

    public function run(array $args, User $user, Company $company): array
    {
        $rows = Segment::query()->orderBy('name')->limit(100)->get(['uuid', 'name']);

        return ['data' => ['items' => $rows->map(fn (Segment $s) => ['uuid' => $s->uuid, 'name' => $s->name])->values()->all()], 'rows' => $rows->count()];
    }
}
