<?php

namespace App\Http\Controllers;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Http\Requests\Documents\DocumentRequest;
use App\Http\Requests\Lists\DocumentIndexRequest;
use App\Models\Company;
use App\Models\Document;
use App\Services\AuditLogger;
use App\Services\Documents\DocumentStorage;
use App\Support\CsvExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Documentações gerais (ADR-0006). Arquivos só pelo DocumentStorage (teste de arquitetura).
 */
class DocumentController extends Controller
{
    public function index(DocumentIndexRequest $request, DocumentStorage $storage): View
    {
        $this->authorize('viewAny', Document::class);

        $company = $this->company();
        $filters = $request->filters();

        return view('documents.index', [
            'documents' => $this->query($filters, $company)->paginate(20)->withQueryString(),
            'filters' => $filters,
            'company' => $company,
            'alertDays' => $company->documentAlertDays(),
            'total' => Document::query()->general()->count(),
            'expiredCount' => Document::query()->general()->expired($company)->count(),
            'expiringCount' => Document::query()->general()->expiring($company)->count(),
            'types' => DocumentType::cases(),
            'statuses' => DocumentStatus::cases(),
            'usedBytes' => $storage->usedBytes($company),
            'quotaBytes' => $storage->quotaBytes(),
        ]);
    }

    public function export(DocumentIndexRequest $request, AuditLogger $audit): StreamedResponse
    {
        $this->authorize('export', Document::class);

        $company = $this->company();
        $filters = $request->filters();
        $query = $this->query($filters, $company);

        $audit->log('documents.exported', null, ['filters' => $filters, 'rows' => (clone $query)->count()]);

        return CsvExporter::download(
            'documentacoes-'.now()->format('Y-m-d').'.csv',
            array_map(fn (string $f) => __('documents.export.'.$f), ['name', 'type', 'file', 'valid_until', 'status']),
            $query,
            fn (Document $d) => [
                $d->name,
                $d->type->label(),
                $d->original_name,
                $d->valid_until?->format(__('app.formats.date')) ?? __('documents.indefinite'),
                $d->statusLabel($company),
            ],
        );
    }

    public function create(): View
    {
        $this->authorize('create', Document::class);

        return view('documents.form', ['document' => new Document, 'types' => DocumentType::cases(), 'canSave' => true]);
    }

    public function store(DocumentRequest $request, DocumentStorage $storage): RedirectResponse
    {
        $this->authorize('create', Document::class);

        $storage->create($this->company(), $request->documentData(), $request->file('file'));

        return redirect()->route('documents.index')->with('status', __('documents.flash.created'));
    }

    public function edit(Document $document): View
    {
        $this->authorize('view', $document);

        return view('documents.form', [
            'document' => $document,
            'types' => DocumentType::cases(),
            'canSave' => request()->user()->can('update', $document),
        ]);
    }

    public function update(DocumentRequest $request, Document $document, DocumentStorage $storage): RedirectResponse
    {
        $this->authorize('update', $document);

        $storage->update($document, $request->documentData(), $request->file('file'));

        return redirect()->route('documents.index')->with('status', __('documents.flash.updated'));
    }

    public function destroy(Document $document, DocumentStorage $storage): RedirectResponse
    {
        $this->authorize('delete', $document);

        $storage->delete($document);

        return redirect()->route('documents.index')->with('status', __('documents.flash.deleted'));
    }

    public function download(Document $document, DocumentStorage $storage): StreamedResponse
    {
        $this->authorize('download', $document);

        return $storage->download($document);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function query(array $filters, Company $company): Builder
    {
        return Document::query()
            ->general()
            ->filter($filters, $company)
            ->orderByRaw('valid_until is null')
            ->orderBy('valid_until')
            ->orderBy('name');
    }

    private function company(): Company
    {
        return request()->user()->company;
    }
}
