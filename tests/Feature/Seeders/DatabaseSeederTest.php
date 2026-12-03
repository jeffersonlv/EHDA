<?php

use App\Enums\TenderStatus;
use App\Models\AuditLog;
use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Company;
use App\Models\Document;
use App\Models\PriceSimulation;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Purchase;
use App\Models\Quote;
use App\Models\Role;
use App\Models\Segment;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Models\Tender;
use App\Models\TenderItem;
use App\Models\User;
use App\Services\Tenders\TenderStatusResolver;
use App\Support\Money;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['ehda.seed_password' => 'Password!123']);
    Storage::fake('local');
});

it('seeds companies A and B with their users and a platform admin', function () {
    $this->seed(DatabaseSeeder::class);

    $a = Company::where('cnpj', DatabaseSeeder::COMPANY_A_CNPJ)->firstOrFail();
    $b = Company::where('cnpj', DatabaseSeeder::COMPANY_B_CNPJ)->firstOrFail();

    expect($a->legal_name)->toBe('Alvorada Comércio e Serviços Ltda')
        ->and(Company::count())->toBe(2)
        ->and(User::whereNotNull('company_id')->count())->toBe(5)
        ->and(User::where('company_id', $a->id)->where('active', false)->pluck('email')->all())->toBe(['inativo@empresa-a.test'])
        ->and(User::where('is_platform_admin', true)->pluck('email')->all())->toBe(['admin@ehda.test'])
        ->and(User::where('email', 'a1@empresa-a.test')->first()->isCompanyAdmin())->toBeTrue()
        ->and(User::where('email', 'b1@empresa-b.test')->first()->isCompanyAdmin())->toBeTrue();

    foreach ([$a, $b] as $company) {
        expect(Role::withoutGlobalScopes()->where('company_id', $company->id)->pluck('name')->sort()->values()->all())
            ->toBe(['Admin', 'Gestor', 'Operador']);
    }

    $this->post(route('login'), ['email' => 'a1@empresa-a.test', 'password' => 'Password!123'])
        ->assertRedirect(route('dashboard', absolute: false));
});

it('is idempotent', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(Company::count())->toBe(2)
        ->and(User::count())->toBe(6)
        ->and(Role::withoutGlobalScopes()->count())->toBe(6);
});

it('refuses to run in production', function () {
    app()->detectEnvironment(fn () => 'production');

    // Direto no seeder: "db:seed" em produção já pediria confirmação (--force) antes.
    expect(fn () => app(DatabaseSeeder::class)->setContainer(app())->__invoke())
        ->toThrow(RuntimeException::class, 'não roda em produção');
    expect(Company::count())->toBe(0);
});

it('generates a random password when SEED_PASSWORD is empty and shows it once', function () {
    config(['ehda.seed_password' => null]);

    $this->artisan('db:seed')->expectsOutputToContain('SEED_PASSWORD vazio')->assertSuccessful();

    $this->post(route('login'), ['email' => 'a1@empresa-a.test', 'password' => 'Password!123'])->assertSessionHasErrors('email');
    expect(User::count())->toBe(6);
});

it('refuses to run outside local and testing', function () {
    app()->detectEnvironment(fn () => 'staging');

    expect(fn () => app(DatabaseSeeder::class)->setContainer(app())->__invoke())
        ->toThrow(RuntimeException::class, 'local/testing');
});

it('runs in staging only with DEMO_SEED and a strong SEED_PASSWORD, never in production', function () {
    app()->detectEnvironment(fn () => 'staging');
    config(['ehda.demo_seed' => true, 'ehda.seed_password' => 'short']);
    expect(fn () => app(DatabaseSeeder::class)->setContainer(app())->__invoke())->toThrow(RuntimeException::class, 'local/testing');

    config(['ehda.seed_password' => 'Homolog-Demo-2026-Strong!']);
    app(DatabaseSeeder::class)->setContainer(app())->__invoke();
    expect(Company::count())->toBe(2);

    app()->detectEnvironment(fn () => 'production');
    expect(fn () => app(DatabaseSeeder::class)->setContainer(app())->__invoke())->toThrow(RuntimeException::class, 'não roda em produção');
});

