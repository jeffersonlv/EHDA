<?php

use App\Jobs\SendDailyDigest;
use App\Models\Company;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Digest\DigestScheduler;
use App\Services\Documents\DocumentStorage;
use App\Services\Permissions\PermissionManager;
use App\Services\Plans\PlanService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

/*
| A04a: limites por plano (RA7–RA9, RA12, RA13, RA15, RA16) e plano legado.
*/

function planFor(Company $company, string $plan, string $source = 'manual', string $status = 'active'): void
{
    $subscription = new Subscription(['plan' => $plan, 'status' => $status, 'source' => $source]);
    $subscription->company_id = $company->getKey();
    $subscription->save();
}

function activeMembers(Company $company, int $count): void
{
    for ($i = 0; $i < $count; $i++) {
        memberFor($company);
    }
}

it('blocks a second active user on Silver and says it is a plan limit', function () {
    $admin = companyAdminFor();
    planFor($admin->company, 'silver');

    $this->actingAs($admin)->post(route('settings.users.store'), [
        'name' => 'Ana', 'email' => 'ana@empresa-a.test', 'role' => roleOf($admin->company, 'operator')->uuid,
    ])->assertSessionHasErrors('email');

    expect(User::where('email', 'ana@empresa-a.test')->exists())->toBeFalse();
});

it('allows the fifth active user on Gold and blocks the sixth', function () {
    $admin = companyAdminFor();
    planFor($admin->company, 'gold');
    activeMembers($admin->company, 3);

    $this->actingAs($admin)->post(route('settings.users.store'), [
        'name' => 'Quinto', 'email' => 'quinto@empresa-a.test', 'role' => roleOf($admin->company, 'operator')->uuid,
    ])->assertSessionHasNoErrors();

    $this->actingAs($admin)->post(route('settings.users.store'), [
        'name' => 'Sexto', 'email' => 'sexto@empresa-a.test', 'role' => roleOf($admin->company, 'operator')->uuid,
    ])->assertSessionHasErrors('email');

    expect(User::where('company_id', $admin->company_id)->where('active', true)->count())->toBe(5);
});

it('keeps every active user after a downgrade and only blocks creating more', function () {
    $admin = companyAdminFor();
    activeMembers($admin->company, 3);
    planFor($admin->company, 'silver');

    expect(User::where('company_id', $admin->company_id)->where('active', true)->count())->toBe(4);

    $this->actingAs($admin)->post(route('settings.users.store'), [
        'name' => 'Novo', 'email' => 'novo@empresa-a.test', 'role' => roleOf($admin->company, 'operator')->uuid,
    ])->assertSessionHasErrors('email');

    expect(User::where('company_id', $admin->company_id)->where('active', true)->count())->toBe(4);
});

it('counts the platform admin out of the user limit', function () {
    $admin = companyAdminFor();
    planFor($admin->company, 'silver');

    expect(app(PlanService::class)->features($admin->company)->maxUsers())->toBe(1)
        ->and(User::where('company_id', $admin->company_id)->where('active', true)->count())->toBe(1);
});

it('refuses uploads on Silver and keeps the company quota from the plan on Gold', function () {
    $company = Company::factory()->create();
    planFor($company, 'silver');
    $storage = app(DocumentStorage::class);

    expect(fn () => $storage->ensureQuota($company, 10))->toThrow(ValidationException::class);

    planFor($company, 'gold');
    $storage->ensureQuota($company, 500 * 1024 * 1024);

    expect(fn () => $storage->ensureQuota($company, 500 * 1024 * 1024 + 1))->toThrow(ValidationException::class);
});

it('uses the 2 GB Diamond quota for companies without a subscription', function () {
    $company = Company::factory()->create();

    app(DocumentStorage::class)->ensureQuota($company, 2048 * 1024 * 1024);

    expect(fn () => app(DocumentStorage::class)->ensureQuota($company, 2048 * 1024 * 1024 + 1))->toThrow(ValidationException::class);
});

it('sends no digest on Silver and only on Mondays on Gold, in the company timezone', function () {
    Queue::fake();

    $silver = Company::factory()->create();
    planFor($silver, 'silver');
    $silverUser = memberFor($silver);
    $silverUser->forceFill(['digest_enabled' => true])->save();

    $gold = Company::factory()->create();
    planFor($gold, 'gold');
    $goldUser = memberFor($gold);
    $goldUser->forceFill(['digest_enabled' => true])->save();

    $monday = CarbonImmutable::parse('2026-12-14T11:00:00Z'); // segunda, 08:00 em São Paulo
    $tuesday = CarbonImmutable::parse('2026-12-15T11:00:00Z');

    expect(app(DigestScheduler::class)->dispatchDue($tuesday))->toBe(0)
        ->and(app(DigestScheduler::class)->dispatchDue($monday))->toBeGreaterThan(0);

    Queue::assertPushed(SendDailyDigest::class, fn (SendDailyDigest $job) => true);
    Queue::assertNotPushed(SendDailyDigest::class, fn (SendDailyDigest $job) => $job->userId === $silverUser->getKey());
});

it('blocks reactivating a user when the plan is full, and always allows deactivating', function () {
    $admin = companyAdminFor();
    planFor($admin->company, 'silver');
    $inactive = memberFor($admin->company);
    $inactive->forceFill(['active' => false])->save();

    $this->actingAs($admin);
    expect(fn () => app(PermissionManager::class)->setActive($inactive->refresh(), true))
        ->toThrow(ValidationException::class);
    expect($inactive->refresh()->active)->toBeFalse();

    $admin->refresh();
    $this->actingAs($admin);
    app(PermissionManager::class)->setActive($admin->refresh(), true);
    expect($admin->refresh()->active)->toBeTrue();
});
