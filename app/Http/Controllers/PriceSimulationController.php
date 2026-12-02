<?php

namespace App\Http\Controllers;

use App\Http\Requests\Calculator\PriceSimulationRequest;
use App\Http\Requests\Lists\PriceSimulationIndexRequest;
use App\Models\Company;
use App\Models\PriceSimulation;
use App\Models\Quote;
use App\Models\Tender;
use App\Models\TenderItem;
use App\Services\AuditLogger;
use App\Services\Pricing\PriceSimulationService;
use App\Support\BrazilianNumber;
use App\Support\CsvExporter;
use App\Support\Money;
use App\Support\Pricing\InvalidPriceInput;
use App\Support\Pricing\PriceCalculator;
use App\Support\Pricing\PriceDraft;
use App\Support\Pricing\PriceInput;
use App\Support\Pricing\PriceOutOfRange;
use App\Support\Pricing\PriceResult;
use App\Support\Pricing\PriceSimulationCsv;
use App\Support\Pricing\SimulationVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Calculadora de precificação (M4): a ferramenta (index/show/preview), simulações salvas, CSV, salvar,
 * corrigir e excluir. Finos: autorizam, validam e chamam PriceSimulationService/PriceCalculator.
 * O resultado exibido sempre vem do servidor; o JS (pricing.js) é só prévia ao vivo.
 */
class PriceSimulationController extends Controller
{
    public function index(Request $request, PriceSimulationService $service): View
    {
        $this->authorize('viewAny', PriceSimulation::class);

        $see = SimulationVisibility::for($request->user());
        $draft = $service->prefill($this->uuid($request->query('quote')), $this->uuid($request->query('tender_item')), $see);

        return $this->tool($request, $see, $draft->values, null, $draft);
    }

    /**
     * "Calcular" sem JS: valida e devolve a mesma tela com o resultado do servidor (não grava, não audita).
     */
    public function preview(PriceSimulationRequest $request): View
    {
        $this->authorize('viewAny', PriceSimulation::class);

        $see = SimulationVisibility::for($request->user());
        $values = $this->formValues($request->all());
        $draft = new PriceDraft($values, $request->quoteModel(), $request->itemModel());

        return $this->tool($request, $see, $values, null, $draft, $request->result());
    }

    public function show(Request $request, PriceSimulation $simulation): View
    {
        $this->authorize('view', $simulation);

        $see = SimulationVisibility::for($request->user());
        $simulation->load([
            'product:id,uuid,name',
            ...($see->quotes ? ['quote.supplier:id,uuid,name'] : []),
            ...($see->tenders ? ['tenderItem.tender:id,uuid,number'] : []),
            'creator:id,name', 'updater:id,name',
        ]);

        $values = [
            'title' => (string) $simulation->title,
            'cost' => Money::input((string) $simulation->cost),
            'freight' => Money::input((string) $simulation->freight),
            'tax_pct' => Money::inputTrim((string) $simulation->tax_pct),
            'margin_pct' => Money::inputTrim((string) $simulation->margin_pct),
            'reference_price' => Money::input($simulation->reference_price === null ? null : (string) $simulation->reference_price),
            'quantity' => Money::inputTrim((string) $simulation->quantity),
        ];

        return $this->tool($request, $see, $values, $simulation, new PriceDraft($values, $see->quotes ? $simulation->quote : null, $see->tenders ? $simulation->tenderItem : null));
    }

    public function saved(PriceSimulationIndexRequest $request): View
    {
        $this->authorize('viewAny', PriceSimulation::class);

        $company = $request->user()->company;
        $see = SimulationVisibility::for($request->user());
        $filters = $request->filters();

        return view('calculator.saved', [
            'simulations' => $this->query($filters, $company, $see)->with($this->relations($see))->paginate(20)->withQueryString(),
            'filters' => $filters,
            'company' => $company,
            'see' => $see,
            'overall' => PriceSimulation::query()->count(),
            'tenders' => $see->tenders
                ? Tender::query()->whereIn('id', TenderItem::query()->select('tender_id')->whereIn('id', PriceSimulation::query()->select('tender_item_id')))->orderBy('number')->get(['id', 'uuid', 'number'])
                : collect(),
        ]);
    }

    public function export(PriceSimulationIndexRequest $request, AuditLogger $audit): StreamedResponse
    {
        $this->authorize('export', PriceSimulation::class);

        $company = $request->user()->company;
        $see = SimulationVisibility::for($request->user());
        $filters = $request->filters();
        $query = $this->query($filters, $company, $see);
        $columns = PriceSimulationCsv::columns($see);

        $audit->log('price_simulations.exported', null, ['filters' => $filters, 'rows' => (clone $query)->count(), 'with_margins' => $see->marginsExport]);

        return CsvExporter::download(
            'simulacoes-'.now($company->timezone())->format('Y-m-d').'.csv',
            PriceSimulationCsv::header($columns),
            $query->with($this->relations($see)),
            fn (PriceSimulation $s) => PriceSimulationCsv::row($s, $columns, $company, $see),
        );
    }

