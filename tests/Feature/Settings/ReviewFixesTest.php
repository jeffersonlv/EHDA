<?php

use App\Enums\CompanyStatus;
use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\PermissionEffect;
use App\Exceptions\LastAdminException;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use App\Services\Permissions\PermissionManager;
use App\Services\Permissions\PermissionResolver;
use App\Services\Platform\CompanyManager;
use App\Services\Settings\UserService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/*
| Rodada de correções do M6b (M06b-revisao.md, REV8-01 a REV8-08).
*/

function expiredAdminOf(Company $company): User
{
    $admin = companyAdminFor($company);
    $admin->forceFill(['must_change_password' => true, 'temporary_password_expires_at' => now()->subDay()])->save();

    return $admin;
}

it('lets the platform reissue a temporary password for a company Admin (REV8-01)', function () {
    config(['session.driver' => 'database']);
    $platform = platformAdmin();
    $company = Company::factory()->create();
    $admin = expiredAdminOf($company);
    $foreign = companyAdminFor();
    $operator = memberFor($company);
    DB::table('sessions')->insert(['id' => 'sessao-admin', 'user_id' => $admin->id, 'ip_address' => '10.0.0.1', 'user_agent' => 'x', 'payload' => base64_encode('a:0:{}'), 'last_activity' => time()]);

    $this->actingAs($platform)->get(route('admin.companies.edit', $company))->assertOk()->assertSee('Reemitir senha provisória')->assertSee($admin->email)->assertDontSee($operator->email);

    $this->actingAs($platform)->post(route('admin.companies.admin-password', [$company, $admin->uuid]))->assertRedirect(route('admin.companies.credentials'));
    $page = $this->actingAs($platform)->get(route('admin.companies.credentials'))->assertOk();
    preg_match('/<code[^>]*>([^<]+)<\/code>/', $page->getContent(), $match);
    $password = trim($match[1]);
    $admin->refresh();

    expect($page->headers->get('Cache-Control'))->toContain('no-store')
        ->and(Hash::check($password, $admin->password))->toBeTrue()
        ->and($admin->temporaryPasswordExpired())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'sessao-admin')->exists())->toBeFalse()
        ->and(AuditLog::where('action', 'platform.admin_password_reissued')->where('company_id', $company->id)->exists())->toBeTrue()
        ->and(json_encode(AuditLog::all()->toArray()))->not->toContain($password);

    $this->actingAs($platform)->get(route('admin.companies.credentials'))->assertRedirect(route('admin.dashboard'));

    // Usuário que não é Admin da empresa, ou de outra empresa: 404.
    $this->actingAs($platform)->post(route('admin.companies.admin-password', [$company, $operator->uuid]))->assertNotFound();
    $this->actingAs($platform)->post(route('admin.companies.admin-password', [$company, $foreign->uuid]))->assertNotFound();
    // Admin de empresa não alcança a rota.
    $this->actingAs($operator)->post(route('admin.companies.admin-password', [$company, $admin->uuid]))->assertNotFound();
});

it('counts only Admins who can log in for the last-Admin rule and blocks changing your own role (REV8-02)', function () {
    $company = Company::factory()->create();
    $a = companyAdminFor($company);
    expiredAdminOf($company); // B nunca entrou e a provisória venceu
    $operatorRole = roleOf($company, 'operator');

    expect(fn () => app(PermissionManager::class)->setActive(User::find($a->id), false))->toThrow(LastAdminException::class)
        ->and(fn () => app(PermissionManager::class)->assignRole(User::find($a->id), $operatorRole))->toThrow(LastAdminException::class);

    $this->actingAs($a->fresh())->get(route('settings.users.index'))->assertSee('é o único Admin ativo');

    // Com outro Admin que entra, a guarda deixa passar, mas ninguém troca o próprio perfil.
    $c = companyAdminFor($company);
    $this->actingAs($a->fresh())->put(route('settings.users.update', $a), ['name' => $a->name, 'role' => $operatorRole->uuid])->assertSessionHas('error');
    expect($a->fresh()->role->isSystemAdmin())->toBeTrue();
    $this->actingAs($c->fresh())->put(route('settings.users.update', $a), ['name' => $a->name, 'role' => $operatorRole->uuid])->assertSessionHasNoErrors();
});

