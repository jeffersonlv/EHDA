<?php

namespace Database\Seeders;

use App\Enums\DocumentType;
use App\Enums\ProductType;
use App\Models\Company;
use App\Models\Document;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Segment;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Services\AuditLogger;
use App\Support\Cnpj;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Cadastros de demonstração do M1 (chamado pelo DatabaseSeeder, só local/testing).
 *
 * Empresa A: dados do protótipo (design/canvas). Empresa B: poucos registros com nomes
 * diferentes, para o QA enxergar vazamento. Idempotente: procura pela chave natural na
 * empresa com forCompany() (sem usuário logado, o caminho previsto pela BelongsToCompany).
 * Sem auditoria automática (não é ação de usuário).
 */
class CadastrosSeeder
{
    public function run(Company $a, Company $b): void
    {
        AuditLogger::withoutModelEvents(function () use ($a, $b) {
            $this->companyA($a);
            $this->companyB($b);
        });
    }

    private function companyA(Company $company): void
    {
        foreach ([
            ['Prefeitura de Nova Aurora do Sul', 'Secretaria Municipal de Administração', '985214'],
            ['Prefeitura de Nova Aurora do Sul', 'Secretaria Municipal de Saúde', '985230'],
            ['Hospital Regional de Lagoa Serena', 'Diretoria Administrativa', '925590'],
            ['Instituto Federal do Cerrado Norte', 'Campus Sede — Coord. de Compras', '158731'],
            ['Universidade Estadual do Planalto Leste', 'Pró-Reitoria de Administração', '466120'],
            ['Câmara Municipal de Pedra Clara', 'Setor de Licitações', '927405'],
        ] as [$name, $unit, $uasg]) {
            $this->upsert(PublicBody::class, $company, ['uasg' => $uasg], ['name' => $name, 'buying_unit' => $unit]);
        }

        $segments = [];
        foreach (['Limpeza', 'EPI', 'Descartáveis', 'Informática', 'Papelaria', 'Serviços de limpeza'] as $name) {
            $segments[$name] = $this->upsert(Segment::class, $company, ['name' => $name], []);
        }

        $products = [];
        foreach ([
            ['Detergente neutro 5 L', 'Limpeza', 'product', 'Galão', 'Detergente líquido neutro, biodegradável, para limpeza geral.', 'Galão de 5 litros; pH entre 6,0 e 8,0; registro/notificação na Anvisa.'],
            ['Desinfetante lavanda 5 L', 'Limpeza', 'product', 'Galão', 'Desinfetante de uso geral, fragrância lavanda.', 'Galão de 5 litros; ação bactericida comprovada em laudo.'],
            ['Papel toalha interfolhado 1.000 fl', 'Limpeza', 'product', 'Pacote', 'Papel toalha branco, folha dupla.', 'Pacote com 1.000 folhas de 23 × 21 cm.'],
            ['Saco de lixo 100 L reforçado', 'Limpeza', 'product', 'Pacote', null, 'Pacote com 100 unidades; espessura mínima de 0,08 mm.'],
            ['Álcool 70% 1 L', 'Limpeza', 'product', 'Frasco', null, null],
            ['Luva nitrílica cx 100 un', 'EPI', 'product', 'Caixa', 'Luva de procedimento nitrílica, sem pó.', 'Caixa com 100 unidades; tamanhos P, M e G; CA válido.'],
            ['Luva de látex multiuso M', 'EPI', 'product', 'Par', null, null],
            ['Copo descartável 200 ml', 'Descartáveis', 'product', 'Pacote', null, 'Pacote com 100 copos; NBR 14865.'],
            ['Notebook 14" i5 16 GB', 'Informática', 'product', 'Unidade', 'Notebook para uso administrativo.', 'Processador i5 ou equivalente, 16 GB de RAM, SSD de 512 GB, garantia de 36 meses.'],
            ['Papel A4 75 g', 'Papelaria', 'product', 'Resma', null, 'Resma com 500 folhas, 210 × 297 mm.'],
            ['Limpeza de caixa d’água', 'Serviços de limpeza', 'service', 'Serviço', 'Limpeza e desinfecção de reservatórios de água.', 'Laudo de potabilidade após o serviço; equipe com NR-33.'],
        ] as [$name, $segment, $type, $unit, $description, $specification]) {
            $product = $this->upsert(Product::class, $company, ['name' => $name], [
                'type' => ProductType::from($type), 'unit' => $unit, 'description' => $description, 'specification' => $specification,
            ], ['segment_id' => $segments[$segment]->getKey()]);
            $products[$name] = $product;
        }

        $suppliers = [
            ['Brilho Sul Higiene', 'Brilho Sul Comércio de Higiene Ltda', '123456780001', [
                ['Carla Menezes', '(51) 3221-4410', '(51) 99812-4410', 'carla@brilhosul.com.br', true],
                ['Eduardo Rocha', '(51) 3221-4415', null, 'vendas@brilhosul.com.br', false],
            ], ['Detergente neutro 5 L', 'Desinfetante lavanda 5 L', 'Álcool 70% 1 L', 'Luva nitrílica cx 100 un', 'Luva de látex multiuso M']],
            ['Limpamais Distribuidora', 'Limpamais Distribuidora de Saneantes Eireli', '234567890001', [
                ['Jorge Abreu', '(41) 3322-1087', null, 'jorge@limpamais.com.br', true],
            ], ['Detergente neutro 5 L', 'Desinfetante lavanda 5 L', 'Papel toalha interfolhado 1.000 fl', 'Saco de lixo 100 L reforçado', 'Álcool 70% 1 L', 'Copo descartável 200 ml']],
            ['TecnoPrime Informática', 'TecnoPrime Comércio de Equipamentos Ltda', '345678900001', [
                ['Aline Prado', null, '(11) 98877-6655', 'aline@tecnoprime.com.br', true],
            ], ['Notebook 14" i5 16 GB']],
            ['Cordeiro Suprimentos', 'Cordeiro & Filhos Suprimentos Ltda', '456789010001', [
                ['Paulo Cordeiro', null, '(31) 99654-3210', null, true],
                ['Sônia Cordeiro', '(31) 3555-0101', null, 'sonia@cordeiro.com.br', false],
            ], ['Notebook 14" i5 16 GB', 'Papel A4 75 g']],
            ['Hidroclean Serviços', 'Hidroclean Serviços Ambientais Ltda', '567890120001', [
                ['Renata Quintela', '(62) 3091-7722', null, 'renata@hidroclean.com.br', true],
            ], ['Limpeza de caixa d’água', 'Detergente neutro 5 L']],
            // Sem contato: aparece "Sem contato principal" na lista.
            ['Papel & Cia Atacado', 'Papel e Companhia Atacadista S.A.', '678901230001', [], ['Papel A4 75 g', 'Papel toalha interfolhado 1.000 fl', 'Copo descartável 200 ml']],
        ];

        foreach ($suppliers as [$name, $legal, $base, $contacts, $offered]) {
            $supplier = $this->upsert(Supplier::class, $company, ['cnpj' => $base.Cnpj::checkDigits($base)], ['name' => $name, 'legal_name' => $legal, 'active' => true]);
            $this->contacts($supplier, $contacts);
            $supplier->products()->syncWithoutDetaching(collect($offered)->map(fn ($p) => $products[$p]->getKey())->all());
        }

        $today = $company->today();
        foreach ([
            ['CND Federal (Receita/PGFN)', 'tax_certificate', 'cnd_federal_2026-05.pdf', $today->subDays(8)],
            ['Certidão de Regularidade do FGTS', 'tax_certificate', 'crf_fgts_2026-11.pdf', $today->addDays(14)],
            ['CNDT (débitos trabalhistas)', 'tax_certificate', 'cndt_2026-08.pdf', $today->addDays(79)],
            ['Certidão negativa de falência', 'tax_certificate', 'falencia_2026-11.pdf', $today->addDays(38)],
            ['Contrato social consolidado', 'legal', 'contrato_social_v7.pdf', null],
            ['Balanço patrimonial 2025', 'financial', 'balanco_2025.pdf', $today->addDays(153)],
            ['Atestado de capacidade técnica — saneantes', 'technical', 'atestado_hrls_2025.pdf', null],
            ['Alvará de funcionamento 2026', 'license', 'alvara_2026.pdf', $today->addDays(33)],
        ] as [$name, $type, $file, $until]) {
            $this->document($company, $name, DocumentType::from($type), $file, $until?->toDateString());
        }
    }

