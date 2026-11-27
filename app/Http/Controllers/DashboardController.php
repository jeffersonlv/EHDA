<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Dashboard da empresa. No M0 só o cabeçalho com a data do dia (no fuso da empresa)
 * e o estado vazio; os indicadores chegam no M6.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $company = $request->user()->company;

        return view('dashboard', [
            'today' => Str::ucfirst(now($company->timezone())->translatedFormat(__('app.formats.long_date'))),
        ]);
    }
}
