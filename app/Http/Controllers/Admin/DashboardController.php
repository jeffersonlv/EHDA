<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use Illuminate\View\View;

/**
 * Área da plataforma: lista somente leitura das empresas (CRUD web no M6, P1).
 */
class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $companies = Company::query()
            ->withCount('users')
            ->orderBy('name')
            ->paginate(20);

        return view('admin.dashboard', [
            'companies' => $companies,
            'timezone' => (string) config('ehda.default_timezone'),
        ]);
    }
}
