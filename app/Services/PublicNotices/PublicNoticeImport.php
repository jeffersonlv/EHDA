<?php

namespace App\Services\PublicNotices;

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\ProductType;
use App\Models\Company;
use App\Models\Pncp\PublicNotice;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Segment;
use App\Models\Tender;
use App\Models\User;
use App\Services\Addons\ModuleActivation;
use App\Services\Permissions\PermissionResolver;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Prepara a importação de uma licitação aberta do PNCP como edital (ADR-0023, fase 1).
 * Nada é gravado aqui: o formulário de edital é preenchido e salvo pelo fluxo normal (TenderService).
 */
class PublicNoticeImport
{
    public const SEGMENT_NAME = 'Importados do PNCP';

    public function __construct(
        private readonly ModuleActivation $addons,
        private readonly PermissionResolver $permissions,
    ) {}

    /**
     * @return array{tender: Tender, control: string, existing: ?Tender}
     */
    public function prefill(User $user, string $uuid): array
    {
        $company = $user->company;

        abort_unless($company !== null && $this->addons->isActive($company, 'public_notices'), 404);
        abort_unless($this->permissions->allows($user, Module::PublicNotices), 403);

        $notice = PublicNotice::query()->where('uuid', $uuid)->first()
            ?? throw new HttpException(404);

        $existing = Tender::query()->where('pncp_control_number', $notice->pncp_control_number)->first();

        $tender = new Tender;
        $tender->setRelation('items', collect());
        $tender->fill([
            'number' => Str::limit((string) ($notice->number ?? ''), 40, ''),
            'object' => $notice->object,
            'portal' => 'PNCP',
            'uasg' => preg_match('/^\d{6}$/', (string) $notice->unit_code) ? $notice->unit_code : null,
        ]);
        $tender->session_at = $notice->proposals_close_at
            ? CarbonImmutable::parse($notice->proposals_close_at)->utc()
            : null;

        $cnpj = preg_replace('/\D/', '', (string) $notice->org_cnpj) ?: null;
        $body = ($cnpj !== null ? PublicBody::query()->where('cnpj', $cnpj)->first() : null)
            ?? PublicBody::query()->whereRaw('lower(name) = ?', [mb_strtolower((string) $notice->org_name)])->first();

        if ($body !== null) {
            $tender->setRelation('publicBody', $body);
            $tender->public_body_id = $body->getKey();
        }

        return [
            'tender' => $tender,
            'control' => (string) $notice->pncp_control_number,
            'existing' => $existing,
            'notice' => $notice->load(['items' => fn ($q) => $q->orderBy('number')]),
        ];
    }

    /**
     * Linhas de item do edital para os itens escolhidos no PNCP. O produto fica vazio: o usuário escolhe.
     *
     * @param  list<int|string>  $numbers
     * @return list<array{number: int, product: null, quantity: ?string, unit: ?string}>
     */
    public function rowsFor(PublicNotice $notice, array $numbers, bool $canSeeProducts = false): array
    {
        $wanted = collect($numbers)->map(fn ($n) => (int) $n)->unique()->values();

        return $notice->items
            ->filter(fn ($item) => $wanted->contains((int) $item->number))
            ->sortBy('number')
            ->values()
            ->map(function ($item) use ($canSeeProducts) {
                // Produto com o mesmo nome já existe na empresa: é selecionado; se não, o aviso diz que será cadastrado.
                $name = Str::limit(trim((string) $item->description), 190, '');
                $existing = $name === '' ? null : Product::query()->where('name', $name)->first();

                return [
                    'number' => (int) $item->number,
                    'product' => $canSeeProducts ? $existing?->uuid : null,
                    'pncp_product_status' => $existing ? 'existing' : 'new',
                    'pncp_product_name' => $name,
                    'quantity' => $item->quantity === null ? null : Money::inputTrim((string) $item->quantity),
                    'unit' => $item->unit,
                    'reference_price' => self::referencePriceInput($item->estimated_unit_price),
                ];
            })
            ->all();
    }

    /**
     * Valor de referência (unitário estimado do PNCP) no formato do formulário de edital: 2 casas, pt-BR.
     * Ausente no PNCP vira vazio, nunca zero.
     */
    public static function referencePriceInput(mixed $estimatedUnitPrice): ?string
    {
        if ($estimatedUnitPrice === null || (float) $estimatedUnitPrice <= 0) {
            return null;
        }

        return Money::input(sprintf('%.2f', (float) $estimatedUnitPrice));
    }

