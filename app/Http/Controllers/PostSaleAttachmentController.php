<?php

namespace App\Http\Controllers;

use App\Http\Requests\PostSale\AttachmentRequest;
use App\Models\CommitmentNote;
use App\Models\Invoice;
use App\Models\Tender;
use App\Services\PostSale\AttachmentService;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Anexo da nota de empenho (PDF) e da nota fiscal (PDF/XML) — A03b, P13. O tipo vem do default "kind" da rota. Baixar
 * exige "Ver" em pós-venda; enviar, trocar e remover exigem "Editar" (policy do registro). Arquivos só pelo AttachmentService.
 */
class PostSaleAttachmentController extends Controller
{
    public function download(Tender $tender, CommitmentNote $commitmentNote, string $kind, AttachmentService $service): StreamedResponse
    {
        $this->authorize('viewPostSale', $tender);
        $record = $this->record($commitmentNote, $kind);
        $this->authorize('view', $record);

        return $service->download($record);
    }

    public function store(AttachmentRequest $request, Tender $tender, CommitmentNote $commitmentNote, string $kind, AttachmentService $service): RedirectResponse
    {
        $this->authorize('viewPostSale', $tender);
        $record = $this->record($commitmentNote, $kind);
        $this->authorize('update', $record);

        $replacing = $record->hasAttachment();
        $service->save($record, $request->file('file'));

        return $this->back($tender, $commitmentNote, $kind)->with('status', __($replacing ? 'post_sale.attachment.replaced' : 'post_sale.attachment.saved'));
    }

    public function destroy(Tender $tender, CommitmentNote $commitmentNote, string $kind, AttachmentService $service): RedirectResponse
    {
        $this->authorize('viewPostSale', $tender);
        $record = $this->record($commitmentNote, $kind);
        $this->authorize('update', $record);

        $service->remove($record);

        return $this->back($tender, $commitmentNote, $kind)->with('status', __('post_sale.attachment.removed'));
    }

    private function record(CommitmentNote $note, string $kind): CommitmentNote|Invoice
    {
        return $kind === 'invoice' ? ($note->invoice ?? abort(404)) : $note;
    }

    private function back(Tender $tender, CommitmentNote $note, string $kind): RedirectResponse
    {
        return redirect()->to(route('tenders.post-sale.show', $tender).'#'.($kind === 'invoice' ? 'invoice-' : 'note-').$note->uuid);
    }
}
