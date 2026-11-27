<?php

use App\Notifications\QueuedResetPassword;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;

it('sends the reset link without revealing whether the email exists', function () {
    Notification::fake();
    $user = memberFor();

    $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('status', __('passwords.sent'));
    Notification::assertSentTo($user, QueuedResetPassword::class);

    $this->post(route('password.email'), ['email' => 'ninguem@example.com'])->assertSessionHas('status', __('passwords.sent'));
});

it('queues the reset e-mail', function () {
    Queue::fake();
    config(['queue.default' => 'database']);
    $user = memberFor();

    $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('status');

    expect(new QueuedResetPassword('t'))->toBeInstanceOf(ShouldQueue::class);
    Queue::assertPushed(SendQueuedNotifications::class);
});

it('resets the password with a valid token', function () {
    Notification::fake();
    $user = memberFor();

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertSentTo($user, QueuedResetPassword::class, function (ResetPassword $notification) use ($user) {
        $this->get(route('password.reset', ['token' => $notification->token, 'email' => $user->email]))
            ->assertOk()
            ->assertSee('Criar nova senha');

        $this->post(route('password.store'), [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'Nova-Senha-2026',
            'password_confirmation' => 'Nova-Senha-2026',
        ])->assertSessionHasNoErrors()->assertRedirect(route('login'));

        return true;
    });

    expect(Hash::check('Nova-Senha-2026', $user->fresh()->password))->toBeTrue();
});

it('rejects weak passwords on reset', function (string $weak) {
    $user = memberFor();
    $token = Password::broker()->createToken($user);

    $this->post(route('password.store'), [
        'token' => $token,
        'email' => $user->email,
        'password' => $weak,
        'password_confirmation' => $weak,
    ])->assertSessionHasErrors('password');

    expect(Hash::check('Password!123', $user->fresh()->password))->toBeTrue();
})->with(['curta' => 'Ab1!', 'sem símbolo' => 'SenhaForte2026', 'sem maiúscula' => 'senha-forte-2026', 'sem número' => 'Senha-Forte-Boa']);

it('rejects an invalid or expired token', function () {
    $user = memberFor();

    $this->post(route('password.store'), [
        'token' => 'token-invalido',
        'email' => $user->email,
        'password' => 'Nova-Senha-2026',
        'password_confirmation' => 'Nova-Senha-2026',
    ])->assertSessionHasErrors(['email' => __('passwords.token')]);

    $token = Password::broker()->createToken($user);
    $this->travel(config('auth.passwords.users.expire') + 1)->minutes();

    $this->post(route('password.store'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'Nova-Senha-2026',
        'password_confirmation' => 'Nova-Senha-2026',
    ])->assertSessionHasErrors('email');

    expect(Hash::check('Password!123', $user->fresh()->password))->toBeTrue();
});

it('throttles password reset requests', function () {
    Notification::fake();

    for ($i = 0; $i < 5; $i++) {
        $this->post(route('password.email'), ['email' => "x{$i}@example.com"])->assertRedirect();
    }

    $this->post(route('password.email'), ['email' => 'y@example.com'])->assertTooManyRequests();
});

it('time-boxes the reset form with the same duration for known and unknown e-mails', function () {
    $broker = Password::broker();
    $duration = (new ReflectionProperty($broker, 'timeboxDuration'))->getValue($broker);

    expect($duration)->toBe((int) config('auth.timebox_duration'))
        ->and($duration)->toBeGreaterThanOrEqual(400000);
});
