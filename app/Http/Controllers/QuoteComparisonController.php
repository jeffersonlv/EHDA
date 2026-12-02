<?php

namespace App\Http\Controllers;

use App\Http\Requests\Quotes\CompareQuotesRequest;
use App\Models\Product;
use App\Models\Quote;
use App\Models\TenderItem;
use App\Services\AuditLogger;
use App\Services\Quotes\QuoteComparison;
use App\Support\CsvExporter;
use App\Support\Money;
use App\Support\Quotes\QuoteCsv;
use App\Support\Quotes\QuoteVisibility;
use Illuminate\Contracts\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Comparativo por produto (M3, plano 2.5). A conta fica no QuoteComparison; aqui só se resolve
 * produto, contexto (item de edital, só com "Ver" em Editais) e a quantidade Q.
 */
class QuoteComparisonController extends Controller
{
    public function index(CompareQuotesRequest $request): View
    {
        $this->authorize('viewAny', Quote::class);

        $context = $this->context($request);

        return view('quotes.compare', $context + [
            'products' => Product::query()->whereIn('id', Quote::query()->select('product_id'))->orderBy('name')->get(['id', 'uuid', 'name']),
            'itemOptions' => $context['product'] !== null && $context['see']->tenders
                ? TenderItem::query()->with('tender:id,uuid,number')->where('product_id', $context['product']->getKey())->orderBy('tender_id')->orderBy('number')->limit(100)->get()
                : collect(),
        ]);
    }

    public function export(CompareQuotesRequest $request, AuditLogger $audit): StreamedResponse
    {
        $this->authorize('export', Quote::class);

        $context = $this->context($request);
        $see = $context['see'];
        $rows = $context['result']['rows'];

        $audit->log('quotes.compare_exported', null, ['product' => $context['product']?->uuid, 'rows' => count($rows)]);

        $header = array_map(fn (string $c) => __('quotes.export.'.$c), [
            'code', 'supplier', ...($see->suppliers ? ['contact', 'phone', 'email'] : []),
            'status', 'price', 'freight', 'tax', 'lead_time', 'total_q', 'lowest_price', 'lowest_cost', 'lowest_lead', 'answered_at', 'attachment',
        ]);
        $yes = fn (bool $v) => __($v ? 'quotes.yes' : 'quotes.no');

        return CsvExporter::fromIterable('comparativo-orcamentos-'.now()->setTimezone($context['company']->timezone())->format('Y-m-d').'.csv', $header, (function () use ($rows, $see, $yes) {
            foreach ($rows as $row) {
                /** @var Quote $q */
                $q = $row['quote'];

                yield [
                    $q->code(), $q->supplier->name,
                    ...($see->suppliers ? [$q->contact?->name, $q->contact?->displayPhone(), $q->contact?->email] : []),
                    $q->status->label(), QuoteCsv::money($q->price), QuoteCsv::money($q->freight), QuoteCsv::money($q->tax_pct), $q->lead_time_days,
                    $row['total'] === null ? null : QuoteCsv::money(Money::fromCents($row['total'])),
                    $yes($row['lowest_price']), $yes($row['lowest_cost']), $yes($row['lowest_lead']),
                    $q->answered_at?->format(__('app.formats.date')), $yes($q->hasAttachment()),
                ];
            }
        })());
    }

    /**
     * @return array<string, mixed>
     */
    private function context(CompareQuotesRequest $request): array
    {
        $company = $request->user()->company;
        $see = QuoteVisibility::for($request->user());
        $filters = $request->filters();
        $period = $filters['period'] ?? 'all';

        $product = ! empty($filters['product'])
            ? Product::query()->where('uuid', $filters['product'])->whereIn('id', Quote::query()->select('product_id'))->first()
            : Quote::query()->with('product')->orderByDesc('requested_at')->orderByDesc('number')->first()?->product;

        $item = null;

        if ($product !== null && $see->tenders && ! empty($filters['tender_item'])) {
            $item = TenderItem::query()->with('tender:id,uuid,number')->where('uuid', $filters['tender_item'])->where('product_id', $product->getKey())->first();
        }

        $quotes = $product === null ? collect() : Quote::query()
            ->with(['supplier:id,uuid,name', ...($see->suppliers ? ['contact'] : [])])
            ->where('product_id', $product->getKey())->orderBy('number')->get();

        $latest = $quotes->sortByDesc(fn (Quote $q) => [$q->requested_at->toDateString(), $q->number])->first();
        $typed = $this->typedQuantity($filters['quantity'] ?? null);
        $quantity = $item !== null ? (string) $item->quantity : ($typed ?? ($latest !== null ? (string) $latest->reference_quantity : null));
        $unit = $item?->unit ?? $latest?->unit;

        return [
            'company' => $company,
            'see' => $see,
            'filters' => $filters,
            'period' => $period,
            'product' => $product,
            'item' => $item,
            'quantity' => $quantity,
            'quantityInput' => $typed,
            'unit' => $unit,
            'result' => QuoteComparison::build($quotes, $quantity, $company, $period),
            'quoteCount' => $quotes->count(),
        ];
    }

    /**
     * Quantidade digitada: decimal > 0 (até 3 casas); qualquer outra coisa é ignorada.
     */
    private function typedQuantity(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^\d{1,10}(\.\d{1,3})?$/', $value) !== 1 || (float) $value <= 0) {
            return null;
        }

        return $value;
    }
}
