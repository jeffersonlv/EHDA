<?php

use App\Jobs\SendDailyDigest;
use App\Services\Digest\DigestScheduler;
use Illuminate\Support\Facades\Queue;

it('never queues the daily digest in the demo seed, whose users have fictitious addresses', function () {
    config(['mail.default' => 'smtp', 'ehda.demo_seed' => true]);
    Queue::fake();

    expect(DigestScheduler::mailerReady())->toBeFalse();

    $this->artisan('ehda:send-digests')->assertSuccessful();
    Queue::assertNotPushed(SendDailyDigest::class);
});

it('keeps the digest on when a real mailer is configured outside the demo seed', function () {
    config(['mail.default' => 'smtp', 'ehda.demo_seed' => false]);

    expect(DigestScheduler::mailerReady())->toBeTrue();
});