it('seeds M1 registrations for both companies, with distinct names and PDFs in each company folder', function () {
    $this->seed(DatabaseSeeder::class);

    $a = Company::where('cnpj', DatabaseSeeder::COMPANY_A_CNPJ)->firstOrFail();
    $b = Company::where('cnpj', DatabaseSeeder::COMPANY_B_CNPJ)->firstOrFail();
    $count = fn (string $class, Company $company) => $class::withoutGlobalScopes()->where('company_id', $company->id)->count();

    expect($count(PublicBody::class, $a))->toBe(5)
        ->and($count(Segment::class, $a))->toBe(6)
        ->and($count(Product::class, $a))->toBeGreaterThanOrEqual(10)
        ->and($count(Supplier::class, $a))->toBe(6)
        // M2: + 2 documentos específicos do PE 045/2026.
        ->and(Document::withoutGlobalScopes()->where('company_id', $a->id)->whereNull('tender_id')->count())->toBe(8)
        ->and($count(Document::class, $a))->toBe(10)
        ->and($count(PublicBody::class, $b))->toBe(2)
        ->and($count(Supplier::class, $b))->toBe(2)
        ->and($count(Document::class, $b))->toBe(2);

    $namesA = Supplier::withoutGlobalScopes()->where('company_id', $a->id)->pluck('name');
    $namesB = Supplier::withoutGlobalScopes()->where('company_id', $b->id)->pluck('name');
    expect($namesA->intersect($namesB))->toBeEmpty();

    // Um fornecedor sem contato (sem principal); nos demais, exatamente um principal.
    foreach (Supplier::withoutGlobalScopes()->get() as $supplier) {
        $contacts = SupplierContact::withoutGlobalScopes()->where('supplier_id', $supplier->id);
        expect((clone $contacts)->where('is_primary', true)->count())->toBe((clone $contacts)->exists() ? 1 : 0);
    }
    expect(Supplier::withoutGlobalScopes()->where('company_id', $a->id)->whereDoesntHave('contacts', fn ($q) => $q->withoutGlobalScopes())->pluck('name')->all())->toBe(['Papel & Cia Atacado']);

    // 1 vencido e 1 vencendo na empresa A.
    $statuses = Document::withoutGlobalScopes()->where('company_id', $a->id)->whereNull('tender_id')->get()->map(fn ($d) => $d->status($a)->value)->countBy();
    expect($statuses['expired'])->toBe(1)->and($statuses['expiring'])->toBe(1);

    foreach (Document::withoutGlobalScopes()->with('company')->get() as $document) {
        expect($document->path)->toStartWith('companies/'.$document->company->uuid.'/documents/');
        Storage::disk('local')->assertExists($document->path);
    }

    $this->seed(DatabaseSeeder::class);
    expect(Document::withoutGlobalScopes()->count())->toBe(12)
        ->and(Product::withoutGlobalScopes()->count())->toBe($count(Product::class, $a) + 2)
        ->and(SupplierContact::withoutGlobalScopes()->count())->toBe(9)
        ->and(count(Storage::disk('local')->allFiles()))->toBe(12 + 3 + 2) // 12 documentos + 3 PDFs de orçamento do M3 + 2 anexos do pós-venda (A03b)
        ->and(AuditLog::count())->toBe(0);
});

