<?php

namespace App\Http\Controllers;

use App\Models\DashboardLayoutVersion;
use App\Models\User;
use App\Services\Dashboard\Widgets\DashboardPeriod;
use App\Services\Dashboard\Widgets\LayoutService;
use App\Services\Dashboard\Widgets\WidgetCatalog;
use App\Services\Dashboard\Widgets\WidgetData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

/**
 * Dashboard modular do usuário (ADR-0031). Cada pessoa monta o próprio layout: adiciona, oculta, remove,
 * redimensiona e reordena widgets do catálogo, aplica um modelo pronto ou volta a uma versão anterior.
 *
 * Widget sem "Ver" na origem não aparece nem responde dados, e o layout só mexe nas linhas do próprio usuário.
 * Erro em um widget não derruba a página: ele mostra o próprio estado de erro.
 */
class CustomDashboardController extends Controller
{
    public function __construct(
        private readonly WidgetCatalog $catalog,
        private readonly LayoutService $layout,
        private readonly WidgetData $data,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $period = $this->period($request);

        $this->layout->ensureLayout($user);

        $rows = $this->layout->rows($user)->filter(fn ($row) => $this->catalog->allowed($user, $row->widget))->values();
        $visible = $rows->where('hidden', false)->values();
        $hidden = $rows->where('hidden', true)->values();

        $present = $rows->pluck('widget')->all();
        $library = array_values(array_diff($this->catalog->keysFor($user), $present));

        return view('dashboard-custom.index', [
            'period' => $period,
            'periodOptions' => DashboardPeriod::OPTIONS,
            'widgets' => $this->cards($user, $visible->pluck('widget')->all(), $visible->pluck('width')->all(), $period),
            'periodQuery' => $this->periodQuery($period),
            'hiddenWidgets' => $hidden->map(fn ($row) => ['key' => $row->widget, 'title' => $this->catalog->title($row->widget)])->all(),
            'library' => array_map(fn (string $key) => ['key' => $key, 'title' => $this->catalog->title($key)], $library),
            'templates' => WidgetCatalog::TEMPLATES,
            'versions' => $this->layout->versions($user),
            'isAdmin' => $user->isCompanyAdmin(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $key = (string) $request->input('widget', '');
        $this->requireAllowed($request->user(), $key);

        $added = $this->layout->add($request->user(), $key);

        return back()->with('status', $added ? __('widgets.flash.added') : __('widgets.flash.already_visible'));
    }

    public function update(Request $request, string $widget): RedirectResponse
    {
        $this->requireKnown($widget);

        $validated = $request->validate([
            'width' => ['nullable', 'integer', 'in:'.implode(',', WidgetCatalog::WIDTHS)],
            'hidden' => ['nullable', 'boolean'],
        ]);

        $this->layout->update(
            $request->user(),
            $widget,
            isset($validated['width']) ? (int) $validated['width'] : null,
            isset($validated['hidden']) ? (bool) $validated['hidden'] : null,
        );

        return back()->with('status', __('widgets.flash.updated'));
    }

    public function destroy(Request $request, string $widget): RedirectResponse
    {
        $this->requireKnown($widget);
        $this->layout->remove($request->user(), $widget);

        return back()->with('status', __('widgets.flash.removed'));
    }

    public function reorder(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'keys' => ['required', 'array', 'max:50'],
            'keys.*' => ['string', 'max:60'],
        ]);

        $this->layout->reorder($request->user(), $validated['keys']);

        return back()->with('status', __('widgets.flash.reordered'));
    }

    public function template(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'template' => ['required', 'string', 'in:'.implode(',', array_keys(WidgetCatalog::TEMPLATES))],
        ]);

        $this->layout->applyTemplate($request->user(), $validated['template']);

