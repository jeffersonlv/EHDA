<?php

use App\Notifications\QueuedResetPassword;
use App\Services\SessionTerminator;
use App\Support\ProductionHardening;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;

/*
| Travas de produção trazidas da revisão de segurança do Photo Party (SR-02 a SR-08, SR-15).
*/

it('builds the password reset link from APP_URL, never from the Host header, in production', function () {
    config(['app.url' => 'https://ehda.example.com']);
    ProductionHardening::apply(true);
    Notification::fake();
    $user = memberFor();

    $this->post('http://evil.example/forgot-password', ['email' => $user->email])
        ->assertSessionHas('status', __('passwords.sent'));

    Notification::assertSentTo($user, QueuedResetPassword::class, function (QueuedResetPassword $n) use ($user) {
        $url = $n->toMail($user)->actionUrl;

        expect($url)->toStartWith('https://ehda.example.com/reset-password/')
            ->and($url)->not->toContain('evil.example');

        return true;
    });
});

it('forces secure session cookies and disables debug in production', function () {
    config(['app.url' => 'https://ehda.example.com', 'session.secure' => false, 'app.debug' => true, 'session.driver' => 'database']);
    Log::shouldReceive('critical')->once();

    ProductionHardening::apply(true);

    expect(config('session.secure'))->toBeTrue()
        ->and(config('app.debug'))->toBeFalse();
});

it('leaves the local environment untouched', function () {
    config(['session.secure' => false, 'app.debug' => true]);

    ProductionHardening::apply(false);

    expect(config('session.secure'))->toBeFalse()
        ->and(config('app.debug'))->toBeTrue();
});

it('logs out every other session of the user after a password reset', function () {
    config(['session.driver' => 'database']);
    $user = memberFor();
    $other = memberFor();

    foreach ([[$user->id, 'old-session-a'], [$other->id, 'other-user-session']] as [$userId, $id]) {
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $userId, 'ip_address' => '10.0.0.1', 'user_agent' => 'x',
            'payload' => base64_encode('a:0:{}'), 'last_activity' => time(),
        ]);
    }

    $token = Password::broker()->createToken($user);

    $this->post(route('password.store'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'Nova-Senha-2026!',
        'password_confirmation' => 'Nova-Senha-2026!',
    ])->assertSessionHasNoErrors()->assertRedirect(route('login'));

    expect(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'other-user-session')->exists())->toBeTrue();
});

it('time-boxes login and password reset longer than a bcrypt hash', function () {
    expect((int) config('auth.timebox_duration'))->toBeGreaterThanOrEqual(400000)
        ->and(new QueuedResetPassword('t'))->toBeInstanceOf(ShouldQueue::class);
});

it('writes login lockouts to the security log without credentials', function () {
    $logger = Mockery::mock();
    $logger->shouldReceive('warning')->once()->withArgs(function (string $message, array $context) {
        return isset($context['ip'], $context['email_hash'])
            && ! array_key_exists('password', $context)
            && ! in_array('vitima@example.com', $context, true);
    });
    Log::shouldReceive('channel')->with('security')->andReturn($logger);

    event(new Lockout(Request::create('/login', 'POST', ['email' => 'vitima@example.com', 'password' => 'segredo'])));
});

it('renders a generic error page without inline styles or stack traces', function (int $status, string $message) {
    config(['app.debug' => false]);
    Route::get('/_test/error/{status}', fn (int $status) => abort($status))->middleware('web');

    $html = $this->get('/_test/error/'.$status)->assertStatus($status)->getContent();

    expect($html)->toContain((string) $status)
        ->and($html)->toContain($message)
        ->and($html)->toContain('<html lang="pt-BR">')
        ->and($html)->not->toContain('<style')
        ->and($html)->not->toContain('style=')
        ->and($html)->not->toContain('vendor/laravel')
        ->and($html)->not->toContain('Stack trace');
})->with([
    [404, 'Página não encontrada'],
    [403, 'Acesso negado'],
    [419, 'Página expirada'],
    [429, 'Muitas tentativas'],
    [500, 'Não foi possível concluir agora'],
    [503, 'Em manutenção'],
    [405, 'Ação não permitida'],
    [410, 'Não foi possível concluir'],
    [502, 'Não foi possível concluir agora'],
]);

it('answers 405 with the generic pt-BR error page (SEC-08)', function () {
    config(['app.debug' => false]);

    $html = $this->delete('/login')->assertStatus(405)->getContent();

    expect($html)->toContain('405')->toContain('Ação não permitida')->not->toContain('<style')->not->toContain('Method Not Allowed');
});

it('rejects POST requests without a CSRF token', function () {
    // O teste HTTP do Laravel desliga a checagem de CSRF; aqui ela é religada de propósito.
    $this->withMiddleware();
    $user = memberFor();

    $middleware = new class(app(), app('encrypter')) extends PreventRequestForgery
    {
        protected function runningUnitTests()
        {
            return false;
        }
    };
    app()->instance(PreventRequestForgery::class, $middleware);

    $this->post(route('login'), ['email' => $user->email, 'password' => 'Password!123'])->assertStatus(419);
    $this->post(route('login'), ['email' => $user->email, 'password' => 'Password!123'], ['Sec-Fetch-Site' => 'cross-site'])->assertStatus(419);
    $this->assertGuest();
});

it('warns when the session driver cannot terminate sessions (SEC-14)', function () {
    config(['app.url' => 'https://ehda.example.com', 'session.driver' => 'file', 'app.debug' => false]);
    Log::shouldReceive('critical')->once()->withArgs(fn (string $message) => str_contains($message, 'SESSION_DRIVER'));

    ProductionHardening::apply(true);
});

it('logs to the security channel when sessions cannot be terminated (SEC-14)', function () {
    config(['session.driver' => 'file']);
    $logger = Mockery::mock();
    $logger->shouldReceive('warning')->once()->withArgs(fn (string $message, array $context) => $context['driver'] === 'file');
    Log::shouldReceive('channel')->with('security')->andReturn($logger);

    expect(app(SessionTerminator::class)->terminateAll(memberFor()))->toBe(0);
});

it('logs each production warning once per process (S-04)', function () {
    config(['app.url' => 'https://ehda.example.com', 'session.driver' => 'file', 'app.debug' => true]);
    Log::shouldReceive('critical')->twice();

    ProductionHardening::apply(true);
    config(['app.debug' => true]);
    ProductionHardening::apply(true);
    ProductionHardening::apply(true);

    expect(config('app.debug'))->toBeFalse();
});
