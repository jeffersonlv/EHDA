<?php

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\PermissionEffect;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Segment;
use App\Services\Permissions\PermissionManager;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A01 (itens 3 e 4): busca de produto no item do edital e cadastro rápido por modal (JSON).
 */
beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->admin = companyAdminFor($this->company);
    $this->segment = Segment::factory()->create(['company_id' => $this->company->id, 'name' => 'Limpeza']);
    $this->product = Product::factory()->inSegment($this->segment)->create(['name' => 'Detergente neutro', 'unit' => 'Galão']);
});

function quickDeny($company, Module $module, PermissionAction $action)
{
    $user = memberFor($company, 'manager');
    app(PermissionManager::class)->setOverride($user, $module, $action, PermissionEffect::Deny);

    return $user;
}

it('keeps the native product select (no-JS fallback) and adds the data the picker searches', function () {
    $html = $this->actingAs($this->admin)->get(route('tenders.create'))->assertOk()->getContent();

    expect($html)->toContain('data-product-select')
        ->and($html)->toContain('data-name="Detergente neutro"')
        ->and($html)->toContain('data-segment="Limpeza"')
        ->and($html)->toContain('x-data="productPicker"')
        ->and($html)->toContain('data-product-input');
});

it('finds products by segment name in the product list', function () {
    $other = Segment::factory()->create(['company_id' => $this->company->id, 'name' => 'Papelaria']);
    Product::factory()->inSegment($other)->create(['name' => 'Caneta azul']);

    $this->actingAs($this->admin)->get(route('products.index', ['q' => 'limpe']))->assertSee('Detergente neutro')->assertDontSee('Caneta azul');
    $this->get(route('products.index', ['q' => 'caneta']))->assertSee('Caneta azul')->assertDontSee('Detergente neutro');
    $this->get(route('products.index', ['q' => '%']))->assertDontSee('Caneta azul')->assertDontSee('Detergente neutro');
});

it('shows the "+ Novo" buttons and the modals only to who can create', function () {
    $html = $this->actingAs($this->admin)->get(route('tenders.create'))->getContent();
    expect($html)->toContain('x-on:click="openBody"')->toContain('x-on:click="openProduct"')
        ->toContain('id="quick-body-title"')->toContain('id="quick-product-title"')->toContain('data-segment-url');

    $noBody = quickDeny($this->company, Module::PublicBodies, PermissionAction::Create);
    $html = $this->actingAs($noBody)->get(route('tenders.create'))->getContent();
    expect($html)->not->toContain('openBody')->not->toContain('quick-body-title')->toContain('openProduct');

    $noProduct = quickDeny($this->company, Module::Products, PermissionAction::Create);
    $html = $this->actingAs($noProduct)->get(route('tenders.create'))->getContent();
    expect($html)->not->toContain('openProduct')->not->toContain('quick-product-title')->toContain('openBody');
});

it('creates a public body through JSON with the normal validation and audit', function () {
    $this->actingAs($this->admin)->postJson(route('public-bodies.store'), ['name' => 'Prefeitura Rápida'])
        ->assertCreated()->assertJsonStructure(['uuid', 'name'])->assertJsonPath('name', 'Prefeitura Rápida');

    $body = PublicBody::query()->where('name', 'Prefeitura Rápida')->sole();
    expect($body->company_id)->toBe($this->company->id)
        ->and(AuditLog::query()->where('action', 'public_bodies.created')->where('company_id', $this->company->id)->count())->toBe(1);

    $this->postJson(route('public-bodies.store'), ['name' => ''])->assertUnprocessable()->assertJsonValidationErrors('name');
});