        return back()->with('status', __('widgets.flash.template', ['name' => WidgetCatalog::TEMPLATES[$validated['template']]['title']]));
    }

    public function resetDefault(Request $request): RedirectResponse
    {
        $this->layout->resetToDefault($request->user());

        return back()->with('status', __('widgets.flash.reset'));
    }

    public function restore(Request $request, string $version): RedirectResponse
    {
        // Busca pelo escopo da empresa; versão de outra empresa ou de outra pessoa responde 404.
        $layoutVersion = DashboardLayoutVersion::query()->where('uuid', $version)->first();

        if ($layoutVersion === null || $layoutVersion->user_id !== $request->user()->getKey()) {
            abort(404);
        }

        $this->layout->restore($request->user(), $layoutVersion);

        return back()->with('status', __('widgets.flash.restored'));
    }

    /**
     * Exporta os dados do widget em CSV, com a mesma permissão e o mesmo período da tela.
     */
    public function export(Request $request, string $widget): Response
    {
        $this->requireKnown($widget);
        $user = $request->user();
        $definition = $this->catalog->definition($widget);

        if (! $this->catalog->allowed($user, $widget) || ! $definition['exportable']) {
            abort(403);
        }

        $payload = $this->data->for($user, $widget, $this->period($request));
        $lines = [[__('widgets.csv.label'), __('widgets.csv.value'), __('widgets.csv.detail')]];

        foreach ($payload['items'] as $item) {
            $lines[] = [
                $item['label'] ?? $item['title'] ?? '',
                $item['value'] ?? '',
                $item['hint'] ?? $item['meta'] ?? '',
            ];
        }

        $csv = "\xEF\xBB\xBF".implode('', array_map(fn (array $line) => $this->csvLine($line), $lines));
        $name = 'painel-'.$widget.'-'.now()->format('Ymd-His').'.csv';

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * Cartões na ordem do layout. "up" e "down" são a ordem inteira com este widget trocado de lugar (ou null no
     * começo e no fim), para os botões de mover funcionarem sem arrastar, no celular.
     *
     * @param  list<string>  $keys
     * @param  list<int>  $widths
     * @return list<array<string, mixed>>
     */
    private function cards(User $user, array $keys, array $widths, DashboardPeriod $period): array
    {
        return array_map(function (string $key, int $index) use ($user, $keys, $widths, $period) {
            $up = $index > 0 ? $this->swap($keys, $index, $index - 1) : null;
            $down = $index < count($keys) - 1 ? $this->swap($keys, $index, $index + 1) : null;

            return [...$this->card($user, $key, $widths[$index], $period), 'up' => $up, 'down' => $down];
        }, $keys, array_keys($keys));
    }

    /**
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function swap(array $keys, int $a, int $b): array
    {
        [$keys[$a], $keys[$b]] = [$keys[$b], $keys[$a]];

        return $keys;
    }

    /**
     * @return array<string, string>
     */
    private function periodQuery(DashboardPeriod $period): array
    {
        $query = ['periodo' => $period->key];

        if ($period->key === 'personalizado') {
            $query['de'] = $period->from->format('Y-m-d');
            $query['ate'] = $period->to->format('Y-m-d');
        }

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    private function card(User $user, string $key, int $width, DashboardPeriod $period): array
    {
        $definition = $this->catalog->definition($key);
        $payload = null;
        $failed = false;

        try {
            $payload = $this->data->for($user, $key, $period);
        } catch (Throwable $e) {
            // O erro fica registrado para investigação; a página segue com os outros widgets.
            Log::warning('Widget do dashboard falhou', ['widget' => $key, 'error' => $e->getMessage()]);
            $failed = true;
        }

        return [
            'key' => $key,
            'title' => $definition['title'],
            'width' => $width,
            'kind' => $definition['kind'],
            'periodable' => $definition['periodable'],
            'exportable' => $definition['exportable'],
            'data' => $payload,
            'failed' => $failed,
        ];
    }

    private function period(Request $request): DashboardPeriod
    {
        return DashboardPeriod::resolve(
            $request->user()->company,
            is_string($request->query('periodo')) ? $request->query('periodo') : null,
            is_string($request->query('de')) ? $request->query('de') : null,
            is_string($request->query('ate')) ? $request->query('ate') : null,
        );
    }

    /**
     * Widget que não existe no catálogo responde 404.
     */
    private function requireKnown(string $key): void
    {
        if (! $this->catalog->exists($key)) {
            abort(404);
        }
    }

    /**
     * Adicionar exige o catálogo e a permissão de origem (403 sem "Ver").
     */
    private function requireAllowed(User $user, string $key): void
    {
        $this->requireKnown($key);

        if (! $this->catalog->allowed($user, $key)) {
            abort(403);
        }
    }

    /**
     * Linha de CSV com ";" (Excel em pt-BR) e proteção contra fórmula: célula que começa com = + - @ ganha apóstrofo.
     *
     * @param  list<mixed>  $cells
     */
    private function csvLine(array $cells): string
    {
        $safe = array_map(function (mixed $cell): string {
            $text = (string) $cell;

            return $text !== '' && str_contains('=+-@', $text[0]) ? "'".$text : $text;
        }, $cells);

        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, $safe, ';');
        rewind($handle);
        $line = stream_get_contents($handle);
        fclose($handle);

        return $line;
    }
}
