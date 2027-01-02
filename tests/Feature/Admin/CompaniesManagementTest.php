<?php

use App\Enums\CompanyStatus;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;

/*
| M6b, 5.4: a plataforma cria (com o primeiro Admin e senha provisória única), edita, suspende e reativa empresas.
*/

function newCompanyBody(array $overrides = []): array
{
    return array_merge([
        'name' => 'Nova Empresa', 'legal_name' => 'Nova Empresa Ltda', 'cnpj' => '11.222.333/0001-81',
        'admin_name' => 'Primeira Admin', 'admin_email' => 'Primeira@Nova.test', 'plan' => 'gold',
    ], $overrides);
}

it('creates a company with default roles and the first Admin with a one-time temporary password', function () {
    $platform = platformAdmin();

    $this->actingAs($platform)->post(route('admin.companies.store'), newCompanyBody())->assertRedirect(route('admin.companies.credentials'));
    $page = $this->actingAs($platform)->get(route('admin.companies.credentials'))->assertOk();
    preg_match('/<code[^>]*>([^<]+)<\/code>/', $page->getContent(), $match);
    $password = trim($match[1]);

    $company = Company::where('cnpj', '11222333000181')->firstOrFail();
    $user = User::where('email', 'primeira@nova.test')->firstOrFail();

    expect($page->headers->get('Cache-Control'))->toContain('no-store')
        ->and(Role::withoutGlobalScopes()->where('company_id', $company->id)->orderBy('id')->pluck('name')->all())->toBe(['Admin', 'Gestor', 'Operador'])
        ->and($user->isCompanyAdmin())->toBeTrue()
        ->and($user->must_change_password)->toBeTrue()
        ->and(Hash::check($password, $user->password))->toBeTrue()
        ->and($company->timezone())->toBe('America/Sao_Paulo')
        ->and(AuditLog::where('action', 'platform.company_created')->where('company_id', $company->id)->exists())->toBeTrue()
        ->and(json_encode(AuditLog::all()->toArray()))->not->toContain($password);

    $this->actingAs($platform)->get(route('admin.companies.credentials'))->assertRedirect(route('admin.dashboard'));
    $this->actingAs($platform)->followingRedirects()->get(route('admin.companies.credentials'))->assertDontSee($password, false);

    // O primeiro Admin entra e é forçado a trocar a senha.
    auth()->logout();
    $this->post('/login', ['email' => $user->email, 'password' => $password])->assertRedirect(route('password.change', absolute: false));
});

it('validates CNPJ and e-mail uniqueness on creation', function () {
    $existing = companyAdminFor();
    $platform = platformAdmin();

    $this->actingAs($platform)->post(route('admin.companies.store'), newCompanyBody(['cnpj' => '11.222.333/0001-82']))->assertSessionHasErrors('cnpj');
    $this->actingAs($platform)->post(route('admin.companies.store'), newCompanyBody(['cnpj' => $existing->company->cnpj]))->assertSessionHasErrors('cnpj');
    $this->actingAs($platform)->post(route('admin.companies.store'), newCompanyBody(['admin_email' => strtoupper($existing->email)]))->assertSessionHasErrors('admin_email');
    $this->actingAs($platform)->post(route('admin.companies.store'), newCompanyBody(['name' => '']))->assertSessionHasErrors('name');

    expect(Company::where('name', 'Nova Empresa')->exists())->toBeFalse();
});

it('edits name and legal name only: the CNPJ is not editable', function () {
    $platform = platformAdmin();
    $company = Company::factory()->create(['cnpj' => '45723174000110']);

    $this->actingAs($platform)->get(route('admin.companies.edit', $company))->assertOk()->assertSee('não pode ser alterado')->assertDontSee('name="cnpj"', false);
    $this->actingAs($platform)->put(route('admin.companies.update', $company), ['name' => 'Renomeada', 'legal_name' => 'Renomeada SA', 'cnpj' => '11222333000181'])->assertRedirect(route('admin.dashboard'));

    $company->refresh();
    expect($company->name)->toBe('Renomeada')->and($company->legal_name)->toBe('Renomeada SA')->and($company->cnpj)->toBe('45723174000110')
        ->and(AuditLog::where('action', 'platform.company_updated')->where('company_id', $company->id)->exists())->toBeTrue();
});