    private function companyB(Company $company): void
    {
        foreach ([
            ['Secretaria Estadual de Educação do Vale Alto', 'Departamento de Compras', '330041'],
            ['Consórcio Intermunicipal Rio Manso', 'Comissão de Licitação', '330077'],
        ] as [$name, $unit, $uasg]) {
            $this->upsert(PublicBody::class, $company, ['uasg' => $uasg], ['name' => $name, 'buying_unit' => $unit]);
        }

        $office = $this->upsert(Segment::class, $company, ['name' => 'Mobiliário'], []);
        $food = $this->upsert(Segment::class, $company, ['name' => 'Gêneros alimentícios'], []);

        $chair = $this->upsert(Product::class, $company, ['name' => 'Cadeira giratória com braços'], ['type' => ProductType::Product, 'unit' => 'Unidade', 'description' => null, 'specification' => 'NR-17; regulagem de altura.'], ['segment_id' => $office->getKey()]);
        $coffee = $this->upsert(Product::class, $company, ['name' => 'Café torrado e moído 500 g'], ['type' => ProductType::Product, 'unit' => 'Pacote', 'description' => null, 'specification' => null], ['segment_id' => $food->getKey()]);

        $s1 = $this->upsert(Supplier::class, $company, ['cnpj' => '789012340001'.Cnpj::checkDigits('789012340001')], ['name' => 'Móveis Serra Azul', 'legal_name' => 'Serra Azul Indústria de Móveis Ltda', 'active' => true]);
        $this->contacts($s1, [['Otávio Brandão', '(48) 3030-2020', null, 'otavio@serraazul.ind.br', true]]);
        $s1->products()->syncWithoutDetaching([$chair->getKey()]);

        $s2 = $this->upsert(Supplier::class, $company, ['cnpj' => '890123450001'.Cnpj::checkDigits('890123450001')], ['name' => 'Torrefação Grão Nobre', 'legal_name' => 'Grão Nobre Alimentos S.A.', 'active' => true]);
        $this->contacts($s2, [['Helena Vasques', null, '(35) 99100-2233', null, true]]);
        $s2->products()->syncWithoutDetaching([$coffee->getKey()]);

        $today = $company->today();
        $this->document($company, 'Certidão municipal de tributos', DocumentType::TaxCertificate, 'certidao_municipal.pdf', $today->subDays(3)->toDateString());
        $this->document($company, 'Estatuto social', DocumentType::Legal, 'estatuto.pdf', null);
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $class
     * @param  array<string, mixed>  $keys
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $guarded  colunas fora do $fillable
     * @return T
     */
    private function upsert(string $class, Company $company, array $keys, array $values, array $guarded = []): Model
    {
        $model = $class::query()->forCompany($company)->where($keys)->first() ?? new $class;
        $model->fill($values);
        $model->forceFill($keys + $guarded + ['company_id' => $company->getKey()]);
        $model->save();

        return $model;
    }

    /**
     * @param  list<array{0: string, 1: ?string, 2: ?string, 3: ?string, 4: bool}>  $contacts
     */
    private function contacts(Supplier $supplier, array $contacts): void
    {
        foreach ($contacts as [$name, $phone, $mobile, $email, $primary]) {
            $contact = SupplierContact::query()->forCompany($supplier->company_id)
                ->where('supplier_id', $supplier->getKey())->where('name', $name)->first() ?? new SupplierContact;
            $contact->fill(['name' => $name, 'phone' => $phone, 'mobile' => $mobile, 'email' => $email]);
            $contact->forceFill(['company_id' => $supplier->company_id, 'supplier_id' => $supplier->getKey(), 'is_primary' => $primary]);
            $contact->save();
        }
    }

    private function document(Company $company, string $name, DocumentType $type, string $file, ?string $validUntil): void
    {
        $document = Document::query()->forCompany($company)->whereNull('tender_id')->where('name', $name)->first();
        $disk = Storage::disk('local');

        if ($document === null) {
            $document = new Document;
            $document->forceFill(['company_id' => $company->getKey(), 'path' => $company->storagePath().'/documents/'.Str::uuid().'.pdf']);
        }

        if (! $disk->exists($document->path)) {
            $disk->put($document->path, DemoPdf::make($name));
        }

        $document->fill(['name' => $name, 'type' => $type, 'valid_until' => $validUntil]);
        $document->forceFill(['original_name' => $file, 'size' => (int) $disk->size($document->path)]);
        $document->save();
    }
}
