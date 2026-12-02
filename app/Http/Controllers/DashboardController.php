<?php

namespace App\Http\Controllers;

use App\Services\Dashboard\DashboardData;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Dashboard da empresa (M6a): cartões de indicadores e alertas no sistema, calculados por DashboardData
 * (nenhuma consulta na view). Sem alertas por e-mail.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardData $data): View
    {
        $result = $data->for($request->user());

        return view('dashboard', [
            'today' => Str::ucfirst($result['today']->translatedFormat(__('app.formats.long_date'))),
            'cards' => $result['cards'],
            'alerts' => $result['alerts'],
        ]);
    }
}
