<?php

namespace Database\Seeders;

use App\Enums\DocumentType;
use App\Enums\TenderItemResult;
use App\Enums\TenderStatus;
use App\Models\Company;
use App\Models\Document;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Tender;
use App\Models\TenderItem;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Tenders\TenderStatusResolver;
use App\Support\CompanyClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Editais de demonstração do M2 (chamado pelo DatabaseSeeder depois dos cadastros).
 *
 * Empresa A: os 11 editais do protótipo (3 pendentes, 3 agendados, 5 com resultado),
 * com datas relativas a hoje no fuso da empresa. Empresa B: 2 editais (um futuro e um com
 * sessão no passado). Status calculado pelo TenderStatusResolver (a mesma regra do
 * TenderStatusUpdater), sem auditoria (não é ação de usuário). Idempotente por
 * (empresa, órgão, número) e (edital, nº do item).
 */
class TendersSeeder
{
    public function run(Company $a, Company $b, User $creatorA, User $creatorB): void
    {
        AuditLogger::withoutModelEvents(function () use ($a, $b, $creatorA, $creatorB) {
            $this->companyA($a, $creatorA);
            $this->companyB($b, $creatorB);
        });
    }

    private function companyA(Company $company, User $creator): void
    {
        $P = fn (string $name) => Product::query()->forCompany($company)->where('name', $name)->firstOrFail();
        $cleaning = ['Detergente neutro 5 L', 'Desinfetante lavanda 5 L', 'Papel toalha interfolhado 1.000 fl', 'Saco de lixo 100 L reforçado', 'Luva de látex multiuso M', 'Limpeza de caixa d’água'];
        $W = TenderItemResult::Won;
        $L = TenderItemResult::Lost;

        $tenders = [
            // número, UASG, dias a partir de hoje, hora local, objeto, itens [produto, qtd, resultado?]
            ['PE 045/2026', '985214', -7, '09:00', 'Aquisição de material de limpeza e higiene', [
                [$cleaning[0], '400'], [$cleaning[1], '300'], [$cleaning[2], '2000'], [$cleaning[3], '1500'], [$cleaning[4], '800'], [$cleaning[5], '4'],
            ]],
            ['PE 088/2026', '158731', -6, '10:00', 'Aquisição de EPI para os laboratórios', [
                ['Luva nitrílica cx 100 un', '120'], ['Álcool 70% 1 L', '600'], ['Luva de látex multiuso M', '300'],
            ]],
            ['DL 017/2026', '927405', -4, '08:30', 'Copos descartáveis e papel A4', [
                ['Copo descartável 200 ml', '250'], ['Papel A4 75 g', '180'],
            ]],
            ['PE 131/2026', '466120', 2, '09:00', 'Notebooks para a Pró-Reitoria de Administração', [
                ['Notebook 14" i5 16 GB', '35'], ['Papel A4 75 g', '400'], ['Copo descartável 200 ml', '120'], ['Álcool 70% 1 L', '90'], ['Detergente neutro 5 L', '60'],
            ]],
            ['PE 097/2026', '925590', 3, '14:00', 'Material de higiene hospitalar', [
                ['Luva nitrílica cx 100 un', '900'], ['Álcool 70% 1 L', '1200'], ['Papel toalha interfolhado 1.000 fl', '700'], ['Saco de lixo 100 L reforçado', '650'],
            ]],
            ['PE 140/2026', '985214', 4, '10:00', 'Limpeza de reservatórios das escolas municipais', [
                ['Limpeza de caixa d’água', '18'], ['Detergente neutro 5 L', '120'], ['Desinfetante lavanda 5 L', '120'],
            ]],
            // M5: o PE 112 do protótipo (EditalPosVenda): Luva 600 e Álcool 1.200 vencidos, o 3º perdeu; preços e empenho no PostSaleSeeder.
            ['PE 112/2026', '925590', -71, '09:00', 'Aquisição de EPI e saneantes', [
                ['Luva nitrílica cx 100 un', '600', $W], ['Álcool 70% 1 L', '1200', $W], ['Detergente neutro 5 L', '200', $L],
            ]],
            ['PE 103/2026', '466120', -78, '14:00', 'Material de expediente e informática', [
                ['Notebook 14" i5 16 GB', '20', $L], ['Papel A4 75 g', '800', $L], ['Copo descartável 200 ml', '300', $L],
                ['Álcool 70% 1 L', '100', TenderItemResult::Disqualified], ['Detergente neutro 5 L', '80', TenderItemResult::Ineligible],
            ]],
            ['PE 099/2026', '158731', -85, '10:00', 'Papel toalha para os campi', [
                ['Papel toalha interfolhado 1.000 fl', '900', $L],
            ]],
            ['PE 090/2026', '985214', -92, '09:00', 'Registro de preços de material de limpeza', [
                [$cleaning[0], '500', TenderItemResult::Challenged], [$cleaning[1], '500', TenderItemResult::Challenged], [$cleaning[2], '1000', TenderItemResult::Challenged],
            ]],
            ['PE 081/2026', '927405', -99, '09:30', 'Limpeza e café da Câmara', [
                ['Saco de lixo 100 L reforçado', '100', $W], ['Copo descartável 200 ml', '200', TenderItemResult::Disqualified],
            ]],
        ];

        foreach ($tenders as [$number, $uasg, $days, $time, $object, $items]) {
            $tender = $this->tender($company, $creator, $uasg, $number, $days, $time, $object, $number === 'PE 045/2026'
                ? "Pergunta (03/11): o item 6 inclui a análise de potabilidade?\nResposta do pregoeiro (05/11): sim, o laudo é exigido em até 5 dias após o serviço."
                : null);

            foreach ($items as $i => $row) {
                $this->item($tender, $i + 1, $P($row[0]), $row[1], $row[2] ?? TenderItemResult::Pending, $creator);
            }

            $this->refreshStatus($tender, $company);
        }

        // PE 045: 5 gerais (um vencido antes da sessão) + 2 específicos. PE 131 (agendado):
        // CND vencida e FGTS anexados, para mostrar o alerta "vence antes da sessão".
        $pe045 = Tender::query()->forCompany($company)->where('number', 'PE 045/2026')->firstOrFail();
        $this->attach($company, $pe045, ['Contrato social consolidado', 'CND Federal (Receita/PGFN)', 'Certidão de Regularidade do FGTS', 'CNDT (débitos trabalhistas)', 'Balanço patrimonial 2025']);
        $this->specific($company, $pe045, 'Edital PE 045/2026', DocumentType::Notice, 'edital_pe045-2026.pdf');
        $this->specific($company, $pe045, 'Proposta comercial assinada', DocumentType::Proposal, 'proposta_comercial_assinada.pdf');

        $pe131 = Tender::query()->forCompany($company)->where('number', 'PE 131/2026')->firstOrFail();
        $this->attach($company, $pe131, ['CND Federal (Receita/PGFN)', 'Certidão de Regularidade do FGTS', 'Contrato social consolidado']);
    }

