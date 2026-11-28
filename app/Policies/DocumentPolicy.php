<?php

namespace App\Policies;

use App\Enums\Module;
use App\Models\Document;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Documentações: 404 entre empresas, 403 sem a ação do módulo (CompanyScopedPolicy).
 */
class DocumentPolicy extends CompanyScopedPolicy
{
    protected function module(): Module
    {
        return Module::Documents;
    }

    /**
     * Baixar o PDF = Ver o documento.
     */
    public function download(User $user, Document $document): Response
    {
        return $this->view($user, $document);
    }
}
