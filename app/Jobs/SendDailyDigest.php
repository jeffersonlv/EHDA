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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Throwable;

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

    /**
     * @param  string  $date  data local reservada (devolvida se o envio falhar)
     * @param  int  $until  fim da janela local (timestamp): depois disso a tarefa não tenta mais
     */
    public function __construct(public readonly int $userId, public readonly string $date = '', public readonly int $until = 0) {}

    public function retryUntil(): ?\DateTimeInterface
    {
        return $this->until > 0 ? Carbon::createFromTimestamp($this->until) : null;
    }

    /**
     * REV12-01: falha definitiva (SMTP fora nas tentativas): devolve o dia para a próxima execução do comando tentar de novo
     * (limitado pela janela). Sem dados pessoais no log.
     */
    public function failed(Throwable $e): void
    {
        $this->releaseDay();
        Log::warning('Resumo diário falhou', ['user_id' => $this->userId, 'error' => class_basename($e)]);
    }

    private function releaseDay(): void
    {
        if ($this->date !== '') {
            DigestScheduler::release($this->userId, $this->date);
        }
    }

    public function handle(DigestBuilder $builder): void
    {
        if (! DigestScheduler::mailerReady()) {
            $this->releaseDay();

            return;
        }

        $user = User::query()->with('company')->find($this->userId);

        if ($user === null || ! DigestScheduler::eligible($user)) {
            return;
        }

        $digest = $builder->build($user);

        if ($digest === null) {
            return;
        }

        try {
            Mail::to($user->email)->send(new DailyDigest($user->name, $digest));
        } catch (UnexpectedResponseException $e) {
            // Recusa permanente do servidor (5xx, ex.: endereço inexistente ou reservado): repetir não adianta.
            // Fica reservado para hoje e não tenta de novo; só registra o código, sem dados pessoais.
            if ($e->getCode() >= 500) {
                Log::warning('Resumo diário recusado pelo servidor de e-mail', ['user_id' => $this->userId, 'smtp_code' => $e->getCode()]);

                return;
            }

            throw $e;
        }
    }
}
