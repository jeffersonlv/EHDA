<?php

namespace App\Http\Controllers;

use App\Services\Dashboard\BillingAnalytics;
use App\Services\Dashboard\DashboardData;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Dashboard da empresa (M6a): cartões de indicadores e alertas no sistema, calculados por DashboardData
 * (nenhuma consulta na view). Sem alertas por e-mail.
 *
 * O filtro de mês (?mes=AAAA-MM) vale só para o cartão de empenhos; mês ausente ou inválido = mês corrente da empresa.
 * As análises de faturamento (ADR-0022) usam ?de=AAAA-MM&ate=AAAA-MM, com padrão de 6 meses até o mês corrente.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardData $data, BillingAnalytics $analytics): View
    {
        $today = $request->user()->company->today();
        $month = $this->month($request, $today);
        $result = $data->for($request->user(), null, $month);
        [$from, $to] = BillingAnalytics::range(
            is_string($request->query('de')) ? $request->query('de') : null,
            is_string($request->query('ate')) ? $request->query('ate') : null,
            $request->user()->company,
        );

        [$defaultFrom, $defaultTo] = BillingAnalytics::range(null, null, $request->user()->company);

        return view('dashboard', [
            'today' => Str::ucfirst($result['today']->translatedFormat(__('app.formats.long_date'))),
            'cards' => $result['cards'],
            'alerts' => $result['alerts'],
            'month' => $month->format('Y-m'),
            'currentMonth' => $today->format('Y-m'),
            'analytics' => $analytics->for($request->user(), $from, $to),
            'from' => $from->format('Y-m'),
            'to' => $to->format('Y-m'),
            'defaultFrom' => $defaultFrom->format('Y-m'),
            'defaultTo' => $defaultTo->format('Y-m'),
        ]);
    }

    /**
     * Mês pedido no formato AAAA-MM, entre 2000 e 2099. Qualquer outra coisa cai no mês corrente.
     */
    private function month(Request $request, CarbonImmutable $today): CarbonImmutable
    {
        $value = (string) $request->query('mes', '');

        if (preg_match('/^(20\d{2})-(0[1-9]|1[0-2])$/', $value) === 1) {
            return CarbonImmutable::createFromFormat('Y-m-d', $value.'-01', $today->getTimezone())->startOfDay();
        }

        return $today->startOfMonth();
    }
}
