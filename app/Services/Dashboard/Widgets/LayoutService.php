<?php

namespace App\Services\Dashboard\Widgets;

use App\Models\DashboardLayoutVersion;
use App\Models\DashboardWidget;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Layout do dashboard de cada usuário (ADR-0031). É o único que grava posição, largura, visibilidade e histórico.
 *
 * Toda alteração tira uma foto do layout antes (DashboardLayoutVersion), para o usuário poder desfazer. Os widgets
 * que ele não enxerga mais (perdeu "Ver") continuam guardados, mas não aparecem nem respondem dados.
 */
class LayoutService
{
    /** Quantas versões guardar por usuário. */
    public const MAX_VERSIONS = 20;

    public function __construct(private readonly WidgetCatalog $catalog) {}

    /**
     * Na primeira visita o usuário recebe o layout do próprio perfil.
     */
    public function ensureLayout(User $user): void
    {
        if (DashboardWidget::query()->where('user_id', $user->getKey())->exists()) {
            return;
        }

        $this->replaceWith($user, $this->catalog->defaultWidgets($user));
    }

    /**
     * @return Collection<int, DashboardWidget>
     */
    public function rows(User $user): Collection
    {
        return DashboardWidget::query()
            ->where('user_id', $user->getKey())
            ->orderBy('position')
            ->orderBy('id')
            ->get();
    }

    /**
     * Adiciona um widget no fim do layout. Se ele já estiver no layout oculto, só volta a aparecer.
     *
     * @return bool false se o widget já está visível
     */
    public function add(User $user, string $key): bool
    {
        $existing = $this->rows($user)->firstWhere('widget', $key);

        if ($existing !== null && ! $existing->hidden) {
            return false;
        }

        $this->snapshot($user, 'adicionar');

        if ($existing !== null) {
            $existing->update(['hidden' => false]);

            return true;
        }

        $widget = new DashboardWidget([
            'widget' => $key,
            'position' => ($this->rows($user)->max('position') ?? 0) + 1,
            'width' => $this->defaultWidth($key),
            'hidden' => false,
        ]);
        $widget->user_id = $user->getKey();
        $widget->save();

        return true;
    }

    public function update(User $user, string $key, ?int $width = null, ?bool $hidden = null): void
    {
        $row = $this->rows($user)->firstWhere('widget', $key);

        if ($row === null) {
            return;
        }

        $this->snapshot($user, 'ajustar');

        $changes = array_filter(['width' => $width, 'hidden' => $hidden], fn ($value) => $value !== null);
        $row->update($changes);
    }

    public function remove(User $user, string $key): void
    {
        $row = $this->rows($user)->firstWhere('widget', $key);

        if ($row === null) {
            return;
        }

        $this->snapshot($user, 'remover');
        $row->delete();
    }

    /**
     * Nova ordem: as chaves pedidas vêm primeiro, na ordem dada; os demais widgets seguem na ordem atual.
     *
     * @param  list<string>  $keys
     */
    public function reorder(User $user, array $keys): void
    {
        $rows = $this->rows($user);
        $known = $rows->pluck('widget')->all();
        $requested = array_values(array_unique(array_intersect($keys, $known)));
        $ordered = [...$requested, ...array_values(array_diff($known, $requested))];

        $this->snapshot($user, 'reordenar');

        DB::transaction(function () use ($rows, $ordered) {
            foreach ($rows as $row) {
                $row->update(['position' => array_search($row->widget, $ordered, true) + 1]);
            }
        });
    }

    /**
     * Aplica um modelo pronto (ADR-0031, fase 2). Só entram os widgets que o usuário enxerga.
     */
    public function applyTemplate(User $user, string $template): void
    {
        $keys = WidgetCatalog::TEMPLATES[$template]['widgets'] ?? [];

        $this->snapshot($user, 'modelo');
        $this->replaceWith($user, $this->catalog->allowedOnly($user, $keys));
    }

    public function resetToDefault(User $user): void
    {
        $this->snapshot($user, 'restaurar padrão');
        $this->replaceWith($user, $this->catalog->defaultWidgets($user));
    }

    /**
     * Volta a uma versão guardada. O layout atual vira uma versão nova antes, então restaurar também se desfaz.
     */
    public function restore(User $user, DashboardLayoutVersion $version): void
    {
        $this->snapshot($user, 'antes de restaurar');

        $items = collect($version->layout)
            ->filter(fn (array $item) => $this->catalog->exists($item['widget'] ?? ''))
            ->values()
            ->all();

        $this->replaceWith($user, $items, fromSnapshot: true);
    }

    /**
     * @return Collection<int, DashboardLayoutVersion>
     */
    public function versions(User $user): Collection
    {
        return DashboardLayoutVersion::query()
            ->where('user_id', $user->getKey())
            ->latest('id')
            ->limit(10)
            ->get();
    }

    /**
     * Largura inicial pelo tipo: KPIs em 1/3, listas em metade, alertas e o resumo de atividades em linha inteira.
     */
    public function defaultWidth(string $key): int
    {
        if (in_array($key, ['alerts', 'activities_summary'], true)) {
            return 12;
        }

        return $this->catalog->definition($key)['kind'] === 'kpis' ? 4 : WidgetCatalog::DEFAULT_WIDTH;
    }

    /**
     * Foto do layout atual antes de uma alteração. Guarda só as últimas MAX_VERSIONS.
     */
    private function snapshot(User $user, string $reason): void
    {
        $layout = $this->rows($user)->map(fn (DashboardWidget $row) => [
            'widget' => $row->widget,
            'position' => $row->position,
            'width' => $row->width,
            'hidden' => $row->hidden,
        ])->values()->all();

        $version = new DashboardLayoutVersion(['reason' => $reason, 'layout' => $layout]);
        $version->user_id = $user->getKey();
        $version->save();

        $stale = DashboardLayoutVersion::query()
            ->where('user_id', $user->getKey())
            ->orderByDesc('id')
            ->pluck('id')
            ->slice(self::MAX_VERSIONS)
            ->values();

        if ($stale->isNotEmpty()) {
            DashboardLayoutVersion::query()->whereIn('id', $stale)->delete();
        }
    }

    /**
     * Troca o layout inteiro. $items: [widget, width, hidden?] ou, com $fromSnapshot, [widget, position, width, hidden].
     *
     * @param  list<array<string, mixed>>  $items  chaves do catálogo ou linhas de versão
     */
    private function replaceWith(User $user, array $items, bool $fromSnapshot = false): void
    {
        DB::transaction(function () use ($user, $items, $fromSnapshot) {
            DashboardWidget::query()->where('user_id', $user->getKey())->delete();

            foreach (array_values($items) as $index => $item) {
                $key = $fromSnapshot ? (string) $item['widget'] : (string) $item;
                $row = new DashboardWidget([
                    'widget' => $key,
                    'position' => $fromSnapshot ? (int) ($item['position'] ?? $index + 1) : $index + 1,
                    'width' => $fromSnapshot ? (int) ($item['width'] ?? WidgetCatalog::DEFAULT_WIDTH) : $this->defaultWidth($key),
                    'hidden' => $fromSnapshot ? (bool) ($item['hidden'] ?? false) : false,
                ]);
                $row->user_id = $user->getKey();
                $row->save();
            }
        });
    }
}