    private function companyB(Company $company, User $creator): void
    {
        $chair = Product::query()->forCompany($company)->where('name', 'Cadeira giratória com braços')->firstOrFail();
        $coffee = Product::query()->forCompany($company)->where('name', 'Café torrado e moído 500 g')->firstOrFail();

        $future = $this->tender($company, $creator, '330041', 'PE 201/2026', 6, '09:30', 'Mobiliário para escolas estaduais', null);
        $this->item($future, 1, $chair, '240', TenderItemResult::Pending, $creator);
        $this->refreshStatus($future, $company);

        $past = $this->tender($company, $creator, '330077', 'CC 014/2026', -2, '15:00', 'Café para as unidades do consórcio', null);
        $this->item($past, 1, $coffee, '1500', TenderItemResult::Pending, $creator);
        $this->refreshStatus($past, $company);

        $this->attach($company, $future, ['Estatuto social']);
    }

    /**
     * UASG de demonstração → órgão (A01: a UASG é do edital; o órgão guarda só o nome).
     */
    private const BODY_BY_UASG = [
        '985214' => 'Prefeitura de Nova Aurora do Sul', '985230' => 'Prefeitura de Nova Aurora do Sul',
        '925590' => 'Hospital Regional de Lagoa Serena', '158731' => 'Instituto Federal do Cerrado Norte',
        '466120' => 'Universidade Estadual do Planalto Leste', '927405' => 'Câmara Municipal de Pedra Clara',
        '330041' => 'Secretaria Estadual de Educação do Vale Alto', '330077' => 'Consórcio Intermunicipal Rio Manso',
    ];