    public function store(PriceSimulationRequest $request, PriceSimulationService $service): RedirectResponse
    {
        $this->authorize('create', PriceSimulation::class);

        $origin = $request->originSimulation();

        if ($origin !== null) {
            $this->authorize('view', $origin);
        }

        // "Salvar como nova" copia as origens da simulação de partida; sem ela valem o orçamento e o item enviados (se visíveis).
        $simulation = $service->save(new PriceSimulation, $request->inputs(), $request->user(), $origin === null ? $request->quoteModel() : null, $origin === null ? $request->itemModel() : null, $origin);

        return redirect()->route('price-simulations.show', $simulation)->with('status', __('price_simulations.saved'));
    }

    public function update(PriceSimulationRequest $request, PriceSimulation $simulation, PriceSimulationService $service): RedirectResponse
    {
        $this->authorize('update', $simulation);

        $service->save($simulation, $request->inputs(), $request->user());

        return redirect()->route('price-simulations.show', $simulation)->with('status', __('price_simulations.updated'));
    }

    public function destroy(PriceSimulation $simulation, PriceSimulationService $service): RedirectResponse
    {
        $this->authorize('delete', $simulation);

        $service->delete($simulation);

        return redirect()->route('price-simulations.saved')->with('status', __('price_simulations.deleted'));
    }

    /**
     * @param  array<string, string>  $values
     */
    private function tool(Request $request, SimulationVisibility $see, array $values, ?PriceSimulation $simulation, PriceDraft $draft, ?PriceResult $result = null): View
    {
        $company = $request->user()->company;
        $values = array_merge(['title' => ''], $values);
        // Depois de um erro de validação o formulário volta com o old(): o resultado acompanha o que está na tela.
        // Só valores texto: um campo forjado como array não pode derrubar a tela (REV4-02).
        // old() guarda o texto digitado (o Form Request normaliza só a própria cópia): a conta o lê pelo parser da borda.
        $effective = array_merge($values, array_filter(array_intersect_key($request->old() ?? [], $values), 'is_string'));
        $result ??= $this->tryResult($effective);

        return view('calculator.index', [
            'simulation' => $simulation,
            'values' => $values,
            'draft' => $draft,
            'result' => $result,
            'see' => $see,
            'company' => $company,
            'recent' => $this->query([], $company, $see)->with($this->relations($see))->limit(5)->get(),
            'savedTotal' => PriceSimulation::query()->count(),
            'quotes' => $see->quotes && $simulation === null
                ? Quote::query()->with(['supplier:id,name', 'product:id,name'])->where('status', 'answered')
                    ->where('answered_at', '>=', $company->today()->subDays(90)->toDateString())->orderByDesc('answered_at')->orderByDesc('number')->limit(100)->get()
                : collect(),
            'selectedQuote' => $draft->quote?->uuid,
        ]);
    }

    /**
     * Borda: o texto da tela é pt-BR; a conta usa decimais canônicos (R1).
     *
     * @param  array<string, string>  $values
     */
    private function tryResult(array $values): ?PriceResult
    {
        $n = fn (string $field): string => BrazilianNumber::parse($values[$field]);

        try {
            return PriceCalculator::calculate(PriceInput::fromStrings(
                $n('cost'), $n('freight'), $n('tax_pct'), $n('margin_pct'),
                $values['reference_price'] === '' ? null : $n('reference_price'), $n('quantity'),
            ));
        } catch (InvalidPriceInput|PriceOutOfRange) {
            return null;
        }
    }

    /**
     * Valores digitados (já normalizados pelo request) de volta ao formato de formulário pt-BR.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    private function formValues(array $input): array
    {
        $get = fn (string $key) => (string) ($input[$key] ?? '');

        return [
            'title' => $get('title'),
            'cost' => Money::input($get('cost')),
            'freight' => Money::input($get('freight')),
            'tax_pct' => Money::inputTrim($get('tax_pct')),
            'margin_pct' => Money::inputTrim($get('margin_pct')),
            'reference_price' => Money::input($get('reference_price')),
            'quantity' => Money::inputTrim($get('quantity')),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function query(array $filters, Company $company, SimulationVisibility $see): Builder
    {
        return PriceSimulation::query()->filter($filters, $company, $see)->listOrder();
    }

    /**
     * Só carrega o que o usuário pode ver (sem lazy loading e sem vazar outro módulo).
     *
     * @return list<string>
     */
    private function relations(SimulationVisibility $see): array
    {
        return [
            'product:id,uuid,name',
            ...($see->quotes ? ['quote.supplier:id,uuid,name'] : []),
            ...($see->tenders ? ['tenderItem.tender:id,uuid,number'] : []),
            'creator:id,name',
        ];
    }

    private function uuid(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[0-9a-f-]{36}$/i', $value) === 1 ? $value : null;
    }
}
