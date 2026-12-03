<?php

namespace App\Jobs;

use App\Mail\DailyDigest;
use App\Models\User;
use App\Services\Digest\DigestBuilder;
use App\Services\Digest\DigestScheduler;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

/**
 * Resumo diário de um usuário (A03b). Só o id viaja na fila: tudo (situação do usuário e da empresa, preferências,
 * permissões, conteúdo) é relido na hora do envio. A reserva do dia já foi feita pelo DigestScheduler; esta tarefa
 * não reenvia no mesmo dia (tries só repete uma falha de SMTP antes de qualquer envio).
 */
class SendDailyDigest implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function __construct(public readonly int $userId) {}

    public function handle(DigestBuilder $builder): void
    {
        if (! DigestScheduler::mailerReady()) {
            return;
        }

        $user = User::query()->with('company')->find($this->userId);

        if ($user === null || ! DigestScheduler::eligible($user)) {
            return;
        }

        $digest = $builder->build($user);

        if ($digest !== null) {
            Mail::to($user->email)->send(new DailyDigest($user->name, $digest));
        }
    }
}