it('suspends a company: sessions end, login is blocked; reactivating lets users back in', function () {
    config(['session.driver' => 'database']);
    $platform = platformAdmin();
    $user = memberFor();
    $other = memberFor();
    $company = $user->company;
    foreach ([[$user, 'sessao-a'], [$other, 'sessao-b']] as [$owner, $id]) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $owner->id, 'ip_address' => '10.0.0.1', 'user_agent' => 'x', 'payload' => base64_encode('a:0:{}'), 'last_activity' => time()]);
    }

    $this->actingAs($platform)->patch(route('admin.companies.status', $company), ['status' => 'suspended'])->assertSessionHas('status');

    expect($company->fresh()->status)->toBe(CompanyStatus::Suspended)
        ->and(DB::table('sessions')->where('id', 'sessao-a')->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'sessao-b')->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'platform.company_suspended')->where('company_id', $company->id)->exists())->toBeTrue();

    auth()->logout();
    $this->post('/login', ['email' => $user->email, 'password' => 'Password!123'])->assertSessionHasErrors('email');
    $this->assertGuest();
    $this->actingAs($user->fresh())->get('/dashboard')->assertRedirect(route('login'));

    $this->actingAs($platform)->patch(route('admin.companies.status', $company), ['status' => 'active'])->assertSessionHas('status');
    expect($company->fresh()->isActive())->toBeTrue()
        ->and(AuditLog::where('action', 'platform.company_reactivated')->where('company_id', $company->id)->exists())->toBeTrue();
    auth()->logout();
    $this->post('/login', ['email' => $user->email, 'password' => 'Password!123'])->assertRedirect();

    $this->actingAs($platform)->patch(route('admin.companies.status', $company), ['status' => 'bogus'])->assertSessionHasErrors('status');
});

it('has no company delete route and answers 404 to company users on every /admin route', function () {
    $platform = platformAdmin();
    $company = Company::factory()->create();
    $member = memberFor();

    expect(collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'admin') && in_array('DELETE', $r->methods(), true) && ! str_contains($r->uri(), '/roles/{role}') && ! str_ends_with($r->uri(), '/two-factor'))->count())->toBe(0); // só o perfil da empresa (ADR-0016) e o login em duas etapas (ADR-0029) têm DELETE
    $this->actingAs($platform)->delete(route('admin.companies.edit', $company))->assertStatus(405);

    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (! str_starts_with($route->uri(), 'admin')) {
            continue;
        }
        $uri = '/'.preg_replace('/\{company\}/', $company->uuid, $route->uri());
        $method = collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->first();
        $this->actingAs($member)->call($method, $uri)->assertNotFound();
    }
});

it('lists, searches and filters companies', function () {
    $platform = platformAdmin();
    Company::factory()->create(['name' => 'Alfa Ativa', 'cnpj' => '45723174000110']);
    $suspended = Company::factory()->create(['name' => 'Beta Suspensa']);
    $suspended->forceFill(['status' => CompanyStatus::Suspended])->save();

    $this->actingAs($platform)->get(route('admin.dashboard'))->assertOk()->assertSee('Nova empresa')->assertSee('Alfa Ativa')->assertSee('Beta Suspensa')->assertSee('Reativar')->assertSee('Suspender');
    $this->actingAs($platform)->get(route('admin.dashboard', ['q' => 'Alfa']))->assertSee('Alfa Ativa')->assertDontSee('Beta Suspensa');
    $this->actingAs($platform)->get(route('admin.dashboard', ['status' => 'suspended']))->assertSee('Beta Suspensa')->assertDontSee('Alfa Ativa');
});