    private function tender(Company $company, User $creator, string $uasg, string $number, int $days, string $time, string $object, ?string $clarification): Tender
    {
        $publicBody = PublicBody::query()->forCompany($company)->where('name', self::BODY_BY_UASG[$uasg])->firstOrFail();
        $date = $company->today()->addDays($days)->toDateString();

        $tender = Tender::query()->forCompany($company)->where('public_body_id', $publicBody->getKey())->where('number', $number)->first() ?? new Tender;
        $tender->fill(['number' => $number, 'uasg' => $uasg, 'object' => $object, 'portal' => 'Compras públicas (eletrônico)', 'clarification' => $clarification]);
        $tender->forceFill([
            'company_id' => $company->getKey(),
            'public_body_id' => $publicBody->getKey(),
            'session_at' => CompanyClock::toUtc($date, $time, $company),
            'created_by' => $tender->created_by ?? $creator->getKey(),
        ]);

        if (! $tender->exists) {
            $tender->forceFill(['status' => TenderStatus::Scheduled, 'status_pending' => false]);
        }

        $tender->save();

        return $tender;
    }

    private function item(Tender $tender, int $number, Product $product, string $quantity, TenderItemResult $result, User $creator): void
    {
        $item = TenderItem::query()->forCompany($tender->company_id)->where('tender_id', $tender->getKey())->where('number', $number)->first() ?? new TenderItem;
        $item->fill(['number' => $number, 'unit' => $product->unit, 'quantity' => $quantity]);
        $informed = $result !== TenderItemResult::Pending;
        $item->forceFill([
            'company_id' => $tender->company_id,
            'tender_id' => $tender->getKey(),
            'product_id' => $product->getKey(),
            'result' => $result,
            'position' => match ($result) {
                TenderItemResult::Won => 1,
                TenderItemResult::Lost => 2,
                default => null,
            },
            'result_informed_at' => $informed ? $tender->session_at->addDays(2) : null,
            'result_informed_by' => $informed ? $creator->getKey() : null,
        ]);
        $item->save();
    }

    /**
     * Mesma regra do TenderStatusUpdater (sem auditoria: o seed não é ação de usuário).
     */
    private function refreshStatus(Tender $tender, Company $company): void
    {
        $results = TenderItem::query()->forCompany($company)->where('tender_id', $tender->getKey())->distinct()->pluck('result');
        $status = TenderStatusResolver::derive($results, $tender->sessionPassed(CarbonImmutable::now('UTC')));
        $tender->forceFill(['status' => $status, 'status_pending' => $status === TenderStatus::Pending])->save();
    }

    /**
     * @param  list<string>  $names
     */
    private function attach(Company $company, Tender $tender, array $names): void
    {
        $ids = Document::query()->forCompany($company)->general()->whereIn('name', $names)->pluck('id');
        $tender->generalDocuments()->syncWithoutDetaching($ids->mapWithKeys(fn ($id) => [$id => ['company_id' => $company->getKey()]])->all());
    }

    private function specific(Company $company, Tender $tender, string $name, DocumentType $type, string $file): void
    {
        $document = Document::query()->forCompany($company)->where('tender_id', $tender->getKey())->where('name', $name)->first();
        $disk = Storage::disk('local');

        if ($document === null) {
            $document = new Document;
            $document->forceFill(['company_id' => $company->getKey(), 'tender_id' => $tender->getKey(), 'path' => $company->storagePath().'/documents/'.Str::uuid().'.pdf']);
        }

        if (! $disk->exists($document->path)) {
            $disk->put($document->path, DemoPdf::make($name));
        }

        $document->fill(['name' => $name, 'type' => $type, 'valid_until' => null]);
        $document->forceFill(['original_name' => $file, 'size' => (int) $disk->size($document->path)]);
        $document->save();
    }
}