it('seeds M2 tenders for A and B with statuses coherent with the resolver, idempotently', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $a = Company::where('cnpj', DatabaseSeeder::COMPANY_A_CNPJ)->firstOrFail();
    $b = Company::where('cnpj', DatabaseSeeder::COMPANY_B_CNPJ)->firstOrFail();
    $byStatus = fn (Company $c) => Tender::withoutGlobalScopes()->where('company_id', $c->id)->get()->countBy(fn ($t) => $t->status->value)->sortKeys()->all();

    expect(Tender::withoutGlobalScopes()->where('company_id', $a->id)->count())->toBe(11)
        ->and($byStatus($a))->toBe(['lost' => 3, 'partially_won' => 2, 'pending' => 3, 'scheduled' => 3])
        ->and($byStatus($b))->toBe(['pending' => 1, 'scheduled' => 1, 'won' => 1])
        ->and(AuditLog::count())->toBe(0);

    foreach (Tender::withoutGlobalScopes()->get() as $tender) {
        $results = TenderItem::withoutGlobalScopes()->where('tender_id', $tender->id)->pluck('result');
        expect($tender->status)->toBe(TenderStatusResolver::derive($results, $tender->session_at->isPast()))
            ->and($tender->status_pending)->toBe($tender->status === TenderStatus::Pending);
    }

    // Itens e vínculos sempre na mesma empresa do edital.
    expect(TenderItem::withoutGlobalScopes()->join('tenders', 'tenders.id', '=', 'tender_items.tender_id')->whereColumn('tenders.company_id', '!=', 'tender_items.company_id')->count())->toBe(0)
        ->and(DB::table('document_tender')->count())->toBe(9);

    $this->actingAs(User::where('email', 'a1@empresa-a.test')->first())->get(route('tenders.index'))
        ->assertOk()->assertSee('3 editais com sessão encerrada aguardam o resultado dos itens.')->assertSee('Impugnado');
});

it('seeds M3 quotes for A and B, idempotently, with PDFs in the company quotes folder', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $a = Company::where('cnpj', DatabaseSeeder::COMPANY_A_CNPJ)->firstOrFail();
    $b = Company::where('cnpj', DatabaseSeeder::COMPANY_B_CNPJ)->firstOrFail();
    $of = fn (Company $c) => Quote::withoutGlobalScopes()->where('company_id', $c->id);

    expect($of($a)->count())->toBe(11)->and($of($a)->where('status', 'awaiting')->count())->toBe(4)
        ->and($of($b)->count())->toBe(2)
        ->and($of($a)->whereNotNull('datasheet_path')->count() + $of($b)->whereNotNull('datasheet_path')->count())->toBe(3)
        ->and(Quote::withoutGlobalScopes()->selectRaw('company_id, number, count(*) c')->groupBy('company_id', 'number')->havingRaw('c > 1')->get())->toHaveCount(0)
        ->and(AuditLog::count())->toBe(0);

    foreach (Quote::withoutGlobalScopes()->whereNotNull('datasheet_path')->get() as $quote) {
        $company = Company::findOrFail($quote->company_id);
        expect($quote->datasheet_path)->toStartWith($company->storagePath().'/quotes/');
    }
});

it('seeds M4 simulations for A and B, idempotently, with results equal to the PriceCalculator', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $a = Company::where('cnpj', DatabaseSeeder::COMPANY_A_CNPJ)->firstOrFail();
    $b = Company::where('cnpj', DatabaseSeeder::COMPANY_B_CNPJ)->firstOrFail();
    $all = fn (Company $c) => PriceSimulation::withoutGlobalScopes()->where('company_id', $c->id)->get();

    expect($all($a))->toHaveCount(4)->and($all($b))->toHaveCount(1);

    foreach ([...$all($a), ...$all($b)] as $s) {
        $r = $s->result();
        expect((string) $s->final_price)->toBe(Money::fromCents($r->finalCents))->and($s->worth_it)->toBe($r->verdict?->toBool());
    }

    $prototype = $all($a)->first(fn ($s) => (string) $s->cost === '11.20');
    expect((string) $prototype->final_price)->toBe('15.69')->and((string) $prototype->net_margin)->toBe('4.38')->and($prototype->worth_it)->toBeTrue()->and($prototype->quote_id)->not->toBeNull()
        ->and($all($a)->filter(fn ($s) => $s->worth_it === false))->toHaveCount(1)->and($all($a)->filter(fn ($s) => $s->worth_it === null))->toHaveCount(1)
        ->and(TenderItem::withoutGlobalScopes()->where('company_id', $a->id)->whereNotNull('reference_price')->count())->toBeGreaterThanOrEqual(3);
});