it('creates a segment and a product through JSON, ignoring company_id and refusing a segment of another company', function () {
    $foreign = Segment::factory()->create(['company_id' => Company::factory()->create()->id, 'name' => 'Alheio']);

    $this->actingAs($this->admin)->postJson(route('segments.store'), ['name' => 'Informática', 'company_id' => 999])
        ->assertCreated()->assertJsonPath('name', 'Informática');
    $segment = Segment::query()->where('name', 'Informática')->sole();
    expect($segment->company_id)->toBe($this->company->id);

    $this->postJson(route('products.store'), ['name' => 'Mouse', 'type' => 'product', 'segment' => $segment->uuid, 'unit' => 'Un'])
        ->assertCreated()
        ->assertJsonPath('unit', 'Un')->assertJsonPath('segment', 'Informática')->assertJsonPath('type_label', 'Produto')
        ->assertJsonStructure(['uuid', 'name', 'unit', 'type', 'type_label', 'segment']);
    expect(AuditLog::query()->where('action', 'products.created')->where('user_id', $this->admin->id)->count())->toBe(1);

    $this->postJson(route('products.store'), ['name' => 'Teclado', 'type' => 'product', 'segment' => $foreign->uuid])
        ->assertUnprocessable()->assertJsonValidationErrors('segment');
    $this->postJson(route('products.store'), ['name' => 'Mouse', 'type' => 'product', 'segment' => $segment->uuid])
        ->assertUnprocessable()->assertJsonValidationErrors('name');
});

it('refuses the JSON creation without the Create permission and without a session', function () {
    $this->postJson(route('public-bodies.store'), ['name' => 'X'])->assertUnauthorized();

    $user = quickDeny($this->company, Module::PublicBodies, PermissionAction::Create);
    $this->actingAs($user)->postJson(route('public-bodies.store'), ['name' => 'X'])->assertForbidden();

    $user = quickDeny($this->company, Module::Products, PermissionAction::Create);
    $this->actingAs($user)->postJson(route('products.store'), ['name' => 'X', 'type' => 'product', 'segment' => $this->segment->uuid])->assertForbidden();
    $this->postJson(route('segments.store'), ['name' => 'X'])->assertForbidden();
    expect(PublicBody::query()->count())->toBe(0);
});

it('requires the CSRF token on the quick create requests', function () {
    // O teste HTTP desliga o CSRF; aqui ele é religado de propósito (como no ProductionHardeningTest).
    $this->withMiddleware();
    app()->instance(PreventRequestForgery::class, new class(app(), app('encrypter')) extends PreventRequestForgery
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });

    $this->actingAs($this->admin)->postJson(route('public-bodies.store'), ['name' => 'Sem token'])->assertStatus(419);
    expect(PublicBody::withoutGlobalScopes()->count())->toBe(0);
});

it('keeps public body names unique per company, in the form and in the quick-create JSON (REV10-04)', function () {
    $other = Company::factory()->create();
    PublicBody::factory()->create(['company_id' => $other->id, 'name' => 'Prefeitura de Alfa']);
    PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => 'Prefeitura de Beta']);

    // Outra empresa pode ter o mesmo nome; a mesma empresa não (formulário normal e modal).
    $this->actingAs($this->admin)->post(route('public-bodies.store'), ['name' => 'Prefeitura de Alfa'])->assertSessionHasNoErrors();
    $this->post(route('public-bodies.store'), ['name' => 'Prefeitura de Beta'])->assertSessionHasErrors('name');
    $this->postJson(route('public-bodies.store'), ['name' => 'Prefeitura de Beta'])->assertStatus(422)->assertJsonValidationErrors('name');

    expect(PublicBody::query()->where('name', 'Prefeitura de Beta')->count())->toBe(1);
});

it('allows saving a public body with its own name and refuses taking another one on update (REV10-04)', function () {
    $mine = PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => 'Órgão 1']);
    PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => 'Órgão 2']);

    $this->actingAs($this->admin)->put(route('public-bodies.update', $mine), ['name' => 'Órgão 1'])->assertSessionHasNoErrors();
    $this->put(route('public-bodies.update', $mine), ['name' => 'Órgão 2'])->assertSessionHasErrors('name');
});

it('turns a unique-index race into the same 422 instead of a 500 (REV10-08)', function () {
    $controller = new class extends Controller
    {
        public function run(callable $create): mixed
        {
            return $this->createOrFail($create);
        }
    };

    $race = fn () => DB::table('segments')->insert(['uuid' => (string) Str::uuid(), 'company_id' => $this->company->id, 'name' => 'Limpeza', 'created_at' => now(), 'updated_at' => now()]);

    expect(fn () => $controller->run($race))->toThrow(ValidationException::class);
});

it('tells the picker how many products are left out of the list (REV10-12)', function () {
    expect($this->actingAs($this->admin)->get(route('tenders.create'))->getContent())->toContain('data-more-label=');
});
