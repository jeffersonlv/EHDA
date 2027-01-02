<?php

namespace App\Services\Kanban;

use App\Enums\Module;
use App\Models\KanbanCard;
use App\Models\User;
use App\Services\Addons\ModuleActivation;
use App\Services\Permissions\PermissionResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Cartões do Kanban ligados a edital, órgão, produto ou fornecedor (ADR-0030, emenda de 02/01/2027).
 * Só mostra cartões de quadros que o usuário enxerga, e só com o módulo ligado e a permissão de Ver.
 */
class CardLinks
{
    /**
     * @return Collection<int, KanbanCard>
     */
    public static function visibleFor(string $foreignKey, int $id, User $user): Collection
    {
        if (! in_array($foreignKey, ['tender_id', 'public_body_id', 'product_id', 'supplier_id'], true)) {
            throw new \InvalidArgumentException($foreignKey);
        }

        if (! app(ModuleActivation::class)->isActive($user->company, 'kanban')
            || ! app(PermissionResolver::class)->allows($user, Module::Kanban)) {
            return collect();
        }

        return KanbanCard::query()
            ->where($foreignKey, $id)
            ->whereNull('archived_at')
            ->whereHas('board', fn (Builder $b) => $b->visibleTo($user))
            ->with(['board:id,uuid,name', 'column:id,name'])
            ->orderBy('title')
            ->get();
    }
}