it('seeds M5a post-sale for A (PE 112 prototype note) and B, idempotently and coherent with the pure calculations', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $a = Company::where('cnpj', DatabaseSeeder::COMPANY_A_CNPJ)->firstOrFail();
    $b = Company::where('cnpj', DatabaseSeeder::COMPANY_B_CNPJ)->firstOrFail();
    $notes = fn (Company $c) => CommitmentNote::withoutGlobalScopes()->where('company_id', $c->id);

    expect($notes($a)->count())->toBe(2)->and($notes($b)->count())->toBe(1)
        ->and(CommitmentNoteItem::withoutGlobalScopes()->count())->toBe(4)
        ->and(AuditLog::count())->toBe(0);

    $note = $notes($a)->where('number', '2026NE000873')->firstOrFail();
    expect($note->number)->toBe('2026NE000873')->and((string) $note->amount)->toBe('48600.00')->and($note->issued_at->toDateString())->toBe('2026-10-02')
        ->and(Tender::withoutGlobalScopes()->find($note->tender_id)->number)->toBe('PE 112/2026');

    // Todo item vencido do seed tem preço e total adjudicados; empenho e itens na mesma empresa.
    foreach (TenderItem::withoutGlobalScopes()->where('result', 'won')->get() as $item) {
        expect($item->awarded_unit_price)->not->toBeNull()->and($item->awarded_total)->not->toBeNull();
    }

    expect(CommitmentNoteItem::withoutGlobalScopes()->join('commitment_notes', 'commitment_notes.id', '=', 'commitment_note_items.commitment_note_id')
        ->whereColumn('commitment_notes.company_id', '!=', 'commitment_note_items.company_id')->count())->toBe(0);

    // PE 103 (nenhum vencido) segue bloqueado; PE 112 mostra o empenho.
    $admin = User::where('email', 'a1@empresa-a.test')->first();
    $pe103 = Tender::withoutGlobalScopes()->where('company_id', $a->id)->where('number', 'PE 103/2026')->first();
    $pe112 = Tender::withoutGlobalScopes()->where('company_id', $a->id)->where('number', 'PE 112/2026')->first();

    $this->actingAs($admin)->get(route('tenders.post-sale.show', $pe103))->assertOk()->assertSee(__('post_sale.blocked.title'));
    $this->actingAs($admin)->get(route('tenders.post-sale.show', $pe112))->assertOk()->assertSee('2026NE000873')->assertSee('R$ 48.600,00');

    // M5b: compras do PE 112 e o consolidado do protótipo (R$ 15.950,00 · 32,82% bruta; R$ 11.819,00 · 24,32% calculada).
    $purchases = Purchase::withoutGlobalScopes()->where('company_id', $a->id)->orderBy('id')->get();
    expect($purchases->take(2)->map(fn ($p) => [(string) $p->unit_cost, (string) $p->freight, $p->delivery_days, (string) $p->estimated_tax_pct, $p->delivery_due_at->toDateString()])->all())
        ->toBe([['29.50', '850.00', 10, '8.50', '2026-10-15'], ['11.25', '600.00', 7, '8.50', '2026-10-12']])
        ->and(Purchase::withoutGlobalScopes()->where('company_id', $b->id)->count())->toBe(0);
    $this->actingAs($admin)->get(route('tenders.post-sale.show', $pe112))->assertOk()
        ->assertSee('R$ 15.950,00 · 32,82%', false)->assertSee('R$ 11.819,00 · 24,32%', false)->assertSee('2 de 2 itens');
});

it('seeds a staging dashboard with meaningful numbers relative to today (M6a)', function () {
    $this->seed(DatabaseSeeder::class);
    $a = Company::where('cnpj', DatabaseSeeder::COMPANY_A_CNPJ)->firstOrFail();
    $admin = User::where('email', 'a1@empresa-a.test')->first();

    $html = $this->actingAs($admin)->get(route('dashboard'))->assertOk()->getContent();
    $value = fn (string $key) => preg_match('/data-card="'.$key.'".*?data-value>(\d+)</s', $html, $m) === 1 ? (int) $m[1] : null;

    expect($value('sessions'))->toBe(3)->and($value('pending'))->toBe(3)->and($value('quotes'))->toBe(4)->and($value('documents'))->toBeGreaterThan(0)
        ->and($value('commitments'))->toBe(1)->and($value('purchases'))->toBe(1)
        ->and($html)->toContain('R$ 680,00')->toContain('Entrega atrasada')->toContain('há mais de 7 dias');
});
