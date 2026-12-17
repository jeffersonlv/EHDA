<?php

namespace App\Http\Controllers;

use App\Models\Tender;
use App\Services\Tenders\TenderCalendar;
use Illuminate\Http\Response;

/**
 * Baixa o lembrete da sessão (.ics). Só quem pode ver o edital (policy view); outra empresa recebe 404 pela rota.
 */
class TenderCalendarController extends Controller
{
    public function ics(Tender $tender): Response
    {
        $this->authorize('view', $tender);

        $filename = 'edital-'.$tender->uuid.'.ics';

        return response(TenderCalendar::ics($tender), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
