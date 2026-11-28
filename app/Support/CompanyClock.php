<?php

namespace App\Support;

use App\Models\Company;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Validation\ValidationException;

/**
 * Conversão única de fuso (M2, D3): o banco guarda instantes em UTC (D7 do M0); a data e a
 * hora são digitadas e exibidas no fuso da empresa (Company::timezone()).
 *
 * - Horário inexistente (lacuna do horário de verão) → ValidationException.
 * - Horário ambíguo (fim do horário de verão) → primeira ocorrência (comportamento do PHP).
 */
final class CompanyClock
{
    /**
     * "Y-m-d" + "H:i" digitados no fuso da empresa → instante UTC.
     */
    public static function toUtc(string $date, string $time, Company $company, string $errorKey = 'session_time'): CarbonImmutable
    {
        $input = $date.' '.$time;
        $local = CarbonImmutable::createFromFormat('!Y-m-d H:i', $input, $company->timezone());

        // Ida e volta: na lacuna do horário de verão o PHP empurra a hora para frente.
        if ($local === null || $local->format('Y-m-d H:i') !== $input) {
            throw ValidationException::withMessages([$errorKey => __('tenders.validation.nonexistent_time')]);
        }

        return $local->utc();
    }

    public static function toLocal(DateTimeInterface $instant, Company $company): CarbonImmutable
    {
        return CarbonImmutable::instance($instant)->setTimezone($company->timezone());
    }

    /**
     * Hoje, à meia-noite, no fuso da empresa.
     */
    public static function today(Company $company): CarbonImmutable
    {
        return $company->today();
    }

    /**
     * Início do dia local (data "Y-m-d" ou data já no fuso da empresa) em UTC.
     */
    public static function startOfDayUtc(DateTimeInterface|string $date, Company $company): CarbonImmutable
    {
        return self::localDay($date, $company)->startOfDay()->utc();
    }

    /**
     * Fim do dia local (23:59:59) em UTC.
     */
    public static function endOfDayUtc(DateTimeInterface|string $date, Company $company): CarbonImmutable
    {
        return self::localDay($date, $company)->endOfDay()->utc();
    }

    private static function localDay(DateTimeInterface|string $date, Company $company): CarbonImmutable
    {
        $day = $date instanceof DateTimeInterface ? CarbonImmutable::instance($date)->format('Y-m-d') : $date;

        return CarbonImmutable::createFromFormat('!Y-m-d', $day, $company->timezone());
    }
}
