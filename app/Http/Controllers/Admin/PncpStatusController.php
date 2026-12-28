<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Pncp\PncpStatusReport;
use Illuminate\View\View;

/**
 * Painel de status da coleta do PNCP (ADR-0023): só o admin da plataforma. Somente leitura.
 */
class PncpStatusController extends Controller
{
    public function index(PncpStatusReport $report): View
    {
        return view('admin.pncp.index', $report->build());
    }
}
