<?php

namespace App\Services\Tenders;

use App\Models\Tender;
use Carbon\CarbonImmutable;

/**
 * Lembrete da sessão do edital para agenda externa (reforço do aviso de Web Push, ADR-0021).
 *
 * O evento leva só o número do edital e o horário: não leva nome do órgão nem valores, para que o convite
 * encaminhado por e-mail ou compartilhado não exponha dados de outra área. O horário é o instante UTC gravado.
 */
class TenderCalendar
{
    private const DURATION_MINUTES = 60;

    public static function title(Tender $tender): string
    {
        return __('tenders.calendar.title', ['number' => $tender->number]);
    }

    /**
     * Link "Adicionar ao Google Agenda" (modelo de evento, sem API nem serviço novo no servidor).
     */
    public static function googleUrl(Tender $tender): string
    {
        $start = CarbonImmutable::instance($tender->session_at)->utc();
        $end = $start->addMinutes(self::DURATION_MINUTES);

        return 'https://calendar.google.com/calendar/render?'.http_build_query([
            'action' => 'TEMPLATE',
            'text' => self::title($tender),
            'dates' => $start->format('Ymd\THis\Z').'/'.$end->format('Ymd\THis\Z'),
            'details' => __('tenders.calendar.details'),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Arquivo .ics (RFC 5545) para Apple Agenda, Outlook e demais. Lembrete 1 hora antes.
     */
    public static function ics(Tender $tender): string
    {
        $start = CarbonImmutable::instance($tender->session_at)->utc();
        $end = $start->addMinutes(self::DURATION_MINUTES);
        $stamp = CarbonImmutable::now('UTC')->format('Ymd\THis\Z');

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//EHDA//Edital//PT',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:tender-'.$tender->uuid.'@ehda',
            'DTSTAMP:'.$stamp,
            'DTSTART:'.$start->format('Ymd\THis\Z'),
            'DTEND:'.$end->format('Ymd\THis\Z'),
            'SUMMARY:'.self::escape(self::title($tender)),
            'DESCRIPTION:'.self::escape(__('tenders.calendar.details')),
            'BEGIN:VALARM',
            'ACTION:DISPLAY',
            'DESCRIPTION:'.self::escape(self::title($tender)),
            'TRIGGER:-PT1H',
            'END:VALARM',
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return implode("\r\n", $lines)."\r\n";
    }

    private static function escape(string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], $text);
    }
}
