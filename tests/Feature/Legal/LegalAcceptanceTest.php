<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\LegalAcceptance;
use App\Services\Support\Impersonation;
use Illuminate\Support\Facades\Auth;

/*
| Termos de Uso e Política de Privacidade (ADR-0026). A exigência vem desligada em phpunit.xml.
*/

beforeEach(fn () => config(['legal.enforced' => true]));

it('shows both documents to guests and links them on the login page', function () {
    $this->get('/termos-de-uso')->assertOk()->assertSee(__('legal_terms.title'))->assertSee(route('legal.privacy'));
    $this->get('/politica-de-privacidade')->assertOk()->assertSee(__('legal_privacy.title'))->assertSee(route('legal.terms'));
    $this->get(route('login'))->assertSee(route('legal.terms'));
});

it('sends a user without acceptance to the accept page and back to the requested page afterwards', function () {
    $user = memberFor();

    $this->actingAs($user)->get(route('tenders.index'))->assertRedirect(route('legal.accept'));
    $this->get(route('legal.accept'))->assertOk()->assertSee(__('legal.accept.checkbox'));

    $this->post(route('legal.accept.store'), ['accept' => '1', 'version' => config('legal.version')])
        ->assertRedirect(route('tenders.index'));

    $acceptance = LegalAcceptance::query()->sole();
    expect($acceptance->user_id)->toBe($user->id)
        ->and($acceptance->company_id)->toBe($user->company_id)
        ->and($acceptance->version)->toBe(config('legal.version'))
        ->and($acceptance->ip)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'legal.accepted')->count())->toBe(1);

    $this->get(route('dashboard'))->assertOk();
    $this->get(route('legal.accept'))->assertRedirect($user->homeRoute());
});

it('blocks writes and JSON requests while the acceptance is pending', function () {
    $this->actingAs(memberFor());

    $this->getJson(route('dashboard'))->assertForbidden()->assertJson(['message' => __('legal.accept.pending')]);
    $this->post(route('notifications.mark'))->assertRedirect(route('legal.accept'));
});

it('keeps the documents, the password page and the logout reachable while pending', function () {
    $this->actingAs(memberFor());

    $this->get(route('legal.terms'))->assertOk();
    $this->get(route('password.change'))->assertOk();
    $this->post(route('logout'))->assertRedirect(route('login'));
});

it('requires the checkbox and the version that was shown', function () {
    $this->actingAs(memberFor());

    $this->post(route('legal.accept.store'), ['version' => config('legal.version')])->assertSessionHasErrors('accept');
    $this->post(route('legal.accept.store'), ['accept' => '1', 'version' => '0.1'])->assertSessionHasErrors('version');

    expect(LegalAcceptance::query()->count())->toBe(0);
});

it('asks again when the version changes and says that the text changed', function () {
    $this->actingAs(memberFor());
    $this->post(route('legal.accept.store'), ['accept' => '1', 'version' => config('legal.version')]);

    config(['legal.version' => '9.9']);

    $this->get(route('dashboard'))->assertRedirect(route('legal.accept'));
    $this->get(route('legal.accept'))->assertSee(__('legal.accept.intro_updated'));
});

it('records a single acceptance when the form is sent twice', function () {
    $this->actingAs(memberFor());

    foreach ([1, 2] as $_) {
        $this->post(route('legal.accept.store'), ['accept' => '1', 'version' => config('legal.version')])->assertRedirect();
    }

    expect(LegalAcceptance::query()->count())->toBe(1);
});

it('asks the company admin to accept on behalf of the company', function () {
    $this->actingAs(companyAdminFor())->get(route('legal.accept'))->assertSee(__('legal.accept.checkbox_admin'));
});

it('does not ask the platform admin', function () {
    $this->actingAs(platformAdmin())->get(route('admin.dashboard'))->assertOk();
    $this->get(route('legal.accept'))->assertNotFound();
});

it('asks for the new password before the acceptance', function () {
    $user = memberFor();
    $user->forceFill(['must_change_password' => true])->save();

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('password.change'));
});

it('never lets the support access accept for the user', function () {
    $user = memberFor();
    $admin = platformAdmin();

    $this->actingAs($user)->withSession([Impersonation::KEY => [
        'admin_id' => $admin->id, 'user_id' => $user->id, 'company_id' => $user->company_id, 'started_at' => now()->getTimestamp(),
    ]]);

    $this->get(route('dashboard'))->assertOk();
    $this->post(route('legal.accept.store'), ['accept' => '1', 'version' => config('legal.version')])->assertForbidden();
    expect(LegalAcceptance::query()->count())->toBe(0);
});

it('isolates acceptances between companies A and B', function () {
    [$a, $b] = [memberFor(Company::factory()->create()), memberFor(Company::factory()->create())];

    $this->actingAs($a)->post(route('legal.accept.store'), ['accept' => '1', 'version' => config('legal.version'), 'company_id' => $b->company_id, 'user_id' => $b->id]);
    expect(LegalAcceptance::query()->sole()->user_id)->toBe($a->id);

    Auth::logout();
    $this->actingAs($b);
    expect(LegalAcceptance::query()->count())->toBe(0);
    $this->get(route('dashboard'))->assertRedirect(route('legal.accept'));
});
