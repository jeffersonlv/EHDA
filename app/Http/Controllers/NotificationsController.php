<?php

namespace App\Http\Controllers;

use App\Services\Dashboard\DashboardData;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Central de avisos: a mesma lista de "o que precisa de atenção" do painel, em tela própria,
 * sem o limite de 3 por tipo, filtrável por tipo. Só mostra o que o usuário pode ver (DashboardData
 * já aplica as permissões de cada módulo).
 */
class NotificationsController extends Controller
{
    public const KINDS = ['pending', 'session', 'quote', 'document', 'purchase'];

    public function __invoke(Request $request, DashboardData $data): View
    {
        $kind = in_array($request->query('tipo'), self::KINDS, true) ? $request->query('tipo') : null;
        $alerts = $data->for($request->user(), $kind ? [$kind] : null, null, false)['alerts'];

        return view('notifications.index', [
            'alerts' => $alerts,
            'kind' => $kind,
            'kinds' => self::KINDS,
        ]);
    }
}
