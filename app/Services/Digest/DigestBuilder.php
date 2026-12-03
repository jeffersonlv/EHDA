<?php

namespace App\Services\Digest;

use App\Enums\DigestType;
use App\Models\User;
use App\Services\Dashboard\DashboardData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;

/**
 * Conteúdo do resumo diário (A03b). NÃO tem consultas próprias: usa DashboardData (as mesmas fontes, regras de "Ver" e
 * limites do painel) com o usuário colocado como autenticado só durante o cálculo, para o escopo da empresa valer.
 * O painel nunca lê custo, frete, tributo, margem nem valor de empenho nos alertas; o cartão de empenhos (único com
 * R$) não entra no e-mail.
 */
class DigestBuilder
{
    public function __construct(private readonly DashboardData $dashboard) {}

    /**
     * @return array{date: CarbonImmutable, summary: list<array{label: string, value: int, hint: ?string}>, alerts: list<array{title: string, detail: string, tag: string, tone: string, href: string}>, unsubscribe: string, preferences: string}|null null = nada a avisar
     */
    public function build(User $user): ?array
    {
        $wanted = array_values(array_filter(DigestType::visibleFor($user), fn (DigestType $type) => $user->wantsDigestType($type)));

        if ($wanted === []) {
            return null;
        }

        $kinds = array_map(fn (DigestType $type) => $type->alertKind(), $wanted);
        $data = $this->dashboardFor($user, $kinds);
        $cards = collect($data['cards'])->keyBy('key');
        $summary = [];

        foreach ($wanted as $type) {
            $card = $cards->get($type->cardKey());

            if ($card !== null && (int) $card['value'] > 0) {
                $summary[] = ['label' => self::line((string) $card['label']), 'value' => (int) $card['value'], 'hint' => ($hint = ($card['caption'] ?? null) ?: ($card['hint'] ?? null)) === null ? null : self::line((string) $hint)];
            }
        }

        $alerts = collect($data['alerts'])->filter(fn (array $alert) => in_array($alert['kind'], $kinds, true))
            ->map(fn (array $alert) => ['title' => self::line((string) $alert['title']), 'detail' => self::line((string) $alert['detail']), 'tag' => self::line((string) $alert['tag']), 'tone' => $alert['tone'], 'href' => $alert['href']])->values()->all();

        if ($summary === [] && $alerts === []) {
            return null;
        }

        return [
            'date' => $data['today'],
            'summary' => $summary,
            'alerts' => $alerts,
            'unsubscribe' => URL::temporarySignedRoute('digest.unsubscribe', now()->addDays(30), ['user' => $user->uuid]),
            'preferences' => route('account.alerts.edit'),
        ];
    }

    /**
     * REV12-04: uma linha só (nome de documento com quebra de linha não forja linhas no texto do e-mail).
     */
    public static function line(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * @param  list<string>  $kinds
     * @return array{today: CarbonImmutable, cards: list<array<string, mixed>>, alerts: list<array<string, mixed>>}
     */
    private function dashboardFor(User $user, array $kinds): array
    {
        $previous = Auth::user();
        Auth::setUser($user);

        try {
            return $this->dashboard->for($user, $kinds);
        } finally {
            $previous instanceof User ? Auth::setUser($previous) : Auth::forgetUser();
        }
    }
}
