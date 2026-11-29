<?php

namespace App\Http\Controllers;

use App\Enums\DocumentType;
use App\Enums\Module;
use App\Enums\TenderStatus;
use App\Http\Requests\Tenders\AttachTenderDocumentsRequest;
use App\Http\Requests\Tenders\TenderDocumentRequest;
use App\Models\Document;
use App\Models\Tender;
use App\Services\Documents\DocumentStorage;
use App\Services\Permissions\PermissionResolver;
use App\Services\Tenders\TenderDocumentAlerts;
use App\Services\Tenders\TenderDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Aba Documentos do edital (ADR-0006, D5/D6): específicos ({document} = Tender::documents())
 * e gerais anexados ({generalDocument} = Tender::generalDocuments()), sempre com scopeBindings.
 * Gerais (nome, validade, anexar, desvincular) só com "Ver" em Documentações (regra do M1,
 * SEC1-01; substitui o P6, que mostrava nome e validade sem a permissão).
 */
class TenderDocumentController extends Controller
{
    public function index(Tender $tender): View
    {
        $this->authorize('view', $tender);

        $user = request()->user();
        $company = $user->company;
        $resolver = app(PermissionResolver::class);
        $canSeeGeneral = $resolver->allows($user, Module::Documents);
        $canUpdate = $user->can('update', $tender);

        $tender->load([
            ...($resolver->allows($user, Module::PublicBodies) ? ['publicBody'] : []),
            'items:id,tender_id,result',
            'documents' => fn ($q) => $q->orderBy('created_at')->orderBy('id'),
            'generalDocuments' => fn ($q) => $q->orderBy('name'),
        ]);

        return view('tenders.documents', [
            'tender' => $tender,
            'company' => $company,
            'alerts' => $tender->status === TenderStatus::Scheduled ? TenderDocumentAlerts::for($tender, $company) : collect(),
            'informed' => $tender->items->filter->isLocked()->count(),
            'canUpdate' => $canUpdate,
            'canSeeGeneral' => $canSeeGeneral,
            'canReplaceGeneral' => $resolver->allows($user, Module::Documents, 'update'),
            'available' => $canUpdate && $canSeeGeneral
                ? Document::query()->general()->whereNotIn('id', $tender->generalDocuments->modelKeys())->orderBy('name')->get()
                : collect(),
            'types' => DocumentType::cases(),
        ]);
    }

    public function store(TenderDocumentRequest $request, Tender $tender, TenderDocumentService $service): RedirectResponse
    {
        $this->authorize('update', $tender);

        $service->upload($tender, $request->file('file'), $request->documentData());

        return redirect()->route('tenders.documents.index', $tender)->with('status', __('tenders.documents.flash.uploaded'));
    }

    public function attach(AttachTenderDocumentsRequest $request, Tender $tender, TenderDocumentService $service): RedirectResponse
    {
        $this->authorize('update', $tender);
        $this->authorize('viewAny', Document::class);

        $count = $service->attach($tender, $request->uuids());

        return redirect()->route('tenders.documents.index', $tender)->with('status', trans_choice('tenders.documents.flash.attached', $count, ['count' => $count]));
    }

    public function detach(Tender $tender, Document $generalDocument, TenderDocumentService $service): RedirectResponse
    {
        $this->authorize('update', $tender);
        // Regra do M1 (SEC1-01): documento geral é dado de Documentações — só com "Ver" lá.
        $this->authorize('viewAny', Document::class);

        $service->detach($tender, $generalDocument);

        return redirect()->route('tenders.documents.index', $tender)->with('status', __('tenders.documents.flash.detached', ['name' => $generalDocument->name]));
    }

    public function destroy(Tender $tender, Document $document, TenderDocumentService $service): RedirectResponse
    {
        $this->authorize('update', $tender);

        $service->deleteSpecific($tender, $document);

        return redirect()->route('tenders.documents.index', $tender)->with('status', __('tenders.documents.flash.deleted', ['name' => $document->name]));
    }

    public function download(Tender $tender, Document $document, DocumentStorage $storage): StreamedResponse
    {
        $this->authorize('view', $tender);

        return $storage->download($document);
    }
}