    /**
     * Linhas sem produto ganham um produto criado a partir do item do PNCP, no segmento "Importados do PNCP".
     * Produto com o mesmo nome na empresa é reaproveitado (nome único). Sem permissão de criar produto, nada muda.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public function resolveProducts(User $user, string $control, array $items): array
    {
        $notice = PublicNotice::query()->where('pncp_control_number', $control)->with('items')->first();

        if ($notice === null || ! $this->permissions->allows($user, Module::Products, PermissionAction::Create)) {
            return $items;
        }

        $company = $user->company;
        $segment = Segment::query()->where('name', self::SEGMENT_NAME)->first();

        if ($segment === null) {
            $segment = new Segment(['name' => self::SEGMENT_NAME]);
            $segment->forceFill(['company_id' => $company->getKey()])->save();
        }

        return collect($items)->map(function (array $row) use ($notice, $segment) {
            if (! empty($row['product'])) {
                return $row;
            }

            $item = $notice->items->firstWhere('number', (int) ($row['number'] ?? 0));

            if ($item === null) {
                return $row;
            }

            $name = Str::limit(trim((string) $item->description), 190, '');
            $product = Product::query()->where('name', $name)->first();

            if ($product === null) {
                $product = new Product(['name' => $name, 'type' => ProductType::Product, 'unit' => Str::limit((string) ($row['unit'] ?: $item->unit ?: 'UN'), 30, '')]);
                $product->forceFill(['segment_id' => $segment->getKey(), 'company_id' => $segment->company_id])->save();
            }

            $row['product'] = $product->uuid;

            return $row;
        })->values()->all();
    }

    /**
     * Link do edital no PNCP, montado a partir do número de controle (CNPJ-1-sequência/ano). Null se o formato não bater.
     */
    public static function pncpUrl(?string $control): ?string
    {
        if ($control === null || ! preg_match('/^(\d{14})-\d+-0*(\d+)\/(\d{4})$/', $control, $m)) {
            return null;
        }

        return "https://pncp.gov.br/app/editais/{$m[1]}/{$m[3]}/{$m[2]}";
    }

    /**
     * Órgão da licitação: acha pelo CNPJ ou pelo nome; se não existir e a empresa puder cadastrar órgãos, cria.
     * Contatos e esfera/poder ficam em branco. Null se não achar e não puder criar.
     */
    /** Órgão já cadastrado na empresa para a licitação (pelo CNPJ, depois pelo nome). Não cria nada. */
    public function findPublicBodyFor(string $control): ?PublicBody
    {
        $notice = PublicNotice::query()->where('pncp_control_number', $control)->first();

        if ($notice === null) {
            return null;
        }

        $cnpj = preg_replace('/\D/', '', (string) $notice->org_cnpj) ?: null;
        $name = Str::limit(trim((string) $notice->org_name), 190, '');

        return ($cnpj !== null ? PublicBody::query()->where('cnpj', $cnpj)->first() : null)
            ?? PublicBody::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();
    }

    /** Nome e CNPJ do órgão da licitação, para o aviso na importação. */
    public function pncpBodyDetails(string $control): ?array
    {
        $notice = PublicNotice::query()->where('pncp_control_number', $control)->first();

        if ($notice === null) {
            return null;
        }

        return [
            'name' => Str::limit(trim((string) $notice->org_name), 190, ''),
            'cnpj' => preg_replace('/\D/', '', (string) $notice->org_cnpj) ?: null,
        ];
    }

    public function publicBodyFor(User $user, string $control): ?PublicBody
    {
        $body = $this->findPublicBodyFor($control);

        if ($body !== null) {
            return $body;
        }

        $notice = PublicNotice::query()->where('pncp_control_number', $control)->first();

        if ($notice === null) {
            return null;
        }

        $cnpj = preg_replace('/\D/', '', (string) $notice->org_cnpj) ?: null;
        $name = Str::limit(trim((string) $notice->org_name), 190, '');

        if (! $this->permissions->allows($user, Module::PublicBodies, PermissionAction::Create)) {
            return null;
        }

        $body = new PublicBody(['name' => $name, 'cnpj' => $cnpj, 'state' => $notice->uf, 'city' => $notice->municipality ? Str::limit($notice->municipality, 190, '') : null, 'sphere' => $notice->org_sphere, 'power' => $notice->org_power]);
        $body->forceFill(['company_id' => $user->company_id])->save();

        return $body;
    }

    public function ensureNoticeExists(Company $company, string $control): void
    {
        abort_unless($this->addons->isActive($company, 'public_notices'), 404);

        if (! PublicNotice::query()->where('pncp_control_number', $control)->exists()) {
            throw ValidationException::withMessages(['pncp_control_number' => 'Licitação do PNCP não encontrada.']);
        }
    }
}