it('clears individual overrides when the role changes, audited, and warns in the form (REV8-03)', function () {
    $admin = companyAdminFor();
    $target = memberFor($admin->company);
    $manager = app(PermissionManager::class);
    $manager->setOverride($target, Module::Financials, PermissionAction::Export, PermissionEffect::Allow);
    $manager->setOverride($target, Module::Quotes, PermissionAction::Delete, PermissionEffect::Allow);

    $this->actingAs($admin)->get(route('settings.users.edit', $target))->assertSee('os 2 ajustes individuais deste usuário serão removidos');
    $this->actingAs($admin)->put(route('settings.users.update', $target), ['name' => $target->name, 'role' => roleOf($admin->company, 'admin')->uuid])->assertSessionHasNoErrors();
    expect($target->permissionOverrides()->count())->toBe(0)
        ->and(AuditLog::where('action', 'permissions.overrides_cleared')->where('company_id', $admin->company_id)->exists())->toBeTrue();

    $this->actingAs($admin)->put(route('settings.users.update', $target), ['name' => $target->name, 'role' => roleOf($admin->company, 'operator')->uuid]);
    app(PermissionResolver::class)->forget();
    expect(app(PermissionResolver::class)->allows($target->fresh(), Module::Financials, PermissionAction::Export))->toBeFalse();
});

it('rotates the remember token on deactivation and on company suspension (REV8-04)', function () {
    $admin = companyAdminFor();
    $user = memberFor($admin->company);
    $member = memberFor();
    $user->forceFill(['remember_token' => 'antigo-usuario', 'remember_issued_at' => now()])->saveQuietly();

    $this->actingAs($admin)->patch(route('settings.users.active', $user), ['active' => 0]);
    expect($user->fresh()->remember_token)->not->toBe('antigo-usuario')->and($user->fresh()->remember_issued_at)->toBeNull();

    $member->forceFill(['remember_token' => 'antigo-empresa'])->saveQuietly();
    app(CompanyManager::class)->setStatus($member->company, CompanyStatus::Suspended);
    expect($member->fresh()->remember_token)->not->toBe('antigo-empresa');
});

it('uses one generic message for any duplicated e-mail (REV8-05)', function () {
    $admin = companyAdminFor();
    $own = memberFor($admin->company);
    $foreign = companyAdminFor();
    $role = roleOf($admin->company, 'operator')->uuid;

    foreach ([$own->email, $foreign->email] as $email) {
        $this->actingAs($admin)->post(route('settings.users.store'), ['name' => 'X', 'email' => $email, 'role' => $role])
            ->assertSessionHasErrors(['email' => 'Este e-mail não pode ser usado.']);
    }
});

it('audits failed current-password attempts without the attempted value (REV8-06)', function () {
    $user = memberFor();

    foreach (range(1, 3) as $i) {
        $this->actingAs($user)->put(route('password.change.update'), ['current_password' => 'tentativa-secreta-'.$i, 'password' => 'Nova-Senha-Forte-2026', 'password_confirmation' => 'Nova-Senha-Forte-2026'])->assertSessionHasErrors('current_password');
    }

    expect(AuditLog::where('action', 'auth.password_change_failed')->where('user_id', $user->id)->count())->toBe(3)
        ->and(json_encode(AuditLog::all()->toArray()))->not->toContain('tentativa-secreta');
});

it('takes the company lock as the first query of the role-change transaction (REV8-07)', function () {
    $admin = companyAdminFor();
    $target = memberFor($admin->company);
    $queries = [];
    $user = User::find($target->id);
    $role = roleOf($admin->company, 'manager');

    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });
    app(UserService::class)->update($user, 'Outro Nome', $role);

    expect($queries[0])->toContain('from "companies"');
});

it('refuses to change the CNPJ at the model level (REV8-08)', function () {
    $company = Company::factory()->create(['cnpj' => '45723174000110']);

    expect(fn () => $company->update(['cnpj' => '11222333000181']))->toThrow(InvalidArgumentException::class)
        ->and($company->fresh()->cnpj)->toBe('45723174000110');

    $company->fresh()->update(['name' => 'Outro Nome']);
    expect($company->fresh()->name)->toBe('Outro Nome');
});
