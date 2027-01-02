<?php

namespace App\Http\Controllers\Legal;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

/**
 * Páginas públicas dos Termos de Uso e da Política de Privacidade (ADR-0026).
 */
class LegalDocumentController extends Controller
{
    public function terms(): View
    {
        return $this->document('legal_terms', 'legal.privacy', 'legal_privacy');
    }

    public function privacy(): View
    {
        return $this->document('legal_privacy', 'legal.terms', 'legal_terms');
    }

    private function document(string $file, string $otherRoute, string $otherFile): View
    {
        return view('legal.document', [
            'document' => trans($file),
            'otherUrl' => route($otherRoute),
            'otherTitle' => trans($otherFile.'.title'),
        ]);
    }
}
