<?php

namespace App\Services\Dashboard\Widgets;

use App\Models\Company;
use App\Support\CompanyClock;
use Carbon\CarbonImmutable;

/**
 * Período de referência do dashboard (ADR-0031, filtros globais). Datas no fuso da empresa; o intervalo é fechado
 * nos dois lados e as datas são de dia (AAAA-MM-DD).
 */
final class DashboardPeriod
{
    public const OPTIONS = [
        'hoje' => 'Hoje',
        'ontem' => 'Ontem',
        '7' => 'Últimos 7 dias',
        '15' => 'Últimos 15 dias',
        '30' => 'Últimos 30 dias',
        'mes' => 'Este mês',
        'mes_anterior' => 'Mês anterior',
        'trimestre' => 'Este trimestre',
        'semestre' => 'Este semestre',
        'ano' => 'Este ano',
        'personalizado' => 'Período personalizado',
    ];

    /** Limite de um período personalizado, em dias. */
    public const MAX_CUSTOM_DAYS = 366;

    public const DEFAULT = 'mes';

    public function __construct(
        public readonly string $key,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
    ) {}

    /**
     * Resolve o período pedido. Chave desconhecida cai no padrão; personalizado inválido também.
     */
    public static function resolve(Company $company, ?string $key, ?string $de = null, ?string $ate = null): self
    {
        $today = $company->today();
        $key = $key !== null && array_key_exists($key, self::OPTIONS) ? $key : self::DEFAULT;

        [$from, $to] = match ($key) {
            'hoje' => [$today, $today],
            'ontem' => [$today->subDay(), $today->subDay()],
            '7', '15', '30' => [$today->subDays((int) $key - 1), $today],
            'mes' => [$today->startOfMonth(), $today->endOfMonth()->startOfDay()],
            'mes_anterior' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            'trimestre' => [$today->firstOfQuarter(), $today->lastOfQuarter()->startOfDay()],
            'semestre' => $today->month <= 6
                ? [$today->startOfYear(), $today->startOfYear()->addMonths(5)->endOfMonth()->startOfDay()]
                : [$today->startOfYear()->addMonths(6), $today->endOfYear()->startOfDay()],
            'ano' => [$today->startOfYear(), $today->endOfYear()->startOfDay()],
            'personalizado' => self::custom($de, $ate),
        };

        if ($from === null || $to === null) {
            return self::resolve($company, self::DEFAULT);
        }

        return new self($key, $from, $to);
    }

    /**
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    private static function custom(?string $de, ?string $ate): array
    {
        $from = self::parse($de);
        $to = self::parse($ate);

        if ($from === null || $to === null) {
            return [null, null];
        }

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        if ($from->diffInDays($to) >= self::MAX_CUSTOM_DAYS) {
            $from = $to->subDays(self::MAX_CUSTOM_DAYS - 1);
        }

        return [$from, $to];
    }

    private static function parse(?string $value): ?CarbonImmutable
    {
        if ($value === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $date->startOfDay() : null;
    }

    public function label(): string
    {
        return self::OPTIONS[$this->key];
    }

    public function rangeLabel(): string
    {
        return $this->from->format('d/m/Y').' a '.$this->to->format('d/m/Y');
    }

    /**
     * Início e fim do período em UTC, para colunas datetime (session_at, done_at).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function instants(Company $company): array
    {
        return [
            CompanyClock::startOfDayUtc($this->from, $company),
            CompanyClock::endOfDayUtc($this->to, $company),
        ];
    }

    /**
     * Datas no formato AAAA-MM-DD, para colunas date (issued_at, due_date).
     *
     * @return array{0: string, 1: string}
     */
    public function dates(): array
    {
        return [$this->from->format('Y-m-d'), $this->to->format('Y-m-d')];
    }
}
