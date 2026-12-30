<?php

use App\Jobs\SendDailyDigest;
use App\Models\User;
use App\Services\Digest\DigestBuilder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;

it('does not retry and keeps the day reserved when the mail server refuses for good (5xx)', function () {
    config(['mail.default' => 'smtp', 'ehda.demo_seed' => false]);
    $today = now()->toDateString();
    $user = User::factory()->create(['digest_enabled' => true, 'digest_sent_on' => $today]);

    $builder = Mockery::mock(DigestBuilder::class);
    $builder->shouldReceive('build')->once()->andReturn(['items' => []]);

    Mail::shouldReceive('to')->once()->andReturnSelf();
    Mail::shouldReceive('send')->once()->andThrow(new UnexpectedResponseException(
        'Expected response code "250" but got code "554", with message "554 5.7.1 reserved"',
        554,
    ));
    Log::shouldReceive('warning')->once()->with('Resumo diário recusado pelo servidor de e-mail', ['user_id' => $user->getKey(), 'smtp_code' => 554]);

    // Sem exceção: o job não repete nem devolve o dia.
    (new SendDailyDigest($user->getKey(), $today, 0))->handle($builder);

    expect($user->refresh()->digest_sent_on?->toDateString())->toBe($today);
});

it('still retries a temporary mail failure (4xx)', function () {
    config(['mail.default' => 'smtp', 'ehda.demo_seed' => false]);
    $user = User::factory()->create(['digest_enabled' => true]);

    $builder = Mockery::mock(DigestBuilder::class);
    $builder->shouldReceive('build')->once()->andReturn(['items' => []]);

    Mail::shouldReceive('to')->once()->andReturnSelf();
    Mail::shouldReceive('send')->once()->andThrow(new UnexpectedResponseException('421 service not available', 421));

    expect(fn () => (new SendDailyDigest($user->getKey(), now()->toDateString(), 0))->handle($builder))
        ->toThrow(UnexpectedResponseException::class);
});
