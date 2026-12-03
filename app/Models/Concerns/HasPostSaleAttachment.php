<?php

namespace App\Models\Concerns;

/**
 * Anexo único do registro do pós-venda (A03b, P13): attachment_path, attachment_original_name e attachment_size.
 * Fora do $fillable: só o PostSale\AttachmentService (via DocumentStorage) grava. O caminho é interno e nunca é exibido.
 */
trait HasPostSaleAttachment
{
    public function hasAttachment(): bool
    {
        return $this->attachment_path !== null && $this->attachment_path !== '';
    }

    /**
     * 'pdf' ou 'xml', pela extensão gravada pelo servidor.
     */
    public function attachmentExtension(): ?string
    {
        return $this->hasAttachment() ? strtolower(pathinfo((string) $this->attachment_path, PATHINFO_EXTENSION)) : null;
    }
}
